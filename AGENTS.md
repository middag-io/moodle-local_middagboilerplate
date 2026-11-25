# AGENTS.md — moodle-local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later): the reference consumer of the public middag-io stack in Moodle. It does two things:

- renders one Inertia page (a middag-io/ui `PageContract` plus the adapter's shared props) with `@middag-io/react`, using only `middag-io/moodle` + `middag-io/framework` + `middag-io/ui` (PHP ^8.3) and npm. CI (`.github/workflows/render-gate.yml`) renders it in real Moodle 4.5 and 5.3 and validates the wire against the ui JSON schemas: it is a release gate for `middag-io/ui`;
- consumes the schema tooling: tables declared as typed `#[Table]` descriptor classes, `composer build:schema` generates `db/install.xml`.

Nothing product-specific, no proprietary references.

**What this repo is NOT:**

- The schema tooling itself lives in the middag-io PHP libs (`middag-php-*`).
- Product Moodle plugins live in their own repos (`moodle-local_middag`, `moodle-local_helico`, `moodle-mod_helicounidade`).

## Git

- Conventional Commits; **never** `Co-Authored-By`.
- Base branch: `main` (default; `develop` kept as integration — ADR-002).

## Language

Docs and commits in EN (public repo).

## Layout

- `index.php` front controller; `classes/app/` composition root (`Bootstrap`), controller, navigation registry, session port; `db/access.php` capabilities.
- `amd/` thin AMD entry the adapter calls (`local_middagboilerplate/inertia_app`); it loads the Vite build in `dist/` (gitignored).
- `ui/` React entry (Vite); `e2e/` Playwright render gate.
- Version floors live in one place each: `composer.json` (PHP packages: `middag-io/ui ^2.0.0-rc.2`, `middag-io/framework ^2.0.0-rc.2`, `middag-io/moodle ^2.0.0-rc.3`, with `minimum-stability: dev` and `prefer-stable: true`) and `ui/package.json` (`@middag-io/react`, exact pin).

## Quality gates

Green before delivering:

- `composer validate`, `php -l` on changed PHP files;
- `cd ui && npm ci && npm run build` (type-check + bundle);
- `cd e2e && npm ci && npm run typecheck`;
- the `Render gate` workflow (needs a real Moodle; runs on pull requests and on pushes to `main`). To gate a ui or react release candidate, run it by hand with the `workflow_dispatch` inputs; `.github/scripts/apply-overrides.sh` swaps the versions in (README, "Gate a release candidate");
- `composer check:schema` when `classes/schema/` changes (needs `middag-dev-tools` on the `PATH`).

## Inherited rules (pointers, do not copy)

- Org doctrine via docs-MCP (alias `ops`) or `docs-middag-ops`; planning/backlog in `tool-middag-planning`.

## NOT in scope / do not do without permission

- Adding product-specific or proprietary references — this repo is the public, brand-free reference.

## Gotchas — READ before touching

1. `db/install.xml` is GENERATED (`composer build:schema`) — edit the `#[Table]` descriptor classes and regenerate; never hand-edit the XML.
2. The mount id `middag-app` is shared by `Bootstrap::APP_ID` and `ui/src/main.tsx`; change both or neither.
3. `amd/build/inertia_app.min.js` is hand-maintained (no grunt step): keep it in sync with `amd/src/inertia_app.js`.
4. Moodle pages carry RequireJS: the Vite banner `var define;` shadows the global AMD `define` inside the bundle. Do not remove it.
5. The adapter's `auth` prop checks `{plugin}:view|moderate|manage` on every render; they must stay declared in `db/access.php`.
6. Do not import the proprietary core or product code: the gate exists to prove the OSS stack alone.
