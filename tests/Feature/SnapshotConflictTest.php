<?php

declare(strict_types=1);

use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\SnapshotConflictPolicy;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;

/*
 * MariaDB 11.6.2+ (innodb_snapshot_isolation on) refuses a locking read of a
 * row another transaction changed after this one's snapshot with error 1020.
 * The write restarts its own transaction, as it does after a deadlock, within
 * one budget of five runs.
 */

beforeEach(function () {
    SnapshotConflictPolicy::$failures = 0;
    SnapshotConflictPolicy::$calls = 0;
    SnapshotConflictPolicy::$errors = [];
    config(['pharaonic.reacts.policy' => SnapshotConflictPolicy::class]);
});

test('a snapshot conflict restarts the write', function () {
    Event::fake([ReactionCreated::class]);
    SnapshotConflictPolicy::$failures = 2;
    $user = User::create();
    $post = Post::create();

    $this->assertTrue($user->react($post, 'like'));

    $this->assertSame(3, SnapshotConflictPolicy::$calls);
    $this->assertSame(1, Reaction::query()->count());
    Event::assertDispatchedTimes(ReactionCreated::class, 1);
});

test('a lasting snapshot conflict reaches the caller', function () {
    SnapshotConflictPolicy::$failures = 100;

    try {
        User::create()->react(Post::create(), 'like');
        $this->fail('A lasting snapshot conflict was swallowed.');
    } catch (QueryException $exception) {
        $this->assertSame(1020, $exception->errorInfo[1]);
    }

    $this->assertSame(5, SnapshotConflictPolicy::$calls);
    $this->assertSame(0, Reaction::query()->count());
});

test('inside a caller transaction the conflict reaches the caller', function () {
    SnapshotConflictPolicy::$failures = 1;
    $user = User::create();
    $post = Post::create();

    try {
        DB::transaction(function () use ($user, $post) {
            $user->react($post, 'like');
        });
        $this->fail('The conflict was retried inside the caller\'s snapshot.');
    } catch (QueryException|DeadlockException $exception) {
        // Laravel releases that recognize error 1020 wrap it like a deadlock.
        $query = $exception instanceof QueryException ? $exception : $exception->getPrevious();
        $this->assertInstanceOf(QueryException::class, $query);
        $this->assertSame(1020, $query->errorInfo[1]);
    }

    $this->assertSame(1, SnapshotConflictPolicy::$calls);
    $this->assertSame(0, Reaction::query()->count());
});

test('the fifth run may still succeed', function () {
    SnapshotConflictPolicy::$failures = 4;

    $this->assertTrue(User::create()->react(Post::create(), 'like'));

    $this->assertSame(5, SnapshotConflictPolicy::$calls);
    $this->assertSame(1, Reaction::query()->count());
});

test('a deadlock restarts the write', function () {
    Event::fake([ReactionCreated::class]);
    SnapshotConflictPolicy::$errors = ['deadlock', 'wrapped deadlock'];

    $this->assertTrue(User::create()->react(Post::create(), 'like'));

    $this->assertSame(3, SnapshotConflictPolicy::$calls);
    $this->assertSame(1, Reaction::query()->count());
    Event::assertDispatchedTimes(ReactionCreated::class, 1);
});

test('deadlocks and snapshot conflicts share one budget', function () {
    SnapshotConflictPolicy::$errors = ['deadlock', 'snapshot', 'wrapped deadlock', 'snapshot', 'deadlock', 'snapshot'];

    try {
        User::create()->react(Post::create(), 'like');
        $this->fail('The retries outlasted the budget.');
    } catch (QueryException $exception) {
        $this->assertSame(1213, $exception->errorInfo[1]);
    }

    $this->assertSame(5, SnapshotConflictPolicy::$calls);
    $this->assertSame(0, Reaction::query()->count());
});

test('other database errors are not retried', function () {
    SnapshotConflictPolicy::$errors = ['lock wait'];

    try {
        User::create()->react(Post::create(), 'like');
        $this->fail('The lock wait timeout was swallowed.');
    } catch (QueryException $exception) {
        $this->assertSame(1205, $exception->errorInfo[1]);
    }

    $this->assertSame(1, SnapshotConflictPolicy::$calls);
});

test('a locked sqlite file restarts the write on sqlite only', function () {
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
});

test('inside a caller transaction a deadlock reaches the caller', function () {
    SnapshotConflictPolicy::$errors = ['deadlock'];
    $user = User::create();
    $post = Post::create();

    try {
        DB::transaction(function () use ($user, $post) {
            $user->react($post, 'like');
        });
        $this->fail('The deadlock was retried inside the caller\'s transaction.');
    } catch (QueryException|DeadlockException $exception) {
        $query = $exception instanceof QueryException ? $exception : $exception->getPrevious();
        $this->assertInstanceOf(QueryException::class, $query);
        $this->assertSame(1213, $query->errorInfo[1]);
    }

    $this->assertSame(1, SnapshotConflictPolicy::$calls);
    $this->assertSame(0, Reaction::query()->count());
});

test('every run after the first waits a growing pause', function () {
    SnapshotConflictPolicy::$failures = 2;
    $started = hrtime(true);

    User::create()->react(Post::create(), 'like');

    // At least 5 ms before the second run and 10 ms before the third.
    $this->assertGreaterThanOrEqual(15_000_000, hrtime(true) - $started);
    $this->assertSame(3, SnapshotConflictPolicy::$calls);
});
