<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_middagboilerplate;

use local_middagboilerplate\ci\oss_purity;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Persistence\Model;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../.github/scripts/oss-purity.php');

/**
 * The boilerplate depends only on the public middag-io packages.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_middagboilerplate\ci\oss_purity
 */
final class oss_purity_test extends \advanced_testcase {
    /** Plugin directory. */
    private const ROOT = __DIR__ . '/..';

    /** The only facade and Model classes the starter ships. */
    private const SLOT_CLASSES = [
        app\ProductFacade::class,
        app\ProductHookFacade::class,
        app\ProductModel::class,
    ];

    public function test_composer_json_and_lock_list_only_public_middag_packages(): void {
        $json = $this->json(self::ROOT . '/composer.json');
        $lock = is_file(self::ROOT . '/composer.lock') ? $this->json(self::ROOT . '/composer.lock') : null;

        $this->assertSame([], oss_purity::composer_violations($json, $lock));
        $this->assertArrayHasKey('middag-io/framework', $json['require']);
        $this->assertArrayHasKey('middag-io/moodle', $json['require']);
        $this->assertArrayHasKey('middag-io/ui', $json['require']);
    }

    public function test_sources_reference_only_listed_namespaces(): void {
        $files = oss_purity::plugin_files(self::ROOT);

        $this->assertContains(realpath(self::ROOT . '/lib.php'), array_map('realpath', $files));
        $this->assertSame([], oss_purity::namespace_violations($files));
    }

    public function test_namespace_scan_ignores_letter_case(): void {
        $violations = oss_purity::namespace_violations([__DIR__ . '/fixtures/namespaces-mixed-case.php.txt']);

        $this->assertSame([
            'namespaces-mixed-case.php.txt: references Middag\\Acme, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\acmeprivate, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\Grouped, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\Commented, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\Spaced, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\Functions, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\Consts, which is not a public middag-io namespace',
            'namespaces-mixed-case.php.txt: references Middag\\Fn, which is not a public middag-io namespace',
        ], $violations);
    }

    public function test_composer_json_declares_no_schema_scripts(): void {
        $json = $this->json(self::ROOT . '/composer.json');
        $lock = is_file(self::ROOT . '/composer.lock') ? $this->json(self::ROOT . '/composer.lock') : null;

        foreach (oss_purity::FORBIDDEN_SCRIPTS as $name) {
            $this->assertArrayNotHasKey($name, $json['scripts'] ?? []);
        }
        $this->assertSame([], oss_purity::script_violations($json, $lock, self::ROOT));
    }

    public function test_no_domain_facade_or_generator_class_in_classes(): void {
        $offenders = [];
        foreach ($this->class_names() as $class) {
            $isfacade = is_subclass_of($class, AbstractFacade::class);
            $ismodel = is_subclass_of($class, Model::class);
            if (($isfacade || $ismodel) && !in_array($class, self::SLOT_CLASSES, true)) {
                $offenders[] = $class;
            }
        }
        $this->assertSame([], $offenders, 'Only the product Kernel and its three slot classes may extend a facade or Model base.');

        // No code that turns attributes into XML or XML into attributes.
        foreach (glob(self::ROOT . '/classes/{,*/}*.php', GLOB_BRACE) as $file) {
            $source = (string) file_get_contents($file);
            foreach (['SchemaAttributeReader', 'xmldb_file', 'XMLDBFile', 'xmldb_structure', 'DOMDocument', 'SimpleXML'] as $needle) {
                $this->assertStringNotContainsString($needle, $source, basename($file));
            }
        }
    }

    public function test_composer_scan_rejects_a_non_oss_package_fixture(): void {
        $json = $this->json(__DIR__ . '/fixtures/composer-non-oss.json');
        $lock = ['packages' => [['name' => 'middag-io/framework'], ['name' => 'middag-io/acme-private-pack'], ['name' => 'MIDDAG-IO/Acme-Locked']]];

        $violations = oss_purity::composer_violations($json, $lock);

        $this->assertSame([
            'composer.json require: Middag-IO/Acme-Upper-Pack is not a public middag-io package',
            'composer.json require-dev: middag-io/acme-private-pack is not a public middag-io package',
            'composer.lock packages: middag-io/acme-private-pack is not a public middag-io package',
            'composer.lock packages: MIDDAG-IO/Acme-Locked is not a public middag-io package',
        ], $violations);
    }

    public function test_script_check_rejects_an_unprovided_binary_fixture(): void {
        $json = $this->json(__DIR__ . '/fixtures/composer-unprovided-script.json');
        $lock = ['packages-dev' => [['name' => 'phpunit/phpunit', 'bin' => ['phpunit']]]];

        $violations = oss_purity::script_violations($json, $lock, self::ROOT);

        $this->assertSame([
            'script build:schema: a schema generator script is not allowed',
            'script build:schema: runs acme-schema-tool, which no package of composer.lock provides',
            'script check:schema: a schema generator script is not allowed',
            'script lint: runs acme-linter, which no package of composer.lock provides',
            'script generate: runs vendor/bin/acme-generator with php, which neither a package of composer.lock nor the repository provides',
            'script generate-at: runs vendor/bin/acme-generator with php, which neither a package of composer.lock nor the repository provides',
            'script package-file: runs vendor/acme/tools/bin/run.php with php, which neither a package of composer.lock nor the repository provides',
            'script outside: runs ../outside.php with php, which neither a package of composer.lock nor the repository provides',
            'script outside: runs /usr/local/bin/acme-tool with php, which neither a package of composer.lock nor the repository provides',
            'script exec: runs acme-runner with composer exec, which no package of composer.lock provides',
            'script exec-at: runs acme-runner with composer exec, which no package of composer.lock provides',
            'script newline: runs acme-hidden, which no package of composer.lock provides',
            'script background: runs acme-background, which no package of composer.lock provides',
            'script substitution: uses command substitution, which the check cannot follow',
            'script backtick: uses command substitution, which the check cannot follow',
        ], $violations);
    }

    public function test_script_check_accepts_no_repository_file_without_a_root(): void {
        $json = ['scripts' => ['init' => '@php .github/scripts/oss-purity.php']];

        $this->assertSame(
            ['script init: runs .github/scripts/oss-purity.php with php, which neither a package of composer.lock nor the repository provides'],
            oss_purity::script_violations($json, null),
        );
        $this->assertSame([], oss_purity::script_violations($json, null, self::ROOT));
    }

    /**
     * Decode a JSON file of the repository.
     *
     * @param string $file
     * @return array
     */
    private function json(string $file): array {
        $data = json_decode((string) file_get_contents($file), true);
        $this->assertIsArray($data, $file);

        return $data;
    }

    /**
     * classes/, lib.php, index.php and db/ PHP files.
     *
     * @return string[]
     */
    private function plugin_php_files(): array {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/classes', \FilesystemIterator::SKIP_DOTS));
        $files = [];
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return [...$files, self::ROOT . '/lib.php', self::ROOT . '/index.php', ...glob(self::ROOT . '/db/*.php')];
    }

    /**
     * Every class declared under classes/, loaded.
     *
     * @return string[]
     */
    private function class_names(): array {
        $classes = [];
        foreach ($this->plugin_php_files() as $file) {
            if (!str_contains($file, '/classes/')) {
                continue;
            }
            $relative = substr($file, strpos($file, '/classes/') + strlen('/classes/'), -4);
            $class = 'local_middagboilerplate\\' . str_replace('/', '\\', $relative);
            $this->assertTrue(class_exists($class) || interface_exists($class) || trait_exists($class), $class);
            $classes[] = $class;
        }

        return $classes;
    }
}
