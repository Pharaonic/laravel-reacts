<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Fixtures;

use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use PDOException;
use Pharaonic\Laravel\Reacts\Contracts\ReactionPolicy;
use Pharaonic\Laravel\Reacts\ValueObjects\ReactionContext;
use Pharaonic\Laravel\Reacts\ValueObjects\ReactionDefinition;

/**
 * Fails the first $failures calls the way MariaDB 11.6+ refuses a locking
 * read of a row that changed after the transaction's snapshot (error 1020),
 * then allows every reaction.
 *
 * $errors, when set, decides the failures call by call instead: "snapshot"
 * (error 1020), "deadlock" (MySQL's 1213), "wrapped deadlock" (a deadlock
 * raised in a savepoint, which Laravel wraps in a DeadlockException) or
 * "busy" (a locked SQLite file) or "lock wait" (a timeout, which is not
 * retried).
 */
class SnapshotConflictPolicy implements ReactionPolicy
{
    public static int $failures = 0;

    public static int $calls = 0;

    /** @var list<string> */
    public static array $errors = [];

    public function allows(Model $reactor, Model $reactable, ReactionDefinition $definition, ReactionContext $context): bool
    {
        self::$calls++;

        if (self::$errors !== []) {
            $error = array_shift(self::$errors);

            throw match ($error) {
                'deadlock' => self::error('40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'),
                'wrapped deadlock' => new DeadlockException('Deadlock found when trying to get lock', 0, self::error('40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction')),
                'busy' => self::error('HY000', 5, 'database is locked'),
                'lock wait' => self::error('HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction'),
                default => self::error('HY000', 1020, "Record has changed since last read in table 'reactions'"),
            };
        }

        if (self::$failures > 0) {
            self::$failures--;

            throw self::error('HY000', 1020, "Record has changed since last read in table 'reactions'");
        }

        return true;
    }

    private static function error(string $sqlState, int $code, string $message): QueryException
    {
        $previous = new PDOException('SQLSTATE['.$sqlState.']: General error: '.$code.' '.$message);
        $previous->errorInfo = [$sqlState, $code, $message];

        return new QueryException('testing', 'select * from `reactions` for update', [], $previous);
    }
}
