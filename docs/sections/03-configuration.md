## Configuration

Every setting lives in `config/pharaonic/reacts.php` and is read as `pharaonic.reacts.*`. The file holds only arrays, strings and booleans, so `php artisan config:cache` works.

```php title="config/pharaonic/reacts.php"
return [
    'connection' => null,
    'model' => \Pharaonic\Laravel\Reacts\Models\Reaction::class,
    'table' => 'reactions',

    'events' => true,

    'definitions' => [
        'like' => ['label' => 'Like', 'emoji' => '👍'],
        'love' => ['label' => 'Love', 'emoji' => '❤️'],
        'laugh' => ['label' => 'Laugh', 'emoji' => '😂'],
        'wow' => ['label' => 'Wow', 'emoji' => '😮'],
        'sad' => ['label' => 'Sad', 'emoji' => '😢'],
        'angry' => ['label' => 'Angry', 'emoji' => '😡'],
        'fire' => ['label' => 'Fire', 'emoji' => '🔥'],
    ],

    'default_group' => 'default',

    'groups' => [
        'default' => ['types' => ['like', 'love']],
        'posts' => ['extends' => 'default', 'types' => ['laugh', 'wow', 'sad', 'angry']],
        'chat' => ['types' => ['love', 'laugh', 'fire'], 'free_form' => true],
    ],

    'mode' => 'multiple',
    'cleanup_on_delete' => true,
    'preserve_on_soft_delete' => true,
    'policy' => \Pharaonic\Laravel\Reacts\Support\DefaultReactionPolicy::class,
];
```

### Settings

| Key | Default | Description |
| --- | --- | --- |
| `connection` | `null` | A connection in `database.connections`, or `null` for the default one. |
| `model` | `Models\Reaction` | The reaction model: the package's or a subclass of it. See [Custom Reaction Model](#custom-model). |
| `table` | `reactions` | The table the migration creates and the model uses. Set it before migrating. |
| `events` | `true` | Dispatch the package's events. See [Events](#events). |
| `definitions` | 7 types | Every registered type, keyed by its key. See [Reaction Types and Groups](#reaction-types). |
| `default_group` | `default` | The group of a reactable that does not implement `ResolvesReactionGroup`. |
| `groups` | `default`, `posts`, `chat` | Which types each group offers, and whether it accepts free-form emoji. |
| `mode` | `multiple` | `multiple` or `single`. See [Single and Multiple Mode](#modes). |
| `cleanup_on_delete` | `true` | Delete the reactions a model gave or received when it is deleted. |
| `preserve_on_soft_delete` | `true` | Keep the reactions when a model is only soft deleted. |
| `policy` | `DefaultReactionPolicy` | A class implementing `ReactionPolicy`. See [Authorization and Policies](#authorization). |

### Validation

The package validates the configuration the first time it needs it and throws `InvalidReactionConfiguration` with the setting's name for an unknown group, an inheritance cycle, a type a group lists but no definition defines, a key that is not a valid type key, a definition without a label, an unsafe icon, an unknown field, a mode other than `single` or `multiple`, a model class that is not a `Reaction`, or a connection that does not exist.

### Translations

The package's messages and the labels `ReactionView` returns use Laravel's localization, in the `reacts` namespace. It ships English and Arabic.

- Exception messages come from `reacts::exceptions` in the current locale.
- A registered type's label comes from `reacts::types.<key>` when the current locale has one, and from its `label` in `definitions` otherwise. The English file is empty, so English labels are the ones you configure; the Arabic file translates the seven default types.
- `ReactionDefinition::label()` always returns the configured label.

Publish the files to change them or add a locale:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=reacts-translations
```

They are published to the application's `lang/vendor/reacts` (`lang_path('vendor/reacts')`), for example:

```php title="lang/vendor/reacts/fr/types.php"
return [
    'like' => "J'aime",
    'love' => 'J’adore',
];
```

:::info Merged configuration
Laravel merges the package configuration one level deep. When you publish the file, keep every key in it, and edit `definitions` and `groups` as whole arrays.
:::
