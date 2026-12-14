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

use local_middagboilerplate\init\initializer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../bin/init.php');

/**
 * bin/init.php turns a copy of the boilerplate into a plugin of another name.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_middagboilerplate\init\initializer
 */
final class init_test extends \advanced_testcase {
    public function test_a_copy_gets_the_new_identity_and_no_trace_of_the_old_one(): void {
        $dir = $this->copy_of_the_plugin();

        $done = initializer::run($dir, 'local_acmewidgets', 'Acme widgets', 'acme/moodle-local_acmewidgets');

        $this->assertNotEmpty(preg_grep('/release-please\.yml.*GH_APPS_MIDDAG_CI_RELEASE_PRIVATE_KEY/', $done));
        $this->assertFileExists($dir . '/lang/en/local_acmewidgets.php');
        $this->assertFileDoesNotExist($dir . '/lang/en/local_middagboilerplate.php');
        $this->assertFileDoesNotExist($dir . '/bin/init.php');
        $this->assertFileDoesNotExist($dir . '/tests/init_test.php');
        $leftovers = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            // The lock lists the libraries, with their own authors' addresses.
            if ($file->getFilename() === 'composer.lock') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (stripos($source, 'middagboilerplate') !== false || str_contains($source, initializer::DISPLAY_NAME)
                    || stripos($source, '@middag.io') !== false) {
                $leftovers[] = substr($file->getPathname(), strlen($dir) + 1);
            }
        }
        $this->assertSame([], $leftovers);

        $composer = json_decode((string) file_get_contents($dir . '/composer.json'), true);
        $this->assertSame('acme/moodle-local_acmewidgets', $composer['name']);
        $this->assertArrayNotHasKey('scripts', $composer);
        $this->assertSame([['name' => 'Your name', 'email' => 'you@example.com']], $composer['authors']);
        $this->assertStringContainsString('TODO', (string) file_get_contents($dir . '/SECURITY.md'));
        $this->assertSame(['middag-io/framework', 'middag-io/moodle', 'middag-io/ui'], array_values(array_filter(
            array_keys($composer['require']),
            static fn (string $package): bool => str_starts_with($package, 'middag-io/'),
        )));

        $plugin = new \stdClass();
        include($dir . '/version.php');
        $this->assertSame('local_acmewidgets', $plugin->component);
        $this->assertSame('0.1.0', $plugin->release);
        $manifest = json_decode((string) file_get_contents($dir . '/.release-please-manifest.json'), true);
        $this->assertSame(['.' => '0.1.0'], $manifest);
        $config = json_decode((string) file_get_contents($dir . '/release-please-config.json'), true);
        $this->assertSame('acme/moodle-local_acmewidgets', $config['packages']['.']['package-name']);
        $string = [];
        include($dir . '/lang/en/local_acmewidgets.php');
        $this->assertSame('Acme widgets', $string['pluginname']);
        $this->assertStringContainsString('namespace local_acmewidgets\app;', (string) file_get_contents($dir . '/classes/app/Kernel.php'));
        $this->assertStringContainsString("'local/acmewidgets:view'", (string) file_get_contents($dir . '/db/access.php'));
    }

    /**
     * @dataProvider refused_identities
     * @param string $component
     * @param string $name
     * @param string $package
     */
    public function test_an_identity_moodle_or_composer_refuses_changes_nothing(string $component, string $name, string $package): void {
        $dir = $this->copy_of_the_plugin();

        try {
            initializer::run($dir, $component, $name, $package);
            $this->fail('the identity was accepted');
        } catch (\InvalidArgumentException) {
            $this->assertFileExists($dir . '/lang/en/local_middagboilerplate.php');
            $this->assertFileExists($dir . '/bin/init.php');
        }
    }

    /**
     * Identities the initializer refuses.
     *
     * @return array<string, string[]>
     */
    public static function refused_identities(): array {
        return [
            'not a local plugin' => ['mod_acme', 'Acme', 'acme/moodle-mod_acme'],
            'upper case' => ['local_Acme', 'Acme', 'acme/moodle-local_acme'],
            'double underscore' => ['local_acme__x', 'Acme', 'acme/moodle-local_acme'],
            'the boilerplate itself' => ['local_middagboilerplate', 'Acme', 'acme/x'],
            'quote in the name' => ['local_acme', "Acme's", 'acme/moodle-local_acme'],
            'bad package' => ['local_acme', 'Acme', 'Acme Inc/plugin'],
        ];
    }

    /**
     * A copy of the plugin's files, without vendor/ and node_modules/.
     *
     * @return string
     */
    private function copy_of_the_plugin(): string {
        $source = realpath(__DIR__ . '/..');
        $target = make_request_directory();
        $directory = new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS);
        $filter = new \RecursiveCallbackFilterIterator(
            $directory,
            static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['.git', 'vendor', 'node_modules', 'dist'], true),
        );
        foreach (new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $path = $target . substr($file->getPathname(), strlen($source));
            if ($file->isDir()) {
                @mkdir($path, 0777, true);
            } else {
                copy($file->getPathname(), $path);
            }
        }

        return $target;
    }
}
