# Changelog

## 0.4.0 - Unreleased

Pairs with `middag-io/moodle` 2.0.0-rc.14, `middag-io/framework` 2.0.0-rc.12 and `middag-io/ui` 2.0.0-rc.8.

### Added

- `composer create-project` quickstart: `bin/init.php` rewrites the plugin's identity and removes itself.
- JSON API through `ajax.php` (`AbstractApiController`, `#[MapRequestPayload]`).
- Minimal examples: a queued command run by an adhoc task, a `#[RecurringCommand]` projected into `db/tasks.php`, an `#[AsEventListener]` for `Kernel::dispatch()`.
- Privacy provider for the Messenger failure table.
- Status check that reports missing Composer dependencies.

### Changed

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
