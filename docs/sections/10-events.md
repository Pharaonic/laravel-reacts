## Events

The package dispatches an event for every change it makes, and none when nothing changed. Each one is dispatched once the outermost database transaction commits, and never when it rolls back.

| Event | When | Properties |
| --- | --- | --- |
| `ReactionCreated` | A reaction was added without replacing another | `$reaction`, `$reactor`, `$reactable` |
| `ReactionReplaced` | In single mode, a new type replaced the previous one | `$current`, `$previous` (the replaced reactions as they were), `$reactor`, `$reactable` |
| `ReactionRemoved` | `unreact()`, `toggleReaction()` or `clearReactions()` removed a reaction | `$reaction` (with `exists` false), `$reactor`, `$reactable` |

All three live in `Pharaonic\Laravel\Reacts\Events`.

```php title="app/Listeners/NotifyAuthor.php"
namespace App\Listeners;

use Pharaonic\Laravel\Reacts\Events\ReactionCreated;

class NotifyAuthor
{
    public function handle(ReactionCreated $event): void
    {
        $event->reactable->author->notify(new \App\Notifications\NewReaction($event->reactor, $event->reaction->type_key));
    }
}
```

`$previous` usually holds one reaction: the row before the change, with `exists` false. The replacement updates that row in place, so `$current` has the same id. `$previous` holds several reactions when single mode replaces rows left from multiple mode; the others were deleted.

No event is dispatched when `react()` finds the reaction already there, when `unreact()` has nothing to remove, or when a model's deletion removes its reactions.

### Inside your own transaction

When you call the package inside `DB::transaction()`, its events wait until your outermost transaction on the reactions connection commits. When it rolls back, they are dropped, together with the reactions. An inner transaction that commits is not enough, and a savepoint that rolls back drops only the events of the changes made inside it.

```php
DB::transaction(function () use ($user, $post) {
    $user->react($post, 'love');
    // No ReactionCreated yet.
});
// ReactionCreated is dispatched here.
```

:::warning Event::fake()
The package learns about commits from Laravel's transaction events. A connection first opened after `Event::fake()` without a list of events sends them to the fake, so reaction events made inside a transaction on it are never released. In tests, fake only the reaction events: `Event::fake([ReactionCreated::class])`.
:::

### Tests with RefreshDatabase

`RefreshDatabase` runs each test inside a transaction that it opens without Laravel's transaction events and never commits. The package does not count it: the events of a test are dispatched as if it were not there, right after a change made outside the test's own transactions, and when the test's outermost `DB::transaction()` commits otherwise. So `Event::assertDispatched()` sees them.

```php
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Reacts\Events\ReactionCreated;

class ReactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reaction_dispatches_its_event(): void
    {
        Event::fake([ReactionCreated::class]);
        $user = User::factory()->create();
        $post = Post::factory()->create();

        $user->react($post, 'love');

        Event::assertDispatched(ReactionCreated::class);
    }
}
```

Laravel 10 opens that transaction only on a database that is not in memory; on an in-memory SQLite database the test has no transaction to wait for.

### Turning events off

Set `events` to `false` in `config/pharaonic/reacts.php` to never dispatch them. To silence them for one piece of work, such as an import, wrap it in `Reaction::withoutReactionEvents()`:

```php
use Pharaonic\Laravel\Reacts\Models\Reaction;

Reaction::withoutReactionEvents(function () use ($user, $posts) {
    foreach ($posts as $post) {
        $user->react($post, 'like');
    }
});
```

It returns what the callback returns. Scopes nest, and events come back when the callback returns or throws. A change made inside the scope stays silent even when its transaction commits after the scope ended. Laravel's own events and other packages' events are not affected.
