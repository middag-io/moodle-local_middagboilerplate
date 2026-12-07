---
title: 'The boilerplate is an OSS-only starter with a hand-maintained schema'
status: accepted
date: 2026-12-04
last-updated: 2026-12-07
lang: en
domains: [boilerplate, moodle, schema, ci]
deciders: [leadership]
decision: 'The boilerplate depends only on OSS packages, keeps db/install.xml in Moodle''s XMLDB editor checked against its #[Table] attributes by a PHPUnit test, and boots through its own plugin Kernel class and consumer composition root as middag-io/moodle MDL-026 describes.'
related: [MDL-026, MDL-027, MDL-001, "middag-php-framework:FW-015", "middag-php-framework:FW-016", "middag-php-framework:FW-017", "middag-php-framework:FW-022"]
enforced_by:
  mdgstan: []
  docs: []
---

# BPM-001: The boilerplate is an OSS-only starter with a hand-maintained schema

## Context

The boilerplate is the starter a third party copies to write a Moodle plugin on the public stack. It has to build and run with nothing but public packages, otherwise copying it pulls in code the copier cannot obtain.

The boilerplate's `composer.json` requires `middag-io/framework`, `middag-io/moodle` and `middag-io/ui` (composer.json:12-17). It also declares two scripts that call a schema generator binary that is not a dependency and is not on a copier's machine (composer.json:27-30; README.md:139-141; AGENTS.md:39, 51). `AGENTS.md` calls `db/install.xml` generated and "never hand-edited" (AGENTS.md:51). Moodle has no such step: it installs a plugin from `db/install.xml` through `install_from_xmldb_file()` and edits it with its own XMLDB editor, so the file is a plain Moodle artifact (see the Moodle table below).

`classes/schema/Widget.php` declares the table with `#[Table]`, `#[Column]`, `#[Key]` and `#[Index]` (classes/schema/Widget.php:36-44). The framework reads those attributes with `SchemaAttributeReader::read()` (middag-php-framework:FW-017).

The composition root is `classes/app/Bootstrap.php`. It supplies the container builder through `ContainerFactory::setBuilder()` (classes/app/Bootstrap.php:60-66) and compiles a `ContainerBuilder` (classes/app/Bootstrap.php:74-95). The library ships no composition root (middag-php-framework:FW-015), and MDL-026 fixes the shape of the consumer's root and of the plugin's own `Kernel` class, whose static entry points reach only the plugin's own kernel because another framework-based plugin can run in the same request (middag-php-framework:FW-016).

## Decision

