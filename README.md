# local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later) for the **middag-io** stack.
It shows, in a real Moodle, what a plugin gets from the public packages alone,
with no proprietary code:

1. **A React page through Inertia.** A `PageContract` built with
   [`middag-io/ui`](https://packagist.org/packages/middag-io/ui), sent as an
   Inertia response by [`middag-io/moodle`](https://packagist.org/packages/middag-io/moodle)
   on top of [`middag-io/framework`](https://packagist.org/packages/middag-io/framework),
   and rendered by [`@middag-io/react`](https://www.npmjs.com/package/@middag-io/react).
2. **Typed schema tooling.** Tables declared as typed `#[Table]` descriptor
   classes, from which `build:schema` generates `db/install.xml`.

Nothing product-specific, no proprietary references.

## Who it is for

- **Plugin developers** who want a minimal, working starting point for a
  middag-io page in Moodle.
- **Maintainers of the middag-io libraries.** CI renders the page in Moodle 4.5
  and 5.3 and checks the wire contract. It is a release gate for `middag-io/ui`.

## A host plugin

This plugin is a host plugin: it boots the middag-io adapter for its own
component. One host plugin per site; other plugins contribute through the
host's `extend_<component>_hookfiles` callback (for this plugin, a plugin
`local_other` implements `local_other_extend_local_middagboilerplate_hookfiles()`
in its `lib.php`). Do not install it next to another host plugin on the same
site: the adapter refuses a second host plugin in one process.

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
| Front controller | `index.php` | Loads the Composer autoloader, calls `Bootstrap::register()`, then `Kernel::handle()` |
| Composition root | `classes/app/Bootstrap.php` | Names the component, sets the mount id, and gives the adapter its container builder (services and routes) |
| Controller | `classes/app/HomeController.php` | `index` (`/`) returns `inertia('Page', ['contract' => PageContract])`; `flash` (`/flash`) leaves a flash message and redirects back; `invalid` (`/invalid`) fails validation, so the kernel flashes field errors and redirects back to the referer |
| Navigation | `classes/app/NavigationRegistry.php` | Small implementation of the ui `NavigationRegistryInterface` that builds the `NavigationTree` |
| Session | `classes/app/MoodleSession.php` | Framework session port on Moodle's `$SESSION`, used by the `FlashBag` |
| Capabilities | `db/access.php` | `local/middagboilerplate:view`, `:moderate`, `:manage` (the adapter's `auth` prop checks them) |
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
packages (`middag-io/ui ^2.0.0-rc.5`, `middag-io/framework >=2.0.0-rc.7 <2.0.0-rc.10`, `middag-io/moodle ^2.0.0-rc.12`)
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

## Schema tooling

- `classes/schema/Widget.php` declares the `local_middagboilerplate_widget`
  table with the framework attributes `#[Table]` / `#[Column]` / `#[Key]` /
  `#[Index]`.
- `composer build:schema` runs `middag-dev-tools build:schema`, which reflects
  every `#[Table]` class under `classes/schema/` and renders `db/install.xml`
  (Moodle XMLDB). `composer check:schema` fails if the committed XML drifts
  from the classes. Both need the `middag-dev-tools` binary on the `PATH`; it
  is not a dependency of this plugin.

```bash
composer build:schema   # regenerate db/install.xml
composer check:schema   # drift gate
```

To add a table, drop another `#[Table]` class in `classes/schema/`, run
`composer build:schema` and commit the regenerated `db/install.xml`. Never
hand-edit the XML.
