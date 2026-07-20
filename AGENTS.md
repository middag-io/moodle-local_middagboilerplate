# AGENTS.md — moodle-local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later) — the reference/smoke-test CONSUMER of the middag-io schema tooling: tables declared as typed `#[Table]` descriptor classes, `composer build:schema` generates `db/install.xml`. Nothing product-specific, no proprietary references.

**What this repo is NOT:**

- The schema tooling itself lives in the middag-io PHP libs (`middag-php-*`).
- Product Moodle plugins live in their own repos (`moodle-local_middag`, `moodle-local_helico`, `moodle-mod_helicounidade`).

## Git

- Conventional Commits; **never** `Co-Authored-By`.
- Base branch: `main` (default; `develop` kept as integration — ADR-002).

## Language

Docs and commits in EN (public repo).

## Quality gates

Green before delivering: `composer check:schema` (validates descriptors ↔ generated XML).

## Inherited rules (pointers, do not copy)

- Org doctrine via docs-MCP (alias `ops`) or `docs-middag-ops`; planning/backlog in `tool-middag-planning`.

## NOT in scope / do not do without permission

- Adding product-specific or proprietary references — this repo is the public, brand-free reference.

## Gotchas — READ before touching

1. `db/install.xml` is GENERATED (`composer build:schema`) — edit the `#[Table]` descriptor classes and regenerate; never hand-edit the XML.
