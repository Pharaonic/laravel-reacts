<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Exceptions\InvalidReactionType;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;

/*
 * Consecutive lifecycles in one PHP process, as under Octane or a queue
 * worker: nothing from one carries into the next.
 */

test('a later lifecycle sees its own catalog', function () {
    $user = User::create();
    $post = Post::create();
    $user->react($post, 'like');

    $this->refreshApplication();
    $this->freshDatabase();
    config(['pharaonic.reacts.definitions.zap' => ['label' => 'Zap']]);
    config(['pharaonic.reacts.groups.posts.types' => ['zap']]);

    $user = User::create();
    $post = Post::create();
    $this->assertTrue($user->react($post, 'zap'));

    $this->refreshApplication();
    $this->freshDatabase();

    $this->expectException(InvalidReactionType::class);
    User::create()->react(Post::create(), 'zap');
});

test('a scope left by an exception does not silence the next lifecycle', function () {
    try {
        Reaction::withoutReactionEvents(function () {
            throw new RuntimeException('the job failed');
        });
    } catch (RuntimeException $exception) {
        $this->assertSame('the job failed', $exception->getMessage());
    }

    $this->refreshApplication();
    $this->freshDatabase();
    Event::fake([ReactionCreated::class]);

    User::create()->react(Post::create(), 'like');

    Event::assertDispatchedTimes(ReactionCreated::class, 1);
});

test('an open transaction does not hold events for the next lifecycle', function () {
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
});