1. **OSS dependencies only.** `composer.json` and `composer.lock` list, among the `middag-io/*` packages, only public ones: `middag-io/framework`, `middag-io/moodle` and `middag-io/ui`. Any other `middag-io/*` package in `require`, `require-dev` or the lock file is a defect. No class under `classes/`, `lib.php`, `index.php`, `ajax.php` or `db/` references a `Middag\` namespace other than `Middag\Framework`, `Middag\Moodle` and `Middag\Ui`, in any letter case, since PHP resolves namespace names case-insensitively.
2. **`db/install.xml` is maintained with Moodle's XMLDB editor.** The file is authored and changed in the editor under Site administration, Development, XMLDB editor, and committed as the editor writes it. `composer.json` declares no script that generates or diffs it, and the repository documents no generator step.
3. **A PHPUnit test checks the attributes against the XML.** For every class under `classes/schema/` that carries `#[Table]`, the test reads the descriptor with `SchemaAttributeReader::read()`, loads `db/install.xml` with Moodle's XMLDB classes, and asserts the table exists with the same name, the same columns (name, type, length, not-null, sequence, default), the same keys and the same indexes. A table in the XML with no `#[Table]` class, and a `#[Table]` class with no table in the XML, both fail; the one exception is the Messenger failure table of rule 6, which has no class and which the test names in its allow-list. The attributes describe the schema for the framework's typed use; the XML stays the install source and the test is what keeps them equal.
4. **No facade for domain use and no schema generator in the starter.** The boilerplate registers no concrete facade class. It ships only the plugin `Kernel` class and the three slot classes it needs, `PluginFacade` (an abstract base with its own `facadeSlot()`), `PluginHookFacade` and `PluginModel` (with `OwnsModelSlot`), and no code that turns attributes into XML or XML into attributes.
5. **An "OSS purity" CI step runs on every pull request and push to `main`.** It has three checks. The composer scan reads `composer.json` and `composer.lock` and fails on any `middag-io/*` package outside the list in rule 1, the package name compared in lower case. The script check fails on the script names `build:schema` and `check:schema`, and when a script runs code that nothing declared provides: a binary that no package of `composer.lock` lists in `bin`; a file run with `php` or `@php` that is not a binary of a locked package (`vendor/bin/...`), a file of a locked package (`vendor/<vendor>/<package>/...`) or a file of the repository; a binary run with `composer exec` that no locked package provides. The namespace scan applies the namespace clause of rule 1 to the plugin's PHP files.
6. **The kernel and the root follow MDL-026.** `classes/app/Kernel.php` is `final class Kernel extends Middag\Moodle\Runtime\Kernel`: it names the component (`local_middagboilerplate`), `PluginFacade`, `PluginModel` and `Bootstrap::build(...)` as the builder, and the base kernel keeps its instance per `static::class`, so the first static call boots it and later calls reach the same instance. `classes/app/Bootstrap.php` stays, only as the consumer's root: a final class with `public static function exportToMoodleDi(di_configuration $hook): void` and `public static function build(RouterInterface $router): ContainerInterface`. `Kernel.php` requires `vendor/autoload.php` at file scope. `lib.php` and `Bootstrap.php` require it at file scope only when the file is readable: Moodle includes `lib.php` on every request and loads `Bootstrap` for the `di_configuration` hook, so a checkout where `composer install` has not run must not stop the site. Without it, `local_middagboilerplate_status_checks()` returns the plugin's `dependencies` check, an error on the system status report that says to run `composer install`, and `exportToMoodleDi()` registers nothing; the plugin's own pages need the dependencies and do not load. `exportToMoodleDi()` is the `di_configuration` callback of `db/hooks.php`: it registers the DI exports under the plugin's component and boots nothing. `build()` follows the build order of MDL-026, step by step, with the failure table name and the cache area binding: it creates `new MoodleBootstrap($component, failureTable: ..., facadeBase: PluginFacade::class)`, so the container carries the plugin's facade base as `middag.facade_base` and the base kernel's boot check passes, and loads and dumps the container through `MoodleContainerCache`. On a warm boot it returns the container that `MoodleContainerCache::load()` instantiates from the dump. `index.php`, `ajax.php` and `lib.php` call only static methods of `Kernel` (`handle()`, `get()` of the `middag.host_entry` ids, `decideForAction()`); no `db/*.php` file calls it. The framework registers `InertiaRequestListener` itself, when `KernelPasses::register()` adds the HTTP kernel services (`HttpKernelFactory::register()`); the listener reads the `InertiaConfiguration` service. `MoodleBootstrap::configure()` defines that service with the adapter's factory, and `build()` then overrides the definition with a factory of the plugin, `Bootstrap::inertiaConfiguration()`, which takes the adapter's configuration (`MoodleInertiaBootstrap::configuration()`) and returns it with the plugin's mount id (`appId`, `Bootstrap::APP_ID`). There is no `registerInertia()` step. `lib.php` returns `new MoodleLibraryVersionCheck(Kernel::class)` from `local_middagboilerplate_status_checks()` when the dependencies are installed; the base kernel runs the version guard at the first boot. The library ships no root; this class is the plugin's own. The failure table is declared in the plugin's own `db/install.xml` with the XMLDB definition of MDL-027.
7. **The route check is not in the plugin.** Page routes declare their access through the framework's attributes and the `MoodleAuthenticator`; the plugin calls `require_login()` for no route (MDL-026).

## Symfony reference

| Package | Version | File:line | What it shows |
|---|---|---|---|
| symfony/dependency-injection | 7.4.25, 8.1.13 | ContainerBuilder.php: 7.4 :810, 8.1 :808 | `compile()` is called by the consumer on the builder it assembled; the library does not compile for it. The boilerplate's `build()` does the same. |

Symfony has no equivalent for the schema rules. Symfony applications leave table creation to the persistence layer in use; here Moodle's XMLDB is that layer.

| Moodle | 4.5 | 5.3 |
|---|---|---|
| Plugin install reads `db/install.xml` | lib/upgradelib.php:728-729 | lib/upgradelib.php:754-755 |
| `install_from_xmldb_file()` | lib/ddl/database_manager.php:369 | lib/ddl/database_manager.php:369 |
| XMLDB editor entry | admin/tool/xmldb/index.php:35 | admin/tool/xmldb/index.php:35 |

## Deliberate exceptions

- The test of rule 3 may skip a column attribute that the framework's reader does not emit, such as a table comment, when Moodle's XMLDB classes do not round-trip it. The skipped fields are listed in the test, not hidden.
- The Messenger failure table of MDL-027 is the one table in `db/install.xml` without a `#[Table]` class, because the transport reads it through its own class. The test of rule 3 lists it by name.
- Rule 1 allows the PHP and npm toolchain packages (PHPUnit, Playwright, Vite, `@middag-io/react`). `@middag-io/react` is public on npm and is outside the composer scan.

## Tests that prove it

