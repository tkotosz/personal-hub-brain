<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Intake\Atomically;
use PDO;

/** Work in one PostgreSQL transaction: its own, or a savepoint in the open one (see Transaction). */
final readonly class PostgresAtomically implements Atomically
{
    public function __construct(private PDO $pdo)
    {
    }

    public function run(callable $work): mixed
    {
        return Transaction::run($this->pdo, $work);
    }
}
