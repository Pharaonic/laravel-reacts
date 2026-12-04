---
name: reacts-development
description: Add reactions between Eloquent models with pharaonic/laravel-reacts, covering the CanReact and HasReactions traits, reaction types and groups, free-form emoji, single and multiple mode, ReactionView listings, queries, the reaction policy, events, the custom model, deletes and testing. Use when letting users like, love or emoji-react to posts, comments or messages, listing or counting reactions, or changing which types a model offers.
---

# Laravel Reacts Development

## When to use this skill

Use this skill when a model reacts to another (a user liking a post, emoji on a chat message), when showing reaction counts or the viewer's selection, when configuring reaction types, groups or the mode, or when testing code that reacts.

## Setup

- `composer require pharaonic/laravel-reacts`, then `php artisan migrate`: the provider is auto-discovered and the package migration creates the `reactions` table.
- `php artisan vendor:publish --tag=reacts-config` creates `config/pharaonic/reacts.php`. Set `connection`, `model` and `table` before migrating: renaming `table` later does not rename the table.
- `php artisan vendor:publish --tag=reacts-migrations` copies the migration; `--tag=reacts-translations` the English and Arabic messages (namespace `reacts`).

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Pharaonic\Laravel\Reacts\Concerns\CanReact;
use Pharaonic\Laravel\Reacts\Concerns\HasReactions;

class User extends Authenticatable
{
    use CanReact;      // the model that reacts
}

class Post extends Model
{
    use HasReactions;  // the model that receives reactions
}
```

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `connection` | `null` | Connection of the reactions table; `null` is the default one. |
| `model` | `Reaction::class` | The package model or a subclass of it. |
| `table` | `reactions` | The table the migration creates. |
| `events` | `true` | Dispatch the three reaction events. |
| `definitions` | `like`, `love`, `laugh`, `wow`, `sad`, `angry`, `fire` | Registered types: key => `label` (required), `emoji`, `icon`, `meta`. |
| `default_group` | `default` | The group of a reactable without `reactionGroup()`. |
| `groups` | `default`, `posts`, `chat` | Each has `types`, and optionally `extends` (a parent group whose types come first) and `free_form` (`true`, `false` or `null` to inherit). Other keys throw. |
| `mode` | `multiple` | `multiple`: one reaction per type; `single`: one per reactor and reactable. |
| `cleanup_on_delete` | `true` | Delete a model's given and received reactions when it is deleted. |
| `preserve_on_soft_delete` | `true` | Keep them on a soft delete; a force delete always removes them. |
| `policy` | `DefaultReactionPolicy::class` | A `ReactionPolicy` asked before a reaction is added. |

Keys are a lowercase letter then up to 63 letters, digits, `_` or `-`. A `label` is plain text up to 100 characters; `icon` is a relative path or an `https` URL. Invalid settings throw `InvalidReactionConfiguration`.

```php
'definitions' => [
    'insightful' => ['label' => 'Insightful', 'emoji' => '💡', 'meta' => ['color' => 'amber']],
],
'groups' => [
    'default' => ['types' => ['like', 'love']],
    'posts' => ['extends' => 'default', 'types' => ['laugh', 'wow', 'insightful']],
    'chat' => ['types' => ['love', 'laugh', 'fire'], 'free_form' => true],
],
```

Per model, implement `Pharaonic\Laravel\Reacts\Contracts\ResolvesReactionGroup` (`reactionGroup(): string`) or `ResolvesReactionMode` (`reactionMode(): string`, `single` or `multiple`). Both must answer the same for the same stored model; never derive them from the request.

## Writing

`CanReact` methods (the reactor calls them):

```php
$user->react($post, 'like');          // bool: the state changed; in single mode replaces the previous type
$user->react($post, 'LOVE');          // keys are lowercased first
$user->react($chatMessage, '🚀');     // one free-form emoji, only where the group has free_form
$user->unreact($post, 'like');        // bool: a row was removed; also removes a type the group no longer offers
$user->toggleReaction($post, 'wow');  // bool: the type's new state
$user->clearReactions($post);         // int: rows removed
```

`HasReactions` has the same writes from the other side: `$post->reactBy($user, 'like')`, `$post->unreactBy($user, 'like')`.

- A type the group does not offer, text, or two emoji throw `InvalidReactionType` (an `InvalidArgumentException`). `❤` and `❤️` are the same reaction.
- An unsaved reactor or reactable throws `InvalidArgumentException`.
- The policy refusing throws `ReactionNotAllowed` and writes nothing.
- Free-form emoji need PCRE2 10.40+ (`PCRE_VERSION`); older builds throw `InvalidReactionConfiguration` for them, registered types keep working.

## Reading

```php
$user->hasReacted($post);             // any type; false for unsaved models
$user->hasReacted($post, 'love');
$post->reactedBy($user, 'love');      // the same check from the reactable
$user->reactionsOn($post);            // Collection of Reaction, oldest first
$post->reactionCounts();              // ['like' => 10, 'love' => 5, '🚀' => 2]: most first, then by key
$post->topReaction();                 // 'like' or null; ties go to the smaller key
$post->reactions();                   // MorphMany of reactions received
$user->givenReactions();              // MorphMany of reactions given
Post::whereReactedBy($user, 'love')->get();
```

`Pharaonic\Laravel\Reacts\Models\Reaction` has `reactor()` and `reactable()` (`MorphTo`), `type_key` (the key or the emoji), and the scopes `whereReactor($model)`, `whereReactable($model)`, `whereType($type)`. Morph types come from `getMorphClass()`; ids are stored as strings, so integer, UUID and ULID models share the table.

## Listing for Blade or JSON

```php
use Pharaonic\Laravel\Reacts\Support\ReactionView;

