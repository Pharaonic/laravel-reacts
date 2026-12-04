<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Support;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use PDOException;
use Pharaonic\Laravel\Reacts\Catalog\CatalogResolver;
use Pharaonic\Laravel\Reacts\Contracts\ReactionPolicy;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Events\ReactionRemoved;
use Pharaonic\Laravel\Reacts\Events\ReactionReplaced;
use Pharaonic\Laravel\Reacts\Exceptions\InvalidReactionConfiguration;
use Pharaonic\Laravel\Reacts\Exceptions\ReactionNotAllowed;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Relations\ReactionsMorphMany;
use Pharaonic\Laravel\Reacts\ValueObjects\ReactionContext;
use Pharaonic\Laravel\Reacts\ValueObjects\ReactionDefinition;
use RuntimeException;

/**
 * The one place that reads and writes reactions, shared by CanReact and HasReactions.
 *
 * The reactions table enforces the rules itself: identity_hash is unique per
 * reactor, reactable and type, and single_slot_hash (set only on
 * single-mode rows) is unique per reactor and reactable. A write runs in a
 * transaction, locks the pair's rows, and when a concurrent request inserts
 * first, reads the pair again and decides anew. Outside a caller's
 * transaction a deadlock, a locked SQLite file, or MariaDB's snapshot
 * conflict (error 1020) restarts the transaction, within ATTEMPTS runs in
 * all; inside one, the error goes to the caller. Events are dispatched once
 * the outermost transaction on the reactions connection commits, and
 * dropped when it rolls back.
 *
 * @internal
 */
final class ReactionManager
{
    private const ATTEMPTS = 5;

    /**
     * Add the reaction; in single mode it replaces the pair's other reaction.
     * True when the stored state changed.
     */
    public static function react(Model $reactor, Model $reactable, string $type): bool
    {
        return self::write($reactor, $reactable, $type, false);
    }

    /**
     * Remove the reaction when it exists, or add it. The new state of the type.
     */
    public static function toggle(Model $reactor, Model $reactable, string $type): bool
    {
        return self::write($reactor, $reactable, $type, true);
    }

    /**
     * Remove one reaction type, even one the catalog no longer offers. True when a row was removed.
     */
    public static function unreact(Model $reactor, Model $reactable, string $type): bool
    {
        $key = ReactionIdentity::normalize($type);
        $ends = self::ends($reactor, $reactable);

        $query = self::query()->where('identity_hash', ReactionIdentity::identityHash($ends[0], $ends[1], $key));
        $query->getQuery()->useWritePdo();
        $reaction = $query->first();

        if (! $reaction instanceof Reaction || ! self::deleteOne($reaction)) {
            return false;
        }

        self::dispatch([new ReactionRemoved($reaction, $reactor, $reactable)]);

        return true;
    }

    /**
     * Remove every reaction of the reactor on the reactable. The number removed.
     */
    public static function clear(Model $reactor, Model $reactable): int
    {
        $ends = self::ends($reactor, $reactable);
        $pair = ReactionIdentity::pairHash($ends[0], $ends[1]);
        /** @var list<Reaction> $removed */
        $removed = self::transaction(function () use ($pair) {
            self::lockForWriting();

            return self::delete(self::rows($pair));
        });

        $events = [];

        foreach ($removed as $reaction) {
            $events[] = new ReactionRemoved($reaction, $reactor, $reactable);
        }

        self::dispatch($events);

        return count($removed);
    }

    /**
     * Whether the reactor reacted to the reactable, with any type or with this one.
     */
    public static function has(Model $reactor, Model $reactable, ?string $type = null): bool
    {
        $key = $type === null ? null : ReactionIdentity::normalize($type);

        if (! ReactionIdentity::isPersisted($reactor) || ! ReactionIdentity::isPersisted($reactable)) {
            return false;
        }

        $ends = self::ends($reactor, $reactable);

        if ($key === null) {
            return self::query()->where('pair_hash', ReactionIdentity::pairHash($ends[0], $ends[1]))->exists();
        }

        return self::query()->where('identity_hash', ReactionIdentity::identityHash($ends[0], $ends[1], $key))->exists();
    }

