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

/**
 * Initializer: turns a copy of the boilerplate into a plugin of your own.
 *
 * Usage:
 *   php bin/init.php --component=local_myplugin --name="My plugin" [--package=acme/moodle-local_myplugin] [--dir=PATH]
 *
 * `composer create-project` runs it after the install (post-create-project-cmd);
 * on a clone, run `composer init-plugin`. Without the options it asks for them
 * on a terminal; in a shell with no terminal and no options it prints a notice
 * and changes nothing, so an unattended install never waits for input.
 *
 * It rewrites the plugin's identity across the tree (component, directory,
 * capability prefix, Composer package, display name), renames the language
 * file, starts version.php, CHANGELOG.md and the release-please manifest
 * over, and then removes itself, its test and the Composer scripts that call
 * it. The dependencies stay: the new plugin keeps using middag-io/framework,
 * middag-io/moodle and middag-io/ui.
 *
 * Not a Moodle file: it runs before the plugin is installed anywhere.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_middagboilerplate\init;

/**
 * The rewrite of the boilerplate's identity.
 */
final class initializer {
    /** The boilerplate's own identity, as it appears in the tree. */
    public const COMPONENT = 'local_middagboilerplate';
    public const PACKAGE = 'middag-io/moodle-local_middagboilerplate';
    public const DISPLAY_NAME = 'MIDDAG boilerplate';

    /** Directories never rewritten. */
    private const SKIP_DIRS = ['.git', 'vendor', 'node_modules', 'dist', 'test-results', 'playwright-report', '.idea'];

    /** Extensions of the files rewritten. */
    private const TEXT_EXTENSIONS = ['php', 'js', 'ts', 'tsx', 'json', 'xml', 'md', 'yml', 'yaml', 'txt', 'dist', 'css', 'mustache', 'html', 'sh'];

    /** Files the initializer removes once it ran: itself, its test and the boilerplate's code owners. */
    private const OWN_FILES = ['bin/init.php', 'tests/init_test.php', '.github/CODEOWNERS'];

    /**
     * Rewrite a boilerplate tree.
     *
     * @param string $dir the plugin directory
     * @param string $component new frankenstyle name, local_<name>
     * @param string $name new display name
     * @param string $package new Composer package name, vendor/name
     * @return string[] what was done, one line each
     */
    public static function run(string $dir, string $component, string $name, string $package): array {
        $dir = rtrim($dir, '/');
        self::validate($dir, $component, $name, $package);
        $short = substr($component, strlen('local_'));
        $replacements = [
            self::PACKAGE => $package,
            self::COMPONENT => $component,
            'local/middagboilerplate' => 'local/' . $short,
            self::DISPLAY_NAME => $name,
            'middagboilerplate' => $short,
        ];

        $done = [];
        $changed = 0;
        foreach (self::text_files($dir) as $file) {
            $relative = substr($file, strlen($dir) + 1);
            if (in_array($relative, self::OWN_FILES, true)) {
                continue;
            }
            $before = (string) file_get_contents($file);
            $after = strtr($before, $replacements);
            if ($after !== $before) {
                file_put_contents($file, $after);
                $changed++;
            }
        }
        $done[] = "rewrote the identity in {$changed} file(s)";

        $lang = $dir . '/lang/en/' . self::COMPONENT . '.php';
        if (is_file($lang)) {
            rename($lang, $dir . '/lang/en/' . $component . '.php');
            $done[] = "renamed lang/en/{$component}.php";
        }

        self::reset_project_files($dir, $component, $name);
        $done[] = 'replaced README.md and SECURITY.md with placeholders of your own';

        self::reset_version($dir . '/version.php');
        file_put_contents($dir . '/CHANGELOG.md', "# Changelog\n\n## 0.1.0 - Unreleased\n\n- Created from the middag-io Moodle boilerplate.\n");
        if (is_file($dir . '/.release-please-manifest.json')) {
            file_put_contents($dir . '/.release-please-manifest.json', "{\n  \".\": \"0.1.0\"\n}\n");
        }
        $done[] = 'started version.php, CHANGELOG.md and the release-please manifest at 0.1.0';
        if (is_file($dir . '/.github/workflows/release-please.yml')) {
            $done[] = 'kept .github/workflows/release-please.yml: it runs only where the variable '
                . 'GH_APPS_MIDDAG_CI_RELEASE_CLIENT_ID names a release GitHub App and the secret '
                . 'GH_APPS_MIDDAG_CI_RELEASE_PRIVATE_KEY holds its key; rename both to your own App\'s';
        }

        self::drop_own_scripts($dir . '/composer.json', $name);
        foreach (self::OWN_FILES as $own) {
            if (is_file($dir . '/' . $own)) {
                unlink($dir . '/' . $own);
            }
        }
        if (is_dir($dir . '/bin') && (scandir($dir . '/bin') ?: []) === ['.', '..']) {
            rmdir($dir . '/bin');
        }
        $done[] = 'removed the initializer, its test and its Composer scripts';

        return $done;
    }

