<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\SnapshotConflictPolicy;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;
use Pharaonic\Laravel\Reacts\Tests\TestCase;

/**
 * MariaDB 11.6.2+ (innodb_snapshot_isolation on) refuses a locking read of a
 * row another transaction changed after this one's snapshot with error 1020,
 * which Laravel 6 does not retry. The write restarts its own transaction, as
 * it does after a deadlock, within one budget of five runs.
 */
class SnapshotConflictTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SnapshotConflictPolicy::$failures = 0;
        SnapshotConflictPolicy::$calls = 0;
        SnapshotConflictPolicy::$errors = [];
        config(['pharaonic.reacts.policy' => SnapshotConflictPolicy::class]);
    }

    public function test_a_snapshot_conflict_restarts_the_write(): void
    {
        Event::fake([ReactionCreated::class]);
        SnapshotConflictPolicy::$failures = 2;
        $user = User::create();
        $post = Post::create();

        $this->assertTrue($user->react($post, 'like'));

        $this->assertSame(3, SnapshotConflictPolicy::$calls);
        $this->assertSame(1, Reaction::query()->count());
        Event::assertDispatchedTimes(ReactionCreated::class, 1);
    }

    public function test_a_lasting_snapshot_conflict_reaches_the_caller(): void
    {
        SnapshotConflictPolicy::$failures = 100;

        try {
            User::create()->react(Post::create(), 'like');
            $this->fail('A lasting snapshot conflict was swallowed.');
        } catch (QueryException $exception) {
            $this->assertSame(1020, $exception->errorInfo[1]);
        }

        $this->assertSame(5, SnapshotConflictPolicy::$calls);
        $this->assertSame(0, Reaction::query()->count());
    }

    public function test_inside_a_caller_transaction_the_conflict_reaches_the_caller(): void
    {
        SnapshotConflictPolicy::$failures = 1;
        $user = User::create();
        $post = Post::create();

        try {
            DB::transaction(function () use ($user, $post) {
                $user->react($post, 'like');
            });
            $this->fail('The conflict was retried inside the caller\'s snapshot.');
        } catch (QueryException $exception) {
            $this->assertSame(1020, $exception->errorInfo[1]);
        }

        $this->assertSame(1, SnapshotConflictPolicy::$calls);
        $this->assertSame(0, Reaction::query()->count());
    }

    public function test_the_fifth_run_may_still_succeed(): void
    {
        SnapshotConflictPolicy::$failures = 4;

        $this->assertTrue(User::create()->react(Post::create(), 'like'));

        $this->assertSame(5, SnapshotConflictPolicy::$calls);
        $this->assertSame(1, Reaction::query()->count());
    }

    public function test_a_deadlock_restarts_the_write(): void
    {
        Event::fake([ReactionCreated::class]);
        SnapshotConflictPolicy::$errors = ['deadlock', 'deadlock'];

        $this->assertTrue(User::create()->react(Post::create(), 'like'));

        $this->assertSame(3, SnapshotConflictPolicy::$calls);
        $this->assertSame(1, Reaction::query()->count());
        Event::assertDispatchedTimes(ReactionCreated::class, 1);
    }

    public function test_deadlocks_and_snapshot_conflicts_share_one_budget(): void
    {
        SnapshotConflictPolicy::$errors = ['deadlock', 'snapshot', 'deadlock', 'snapshot', 'deadlock', 'snapshot'];

        try {
            User::create()->react(Post::create(), 'like');
            $this->fail('The retries outlasted the budget.');
        } catch (QueryException $exception) {
            $this->assertSame(1213, $exception->errorInfo[1]);
        }

        $this->assertSame(5, SnapshotConflictPolicy::$calls);
        $this->assertSame(0, Reaction::query()->count());
    }

    public function test_other_database_errors_are_not_retried(): void
    {
        SnapshotConflictPolicy::$errors = ['lock wait'];

        try {
            User::create()->react(Post::create(), 'like');
            $this->fail('The lock wait timeout was swallowed.');
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
        }

        $this->assertSame(1, SnapshotConflictPolicy::$calls);
    }

    public function test_a_locked_sqlite_file_restarts_the_write_on_sqlite_only(): void
    {
        SnapshotConflictPolicy::$errors = ['busy'];
        $sqlite = Reaction::query()->getConnection()->getDriverName() === 'sqlite';

        try {
            $this->assertTrue(User::create()->react(Post::create(), 'like'));
            $this->assertTrue($sqlite, 'A SQLite error was retried on another database.');
            $this->assertSame(2, SnapshotConflictPolicy::$calls);
        } catch (QueryException $exception) {
            $this->assertFalse($sqlite, 'A locked SQLite file was not retried.');
            $this->assertSame(5, $exception->errorInfo[1]);
            $this->assertSame(1, SnapshotConflictPolicy::$calls);
        }
    }

    public function test_inside_a_caller_transaction_a_deadlock_reaches_the_caller(): void
    {
        SnapshotConflictPolicy::$errors = ['deadlock'];
        $user = User::create();
        $post = Post::create();

        try {
            DB::transaction(function () use ($user, $post) {
                $user->react($post, 'like');
            });
            $this->fail('The deadlock was retried inside the caller\'s transaction.');
        } catch (QueryException $exception) {
            $this->assertSame(1213, $exception->errorInfo[1]);
        }

        $this->assertSame(1, SnapshotConflictPolicy::$calls);
        $this->assertSame(0, Reaction::query()->count());
    }

    public function test_every_run_after_the_first_waits_a_growing_pause(): void
    {
        SnapshotConflictPolicy::$failures = 2;
        $started = hrtime(true);

        User::create()->react(Post::create(), 'like');

        // At least 5 ms before the second run and 10 ms before the third.
        $this->assertGreaterThanOrEqual(15_000_000, hrtime(true) - $started);
        $this->assertSame(3, SnapshotConflictPolicy::$calls);
    }
}
