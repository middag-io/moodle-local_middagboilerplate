# local_middagboilerplate

OSS boilerplate Moodle plugin (GPL-3.0-or-later) showing how to consume the
**middag-io** schema tooling: declare tables as typed `#[Table]` descriptor
classes and let `build:schema` generate `db/install.xml`.

It is the reference/smoke-test consumer for the schema pipeline — nothing
product-specific, no proprietary references.

## How it works

- `classes/schema/Widget.php` declares the `local_middagboilerplate_widget`
  table with the framework attributes `#[Table]` / `#[Column]` / `#[Key]` /
  `#[Index]` (from `middag-io/framework`).
- `composer build:schema` runs `middag-dev-tools build:schema`, which reflects
  every `#[Table]` class under `classes/schema/` and renders `db/install.xml`
  (Moodle XMLDB). `composer check:schema` fails the build if the committed XML
  drifts from the classes.

```bash
composer build:schema   # regenerate db/install.xml
composer check:schema   # CI drift gate
```

The `middag-io/framework` constraint is `^1.0` to match the ecosystem
convention (the monorepo path-repo resolves it), but the `#[Table]` schema
attributes require **framework ≥ 1.4.0** — `prefer-stable` picks it up.

## Adding a table

Drop another `#[Table]` class in `classes/schema/`, run `composer build:schema`,
commit the regenerated `db/install.xml`. Never hand-edit the XML.
