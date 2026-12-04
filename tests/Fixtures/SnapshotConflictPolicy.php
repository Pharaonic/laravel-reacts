<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Fixtures;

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
 */
class SnapshotConflictPolicy implements ReactionPolicy
{
    public static int $failures = 0;

    public static int $calls = 0;

    public function allows(Model $reactor, Model $reactable, ReactionDefinition $definition, ReactionContext $context): bool
    {
        self::$calls++;

        if (self::$failures > 0) {
            self::$failures--;

            $previous = new PDOException("SQLSTATE[HY000]: General error: 1020 Record has changed since last read in table 'reactions'");
            $previous->errorInfo = ['HY000', 1020, "Record has changed since last read in table 'reactions'"];

            throw new QueryException('testing', 'select * from `reactions` for update', [], $previous);
        }

        return true;
    }
}
