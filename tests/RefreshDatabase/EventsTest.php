<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;
use Pharaonic\Laravel\Reacts\Events\ReactionRemoved;
use Pharaonic\Laravel\Reacts\Events\ReactionReplaced;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\SinglePost;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;

// An application's tests that use RefreshDatabase run inside a transaction
// that never commits; the events still dispatch as if it were not there.

test('the test runs inside the refresh database transaction', function () {
    $this->assertSame(1, DB::transactionLevel());
});

test('events dispatch without a transaction of the test', function () {
    Event::fake([ReactionCreated::class, ReactionReplaced::class, ReactionRemoved::class]);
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
});

test('events wait for the outermost commit of the test', function () {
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
});

test('a rolled back transaction of the test dispatches nothing', function () {
    Event::fake([ReactionCreated::class, ReactionReplaced::class, ReactionRemoved::class]);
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
});
