<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `brain_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it) and the memories kept.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP brain_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE brain_outbox_pending gauge',
            'brain_outbox_pending ' . $this->count('outbox'),
            '# HELP brain_memories_total Memories kept, in every mind, deleted ones too.',
            '# TYPE brain_memories_total gauge',
            'brain_memories_total ' . $this->count('memories'),
        ]) . "\n";
    }

    /** @param 'outbox'|'memories' $table */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
