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

    /** The Middag namespaces plugin code may reference. */
    private const ALLOWED_NAMESPACES = ['Framework', 'Moodle', 'Ui'];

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
        $found = [];
        foreach ($this->plugin_php_files() as $file) {
            preg_match_all('/\\\\?Middag\\\\(\w+)\\\\/', (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $namespace) {
                if (!in_array($namespace, self::ALLOWED_NAMESPACES, true)) {
                    $found[] = basename($file) . ': Middag\\' . $namespace;
                }
            }
        }

        $this->assertSame([], $found);
    }

    public function test_composer_json_declares_no_schema_scripts(): void {
        $json = $this->json(self::ROOT . '/composer.json');
        $lock = is_file(self::ROOT . '/composer.lock') ? $this->json(self::ROOT . '/composer.lock') : null;

        foreach (oss_purity::FORBIDDEN_SCRIPTS as $name) {
            $this->assertArrayNotHasKey($name, $json['scripts'] ?? []);
        }
        $this->assertSame([], oss_purity::script_violations($json, $lock));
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
        $lock = ['packages' => [['name' => 'middag-io/framework'], ['name' => 'middag-io/acme-private-pack']]];

        $violations = oss_purity::composer_violations($json, $lock);

        $this->assertCount(2, $violations);
        $this->assertStringContainsString('require-dev: middag-io/acme-private-pack', $violations[0]);
        $this->assertStringContainsString('composer.lock packages: middag-io/acme-private-pack', $violations[1]);
    }

    public function test_script_check_rejects_an_unprovided_binary_fixture(): void {
        $json = $this->json(__DIR__ . '/fixtures/composer-unprovided-script.json');
        $lock = ['packages-dev' => [['name' => 'phpunit/phpunit', 'bin' => ['phpunit']]]];

        $violations = oss_purity::script_violations($json, $lock);

        $this->assertSame([
            'script build:schema: a schema generator script is not allowed',
            'script build:schema: runs acme-schema-tool, which no package of composer.lock provides',
            'script check:schema: a schema generator script is not allowed',
            'script lint: runs acme-linter, which no package of composer.lock provides',
        ], $violations);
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
