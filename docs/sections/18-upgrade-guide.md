## Upgrade Guide

### From 13.0 to 13.1

No code changes are needed. Run `composer update pharaonic/laravel-reacts`. These behaviors change:

- **Events wait for your transaction.** `ReactionCreated`, `ReactionReplaced` and `ReactionRemoved` used to be dispatched right after the package's own transaction, so inside your `DB::transaction()` they came before it committed and stayed dispatched after a rollback. They now wait until the outermost transaction commits, and are dropped when it rolls back. Outside a transaction nothing changes. If a listener relied on running inside your transaction, move that work into the transaction itself.
- **Tests that fake every event.** A database connection first opened after `Event::fake()` without arguments sends Laravel's transaction events to the fake, so reaction events made inside a transaction on it are never released. Fake only the reaction events: `Event::fake([ReactionCreated::class])`.
- **New `events` setting.** A published `config/pharaonic/reacts.php` without it keeps the default, `true`. `Reaction::withoutReactionEvents()` silences the events for one callback.
- **Translated messages and labels.** Exception messages and `ReactionView` labels now go through Laravel's localization (`reacts` namespace). English messages read as before. In an Arabic locale, the seven default types get Arabic labels; English labels still come from your configuration. Publish the files with `--tag=reacts-translations` to change them.
- **MariaDB 11.6.2 and later.** A write that hits error 1020 ("Record has changed since last read") outside your transaction now waits a short randomized pause before each restart, so concurrent writers stop colliding.

Your published configuration keeps working. The new file lists `connection` before `model` and `table`; the order of keys does not matter.

### Installing for the first time

Nothing to upgrade: follow [Installation](#installation).
