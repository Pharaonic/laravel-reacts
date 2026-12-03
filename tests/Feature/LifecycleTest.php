<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Exceptions\InvalidReactionType;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;
use Pharaonic\Laravel\Reacts\Tests\TestCase;
use RuntimeException;

/**
 * Consecutive lifecycles in one PHP process, as under Octane or a queue
 * worker: nothing from one carries into the next.
 */
class LifecycleTest extends TestCase
{
    public function test_a_later_lifecycle_sees_its_own_catalog(): void
    {
        $user = User::create();
        $post = Post::create();
        $user->react($post, 'like');

        $this->nextLifecycle();
        config(['pharaonic.reacts.definitions.zap' => ['label' => 'Zap']]);
        config(['pharaonic.reacts.groups.posts.types' => ['zap']]);

        $user = User::create();
        $post = Post::create();
        $this->assertTrue($user->react($post, 'zap'));

        $this->nextLifecycle();

        $this->expectException(InvalidReactionType::class);
        User::create()->react(Post::create(), 'zap');
    }

    public function test_a_scope_left_by_an_exception_does_not_silence_the_next_lifecycle(): void
    {
        try {
            Reaction::withoutReactionEvents(function () {
                throw new RuntimeException('the job failed');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('the job failed', $exception->getMessage());
        }

        $this->nextLifecycle();
        Event::fake([ReactionCreated::class]);

        User::create()->react(Post::create(), 'like');

        Event::assertDispatchedTimes(ReactionCreated::class, 1);
    }

    public function test_an_open_transaction_does_not_hold_events_for_the_next_lifecycle(): void
    {
        $connection = $this->app['db']->connection();
        $connection->beginTransaction();
        User::create()->react(Post::create(), 'like');

        // A worker abandons the lifecycle; the connection itself is closed with it,
        // so its locks do not hold the next lifecycle's schema changes.
        $this->refreshApplication();
        $connection->disconnect();
        $this->freshDatabase();
        Event::fake([ReactionCreated::class]);

        User::create()->react(Post::create(), 'love');

        Event::assertDispatchedTimes(ReactionCreated::class, 1);
    }

    private function nextLifecycle(): void
    {
        $this->refreshApplication();
        $this->freshDatabase();
    }
}
