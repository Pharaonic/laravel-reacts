## Laravel Reacts (pharaonic/laravel-reacts)

Reactions between any two Eloquent models: registered types from the config (`like`, `love`…) or, in groups that allow it, one free-form emoji, in single or multiple mode, stored in one `reactions` table. The `reacts-development` skill holds the full API, the configuration, events and testing; it is a Boost 2 addition, and Boost 1, the release for Laravel 10, installs this guideline only.

### Conventions

- `Pharaonic\Laravel\Reacts\Concerns\CanReact` goes on the model that reacts (a user, a team, a bot); `HasReactions` on the model that receives reactions. A model may use both.
- Types, labels, groups, the mode and the policy live in `config/pharaonic/reacts.php` (`php artisan vendor:publish --tag=reacts-config`). A reaction is stored as its key, so labels and emoji can change at any time.
- A reactable offers the types of its group: `default_group`, or `reactionGroup()` from `ResolvesReactionGroup`. Its mode is `mode`, or `reactionMode()` from `ResolvesReactionMode`; never the reactor's.
- The package has no routes, controllers or views: authorize the request with a Gate or Policy first, validate `type` as a string, then call `react()` or `toggleReaction()`.
- Writes need saved models. Writes return whether the stored state changed; a duplicate is a no-op, not an error.
- `ReactionCreated`, `ReactionReplaced` and `ReactionRemoved` are dispatched after the outermost transaction commits and dropped on rollback. Turn them off with `pharaonic.reacts.events` or `Reaction::withoutReactionEvents(fn () => ...)`.

### Main features

@verbatim
<code-snippet name="Add the traits and react" lang="php">
use Pharaonic\Laravel\Reacts\Concerns\CanReact;
use Pharaonic\Laravel\Reacts\Concerns\HasReactions;

class User extends Authenticatable { use CanReact; }
class Post extends Model { use HasReactions; }

$user->react($post, 'love');          // true: added (replaces the previous type in single mode)
$user->toggleReaction($post, 'like'); // the type's new state
$user->unreact($post, 'love');        // true when a row was removed
$user->hasReacted($post, 'love');     // bool
$post->reactionCounts();              // ['like' => 10, 'love' => 5]
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="List reactions for a view or JSON" lang="php">
use Pharaonic\Laravel\Reacts\Support\ReactionView;

ReactionView::for($post, $request->user())->toArray();   // mode, total, choices, used_other
$batch = ReactionView::forMany($posts, $request->user()); // one batch for a page, no N+1
$batch->get($posts[0]);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Query reactables and reactions" lang="php">
use Pharaonic\Laravel\Reacts\Models\Reaction;

Post::whereReactedBy($user, 'love')->paginate();
Reaction::query()->whereReactable($post)->whereType('🚀')->count();
</code-snippet>
@endverbatim
