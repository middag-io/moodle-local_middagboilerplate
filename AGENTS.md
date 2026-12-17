# AGENTS.md — moodle-local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later): the reference consumer of the public middag-io stack in Moodle. It does two things:

- renders one Inertia page (a middag-io/ui `PageContract` plus the adapter's shared props) with `@middag-io/react`, using only `middag-io/moodle` + `middag-io/framework` + `middag-io/ui` (PHP ^8.3) and npm. CI (`.github/workflows/render-gate.yml`) renders it in real Moodle 4.5 and 5.3 and validates the wire against the ui JSON schemas: it is a release gate for `middag-io/ui`;
- boots through its own plugin `Kernel` and composition root (`Bootstrap`), in the shape `middag-io/moodle` documents;
- keeps typed `#[Table]` descriptor classes equal to `db/install.xml` (maintained with Moodle's XMLDB editor) with a PHPUnit test.

Nothing specific to a proprietary plugin, no proprietary references.

**What this repo is NOT:**

- Proprietary Moodle plugins live in their own repositories.

## Git

- Conventional Commits; **never** `Co-Authored-By`.
- Base branch: `main`.

## Language

Docs and commits in EN (public repo).

## Layout

- `index.php` front controller, `ajax.php` API entry (session writes go through these, never through `r.php`, which is for reads: Moodle 4.5.17 and 5.3.2 on refuse a mutating `r.php` request without `X-Moodle-Sesskey`); `bin/init.php` create-project initializer; `classes/example/` and `classes/task/` minimal examples; `classes/privacy/` provider; `classes/app/` plugin kernel (`Kernel`), slot classes (`PluginFacade`, `PluginHookFacade`, `PluginModel`), composition root (`Bootstrap`), controller, navigation registry; `db/access.php` capabilities, `db/hooks.php` DI callback, `db/caches.php` MUC area; `tests/` PHPUnit suite (needs Moodle).
- `amd/` thin AMD entry the adapter calls (`local_middagboilerplate/inertia_app`); it loads the Vite build in `dist/` (gitignored).
- `ui/` React entry (Vite); `e2e/` Playwright render gate.
- Releases: release-please (`release-please-config.json`, `.release-please-manifest.json`, `.github/workflows/release-please.yml`) writes `CHANGELOG.md` and `$plugin->release`; `$plugin->version` and `$plugin->maturity` are raised by hand; `bin/build-zip.sh` builds the plugin ZIP the release workflow attaches (README, "Releases").
- Version floors live in one place each: `composer.json` (PHP packages: `middag-io/framework ^2.0.0-rc.27`, `middag-io/moodle ^2.0.0-rc.25`, `middag-io/ui ^2.0.0-rc.10`, with `minimum-stability: RC` and `prefer-stable: true`) and `ui/package.json` (`@middag-io/react`, a caret range on the newest 0.x until its 2.0.0).

## Quality gates

Green before delivering:

- `composer validate`, `php -l` on changed PHP files;
- `cd ui && npm ci && npm run build` (type-check + bundle);
- `cd e2e && npm ci && npm run typecheck`;
- the `Render gate` workflow (needs a real Moodle; runs on pull requests and on pushes to `main`). To gate a ui or react release candidate, run it by hand with the `workflow_dispatch` inputs; `.github/scripts/apply-overrides.sh` swaps the versions in (README, "Gate a release candidate");
- the PHPUnit suite in a Moodle site (`vendor/bin/phpunit --testsuite local_middagboilerplate_testsuite`), which CI runs through `moodle-plugin-ci`;
- `php .github/scripts/oss-purity.php .` after `composer install` (allowlist of the public middag-io packages).

## Inherited rules (pointers, do not copy)

- Organization rules live in the organization's documentation; the issues of this repository are its backlog.

## NOT in scope / do not do without permission

- Adding plugin-specific or proprietary references — this repo is the public, brand-free reference.

## Gotchas — READ before touching

1. `db/install.xml` is edited with Moodle's XMLDB editor; change the matching `#[Table]` class in `classes/schema/` too, or `schema_install_xml_test` fails. The Messenger failure table has no class.
2. The mount id `middag-app` is shared by `Bootstrap::APP_ID` and `ui/src/main.tsx`; change both or neither.
3. `amd/build/inertia_app.min.js` is hand-maintained (no grunt step): keep it in sync with `amd/src/inertia_app.js`.
4. Moodle pages carry RequireJS: the Vite banner `var define;` shadows the global AMD `define` inside the bundle. Do not remove it.
5. `auth.capabilities` lists only the keys of `Bootstrap::CAPABILITIES`; declare in `db/access.php` every capability the plugin uses, and nothing else.
6. Do not import the proprietary core or plugin code: the gate exists to prove the OSS stack alone.
7. No `require_login()` in plugin code: routes declare access with `#[Auth]` and the library's authenticator checks it.
8. Routes that change state take POST; the gate checks CSRF by default. Never add `#[Csrf(disabled: true)]` to a session route.
9. `bin/init.php` rewrites every `middagboilerplate` token: a new file that names the plugin must use the same spelling.
