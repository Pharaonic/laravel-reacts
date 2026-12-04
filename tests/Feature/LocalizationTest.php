<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Pharaonic\Laravel\Reacts\Exceptions\InvalidReactionType;
use Pharaonic\Laravel\Reacts\Exceptions\ReactionNotAllowed;
use Pharaonic\Laravel\Reacts\Support\ReactionView;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\NoSelfReactionPolicy;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;
use PHPUnit\Framework\Assert;

beforeEach(function () {
    $this->override = '';
});

afterEach(function () {
    if ($this->override !== '') {
        File::deleteDirectory($this->override);

        if (File::isDirectory(dirname($this->override)) && File::files(dirname($this->override)) === [] && File::directories(dirname($this->override)) === []) {
            File::deleteDirectory(dirname($this->override));
        }
    }
});

test('messages follow the locale', function () {
    $user = User::create();
    $post = Post::create();

    $this->app->setLocale('ar');
    $this->assertSame('نوع التفاعل [zap] غير متاح للاختيار في المجموعة [posts].', invalidTypeMessage(function () use ($user, $post) {
        $user->react($post, 'zap');
    }));

    $this->app->setLocale('en');
    $this->assertSame('The reaction type [zap] is not selectable in the [posts] group.', invalidTypeMessage(function () use ($user, $post) {
        $user->react($post, 'zap');
    }));
});

test('the policy refusal is translated', function () {
    config(['pharaonic.reacts.policy' => NoSelfReactionPolicy::class]);
    $user = User::create();
    $this->app->setLocale('ar');

    try {
        $user->react($user, 'like');
        $this->fail('The policy allowed a self-reaction.');
    } catch (ReactionNotAllowed $exception) {
        $this->assertStringContainsString('سياسة التفاعلات لا تسمح', $exception->getMessage());
    }
});

test('labels follow the locale and custom labels stay', function () {
    config(['pharaonic.reacts.definitions.love.label' => 'Adore']);
    $post = Post::create();

    $this->assertSame(['Like', 'Adore'], firstTwoLabels($post));

    $this->app->setLocale('ar');
    $this->assertSame(['إعجاب', 'أحببته'], firstTwoLabels($post));

    $this->app->setLocale('fr');
    $this->assertSame(['Like', 'Adore'], firstTwoLabels($post));
});

test('an application override wins', function () {
    $this->override = $this->app->resourcePath('lang/vendor/reacts');
    File::ensureDirectoryExists($this->override.'/en');
    File::put($this->override.'/en/types.php', "<?php\n\nreturn ['like' => 'Thumbs up'];\n");
    File::put($this->override.'/en/exceptions.php', "<?php\n\nreturn ['not_selectable' => 'No :type here.'];\n");

    $post = Post::create();

    $this->assertSame(['Thumbs up', 'Love'], firstTwoLabels($post));
    $this->assertSame('No zap here.', invalidTypeMessage(function () use ($post) {
        User::create()->react($post, 'zap');
    }));
});

/**
 * The labels of the post's first two choices.
 *
 * @return list<string>
 */
function firstTwoLabels(Post $post): array
{
    $labels = [];

    foreach (ReactionView::for($post)->toArray()['choices'] as $choice) {
        $labels[] = $choice['label'];
    }

    return array_slice($labels, 0, 2);
}

/**
 * The message of the InvalidReactionType the callback throws.
 */
function invalidTypeMessage(callable $callback): string
{
    try {
        $callback();
    } catch (InvalidReactionType $exception) {
        return $exception->getMessage();
    }

    Assert::fail('No InvalidReactionType was thrown.');
}
