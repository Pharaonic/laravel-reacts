<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Callbacks run once the outermost transaction commits, or once the level they
 * were registered at rolls back. Laravel's own after-commit support starts at 8.19.
 *
 * Laravel lowers the transaction level without an event when a commit fails, so
 * an entry above the level a transaction ends at is treated as rolled back
 * before anything else runs: it never reaches a later, unrelated commit.
 *
 * A transaction opened without an event, as the one a test's RefreshDatabase
 * opens and never commits, does not count: the outermost transaction is the
 * first one opened above it, as with Laravel's own after-commit handling.
 *
 * @internal
 */
final class Transactions
{
    /**
     * @var array<string, array<int, array{level: int, commit: Closure|null, rollback: Closure|null}>>
     */
    private array $pending = [];

    /**
     * The levels opened without an event, per connection.
     *
     * @var array<string, int>
     */
    private array $base = [];

    /**
     * The level each connection was at after its last transaction event.
     *
     * @var array<string, int>
     */
    private array $seen = [];

    /**
     * Run the callback after the transaction commits, or now when none is open.
     */
    public function afterCommit(ConnectionInterface $connection, Closure $callback): void
    {
        $level = $connection->transactionLevel();

        if ($level <= $this->base($connection)) {
            $this->discardAbove(self::name($connection), $level);
            $callback();

            return;
        }

        $this->push($connection, $callback, null);
    }

    /**
     * Run the callback if the current transaction level rolls back.
     */
    public function afterRollback(ConnectionInterface $connection, Closure $callback): void
    {
        if ($connection->transactionLevel() > $this->base($connection)) {
            $this->push($connection, null, $callback);
        }
    }

    /**
     * A transaction beginning at a level means the earlier ones at that level or above have ended.
     */
    public function began(TransactionBeginning $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();
        $below = $level - 1;

        if ($below > ($this->seen[$name] ?? 0)) {
            // The levels opened since the last event began without one.
            $this->base[$name] = $below;
        } else {
            $this->lower($name, $below);
        }

        $this->seen[$name] = $level;
        $this->discardAbove($name, $below);
    }

    public function committed(TransactionCommitted $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();
        $base = $this->ended($name, $level);

        // The transaction that committed was at $level + 1; anything above it ended unnoticed.
        $this->discardAbove($name, $level + 1);

        if (! isset($this->pending[$name])) {
            return;
        }

        if ($level > $base) {
            foreach ($this->pending[$name] as $index => $entry) {
                $this->pending[$name][$index]['level'] = min($entry['level'], $level);
            }

            return;
        }

        $entries = $this->pending[$name];
        unset($this->pending[$name]);

        foreach ($entries as $entry) {
            if ($entry['commit'] !== null) {
                ($entry['commit'])();
            }
        }
    }

    public function rolledBack(TransactionRolledBack $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();
        $this->ended($name, $level);

        if (! isset($this->pending[$name])) {
            return;
        }

        $this->discardAbove($name, $level);
    }

    /**
     * Drop the entries registered above a level, running their rollback callbacks.
     */
    private function discardAbove(string $name, int $level): void
    {
        if (! isset($this->pending[$name])) {
            return;
        }

        $kept = [];
        $discarded = [];

        foreach ($this->pending[$name] as $entry) {
            if ($entry['level'] > $level) {
                $discarded[] = $entry;
            } else {
                $kept[] = $entry;
            }
        }

        if ($kept === []) {
            unset($this->pending[$name]);
        } else {
            $this->pending[$name] = $kept;
        }

        foreach ($discarded as $entry) {
            if ($entry['rollback'] !== null) {
                ($entry['rollback'])();
            }
        }
    }

    private function push(ConnectionInterface $connection, ?Closure $commit, ?Closure $rollback): void
    {
        $name = self::name($connection);
        $this->discardAbove($name, $connection->transactionLevel());

        $this->pending[$name][] = [
            'level' => $connection->transactionLevel(),
            'commit' => $commit,
            'rollback' => $rollback,
        ];
    }

    /**
     * The levels on the connection that were opened without an event.
     */
    private function base(ConnectionInterface $connection): int
    {
        return $this->base[self::name($connection)] ?? 0;
    }

    /**
     * The connection is at a level: the levels opened without an event above it ended.
     */
    private function lower(string $name, int $level): int
    {
        if (! isset($this->base[$name])) {
            return 0;
        }

        return $this->base[$name] = min($this->base[$name], $level);
    }

    /**
     * A transaction ended at a level.
     */
    private function ended(string $name, int $level): int
    {
        $this->seen[$name] = $level;

        return $this->lower($name, $level);
    }

    private static function name(ConnectionInterface $connection): string
    {
        return $connection instanceof Connection ? (string) $connection->getName() : '';
    }
}
