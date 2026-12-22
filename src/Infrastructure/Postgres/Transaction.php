<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use PDO;
use Throwable;

/**
 * Work done in a transaction: its own, or the one already open (the event handler's), where the
 * work gets a savepoint, so that work that fails (an SQL error aborts a transaction) is undone
 * alone and the transaction stays usable for what the caller does about it.
 */
final class Transaction
{
    private static int $savepoints = 0;

    private function __construct()
    {
    }

    /**
     * The work in a transaction: its own, or the one already open (the event handler's, which the
     * deduplication opened), which then commits or rolls back with everything else it holds. In an
     * open transaction the work runs in a savepoint: when it throws, only the work is rolled back.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws Throwable what the work throws, after its own transaction is rolled back
     */
    public static function run(PDO $pdo, callable $work): mixed
    {
        $own = !$pdo->inTransaction();
        $savepoint = 'transaction_work_' . ++self::$savepoints;
        if ($own) {
            $pdo->beginTransaction();
        } else {
            $pdo->exec("SAVEPOINT {$savepoint}");
        }
        try {
            $result = $work();
            if ($own) {
                $pdo->commit();
            } else {
                $pdo->exec("RELEASE SAVEPOINT {$savepoint}");
            }

            return $result;
        } catch (Throwable $e) {
            if ($own) {
                $pdo->rollBack();
            } else {
                $pdo->exec("ROLLBACK TO SAVEPOINT {$savepoint}");
            }
            throw $e;
        }
    }
}
