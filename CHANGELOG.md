# Changelog

All notable changes are documented here. Versions follow [Semantic Versioning](https://semver.org);
from 2.0.0-rc.3 on, this file is maintained by [release-please](https://github.com/googleapis/release-please)
from Conventional Commits.

## 2.0.0-rc.2 - 2026-12-08

Pairs with `middag-io/framework` 2.0.0-rc.22, `middag-io/moodle` 2.0.0-rc.21, `middag-io/ui` 2.0.0-rc.8 and `@middag-io/react` 0.58.0.

### Changed

- Requires `middag-io/framework` `^2.0.0-rc.22` and `middag-io/moodle` `^2.0.0-rc.21`.

### Fixed

- The Messenger failure table has the `availableat` column and its index, which `middag-io/moodle` 2.0.0-rc.21 reads so that a failed message waits for its retry delay. The upgrade from 2.0.0-rc.1 adds both; rows kept before it stay available.

## 2.0.0-rc.1 - 2026-12-07

The first release candidate of the boilerplate on the 2.0 libraries. Pairs with `middag-io/framework` 2.0.0-rc.20, `middag-io/moodle` 2.0.0-rc.20, `middag-io/ui` 2.0.0-rc.8 and `@middag-io/react` 0.58.0.

### Added

- Quickstart from a clone: `composer install`, then `composer init-plugin` runs `bin/init.php`, which rewrites the plugin's identity and removes itself.
- JSON API through `ajax.php` (`AbstractApiController`, `#[MapRequestPayload]`).
- Minimal examples: a queued command run by an adhoc task, a `#[RecurringCommand]` projected into `db/tasks.php`, an `#[AsEventListener]` for `Kernel::dispatch()`.
- Privacy provider for the Messenger failure table.
- Status check that reports missing Composer dependencies.

### Changed

- The composition root passes the plugin's facade base to `MoodleBootstrap` (`facadeBase: PluginFacade::class`), which the adapter's boot requires.
- The user who queues a command travels in the envelope, not in the task row; the example handler runs as that user and records it.
- The `flash` and `invalid` actions take POST only, with the CSRF token; the page posts them through buttons.
- The OSS purity check compares namespaces case-insensitively and rejects `php`, `@php` and `composer exec` scripts that run code nothing provides.

### Fixed

- A missing `vendor/` no longer stops the site.
- The upgrade from 0.2.0 creates the Messenger failure table.

## 0.3.0

- Product kernel and composition root; Messenger failure table; PHPUnit suite and OSS purity check.

## 0.2.0

- Inertia page rendered by `@middag-io/react` with the OSS stack.

## 0.1.0

- First boilerplate with typed schema descriptors.