    /**
     * Refuse an identity Moodle or Composer would not accept, or a tree that
     * is not the boilerplate.
     *
     * @param string $dir
     * @param string $component
     * @param string $name
     * @param string $package
     * @return void
     */
    private static function validate(string $dir, string $component, string $name, string $package): void {
        if (preg_match('/^local_[a-z][a-z0-9_]*[a-z0-9]$/', $component) !== 1 || str_contains($component, '__')) {
            throw new \InvalidArgumentException("\"{$component}\" is not a local plugin component: use local_ and lowercase letters, digits and single underscores.");
        }
        if ($component === self::COMPONENT) {
            throw new \InvalidArgumentException('Choose a component other than the boilerplate\'s own.');
        }
        if (trim($name) === '' || preg_match('/[\r\n\'"\\\\]/', $name) === 1) {
            throw new \InvalidArgumentException('The display name must be one line without quotes or backslashes.');
        }
        if (preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#', $package) !== 1) {
            throw new \InvalidArgumentException("\"{$package}\" is not a Composer package name (vendor/name, lowercase).");
        }
        if (!is_file($dir . '/lang/en/' . self::COMPONENT . '.php')) {
            throw new \InvalidArgumentException("{$dir} is not an uninitialized copy of the boilerplate.");
        }
    }

