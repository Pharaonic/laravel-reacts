<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Feature;

use Illuminate\Support\Facades\File;
use Pharaonic\Laravel\Reacts\Exceptions\InvalidReactionType;
use Pharaonic\Laravel\Reacts\Exceptions\ReactionNotAllowed;
use Pharaonic\Laravel\Reacts\Support\ReactionView;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\NoSelfReactionPolicy;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;
use Pharaonic\Laravel\Reacts\Tests\TestCase;

class LocalizationTest extends TestCase
{
    private string $override = '';

    protected function tearDown(): void
    {
        if ($this->override !== '') {
            File::deleteDirectory($this->override);

            if (File::isDirectory(dirname($this->override)) && File::files(dirname($this->override)) === [] && File::directories(dirname($this->override)) === []) {
                File::deleteDirectory(dirname($this->override));
            }
        }

        parent::tearDown();
    }

    public function test_messages_follow_the_locale(): void
    {
        $user = User::create();
        $post = Post::create();

        $this->app->setLocale('ar');
        $this->assertSame('نوع التفاعل [zap] غير متاح للاختيار في المجموعة [posts].', $this->messageOf(function () use ($user, $post) {
            $user->react($post, 'zap');
        }));

        $this->app->setLocale('en');
        $this->assertSame('The reaction type [zap] is not selectable in the [posts] group.', $this->messageOf(function () use ($user, $post) {
            $user->react($post, 'zap');
        }));
    }

    public function test_the_policy_refusal_is_translated(): void
    {
        config(['pharaonic.reacts.policy' => NoSelfReactionPolicy::class]);
        $user = User::create();
        $this->app->setLocale('ar');

        try {
            $user->react($user, 'like');
            $this->fail('The policy allowed a self-reaction.');
        } catch (ReactionNotAllowed $exception) {
            $this->assertStringContainsString('سياسة التفاعلات لا تسمح', $exception->getMessage());
        }
    }

    public function test_labels_follow_the_locale_and_custom_labels_stay(): void
    {
        config(['pharaonic.reacts.definitions.love.label' => 'Adore']);
        $post = Post::create();

        $this->assertSame(['Like', 'Adore'], $this->labels($post));

        $this->app->setLocale('ar');
        $this->assertSame(['إعجاب', 'أحببته'], $this->labels($post));

        $this->app->setLocale('fr');
        $this->assertSame(['Like', 'Adore'], $this->labels($post));
    }

    public function test_an_application_override_wins(): void
    {
        $this->override = $this->app->resourcePath('lang/vendor/reacts');
        File::ensureDirectoryExists($this->override.'/en');
        File::put($this->override.'/en/types.php', "<?php\n\nreturn ['like' => 'Thumbs up'];\n");
        File::put($this->override.'/en/exceptions.php', "<?php\n\nreturn ['not_selectable' => 'No :type here.'];\n");

        $post = Post::create();

        $this->assertSame(['Thumbs up', 'Love'], $this->labels($post));
        $this->assertSame('No zap here.', $this->messageOf(function () use ($post) {
            User::create()->react($post, 'zap');
        }));
    }

    /**
     * @return list<string>
     */
    private function labels(Post $post): array
    {
        $labels = [];

        foreach (ReactionView::for($post)->toArray()['choices'] as $choice) {
            $labels[] = $choice['label'];
        }

        return array_slice($labels, 0, 2);
    }

    private function messageOf(callable $callback): string
    {
        try {
            $callback();
        } catch (InvalidReactionType $exception) {
            return $exception->getMessage();
        }

        $this->fail('No InvalidReactionType was thrown.');
    }
}
