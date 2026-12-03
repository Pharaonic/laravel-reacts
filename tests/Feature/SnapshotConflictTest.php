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
 * The write restarts its own transaction.
 */

beforeEach(function () {
    SnapshotConflictPolicy::$failures = 0;
    SnapshotConflictPolicy::$calls = 0;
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