| Clause | Test (tests/ of the boilerplate) | State |
|---|---|---|
| 1 Only public `middag-io/*` packages | `tests/oss_purity_test.php`, `local_middagboilerplate\oss_purity_test::test_composer_json_and_lock_list_only_public_middag_packages` | coded |
| 1 No reference to a `Middag\` namespace other than the three public ones | `local_middagboilerplate\oss_purity_test::test_sources_reference_only_listed_namespaces` | coded |
| 1 The namespace scan ignores letter case | `local_middagboilerplate\oss_purity_test::test_namespace_scan_ignores_letter_case` | coded |
| 2 No generator script in composer.json | `local_middagboilerplate\oss_purity_test::test_composer_json_declares_no_schema_scripts` | coded |
| 3 Attributes equal install.xml | `tests/schema_install_xml_test.php`, `local_middagboilerplate\schema_install_xml_test::test_every_table_class_matches_install_xml` | coded |
| 3 Table in XML without a class fails | `local_middagboilerplate\schema_install_xml_test::test_install_xml_has_no_table_without_a_class` | coded |
| 3 Class without a table in XML fails | `local_middagboilerplate\schema_install_xml_test::test_mismatch_is_reported_for_a_class_missing_from_xml` | coded |
| 4 No concrete facade and no generator code; only the plugin `Kernel` and the three slot classes exist | `local_middagboilerplate\oss_purity_test::test_no_domain_facade_or_generator_class_in_classes` | coded |
| 5 CI step fails on a non-OSS package in any letter case | `local_middagboilerplate\oss_purity_test::test_composer_scan_rejects_a_non_oss_package_fixture` | coded |
| 5 CI step fails on the schema script names and on a script that runs an unprovided binary, an unprovided file with `php` or `@php`, or an unprovided binary with `composer exec` | `local_middagboilerplate\oss_purity_test::test_script_check_rejects_an_unprovided_binary_fixture`, `local_middagboilerplate\oss_purity_test::test_script_check_accepts_no_repository_file_without_a_root` | coded |
| 6 Kernel shape: `Kernel` extends the library's base kernel, every static entry reaches one instance created with the facade and Model slot classes, and a static entry on the base class throws | `tests/bootstrap_test.php`, `local_middagboilerplate\bootstrap_test::test_kernel_is_created_once_with_its_slots`, `local_middagboilerplate\bootstrap_test::test_kernel_slot_per_plugin` (the adapter's `KernelSlotPerPluginTest` cases over this class) | coded |
| 6 The `di_configuration` callback registers the exports and boots nothing | `local_middagboilerplate\bootstrap_test::test_di_callback_registers_without_booting` | coded |
| 6 The status check callback returns the library version check built with the plugin's `Kernel::class`, and `build()` registers `InertiaRequestListener` with the plugin's configuration | `local_middagboilerplate\bootstrap_test::test_status_checks_returns_the_library_version_check`, `local_middagboilerplate\bootstrap_test::test_build_registers_the_inertia_listener` | coded |
| 6 `lib.php` and `Bootstrap.php` load in a PHP process without `vendor/`, and the dependencies check reports the missing autoloader | `local_middagboilerplate\bootstrap_test::test_lib_and_root_load_without_the_composer_dependencies`, `local_middagboilerplate\bootstrap_test::test_dependencies_check_reports_a_missing_autoloader` | coded |
| 6 Build order, `KernelPasses` last | `local_middagboilerplate\bootstrap_test::test_build_registers_passes_last_and_compiles` | coded |
| 6 Entries call only static methods of `Kernel` and no `db/*.php` file calls it | `local_middagboilerplate\bootstrap_test::test_entry_points_call_only_kernel` | coded |
| 6 `build()` returns a `ContainerInterface` on the cold and the warm path | `local_middagboilerplate\bootstrap_test::test_build_returns_a_container_interface_cold_and_warm` | coded |
| 6 The cache area binding defines `cache.app` over the component and area | `local_middagboilerplate\bootstrap_test::test_cache_app_is_bound_over_component_and_area` | coded |
| 6 The failure table is in `db/install.xml` and passed to the `MoodleBootstrap` constructor | `local_middagboilerplate\bootstrap_test::test_failure_table_is_declared_and_passed_to_the_bootstrap` | coded |
| 6 The plugin's facade base is passed to the `MoodleBootstrap` constructor and compiled as `middag.facade_base` | `local_middagboilerplate\bootstrap_test::test_facade_base_is_passed_to_the_bootstrap` | coded |
| 6 The dump goes through `MoodleContainerCache` | `local_middagboilerplate\bootstrap_test::test_dump_uses_the_cache_class` | coded |
| 6 A second plugin's kernel in the same process leaves the boilerplate's container, facade slot and Model slot untouched | `local_middagboilerplate\bootstrap_test::test_a_second_plugin_does_not_share_slots` | coded |
| 7 No `require_login()` call in plugin code | `local_middagboilerplate\bootstrap_test::test_plugin_code_does_not_call_require_login` | coded |

## Consumer impact

- **middag-io/moodle consumers (plugins):** a plugin keeps its own composition root as MDL-026 describes; nothing in the boilerplate is a library class. A plugin that copies the starter gets the same shape and adds nothing proprietary to it.
- **The Moodle boilerplate:** this ADR is its own contract. `composer.json` declares no schema script, `AGENTS.md` and `README.md` describe `db/install.xml` as maintained with the XMLDB editor, `Kernel` extends the library's base kernel, `Bootstrap` has `exportToMoodleDi()` and `build()`, the slot classes sit beside them, and the repository carries the PHPUnit tests above and the "OSS purity" CI step.
- **The demo's Moodle shell:** independent, not derived from the boilerplate. It makes its own composition root and its own schema choice; nothing here binds it.