    /**
     * The reactor's reactions on the reactable, oldest first. Empty for an unsaved model.
     *
     * @return Collection<int, Reaction>
     */
    public static function on(Model $reactor, Model $reactable): Collection
    {
        $reaction = ReactionModelResolver::reaction();

        if (! ReactionIdentity::isPersisted($reactor) || ! ReactionIdentity::isPersisted($reactable)) {
            return $reaction->newCollection();
        }

        $ends = self::ends($reactor, $reactable);
        $query = self::query($reaction)->where('pair_hash', ReactionIdentity::pairHash($ends[0], $ends[1]));
        $query->getQuery()->orderBy($reaction->getKeyName());

        return $reaction->newCollection(self::models($query->get()));
    }

    /**
     * Stored reactions of a reactable per key, most first, then by key.
     *
     * @return array<string, int>
     */
    public static function counts(Model $reactable): array
    {
        $counts = [];

        if ($reactable->relationLoaded('reactions')) {
            $loaded = $reactable->getRelation('reactions');

            foreach ($loaded instanceof Collection ? self::models($loaded) : [] as $reaction) {
                $counts[$reaction->type_key] = ($counts[$reaction->type_key] ?? 0) + 1;
            }

            return self::sortCounts($counts);
        }

        if (! ReactionIdentity::isPersisted($reactable)) {
            return [];
        }

        [$type, $key] = ReactionIdentity::endpoint($reactable, 'reactable');

        $rows = self::query()->toBase()
            ->where('reactable_type', $type)
            ->where('reactable_id', $key)
            ->groupBy('type_key')
            ->select(['type_key'])
            ->selectRaw('count(*) as aggregate')
            ->get();

        foreach ($rows as $row) {
            $row = (array) $row;
            $typeKey = $row['type_key'] ?? '';
            $aggregate = $row['aggregate'] ?? 0;
            $counts[is_scalar($typeKey) ? (string) $typeKey : ''] = is_numeric($aggregate) ? (int) $aggregate : 0;
        }

        return self::sortCounts($counts);
    }

    /**
     * The reactions given (reactor) or received (reactable) by the model.
     *
     * @template TParent of Model
     *
     * @param  TParent  $parent
     * @return MorphMany<Reaction, TParent>
     */
    public static function relation(Model $parent, string $side): MorphMany
    {
        $reaction = ReactionModelResolver::reaction();
        $table = $reaction->getTable();

        return new ReactionsMorphMany(
            $reaction->newQuery(),
            $parent,
            $table.'.'.$side.'_type',
            $table.'.'.$side.'_id',
            $parent->getKeyName()
        );
    }

    /**
     * Limit a reactions query to one reactor or reactable. An unsaved model matches nothing.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function constrain(Builder $query, string $side, Model $model): void
    {
        if (! ReactionIdentity::isPersisted($model)) {
            $query->whereRaw('0 = 1');

            return;
        }

        [$type, $key] = ReactionIdentity::endpoint($model, $side);

        $query->where($query->qualifyColumn($side.'_type'), $type);
        $query->where($query->qualifyColumn($side.'_id'), $key);
    }

    /**
     * Limit a reactions query to one reaction type.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function constrainType(Builder $query, string $type): void
    {
        $query->where($query->qualifyColumn('type_key'), ReactionIdentity::normalize($type));
    }

    /**
     * Delete the reactions of a model that is being deleted, unless it is only
     * soft deleted and soft deletes keep them. No policy, no events.
     */
    public static function cleanUp(Model $model, string $side): void
    {
        if (! Settings::cleanupOnDelete()) {
            return;
        }

        if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting() && Settings::preserveOnSoftDelete()) {
            return;
        }

        $key = ReactionIdentity::key($model);

        if ($key === null) {
            return;
        }