    /**
     * Every text file of the tree, outside the skipped directories.
     *
     * @param string $dir
     * @return string[]
     */
    private static function text_files(string $dir): array {
        $directory = new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS);
        $filter = new \RecursiveCallbackFilterIterator(
            $directory,
            static fn (\SplFileInfo $file): bool => !($file->isDir() && in_array($file->getFilename(), self::SKIP_DIRS, true)),
        );
        $files = [];
        foreach (new \RecursiveIteratorIterator($filter) as $file) {
            $extension = strtolower($file->getExtension());
            if ($file->isFile() && (in_array($extension, self::TEXT_EXTENSIONS, true) || $file->getFilename() === 'CODEOWNERS')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /**
     * README.md and SECURITY.md of the new plugin: the boilerplate's describe
     * the boilerplate and name its maintainers' contacts.
     *
     * @param string $dir
     * @param string $component
     * @param string $name
     * @return void
     */
    private static function reset_project_files(string $dir, string $component, string $name): void {
        $short = substr($component, strlen('local_'));
        file_put_contents($dir . '/README.md', <<<MD
            # {$component}

            {$name}: a Moodle plugin on the middag-io stack (`middag-io/framework`,
            `middag-io/moodle`, `middag-io/ui` and `@middag-io/react`).

            ## Install

            ```bash
            composer install --no-dev
            cd ui && npm ci && npm run build
            ```

            Put the directory at `local/{$short}` of a Moodle 4.5 to 5.3 site and run
            the Moodle upgrade.

            ## Contact

            TODO: the address users and contributors should write to.

            MD);
        file_put_contents($dir . '/SECURITY.md', <<<MD
            # Security Policy

            Do not report security problems in public issues.

            TODO: the private channel (an email address or GitHub private
            vulnerability reporting) where reports about {$name} go, and what
            reporters can expect.

            MD);
    }

    /**
     * version.php at today's date, release 0.1.0.
     *
     * @param string $file
     * @return void
     */
    private static function reset_version(string $file): void {
        $source = (string) file_get_contents($file);
        $source = preg_replace('/(\$plugin->version\s*=\s*)\d{10};/', '${1}' . date('Ymd') . '00;', $source) ?? $source;
        $source = preg_replace('/(\$plugin->release\s*=\s*)\'[^\']*\';/', "\${1}'0.1.0';", $source) ?? $source;
        file_put_contents($file, $source);
    }

    /**
     * Remove the scripts that call the initializer from composer.json, and
     * describe the new package.
     *
     * @param string $file
     * @param string $name display name of the plugin
     * @return void
     */
    private static function drop_own_scripts(string $file, string $name): void {
        $json = json_decode((string) file_get_contents($file), true);
        if (!is_array($json)) {
            return;
        }
        foreach (['post-create-project-cmd', 'init-plugin'] as $script) {
            unset($json['scripts'][$script], $json['scripts-descriptions'][$script]);
        }
        foreach (['scripts', 'scripts-descriptions'] as $key) {
            if (($json[$key] ?? null) === []) {
                unset($json[$key]);
            }
        }
        $json['description'] = "{$name}: a Moodle plugin on the middag-io stack.";
        // The boilerplate's maintainers are not the new plugin's.
        $json['authors'] = [['name' => 'Your name', 'email' => 'you@example.com']];
        file_put_contents($file, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }
}

/**
 * Read the options, ask for the missing ones on a terminal, run.
 *
 * @param string[] $argv
 * @return int exit code
 */
function main(array $argv): int {
    $options = getopt('', ['component:', 'name:', 'package:', 'dir:']) ?: [];
    $dir = (string) ($options['dir'] ?? dirname(__DIR__));
    $interactive = function_exists('stream_isatty') && stream_isatty(STDIN);

    if (!isset($options['component']) && !$interactive) {
        fwrite(STDOUT, "bin/init.php: no terminal and no --component, so nothing was changed. Run `composer init-plugin` on a terminal, "
            . "or php bin/init.php --component=local_myplugin --name=\"My plugin\".\n");

        return 0;
    }
    $ask = static function (string $question, string $default = '') use ($interactive): string {
        if (!$interactive) {
            return $default;
        }
        fwrite(STDOUT, $question . ($default !== '' ? " [{$default}]" : '') . ': ');
        $answer = trim((string) fgets(STDIN));

        return $answer === '' ? $default : $answer;
    };

    $component = (string) ($options['component'] ?? $ask('Component (local_<name>)'));
    $short = (string) preg_replace('/^local_/', '', $component);
    $name = (string) ($options['name'] ?? $ask('Display name', ucfirst(str_replace('_', ' ', $short))));
    $package = (string) ($options['package'] ?? $ask('Composer package', 'acme/moodle-' . $component));

    try {
        foreach (initializer::run($dir, $component, $name, $package) as $line) {
            fwrite(STDOUT, "- {$line}\n");
        }
    } catch (\InvalidArgumentException $exception) {
        fwrite(STDERR, 'bin/init.php: ' . $exception->getMessage() . "\n");

        return 1;
    }
    fwrite(STDOUT, "Done: {$component} in {$dir}. Next: cd ui && npm ci && npm run build, then put the directory at local/{$short} and run the Moodle upgrade.\n");

    return 0;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    exit(main($argv));
}
