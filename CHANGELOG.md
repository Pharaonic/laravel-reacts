# Changelog

All notable changes to this project are documented here.

## 13.2.0 - 2026-12-04

### Added

- Supports PHP 8.6.
- Laravel Boost resources: a `resources/boost/guidelines/core.blade.php` guideline and a `reacts-development` skill, installed into your coding agent by `php artisan boost:install` with Boost 2. The docs have an AI Ready section.

### Fixed

- In single mode, replacing a reaction with a custom reaction model that sets `CREATED_AT` or `UPDATED_AT` to `null` failed with a database error; the replacement now skips the missing column. This also makes static analysis pass on PHP 8.5 with the lowest dependencies.
- In an application's tests that use `RefreshDatabase`, the reaction events waited for the transaction it opens around each test, which never commits, so `Event::fake()` never saw them. That transaction no longer counts: the events are dispatched as if it were not there.
- The configuration file's Groups comment said a group could restyle its types with `overrides` and hide them with `except`. A group accepts neither key and rejects both as unknown fields; the comment now describes only `types`, `extends` and `free_form`.
- A write gave Laravel's `transaction()` its own retry count, so Laravel restarted a deadlock at once, without the pause the package waits before restarting a snapshot conflict, and recognized deadlocks from the error message. The package now restarts a write itself, within one budget of five runs, on a deadlock, a locked SQLite file, or MariaDB's snapshot conflict (error 1020), recognized from the driver's error code only, and waits a short randomized pause before each restart. Inside your own transaction these errors still reach you.

## 13.1.0 - 2026-12-04

### Added

- `events` setting and `Reaction::withoutReactionEvents()` to turn the package's events off, globally or for one callback.
- English and Arabic translations in the `reacts` namespace for exception messages and reaction labels, published with the `reacts-translations` tag.
- MariaDB 11 in CI, next to MySQL 8.4 and PostgreSQL 16, inside the required quality gate.
- An upgrade guide in the documentation.

### Changed

- `ReactionCreated`, `ReactionReplaced` and `ReactionRemoved` are dispatched once the outermost database transaction commits, and dropped when it rolls back; before, they were dispatched inside a caller's transaction.
- `ReactionView` labels come from `reacts::types.<key>` when the current locale has one, and from the configured label otherwise.
- The configuration file lists `connection` before `model` and `table`.
- Every PHP file declares `strict_types`, including the configuration file and the migration.
- `illuminate/container`, `illuminate/events` and `illuminate/translation` are required directly, because the package uses them.
- CI runs as staged jobs with a final quality gate, and third-party actions are pinned to commit SHAs.

### Fixed

- On MariaDB 11.6.2 and later, concurrent writes on a pair that hit error 1020 ("Record has changed since last read") were restarted by Laravel at once, so racing writers kept colliding until the attempts ran out; each restart now waits a short randomized pause first, within the same five attempts.
- Database errors are recognized from the driver's SQLSTATE and error code only, never from the exception's message, which also holds the query's bindings. A stored value quoting "UNIQUE constraint failed" or "Record has changed since last read" could make another error pass for "already reacted" or for a conflict to retry.

### Compatibility

- Behavior Changes from 13.0.x: event timing inside a caller's transaction, translated exception messages and labels in non-English locales. English messages read as before. See the upgrade guide.

## 13.0.0 - 2026-11-14

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4 or 8.5. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.

## 12.0.0 - Unreleased

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12 on PHP 8.2, 8.3, 8.4 or 8.5.
- The same API and behavior as 11.0.0, except as below.

### Fixed

- A custom reaction model whose `$connection` is an enum (Laravel 12.28+) uses the enum's value, as Laravel's own models do.

## 11.0.0 - Unreleased

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11 on PHP 8.2, 8.3 or 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0.

## 10.0.0 - Unreleased

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10 on PHP 8.1, 8.2 or 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

## 9.0.0 - Unreleased

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9.33+ on PHP 8.0, 8.1 or 8.2. Laravel 9.33 is the first 9.x release that requires a Carbon release (2.62.1+) working on PHP 8.2; with older ones, every date method throws a `TypeError` on PHP 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - Unreleased

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 and 8.1.
- The same API and behavior as 7.0.0.

## 7.0.0 - Unreleased

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - Unreleased

### Added

- Initial release.
