# local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later) for the **middag-io** stack.
It shows, in a real Moodle, what a plugin gets from the public packages alone,
with no proprietary code:

1. **A React page through Inertia.** A `PageContract` built with
   [`middag-io/ui`](https://packagist.org/packages/middag-io/ui), sent as an
   Inertia response by [`middag-io/moodle`](https://packagist.org/packages/middag-io/moodle)
   on top of [`middag-io/framework`](https://packagist.org/packages/middag-io/framework),
   and rendered by [`@middag-io/react`](https://www.npmjs.com/package/@middag-io/react).
2. **A plugin kernel of its own.** `Kernel` extends the library's base
   kernel and `Bootstrap` is the plugin's composition root, in the shape
   `middag-io/moodle` documents for a plugin.
3. **Typed table descriptors.** Tables declared as `#[Table]` classes, kept
   equal to `db/install.xml` (maintained with Moodle's XMLDB editor) by a
   PHPUnit test.

Nothing specific to a proprietary plugin, no proprietary references.

## Quickstart

Three steps, with public packages only (no private Composer auth, no
generator tools):

```bash
# 1. Clone the boilerplate, install its dependencies and give it your identity
git clone https://github.com/middag-io/moodle-local_middagboilerplate.git myplugin
cd myplugin && composer install && composer init-plugin
# 2. Build the React entry
cd ui && npm ci && npm run build && cd ../..
# 3. Put it under local/<name> of a Moodle 4.5 to 5.3 site and upgrade
mv myplugin /path/to/moodle/local/myplugin && php /path/to/moodle/admin/cli/upgrade.php
```

`composer init-plugin` runs `bin/init.php`, which asks for the component and the
name. It rewrites the component (`local_middagboilerplate` to `local_<name>`),
the directory, the capability prefix, the Composer package and the display
name, renames the language file, starts `version.php`, `CHANGELOG.md` and
`.release-please-manifest.json` at 0.1.0, and deletes itself. Without a terminal and without options it changes
nothing. Non-interactive:
`php bin/init.php --component=local_myplugin --name="My plugin" --package=acme/moodle-local_myplugin`.
Remove the clone's `.git` directory, or point it at your own repository.

## Examples: keep or delete

Each example is minimal and carries no domain. Delete what the plugin does not need.

| Example | Files | Delete with |
|---|---|---|
| Form actions by POST with CSRF | `HomeController::leaveFlash()`, `invalid()`, `queue()` | their routes and the `actions()` block |
| JSON API (`ajax.php`) with `#[MapRequestPayload]` | `ajax.php`, `classes/app/ApiController.php`, `classes/example/EchoRequest.php` | the entry in `Bootstrap::CONTROLLERS` |
| Queued command (`#[AsMessageHandler]`, adhoc task) | `classes/example/ExampleCommand*.php`, `classes/task/example_queue_task.php` | the transport and routing in `Bootstrap::definitions()` |
| Recurring command (`#[RecurringCommand]`) | `classes/example/ExampleRecurringCommand*.php`, `classes/task/example_recurring_task.php`, `db/tasks.php` | |
| Event listener (`#[AsEventListener]`, `Kernel::dispatch()`) | `classes/example/ExampleEvent*.php` | the exclusion in `Bootstrap::DISCOVERY_EXCLUDE` |
| Privacy provider | `classes/privacy/` | keep while the failure table exists |
| MUC area and hooks | `db/caches.php`, `db/hooks.php` | keep: the container and the DI export use them |

The CSRF check needs no attribute: the framework's access gate checks the
Moodle sesskey on every request that is not GET, HEAD or OPTIONS, from the
`X-CSRF-Token` or `X-XSRF-TOKEN` header or a `sesskey`/`_token` field, and
refuses with 403 `csrf_token_mismatch`. Inertia sends the `XSRF-TOKEN` cookie
the library sets back as `X-XSRF-TOKEN`.

## Coexistence

Do not install a copy beside the boilerplate under the same component: run
the initializer first. Several plugins built on the middag-io libraries can run
on one site, each with its own kernel, as long as they use the same versions
of the libraries (`MoodleLibraryVersionCheck` reports a mismatch on the system
status report). The boilerplate is a starter and a CI gate, not a plugin to run
in production as is.

## Who it is for

- **Plugin developers** who want a minimal, working starting point for a
  middag-io page in Moodle.
- **Maintainers of the middag-io libraries.** CI renders the page in Moodle 4.5
  and 5.3 and checks the wire contract. It is a release gate for `middag-io/ui`.

## One plugin, one kernel

The plugin owns its `Kernel` class, its container (dumped
under Moodle's local cache directory), its facade slot and its Model slot.
Another framework-based plugin on the same site runs its own kernel in the
same request and reads nothing of this one, as long as both use the same
versions of the middag-io libraries (the status check
`MoodleLibraryVersionCheck` reports a mismatch).

## Requirements

| What | Version |
|------|---------|
| Moodle | 4.5 to 5.3 |
| PHP | 8.3 (Moodle 4.5) or 8.4 (Moodle 5.x) |
| Composer packages | `middag-io/framework`, `middag-io/moodle`, `middag-io/ui` 2.0 release candidates: see `composer.json` |
| npm package | `@middag-io/react`: see `ui/package.json` |
| Node | 22 (build only) |

No private Composer auth is needed.

## How the page is wired

| Piece | File | Role |
|-------|------|------|
| Front controllers | `index.php`, `ajax.php` | `config.php`, then `Kernel::handle()`; both reach every route of the plugin's router; no `require_login()`: access is declared on the routes. Writes that ride the Moodle session (cookie login, sesskey) go through these entries, not through Moodle's native router `r.php`, which is for reads: from Moodle 4.5.17 and 5.3.2 on, core refuses a mutating request on `r.php` without the `X-Moodle-Sesskey` header |
| Plugin kernel | `classes/app/Kernel.php` | `final class Kernel extends Middag\Moodle\Runtime\Kernel`: names the component, `PluginFacade`, `PluginModel` and `Bootstrap::build(...)`; the first static call boots it |
| Slot classes | `classes/app/PluginFacade.php`, `PluginHookFacade.php`, `PluginModel.php` | The plugin's own facade slot, the framework hook facade in that slot, and the Model base with `OwnsModelSlot` |
| Composition root | `classes/app/Bootstrap.php` | `build()`: on a warm boot the container `MoodleContainerCache` dumped; on a cold one `FrameworkDefaults`, `MoodleBootstrap` with the failure table, the Inertia configuration (mount id), `cache.app` over the plugin's MUC area, service discovery over `classes/`, `KernelPasses` last, compile and dump. `exportToMoodleDi()` is the `di_configuration` callback of `db/hooks.php` and boots nothing |
| Controller | `classes/app/HomeController.php` | `#[Auth(login: true)]` and the name prefix `boilerplate_` on the class. `index` (GET `/`) returns `inertia('Page', ['contract' => PageContract])`; `flash` (POST `/flash`) leaves a flash message and answers 303; `invalid` (POST `/invalid`) fails validation, so the kernel flashes field errors and redirects back to the referer; `queue` (POST `/queue`, also `:manage`) dispatches the example command to the queue, stamped with the current user |
| API | `ajax.php`, `classes/app/ApiController.php` | `AbstractApiController`: GET `/api/status` and POST `/api/echo` (`#[MapRequestPayload]`), JSON only |
| Status check without vendor/ | `lib.php`, `classes/check/dependencies.php` | Without `composer install`, lib.php loads no autoloader and the status check says what to run; the site keeps working |
| Navigation | `classes/app/NavigationRegistry.php` | Small implementation of the ui `NavigationRegistryInterface` that builds the `NavigationTree`; route names become URLs through the ui `UrlResolverInterface`, built in `Bootstrap::navigation()` as `new MoodleUrlResolver(Kernel::routing())` |
| Session and flash | `middag-io/moodle` | The library's session over Moodle's, with this plugin's own bag keys; the plugin ships no session class |
| Status check | `lib.php` | `local_middagboilerplate_status_checks()` returns the library version check of `Kernel` |
| Capabilities | `db/access.php` | `local/middagboilerplate:view` gates the page and the API; `local/middagboilerplate:manage` (write) is the example capability the queue action needs |
| Cache and tables | `db/caches.php`, `db/install.xml` | The MUC area behind `cache.app`; the widget table and the Messenger failure table |
| AMD entry | `amd/src/inertia_app.js`, `amd/build/inertia_app.min.js` | Called by the adapter on every Inertia page; loads `dist/app.js` and `dist/app.css` |
| React entry | `ui/src/main.tsx` | `createInertiaApp` + `ContractPage`, with the shell, layout and blocks the page uses |

The shared props (`auth`, `theme`, `flash`, `errors`, `navigation`, `csrfToken`,
`locale`, `scope`) come from the adapter's `InertiaSharedProps`, registered
when the kernel boots. The plugin supplies only the services they read.

Open the page at `/local/middagboilerplate/index.php` as a logged-in user.

## Install

```bash
cd local/middagboilerplate
composer install --no-dev          # vendor/ (gitignored)
cd ui && npm ci && npm run build   # dist/ (gitignored)
```

Then run the Moodle upgrade (`admin/cli/upgrade.php` or the notifications page).

## Run the render gate

The gate is `.github/workflows/render-gate.yml`. Locally, with a Moodle site
that has the plugin installed:

```bash
cd e2e
npm ci
npx playwright install chromium
MOODLE_URL=http://127.0.0.1:8000 MOODLE_ADMIN_USER=admin MOODLE_ADMIN_PASS='...' npx playwright test
```

What it checks, on Moodle 4.5 (PHP 8.3) and 5.3 (PHP 8.4) with PostgreSQL:

- the plugin installs, and its tables from `db/install.xml` exist;
- the form actions take POST only and refuse a missing or wrong CSRF token with 403 `csrf_token_mismatch`;
- the API answers 401, 403 and 200 in the envelope, and validates a POST body;
- a real adhoc cron run executes the queued example command once;
- the PHPUnit suite passes (see "Tests");
- the shared props and the `PageContract` validate against the JSON schemas
  shipped in `vendor/middag-io/ui/schema`, on the first (HTML) visit, on an
  Inertia (JSON) visit, after a flash POST and after a validation POST;
- the non-empty `errors` prop that the kernel flashes after a validation
  failure validates against `$defs/FormErrors`;
- the ui schemas and `@middag-io/react` declare the same `x-contract-version`;
- React renders the title, navigation and the blocks, with no "Invalid page
  contract." panel, no `role="alert"` panel (unknown shell, layout or block, or
  a block that failed), no uncaught page error and no `console.error`;
- no PHP error from the plugin or the middag-io libraries is logged.

The workflow runs on pull requests and on pushes to `main`.

### Gate a release candidate

The committed floors pin the current release candidates: `composer.json` for the PHP
packages (`middag-io/framework ^2.0.0-rc.27`, `middag-io/moodle ^2.0.0-rc.25`, `middag-io/ui ^2.0.0-rc.10`)
and `ui/package.json` for `@middag-io/react`. To gate a candidate, run the
workflow by hand with the candidate versions as inputs:

```bash
gh workflow run render-gate.yml --ref main \
  -f ui-constraint=1.14.0-RC1 \
  -f react-version=0.50.0-rc.0
```

| Input | Effect |
|-------|--------|
| `ui-constraint` | Composer constraint for `middag-io/ui` |
| `framework-constraint`, `moodle-constraint` | Same for `middag-io/framework` and `middag-io/moodle`. Both require `middag-io/ui` themselves, so a ui major (for example `2.0.0-rc.1`) needs matching constraints here too |
| `min-stability` | Composer `minimum-stability` when a constraint is set (default `RC`; `dev` for a branch, for example `dev-my-branch as 1.14.0`) |
| `react-version` | npm version or tag of `@middag-io/react` |

`.github/scripts/apply-overrides.sh` applies them before anything installs, in
both jobs, and the logs print the resolved versions (`composer show`,
`npm ls`). The same script works locally on a checkout of the plugin:

```bash
UI_CONSTRAINT=1.14.0-RC1 REACT_VERSION=0.50.0-rc.0 .github/scripts/apply-overrides.sh .
composer install --no-dev && (cd ui && npm ci && npm run build)
```

## Releases

Releases are automated by [release-please](https://github.com/googleapis/release-please)
from the Conventional Commits merged to `main`, never by a hand-made tag.
`.github/workflows/release-please.yml` runs the release-please component of
`middag-io/actions` on every push to `main`:

1. It opens or updates the Release PR. The PR sets the next version in
   `.release-please-manifest.json`, adds its section to `CHANGELOG.md` and
   rewrites `$plugin->release` in `version.php` (the line marked
   `x-release-please-version`, a generic updater listed in `extra-files` of
   `release-please-config.json`).
2. Merging the Release PR creates the tag `vX.Y.Z[-rc.N]` and the GitHub
   release.
3. The `plugin-zip` job of the same workflow checks out that tag, runs
   `bin/build-zip.sh` and attaches `local_middagboilerplate-<release>.zip` to
   the release: the plugin folder with the built React entry (`dist/`) and the
   production `vendor/`, ready for Moodle's plugin installer.

`release-please-config.json` follows the release-candidate line of the
middag-io libraries (`versioning: prerelease`, `prerelease-type: rc`): any
`feat`, `fix`, `perf`, `refactor` or `docs` commit after `2.0.0-rc.N`, a
docs-only push included, proposes `2.0.0-rc.N+1` and appears in the changelog;
`chore`, `ci`, `test` and `build` commits do neither.

The workflow writes with the token of a release GitHub App: the variable
`GH_APPS_MIDDAG_CI_RELEASE_CLIENT_ID` holds its client id and the secret
`GH_APPS_MIDDAG_CI_RELEASE_PRIVATE_KEY` its private key, and the repository
must be granted both. Without the variable the job is skipped. A plugin
created from the boilerplate points both names at its own App.

What release-please does not change, by hand in a commit on `main` before the
Release PR is merged:

- `$plugin->version` (`YYYYMMDDXX`). Raise it whenever Moodle must run the
  upgrade (a change under `db/`, a new capability, task, cache or string
  file) and for every release meant to be installed over the previous one:
  Moodle only records a new release when the version grows. A change under
  `db/upgrade.php` carries its own bump.
- `$plugin->maturity`: `MATURITY_RC` for a release candidate, `MATURITY_STABLE`
  for the stable release.
- The stable cut: release-please keeps proposing release candidates until a
  commit on `main` carries the footer `Release-As: 2.0.0`.

Build the same ZIP locally with `bin/build-zip.sh [output-dir]` (default
`.tmp/zip/`); it prints the path of the ZIP. `SKIP_UI_BUILD=1` reuses an
existing `dist/`, and `ALLOW_DIRTY=1` builds with uncommitted changes.

## Schema

- `db/install.xml` is the install source, as in any Moodle plugin. Edit it
  with Moodle's XMLDB editor (Site administration > Development > XMLDB
  editor) and commit the file as the editor writes it.
- `classes/schema/Widget.php` describes the `local_middagboilerplate_widget`
  table with the framework attributes `#[Table]` / `#[Column]` / `#[Key]` /
  `#[Index]`, for typed use in code.
- `tests/schema_install_xml_test.php` reads every `#[Table]` class with the
  framework's `SchemaAttributeReader`, loads `db/install.xml` with Moodle's
  XMLDB classes and fails on any difference (columns, keys, indexes). The
  Messenger failure table is the one table without a class.

To add a table, create it in the XMLDB editor, add the matching `#[Table]`
class under `classes/schema/`, and run the tests.

## Tests

The PHPUnit suite needs a Moodle site (it loads Moodle's XMLDB classes and
boots the kernel). With the plugin at `local/middagboilerplate` and Moodle's
PHPUnit initialised (`admin/tool/phpunit/cli/init.php`):

```bash
vendor/bin/phpunit --testsuite local_middagboilerplate_testsuite
```

| Test | What it proves |
|------|----------------|
| `tests/bootstrap_test.php` | The kernel and root shape: one instance per plugin, slots per plugin, the DI callback boots nothing, the status check, the build order, the warm and cold boot, `cache.app`, the failure table, the dump class, no `require_login()` |
| `tests/route_contract_test.php` | Every `#[Route]` names its methods, names are unique, another method answers 405 with `Allow`, and every route declares its access (no route falls to the access default) |
| `tests/schema_install_xml_test.php` | `#[Table]` classes equal `db/install.xml` |
| `tests/oss_purity_test.php` | Only the public middag-io packages, namespaces (any letter case) and scripts |
| `tests/example_test.php` | The listener receives `Kernel::dispatch()`, the queued command runs once through the adhoc task, `db/tasks.php` matches the catalog |
| `tests/privacy/provider_test.php` | The failure table's rows are found, exported and deleted per user |
| `tests/upgrade_test.php` | The upgrade from 0.2.0 creates the failure table |
| `tests/init_test.php` | `bin/init.php` leaves no trace of the boilerplate's identity |

CI runs the suite on Moodle 4.5 and 5.3 through `moodle-plugin-ci`, then twice
more in random order. The "OSS purity" step (`.github/scripts/oss-purity.php`)
reads `composer.json` and `composer.lock` and fails on any `middag-io/*`
package other than `middag-io/framework`, `middag-io/moodle` and
`middag-io/ui`, and on a Composer script that runs a binary no locked package
provides.

## Contact and license

- Open source questions: opensource@middag.io
- Services around the stack: services@middag.io
- Security reports: see [SECURITY.md](SECURITY.md)

GPL-3.0-or-later (see `LICENSE`), as Moodle plugins are. The middag-io
libraries it depends on carry their own licenses.