$view = ReactionView::for($post, $request->user())->toArray();
// ['mode' => 'single', 'free_form_enabled' => false, 'total' => 15, 'choices' => [...], 'used_other' => [...]]

$batch = ReactionView::forMany($posts, $request->user()); // a page of reactables without N+1
$batch->has($post);
$batch->get($post);                                       // the same array for one of them
```

Each item in `choices` (every type the group offers, in config order, also with count 0) and `used_other` (free-form emoji and types no longer offered) has `kind` (`registered` or `emoji`), `key`, `label`, `emoji`, `icon`, `count`, `selected` and `selectable`. Labels come from `reacts::types.<key>` when the locale has one. `selectable` is not authorization. The viewer may be `null`.

## Authorization

Authorize every request in the application (Gate or Policy) before writing. For rules that apply to every reaction, bind a policy:

```php
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Reacts\Contracts\ReactionPolicy;
use Pharaonic\Laravel\Reacts\ValueObjects\ReactionContext;
use Pharaonic\Laravel\Reacts\ValueObjects\ReactionDefinition;

class NoSelfReactions implements ReactionPolicy
{
    public function allows(Model $reactor, Model $reactable, ReactionDefinition $definition, ReactionContext $context): bool
    {
        return ! $reactor->is($reactable->author);
    }
}
// config/pharaonic/reacts.php: 'policy' => \App\Reactions\NoSelfReactions::class,
```

It is resolved from the container, asked only when a reaction would be added (never for removals), inside the write's transaction. `$definition` has `key()`, `kind()`, `label()`, `emoji()`, `icon()`, `meta()`; `$context` has `group()` and `mode()`. A counting limit in a policy is not atomic.

## Events

All in `Pharaonic\Laravel\Reacts\Events`:

| Event | When | Properties |
| --- | --- | --- |
| `ReactionCreated` | A reaction was added without replacing another | `reaction`, `reactor`, `reactable` |
| `ReactionReplaced` | Single mode replaced the previous type | `current`, `previous` (list of the replaced reactions), `reactor`, `reactable` |
| `ReactionRemoved` | `unreact()`, `toggleReaction()` or `clearReactions()` removed a row | `reaction` (`exists` false), `reactor`, `reactable` |

They are dispatched once the outermost transaction on the reactions connection commits and dropped when it rolls back; nothing is dispatched for no-ops or for cleanup on delete. `Reaction::withoutReactionEvents(callable)` silences the changes made in the callback and returns its result; `events => false` turns them all off.

## Custom model and deletes

- A custom model must extend `Pharaonic\Laravel\Reacts\Models\Reaction`; set it as `model`. Its own `$table` or `$connection` wins over the config.
- Deleting a model with `CanReact` or `HasReactions` deletes its reactions (`cleanup_on_delete`), except on a soft delete while `preserve_on_soft_delete` is on. Query deletes (`Post::where(...)->delete()`) fire no model events: delete the reactions with `Reaction::query()->where('reactable_type', ...)->whereIn('reactable_id', ...)` yourself.

## Pitfalls

- Do not insert into the reactions table directly: the hashes and unique indexes are maintained by the package.
- Changing `mode` does not rewrite stored rows; the next write on a pair brings it in line.
- Removing a type from a group keeps existing reactions; they appear in `used_other`.
- Inside your own `DB::transaction()` a deadlock or MariaDB's error 1020 reaches you; outside it the package retries up to five times.
- On MySQL and MariaDB `type_key` needs a binary collation (the migration sets `utf8mb4_bin`).

## Testing

- Use your normal database tests with `RefreshDatabase`: the transaction it opens around a test does not hold the events back.
- Fake only the reaction events, `Event::fake([ReactionCreated::class])`, then `Event::assertDispatched(ReactionCreated::class)`: faking every event before the connection opens hides the transaction events the package waits for.
- Assert on exception classes (`InvalidReactionType`, `ReactionNotAllowed`), not messages: they are translated.
- Create saved models first; set the group or mode with `config(['pharaonic.reacts.mode' => 'single'])` or the `Resolves*` contracts.
