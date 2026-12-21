<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use PDO;
use Throwable;

/** Work done in a transaction: its own, or the one already open (the event handler's). */
final class Transaction
{
    private function __construct()
    {
    }

    /**
     * The work in a transaction: its own, or the one already open (the event handler's, which the
     * deduplication opened), which then commits or rolls back with everything else it holds.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws Throwable what the work throws, after its own transaction is rolled back
     */
    public static function run(PDO $pdo, callable $work): mixed
    {
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $result = $work();
            if ($own) {
                $pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {
            if ($own) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
