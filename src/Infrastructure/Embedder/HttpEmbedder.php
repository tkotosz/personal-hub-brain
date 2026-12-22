<?php

declare(strict_types=1);

namespace App\Infrastructure\Embedder;

use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\TextRole;
use App\Domain\Meaning\Vector;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The brain's `embedder` service, asked over the brain's own network (EMBEDDER_URL):
 * `POST /embed` with `{"role": "question"|"passage", "texts": [...]}` gives
 * `{"model": "<version>", "vectors": [[...], ...]}`. A question has a short time limit (a search
 * goes on by words without it); passages, from the embedding job, a long one.
 */
final readonly class HttpEmbedder implements Embedder
{
    /**
     * @param string $url where the embedder answers (http://embedder:8090)
     * @param float $questionSeconds the most a question may take, waiting included
     * @param float $passageSeconds the most a batch of passages may take
     */
    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private float $questionSeconds,
        private float $passageSeconds,
    ) {
    }

    public function embed(TextRole $role, array $texts): array
    {
        $seconds = $role === TextRole::Question ? $this->questionSeconds : $this->passageSeconds;
        try {
            $answer = $this->http->request('POST', rtrim($this->url, '/') . '/embed', [
                'json' => ['role' => $role->value, 'texts' => $texts],
                'timeout' => $seconds,
                'max_duration' => $seconds,
            ])->toArray();
        } catch (ExceptionInterface $e) {
            throw new EmbedderDown("The embedder did not answer: {$e->getMessage()}", previous: $e);
        }
        $model = $answer['model'] ?? null;
        $vectors = $answer['vectors'] ?? null;
        if (!is_string($model) || $model === '' || !is_array($vectors) || count($vectors) !== count($texts)) {
            throw new EmbedderDown('The embedder answered without a model and a vector for each text');
        }
        $embeddings = [];
        foreach ($vectors as $values) {
            $vector = Vector::from(is_array($values) ? self::numbers($values) : []);
            if (!$vector instanceof Vector) {
                throw new EmbedderDown("The embedder gave a vector that is none: {$vector->field} {$vector->problem}");
            }
            $embeddings[] = new Embedding($model, $vector);
        }

        return $embeddings;
    }

    /**
     * @param array<mixed> $values
     * @return list<float|int>
     */
    private static function numbers(array $values): array
    {
        $numbers = [];
        foreach ($values as $value) {
            if (!is_float($value) && !is_int($value)) {
                return [];
            }
            $numbers[] = $value;
        }

        return $numbers;
    }
}
