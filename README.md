# local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later) for the **middag-io** stack.
It shows, in a real Moodle, what a plugin gets from the public packages alone,
with no proprietary code:

1. **A React page through Inertia.** A `PageContract` built with
   [`middag-io/ui`](https://packagist.org/packages/middag-io/ui), sent as an
   Inertia response by [`middag-io/moodle`](https://packagist.org/packages/middag-io/moodle)
   on top of [`middag-io/framework`](https://packagist.org/packages/middag-io/framework),
   and rendered by [`@middag-io/react`](https://www.npmjs.com/package/@middag-io/react).
2. **A product kernel of its own.** `Kernel` extends the library's base
   kernel and `Bootstrap` is the plugin's composition root, in the shape
   `middag-io/moodle` documents for a product.
3. **Typed table descriptors.** Tables declared as `#[Table]` classes, kept
   equal to `db/install.xml` (maintained with Moodle's XMLDB editor) by a
   PHPUnit test.

Nothing product-specific, no proprietary references.

## Who it is for

- **Plugin developers** who want a minimal, working starting point for a
  middag-io page in Moodle.
- **Maintainers of the middag-io libraries.** CI renders the page in Moodle 4.5
  and 5.3 and checks the wire contract. It is a release gate for `middag-io/ui`.

## One product, one kernel

The plugin is a product: it owns its `Kernel` class, its container (dumped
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

All packages are public on Packagist and npm. No private Composer auth is needed.

## How the page is wired

| Piece | File | Role |
|-------|------|------|
| Front controller | `index.php` | `config.php`, then `Kernel::handle()`; no `require_login()`: access is declared on the routes |
| Product kernel | `classes/app/Kernel.php` | `final class Kernel extends Middag\Moodle\Runtime\Kernel`: names the component, `ProductFacade`, `ProductModel` and `Bootstrap::build(...)`; the first static call boots it |
| Slot classes | `classes/app/ProductFacade.php`, `ProductHookFacade.php`, `ProductModel.php` | The product's own facade slot, the framework hook facade in that slot, and the Model base with `OwnsModelSlot` |
| Composition root | `classes/app/Bootstrap.php` | `build()`: on a warm boot the container `MoodleContainerCache` dumped; on a cold one `FrameworkDefaults`, `MoodleBootstrap` with the failure table, the Inertia configuration (mount id), `cache.app` over the plugin's MUC area, service discovery over `classes/`, `KernelPasses` last, compile and dump. `exportToMoodleDi()` is the `di_configuration` callback of `db/hooks.php` and boots nothing |
| Controller | `classes/app/HomeController.php` | `#[Auth(login: true)]` and the name prefix `boilerplate_` on the class. `index` (`/`) returns `inertia('Page', ['contract' => PageContract])`; `flash` (`/flash`) leaves a flash message in the session the library attached to the request and redirects back; `invalid` (`/invalid`) fails validation, so the kernel flashes field errors and redirects back to the referer |
| Navigation | `classes/app/NavigationRegistry.php` | Small implementation of the ui `NavigationRegistryInterface` that builds the `NavigationTree` |
| Session and flash | `middag-io/moodle` | The library's session over Moodle's, with this plugin's own bag keys; the plugin ships no session class |
| Status check | `lib.php` | `local_middagboilerplate_status_checks()` returns the library version check of `Kernel` |
| Capabilities | `db/access.php` | `local/middagboilerplate:view` only: it gates the page and is the one key `auth.capabilities` lists |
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

- the plugin installs, and its table from `db/install.xml` exists;
- the PHPUnit suite passes (see "Tests");
- the shared props and the `PageContract` validate against the JSON schemas
  shipped in `vendor/middag-io/ui/schema`, on the first (HTML) visit, on an
  Inertia (JSON) visit, after a flash redirect and after a validation redirect;
- the non-empty `errors` prop that the kernel flashes after a validation
  failure validates against `$defs/FormErrors`;
- the ui schemas and `@middag-io/react` declare the same `x-contract-version`;
- React renders the title, navigation and both blocks, with no "Invalid page
  contract." panel, no `role="alert"` panel (unknown shell, layout or block, or
  a block that failed), no uncaught page error and no `console.error`;
- no PHP error from the plugin or the middag-io libraries is logged.

The workflow runs on pull requests and on pushes to `main`.

### Gate a release candidate

The committed floors pin the current release candidates: `composer.json` for the PHP
packages (`middag-io/framework ^2.0.0-rc.12`, `middag-io/moodle ^2.0.0-rc.13`, `middag-io/ui ^2.0.0-rc.8`)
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
| `tests/bootstrap_test.php` | The kernel and root shape: one instance per product, slots per product, the DI callback boots nothing, the status check, the build order, the warm and cold boot, `cache.app`, the failure table, the dump class, no `require_login()` |
| `tests/route_contract_test.php` | Every `#[Route]` names its methods, names are unique, another method answers 405 with `Allow`, and every route declares its access (no route falls to the access default) |
| `tests/schema_install_xml_test.php` | `#[Table]` classes equal `db/install.xml` |
| `tests/oss_purity_test.php` | Only the public middag-io packages, namespaces and scripts |

CI runs the suite on Moodle 4.5 and 5.3 through `moodle-plugin-ci`, then twice
more in random order. The "OSS purity" step (`.github/scripts/oss-purity.php`)
reads `composer.json` and `composer.lock` and fails on any `middag-io/*`
package other than `middag-io/framework`, `middag-io/moodle` and
`middag-io/ui`, and on a Composer script that runs a binary no locked package
provides.
