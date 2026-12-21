<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

use App\Application\EmbedText\Data\TextToEmbed;
use App\Application\EmbedText\EmbedText;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\TextModel;
use App\Domain\Memory\InvalidValue;
use Generator;
use JsonException;
use LogicException;
use RuntimeException;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipeline\Waiting;
use Turnout\Pipelines;

/**
 * The embedder, a way in of its own: the model loaded first (a text embedded), then it listens.
 * Each round it reads the requests that came (`POST /embed` with `{"role": "question"|"passage",
 * "texts": [...]}`, `GET /health`) and makes one text's vector (EmbedText), a question's before
 * any passage's (Queue); a request is answered once each of its texts has its vector:
 * `{"model": "<version>", "vectors": [[...], ...]}`, or 400 with the reason. It stops between two
 * texts when asked (SIGTERM, a deploy).
 */
final readonly class Serve
{
    /** The most texts one request may send: a batch of the embedding job. */
    public const int MOST_TEXTS = 100;

    /** How long a round waits for a request when nothing waits to be embedded, in seconds. */
    private const float IDLE = 1.0;

    public function __construct(private Pipelines $pipelines, private TextModel $model)
    {
    }

    /**
     * @return Generator<int, Listening|Waiting, mixed, Served>
     * @throws RuntimeException the model could not be loaded
     */
    #[Effects]
    public function __invoke(ServeOrders $orders): Generator
    {
        $warmUp = $this->pipelines->run(EmbedText::class, new TextToEmbed('question', 'warm up'));
        if (!$warmUp instanceof Embedding) {
            throw new RuntimeException('The model could not embed a text: ' . self::why($warmUp));
        }
        // the listener is the step's own: its socket and connections close with it, however it ends
        $listener = Listener::open($orders->address);
        $queue = new Queue();
        $texts = 0;
        yield from Ask::for(new Listening($listener->address(), $this->model->version()));
        while (!((yield from Ask::for(new Waiting())) instanceof Stop)) {
            $texts += $this->round($listener, $queue);
        }

        return new Served($texts);
    }

    /** One round: the requests that came taken, one text embedded; how many (0 or 1). */
    public function round(Listener $listener, Queue $queue): int
    {
        foreach ($listener->receive($queue->count() === 0 ? self::IDLE : 0.0) as $received) {
            $this->take($received, $listener, $queue);
        }
        $pending = $queue->next();
        if ($pending === null) {
            return 0;
        }
        $embedded = $this->pipelines->run(EmbedText::class, new TextToEmbed($pending->role, $pending->nextText()));
        if (!$embedded instanceof Embedding) {
            $queue->done($pending);
            $listener->answer(
                $pending->connection,
                $embedded instanceof InvalidValue ? 400 : 500,
                ['error' => self::why($embedded)],
            );

            return 0;
        }
        $pending->vectors[] = $embedded->vector->values;
        $pending->model = $embedded->model;
        if ($pending->isDone()) {
            $queue->done($pending);
            $listener->answer($pending->connection, 200, ['model' => $pending->model, 'vectors' => $pending->vectors]);
        }

        return 1;
    }

    /** A request to embed queued; any other answered at once. */
    private function take(Received $received, Listener $listener, Queue $queue): void
    {
        $taken = match (true) {
            $received->refusal !== null => [$received->refusal, ['error' => 'Not a request it can read']],
            $received->method === 'GET' && $received->path === '/health' => [200, [
                'model' => $this->model->version(),
                'waiting' => $queue->count(),
            ]],
            $received->method === 'POST' && $received->path === '/embed' => self::pending($received),
            default => [404, ['error' => 'POST /embed or GET /health']],
        };
        if ($taken instanceof Pending) {
            $queue->add($taken);
        } else {
            $listener->answer($received->connection, ...$taken);
        }
    }

    /**
     * The request to embed, or the answer refusing it.
     *
     * @return Pending|array{int, array{error: string}}
     */
    private static function pending(Received $received): Pending|array
    {
        try {
            $body = json_decode($received->body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [400, ['error' => 'The body is not JSON: {"role": "question" or "passage", "texts": ["..."]}']];
        }
        $role = is_array($body) ? $body['role'] ?? null : null;
        $texts = is_array($body) ? $body['texts'] ?? null : null;
        if (!is_string($role) || !is_array($texts) || !array_is_list($texts) || $texts === []) {
            return [400, ['error' => 'Give the role ("question" or "passage") and the texts, a list of 1 to '
                . self::MOST_TEXTS]];
        }
        if (count($texts) > self::MOST_TEXTS) {
            return [400, ['error' => 'At most ' . self::MOST_TEXTS . ' texts a request']];
        }
        $strings = [];
        foreach ($texts as $text) {
            if (!is_string($text)) {
                return [400, ['error' => 'Every text is a string']];
            }
            $strings[] = $text;
        }

        return new Pending($received->connection, $role, $strings);
    }

    /** Why EmbedText gave no vector: its refusal, or what broke. */
    private static function why(mixed $result): string
    {
        if ($result instanceof InvalidValue) {
            return "{$result->field} {$result->problem}";
        }

        return $result instanceof BrokenPipe
            ? $result->exception->getMessage()
            : throw new LogicException('EmbedText gives a vector, a refusal, or what broke it');
    }
}
