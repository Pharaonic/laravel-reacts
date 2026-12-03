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
 * which Laravel 6 does not retry. The write restarts its own transaction.
 */
class SnapshotConflictTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SnapshotConflictPolicy::$failures = 0;
        SnapshotConflictPolicy::$calls = 0;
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
}
