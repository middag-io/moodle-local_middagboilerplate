# Changelog

All notable changes are documented here. Versions follow [Semantic Versioning](https://semver.org);
from 2.0.0-rc.3 on, this file is maintained by [release-please](https://github.com/googleapis/release-please)
from Conventional Commits.

## [2.0.0-rc.4](https://github.com/middag-io/moodle-local_middagboilerplate/compare/v2.0.0-rc.3...v2.0.0-rc.4) (2026-12-17)


### Refactoring

* **navigation:** resolve route URLs through UrlResolverInterface ([e43e408](https://github.com/middag-io/moodle-local_middagboilerplate/commit/e43e408ca25df92283214f2b1599b75dd055a7b7))

## [2.0.0-rc.3](https://github.com/middag-io/moodle-local_middagboilerplate/compare/v2.0.0-rc.2...v2.0.0-rc.3) (2026-12-14)


### Bug Fixes

* **deps:** move @middag-io/react to ^0.68.0 ([118e1fe](https://github.com/middag-io/moodle-local_middagboilerplate/commit/118e1fed50bcab9429513265d8b0360c06ce3702))
* **deps:** require framework ^2.0.0-rc.24, moodle ^2.0.0-rc.22 and ui ^2.0.0-rc.9 ([39b584b](https://github.com/middag-io/moodle-local_middagboilerplate/commit/39b584b162f544cea8858e4d91694117bf4ae679))
* **init:** say which release App the kept release workflow needs ([aafc8a8](https://github.com/middag-io/moodle-local_middagboilerplate/commit/aafc8a80e61051f2e80cfab659bf7efe53f3bd41))
* **ui:** mount the portal container inside the isolation root ([7f73b05](https://github.com/middag-io/moodle-local_middagboilerplate/commit/7f73b0502478504b12832e6789ea5354fe0f354b))
* **version:** raise the plugin version for the next release candidate ([a984512](https://github.com/middag-io/moodle-local_middagboilerplate/commit/a984512aae713c7825d7d5ca6b25e94c176d7bea))


### Documentation

* **readme:** describe the release path ([46c0009](https://github.com/middag-io/moodle-local_middagboilerplate/commit/46c0009210f16a69d9f7373f537ba37a5dc51a1e))
* **readme:** name the commits that propose a release and the release App ([5159437](https://github.com/middag-io/moodle-local_middagboilerplate/commit/51594373dd47c0d64015cdf4f618d55d136e3184))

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
