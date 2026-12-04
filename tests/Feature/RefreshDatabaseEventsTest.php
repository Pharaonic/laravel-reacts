<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Events\ReactionRemoved;
use Pharaonic\Laravel\Reacts\Events\ReactionReplaced;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\SinglePost;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;
use Pharaonic\Laravel\Reacts\Tests\TestCase;
use RuntimeException;

/**
 * An application's tests that use RefreshDatabase run inside a transaction
 * that never commits; the events still dispatch as if it were not there.
 */
class RefreshDatabaseEventsTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as openTestTransaction;
    }

    private const EVENTS = [ReactionCreated::class, ReactionReplaced::class, ReactionRemoved::class];

    /**
     * The fixture tables are created before RefreshDatabase opens its
     * transaction, as an application's migrations are.
     */
    public function beginDatabaseTransaction(): void
    {
        parent::freshDatabase();

        $this->openTestTransaction();
    }

    protected function freshDatabase(): void
    {
        // Done before the test transaction began.
    }

    /**
     * Laravel 6 opens no transaction around a test on an in-memory database,
     * so the tests take the path of a conventional one, which it opens.
     */
    protected function usingInMemoryDatabase(): bool
    {
        return false;
    }

    public function test_the_test_runs_inside_the_refresh_database_transaction(): void
    {
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_events_dispatch_without_a_transaction_of_the_test(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $post = Post::create();
        $single = SinglePost::create();

        $user->react($post, 'like');
        $user->toggleReaction($post, 'like');
        $user->react($single, 'like');
        $user->react($single, 'love');

        Event::assertDispatchedTimes(ReactionCreated::class, 2);
        Event::assertDispatchedTimes(ReactionRemoved::class, 1);
        Event::assertDispatchedTimes(ReactionReplaced::class, 1);
    }

    public function test_events_wait_for_the_outermost_commit_of_the_test(): void
    {
        $user = User::create();
        $post = Post::create();
        $levels = [];
        Event::listen(ReactionCreated::class, function () use (&$levels) {
            $levels[] = DB::transactionLevel();
        });

        DB::transaction(function () use ($user, $post, &$levels) {
            DB::transaction(function () use ($user, $post) {
                $user->react($post, 'like');
            });

            $this->assertSame([], $levels, 'An inner commit must not dispatch.');
        });

        $this->assertSame([1], $levels);
    }

    public function test_a_rolled_back_transaction_of_the_test_dispatches_nothing(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $post = Post::create();

        try {
            DB::transaction(function () use ($user, $post) {
                $user->react($post, 'like');

                throw new RuntimeException('roll back');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('roll back', $exception->getMessage());
        }

        DB::beginTransaction();
        DB::transaction(function () use ($user, $post) {
            $user->react($post, 'love');
        });
        DB::rollBack();

        $this->assertSame(0, Reaction::query()->count());
        Event::assertNotDispatched(ReactionCreated::class);
    }
}