        self::query()->toBase()
            ->where($side.'_type', $model->getMorphClass())
            ->where($side.'_id', $key)
            ->delete();
    }

    /**
     * React, or toggle, in one transaction.
     */
    private static function write(Model $reactor, Model $reactable, string $type, bool $toggle): bool
    {
        $key = ReactionIdentity::normalize($type);
        $ends = self::ends($reactor, $reactable);
        $identity = ReactionIdentity::identityHash($ends[0], $ends[1], $key);
        $pair = ReactionIdentity::pairHash($ends[0], $ends[1]);
        $catalog = CatalogResolver::forModel($reactable);
        $mode = CatalogResolver::modeOf($reactable);
        $single = $mode === Settings::MODE_SINGLE;

        // react() always needs a selectable type; toggleReaction() only when it
        // adds one, so a type the catalog no longer offers can be toggled off.
        $definition = $toggle ? null : CatalogResolver::definitionFor($catalog, $key);

        /** @var array{0: bool, 1: bool, 2: object|null} $result the type's state, whether anything changed, the event */
        $result = self::transaction(function () use ($reactor, $reactable, $ends, $key, $identity, $pair, $mode, $single, $catalog, $toggle, $definition) {
            $authorized = false;
            self::lockForWriting();

            // On an empty pair, a concurrent request may insert between this read and
            // this insert: the unique index refuses the insert, and the next round sees its row.
            for ($round = 1; $round <= self::ATTEMPTS; $round++) {
                $exact = null;
                $others = [];
                $slotted = false;

                foreach (self::rows($pair, $round === 1) as $row) {
                    $slotted = $slotted || $row->single_slot_hash !== null;

                    if ($row->identity_hash === $identity) {
                        $exact = $row;
                    } else {
                        $others[] = $row;
                    }
                }

                if ($exact !== null && $toggle) {
                    return self::deleteOne($exact)
                        ? [false, true, new ReactionRemoved($exact, $reactor, $reactable)]
                        : [false, false, null];
                }

                if ($exact !== null) {
                    if (! $single) {
                        // Back in multiple mode: free the single-mode slot. Not a visible change.
                        if ($slotted) {
                            self::clearSlots($pair);
                        }

                        return [true, false, null];
                    }

                    // Single mode over rows left from multiple mode: keep this one alone.
                    $previous = self::delete($others);
                    self::claimSlot($exact, $pair);

                    return $previous === []
                        ? [true, false, null]
                        : [true, true, new ReactionReplaced($exact, $previous, $reactor, $reactable)];
                }

                $definition = $definition ?? CatalogResolver::definitionFor($catalog, $key);

                if (! $authorized) {
                    self::authorize($reactor, $reactable, $definition, new ReactionContext($catalog->group, $mode));
                    $authorized = true;
                }

                if ($single && $others !== []) {
                    // Replace in place: the newest row, still locked, becomes the new type,
                    // so concurrent writers on the pair wait for it instead of racing for the slot.
                    $kept = array_pop($others);
                    $replaced = clone $kept;
                    $replaced->exists = false;
                    $previous = array_merge(self::delete($others), [$replaced]);

                    return [true, true, new ReactionReplaced(self::retype($kept, $key, $identity, $pair), $previous, $reactor, $reactable)];
                }

                if (! $single && $slotted) {
                    self::clearSlots($pair);
                }

                $current = self::insert($ends, $key, $identity, $pair, $single ? $pair : null);

                if ($current !== null) {
                    return [true, true, new ReactionCreated($current, $reactor, $reactable)];
                }
            }

            throw new RuntimeException(MessageTranslator::get('exceptions.kept_changing', ['attempts' => self::ATTEMPTS]));
        });

        [$state, $changed, $event] = $result;

        if ($event !== null) {
            self::dispatch([$event]);
        }

        return $toggle ? $state : $changed;
    }

    /**
     * Run the callback in a transaction on the reactions connection, and run
     * it again when the database rolled the transaction back to break a
     * deadlock, when MariaDB refused a locking read because the row changed
     * after the transaction's snapshot (error 1020, innodb_snapshot_isolation,
     * on by default from MariaDB 11.6.2), or when SQLite stayed busy past its
     * timeout. The callback runs ATTEMPTS times at most, and every run after
     * the first waits a short, growing, jittered pause, so racing writers stop
     * colliding. Laravel gets no attempts of its own, so it never runs the
     * callback again itself. Inside a caller's
     * transaction the database rolled the caller's work back too, so the error
     * goes to the caller (Laravel 12.29 and later raise it there as a
     * DeadlockException).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private static function transaction(Closure $callback): mixed
    {
        $connection = ReactionModelResolver::reaction()->getConnection();
        $runs = 0;

        while (true) {
            if ($runs > 0) {
                usleep(random_int(5000, 20000) * $runs);
            }

            $runs++;

            try {
                return $connection->transaction($callback);
            } catch (QueryException|DeadlockException $exception) {
                if ($runs >= self::ATTEMPTS || $connection->transactionLevel() > 0 || ! self::isRetryable($exception, $connection)) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Whether a failed transaction can run again: a deadlock, a snapshot
     * conflict, or a busy SQLite database. Laravel wraps one raised inside a
     * savepoint (the insert's) in a DeadlockException; the database error it
     * wraps decides.
     */
    private static function isRetryable(QueryException|DeadlockException $exception, Connection $connection): bool
    {
        $query = $exception instanceof QueryException ? $exception : $exception->getPrevious();

        if (! $query instanceof QueryException) {
            return false;
        }

        if (self::isDeadlock($query) || self::isSnapshotConflict($query)) {
            return true;
        }

        // SQLITE_BUSY (5) and SQLITE_LOCKED (6): the database file stayed locked.
        [$sqlState, $driverCode] = self::driverError($query);

        return $connection->getDriverName() === 'sqlite' && $sqlState === 'HY000' && in_array($driverCode, [5, 6], true);
    }

    /**
     * Whether the database rolled the transaction back to break a deadlock.
     * Only the driver's error is read, like every classification here.
     */
    public static function isDeadlock(QueryException $exception): bool
    {
        [$sqlState, $driverCode] = self::driverError($exception);

        // MySQL and MariaDB report ER_LOCK_DEADLOCK (1213) as 40001, like SQL
        // Server's deadlock victim; PostgreSQL uses 40P01 for deadlock_detected.
        return in_array($sqlState, ['40001', '40P01'], true) || $driverCode === 1213 || $driverCode === '1213';
    }

    /**
     * Whether MariaDB refused a read because the row changed after the
     * transaction's snapshot (ER_CHECKREAD). Only the driver's error is read:
     * the exception's message carries the bindings, so a value a user sent
     * could otherwise make another error look like this one.
     */
    public static function isSnapshotConflict(QueryException $exception): bool
    {
        [, $driverCode] = self::driverError($exception);

        return $driverCode === 1020 || $driverCode === '1020';
    }

    /**
     * Dispatch the events once the outermost transaction on the reactions
     * connection commits (now when none is open), or never when it rolls back.
     * Whether they are dispatched at all is decided now, so a change made while
     * events are off stays silent when its transaction commits later.
     *
     * @param  list<object>  $events
     */
    private static function dispatch(array $events): void
    {
        if ($events === [] || ! EventSwitch::enabled()) {
            return;
        }

        Container::getInstance()->make(Transactions::class)->afterCommit(ReactionModelResolver::reaction()->getConnection(), function () use ($events): void {
            foreach ($events as $event) {
                Event::dispatch($event);
            }
        });
    }

    /**
     * On SQLite, take the database write lock before reading: a transaction
     * that reads first cannot wait for another writer when it then writes,
     * and fails at once with "database is locked". A write that changes
     * nothing takes the lock, waiting for the busy timeout like any write.
     * Other databases lock the pair's rows in rows().
     */
    private static function lockForWriting(): void
    {
        $reaction = ReactionModelResolver::reaction();
        $connection = $reaction->getConnection();

        if ($connection->getDriverName() !== 'sqlite') {
            return;
        }

        self::query($reaction)->toBase()->whereRaw('1 = 0')->update(['pair_hash' => '']);
    }

    /**
     * The pair's reactions, oldest first, read and locked from the write connection.
     *
     * @return list<Reaction>
     */
    private static function rows(string $pair, bool $firstRound = false): array
    {
        $reaction = ReactionModelResolver::reaction();

        // On MySQL a locking read of a pair with no rows takes a gap lock, and
        // concurrent writers that each hold one deadlock on their inserts. So the
        // first read is a plain one: an empty pair goes straight to the insert,
        // which the unique indexes guard; a pair with rows is read again, locked.
        if ($firstRound && in_array($reaction->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $plain = self::query($reaction)->where('pair_hash', $pair);
            $plain->getQuery()->useWritePdo();

            if (! $plain->exists()) {
                return [];
            }
        }

        $query = self::query($reaction)->where('pair_hash', $pair);
        $query->getQuery()->orderBy($reaction->getKeyName())->useWritePdo()->lockForUpdate();

        return self::models($query->get());
    }

    /**
     * Insert the reaction, or null when a unique index refused it because a
     * concurrent request stored the same reaction or took the pair's single slot.
     *
     * @param  array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}  $ends
     */
    private static function insert(array $ends, string $key, string $identity, string $pair, ?string $slot): ?Reaction
    {
        $reaction = ReactionModelResolver::reaction();
        $reaction->forceFill([
            'reactor_type' => $ends[0][0],
            'reactor_id' => $ends[0][1],
            'reactable_type' => $ends[1][0],
            'reactable_id' => $ends[1][1],
            'type_key' => $key,
            'identity_hash' => $identity,
            'pair_hash' => $pair,
            'single_slot_hash' => $slot,
        ]);

        try {
            // A savepoint keeps a refused insert from aborting the transaction on PostgreSQL.
            $saved = $reaction->getConnection()->transaction(function () use ($reaction) {
                return $reaction->save();
            });
        } catch (QueryException $exception) {
            if (self::isUniqueViolation($exception)) {
                return null;
            }

            throw $exception;
        }

        if (! $saved) {
            throw new RuntimeException(MessageTranslator::get('exceptions.save_cancelled'));
        }

        return $reaction;
    }

    /**
     * Whether the database refused a row because of a unique index. Only the
     * driver's error is read: the exception's message carries the bindings,
     * so a value a user sent could otherwise make another error look like this one.
     */
    public static function isUniqueViolation(QueryException $exception): bool
    {
        [$sqlState, $driverCode, $driverMessage] = self::driverError($exception);

        return match ($sqlState) {
            // PostgreSQL: unique_violation.
            '23505' => true,
            // MySQL and MariaDB: ER_DUP_ENTRY, ER_DUP_ENTRY_WITH_KEY_NAME.
            // SQL Server: duplicate key in a unique index or constraint.
            // SQLite: SQLITE_CONSTRAINT (19, or SQLITE_CONSTRAINT_UNIQUE 2067 with
            // extended codes), which covers every constraint, so its own text decides.
            '23000' => in_array($driverCode, [1062, 1586, 2601, 2627], true)
                || (in_array($driverCode, [19, 2067], true) && str_starts_with($driverMessage, 'UNIQUE constraint failed: ')),
            default => false,
        };
    }

    /**
     * The driver's SQLSTATE, error code and text, never the exception's
     * message, which Laravel extends with the statement and its bindings.
     *
     * @return array{0: string, 1: int|string|null, 2: string}
     */
    private static function driverError(QueryException $exception): array
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $sqlState = isset($errorInfo[0]) && is_string($errorInfo[0]) ? $errorInfo[0] : (string) $exception->getCode();
        $driverCode = isset($errorInfo[1]) && (is_int($errorInfo[1]) || is_string($errorInfo[1])) ? $errorInfo[1] : null;

        if (isset($errorInfo[2]) && is_string($errorInfo[2])) {
            return [$sqlState, $driverCode, $errorInfo[2]];
        }

        // No errorInfo: the driver's message, without PDO's "SQLSTATE[...]: ...: code " prefix.
        $previous = $exception->getPrevious();
        $message = $previous instanceof PDOException ? $previous->getMessage() : '';

        return [$sqlState, $driverCode, (string) preg_replace('/\\ASQLSTATE\\[\\w+\\]: [^:]*: (?:\\d+ )?/', '', $message)];
    }

    /**
     * Delete the rows with a query-builder delete (no Eloquent model events).
     *
     * @param  list<Reaction>  $rows
     * @return list<Reaction> the rows deleted
     */
    private static function delete(array $rows): array
    {
        $deleted = [];

        foreach ($rows as $row) {
            if (self::deleteOne($row)) {
                $deleted[] = $row;
            }
        }

        return $deleted;
    }

    /**
     * Delete one row. True when this call deleted it.
     */
    private static function deleteOne(Reaction $reaction): bool
    {
        $deleted = self::query()->toBase()->where($reaction->getKeyName(), $reaction->getKey())->delete() > 0;

        if ($deleted) {
            $reaction->exists = false;
        }

        return $deleted;
    }

    /**
     * Turn a locked single-mode row into another type, with a query-builder
     * update (no Eloquent model events). It keeps its id and is new from now.
     */
    private static function retype(Reaction $reaction, string $key, string $identity, string $pair): Reaction
    {
        $now = $reaction->freshTimestampString();
        $changes = ['type_key' => $key, 'identity_hash' => $identity, 'single_slot_hash' => $pair];

        if ($reaction->usesTimestamps()) {
            // A model may set CREATED_AT or UPDATED_AT to null to go without that column.
            $changes += array_fill_keys(array_filter([$reaction->getCreatedAtColumn(), $reaction->getUpdatedAtColumn()]), $now);
        }

        self::query()->toBase()->where($reaction->getKeyName(), $reaction->getKey())->update($changes);
        $reaction->setRawAttributes($changes + $reaction->getAttributes(), true);

        return $reaction;
    }

    private static function claimSlot(Reaction $reaction, string $pair): void
    {
        if ($reaction->single_slot_hash === $pair) {
            return;
        }

        self::query()->toBase()->where($reaction->getKeyName(), $reaction->getKey())->update(['single_slot_hash' => $pair]);
        $reaction->setRawAttributes(['single_slot_hash' => $pair] + $reaction->getAttributes(), true);
    }

    private static function clearSlots(string $pair): void
    {
        self::query()->toBase()->where('pair_hash', $pair)->whereNotNull('single_slot_hash')->update(['single_slot_hash' => null]);
    }

    /**
     * @throws ReactionNotAllowed when the policy refuses the reaction
     */
    private static function authorize(Model $reactor, Model $reactable, ReactionDefinition $definition, ReactionContext $context): void
    {
        $class = Settings::get('policy', DefaultReactionPolicy::class);

        if (! is_string($class) || ! is_a($class, ReactionPolicy::class, true)) {
            throw new InvalidReactionConfiguration(MessageTranslator::get('exceptions.policy_setting', [
                'contract' => ReactionPolicy::class, 'value' => Settings::describe($class),
            ]));
        }

        $policy = self::resolve($class);

        if (! $policy instanceof ReactionPolicy || ! $policy->allows($reactor, $reactable, $definition, $context)) {
            throw new ReactionNotAllowed(MessageTranslator::get('exceptions.not_allowed', [
                'reactor' => get_class($reactor), 'type' => $definition->key(), 'reactable' => get_class($reactable),
            ]));
        }
    }

    /**
     * Resolve from the container by name. An application binding decides what
     * comes back, so the result is checked rather than trusted.
     */
    private static function resolve(string $abstract): mixed
    {
        return Container::getInstance()->make($abstract);
    }

    /**
     * @return array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}
     */
    private static function ends(Model $reactor, Model $reactable): array
    {
        return [ReactionIdentity::endpoint($reactor, 'reactor'), ReactionIdentity::endpoint($reactable, 'reactable')];
    }

    /**
     * A query on the reactions table without the model's global scopes.
     *
     * @return Builder<Reaction>
     */
    private static function query(?Reaction $reaction = null): Builder
    {
        $reaction = $reaction ?? ReactionModelResolver::reaction();

        return (new Builder($reaction->getConnection()->query()))->setModel($reaction);
    }

    /**
     * @param  iterable<mixed>  $rows
     * @return list<Reaction>
     */
    private static function models(iterable $rows): array
    {
        $models = [];

        foreach ($rows as $row) {
            if ($row instanceof Reaction) {
                $models[] = $row;
            }
        }

        return $models;
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private static function sortCounts(array $counts): array
    {
        uksort($counts, function ($a, $b) use ($counts) {
            return [$counts[$b], (string) $a] <=> [$counts[$a], (string) $b];
        });

        return $counts;
    }
}
