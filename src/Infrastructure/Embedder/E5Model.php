<?php

declare(strict_types=1);

namespace App\Infrastructure\Embedder;

use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\TextModel;
use App\Domain\Meaning\TextRole;
use App\Domain\Meaning\Vector;
use OnnxRuntime\FFI as OnnxRuntimeLibrary;
use OnnxRuntime\InferenceSession;
use RuntimeException;
use Throwable;

/**
 * multilingual-e5-base (Xenova's quantized ONNX export, its revision pinned in
 * docker/embedder/model.sha256), run by ONNX Runtime through FFI (ankane/onnxruntime, on the
 * image's own libonnxruntime) with its tokenizer (Tokenizer). As the model asks: "query: " before
 * a question, "passage: " before a passage; the mean of the last hidden states over the tokens,
 * made unit length; at most 512 tokens, a longer text cut.
 *
 * One text a run, never a padded batch: the quantized model's vectors for a text in a batch differ
 * from its own (cosine down to 0.98), and one at a time is as fast. Loaded once, when first used,
 * it keeps its session for every text after (about 1 s to load, 800 MB).
 */
final class E5Model implements TextModel
{
    /** The model, its tokenizer, the prefixes and the pooling, named: every vector kept names it. */
    public const string VERSION = 'multilingual-e5-base@1ec9243/quantized/mean/e5-prefixes/512';

    /** The most tokens the model takes, its start and end tokens counted. */
    public const int MOST_TOKENS = 512;

    public const string MODEL_FILE = 'model_quantized.onnx';
    public const string TOKENIZER_FILE = 'tokenizer.json';

    private ?InferenceSession $session = null;
    private ?Tokenizer $tokenizer = null;

    /** @var list<string> the model's inputs, by name */
    private array $inputs = [];

    /**
     * @param string $folder the model's files (MODEL_FILE, TOKENIZER_FILE)
     * @param string $onnxRuntime the ONNX Runtime library (the image's, from Alpine)
     * @param string $tokenizers daulet/tokenizers' library, built into the image
     * @param positive-int $threads the inference threads
     */
    public function __construct(
        private readonly string $folder,
        private readonly string $onnxRuntime,
        private readonly string $tokenizers,
        private readonly int $threads,
    ) {
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /** @throws RuntimeException the model can't be loaded, or can't run */
    public function embed(TextRole $role, string $text): Embedding
    {
        [$session, $tokenizer] = $this->loaded();
        $ids = $tokenizer->ids(($role === TextRole::Question ? 'query: ' : 'passage: ') . $text, self::MOST_TOKENS);
        $feed = [];
        foreach ($this->inputs as $input) {
            $feed[$input] = [match ($input) {
                'input_ids' => $ids,
                'attention_mask' => array_fill(0, count($ids), 1),
                default => array_fill(0, count($ids), 0),
            }];
        }
        try {
            /** @var array<mixed> $outputs */
            $outputs = $session->run(null, $feed);
        } catch (Throwable $e) {
            throw new RuntimeException("The model could not run: {$e->getMessage()}", previous: $e);
        }
        $vector = Vector::from(self::mean($outputs[0] ?? null));

        return $vector instanceof Vector
            ? new Embedding(self::VERSION, $vector)
            : throw new RuntimeException("The model gave a vector that is none: {$vector->field} {$vector->problem}");
    }

    /**
     * The mean of the tokens' last hidden states (a sum: making it unit length divides it anyway).
     *
     * @return list<float>
     */
    private static function mean(mixed $hidden): array
    {
        $tokens = is_array($hidden) && is_array($hidden[0] ?? null) ? $hidden[0] : [];
        $sum = [];
        foreach ($tokens as $token) {
            foreach (is_array($token) ? array_values($token) : [] as $i => $value) {
                $sum[$i] = ($sum[$i] ?? 0.0) + (is_float($value) ? $value : 0.0);
            }
        }

        return array_values($sum);
    }

    /** @return array{InferenceSession, Tokenizer} */
    private function loaded(): array
    {
        if ($this->session !== null && $this->tokenizer !== null) {
            return [$this->session, $this->tokenizer];
        }
        $this->tokenizer = Tokenizer::load($this->tokenizers, "{$this->folder}/" . self::TOKENIZER_FILE);
        OnnxRuntimeLibrary::$lib = $this->onnxRuntime;
        try {
            $this->session = new InferenceSession(
                "{$this->folder}/" . self::MODEL_FILE,
                interOpNumThreads: 1,
                intraOpNumThreads: $this->threads,
            );
            /** @var list<array{name: string}> $inputs */
            $inputs = $this->session->inputs();
        } catch (Throwable $e) {
            throw new RuntimeException("The model could not be loaded: {$e->getMessage()}", previous: $e);
        }
        $this->inputs = array_column($inputs, 'name');

        return [$this->session, $this->tokenizer];
    }
}
