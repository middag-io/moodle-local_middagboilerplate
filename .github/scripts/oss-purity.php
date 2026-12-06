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
 * OSS purity check of the boilerplate, by allowlist.
 *
 * Usage: php .github/scripts/oss-purity.php [plugin directory]
 *
 * The composer scan reads composer.json and composer.lock and fails on any
 * middag-io/* package outside the public list. The script check fails on the
 * schema script names and on a script that runs a binary no package of
 * composer.lock provides. The PHPUnit suite runs the same class over fixtures.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_middagboilerplate\ci;

/**
 * The two checks of the OSS purity step.
 */
final class oss_purity {
    /** The only middag-io/* Composer packages the boilerplate may depend on. */
    public const ALLOWED_PACKAGES = ['middag-io/framework', 'middag-io/moodle', 'middag-io/ui'];

    /** Script names a schema generator would use; the boilerplate declares none. */
    public const FORBIDDEN_SCRIPTS = ['build:schema', 'check:schema'];

    /** Programs a Composer script may run without a package providing them. */
    public const HOST_PROGRAMS = ['php', 'composer'];

    /**
     * Middag packages outside the allowlist, in composer.json and composer.lock.
     *
     * @param array $json decoded composer.json
     * @param array|null $lock decoded composer.lock, null when there is none
     * @return string[] one line per violation
     */
    public static function composer_violations(array $json, ?array $lock): array {
        $violations = [];
        foreach (['require', 'require-dev'] as $section) {
            foreach (array_keys($json[$section] ?? []) as $name) {
                if (self::is_forbidden_package((string) $name)) {
                    $violations[] = "composer.json {$section}: {$name} is not a public middag-io package";
                }
            }
        }
        foreach (['packages', 'packages-dev'] as $section) {
            foreach ($lock[$section] ?? [] as $package) {
                $name = (string) ($package['name'] ?? '');
                if (self::is_forbidden_package($name)) {
                    $violations[] = "composer.lock {$section}: {$name} is not a public middag-io package";
                }
            }
        }

        return $violations;
    }

    /**
     * Schema script names, and scripts that run a binary no locked package provides.
     *
     * @param array $json decoded composer.json
     * @param array|null $lock decoded composer.lock, null when there is none
     * @return string[] one line per violation
     */
    public static function script_violations(array $json, ?array $lock): array {
        $provided = [];
        foreach (['packages', 'packages-dev'] as $section) {
            foreach ($lock[$section] ?? [] as $package) {
                foreach ((array) ($package['bin'] ?? []) as $bin) {
                    $provided[basename((string) $bin)] = true;
                }
            }
        }

        $violations = [];
        foreach ($json['scripts'] ?? [] as $name => $commands) {
            if (in_array($name, self::FORBIDDEN_SCRIPTS, true)) {
                $violations[] = "script {$name}: a schema generator script is not allowed";
            }
            foreach ((array) $commands as $command) {
                foreach (self::programs((string) $command) as $program) {
                    if (!isset($provided[$program])) {
                        $violations[] = "script {$name}: runs {$program}, which no package of composer.lock provides";
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Both checks over a plugin directory.
     *
     * @param string $dir plugin directory
     * @return string[] one line per violation
     */
    public static function check(string $dir): array {
        $json = self::read_json($dir . '/composer.json');
        if ($json === null) {
            return ["{$dir}/composer.json is missing or not valid JSON"];
        }
        $lock = is_file($dir . '/composer.lock') ? self::read_json($dir . '/composer.lock') : null;

        return [...self::composer_violations($json, $lock), ...self::script_violations($json, $lock)];
    }

    /**
     * Whether a package name is a middag-io package outside the allowlist.
     *
     * @param string $name
     * @return bool
     */
    private static function is_forbidden_package(string $name): bool {
        $name = strtolower($name);

        return str_starts_with($name, 'middag-io/') && !in_array($name, self::ALLOWED_PACKAGES, true);
    }

    /**
     * The programs a script command runs: the first word of each shell segment,
     * skipping Composer script references (`@name`) and the host programs.
     *
     * @param string $command
     * @return string[]
     */
    private static function programs(string $command): array {
        $programs = [];
        foreach (preg_split('/&&|\|\||[;|]/', $command) ?: [] as $segment) {
            $words = preg_split('/\s+/', trim($segment)) ?: [];
            // Leading VAR=value assignments are not the program.
            while ($words !== [] && preg_match('/^[A-Za-z_][A-Za-z0-9_]*=/', $words[0]) === 1) {
                array_shift($words);
            }
            $word = $words[0] ?? '';
            if ($word === '' || str_starts_with($word, '@') || in_array($word, self::HOST_PROGRAMS, true)) {
                continue;
            }
            $programs[] = basename($word);
        }

        return $programs;
    }

    /**
     * Decode a JSON file.
     *
     * @param string $file
     * @return array|null
     */
    private static function read_json(string $file): ?array {
        $raw = is_file($file) ? file_get_contents($file) : false;
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) ? $data : null;
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $dir = rtrim($argv[1] ?? (string) getcwd(), '/');
    if (!is_file($dir . '/composer.lock')) {
        fwrite(STDERR, "No composer.lock in {$dir}: run composer install first, so the lock is scanned too.\n");
        exit(1);
    }
    $violations = oss_purity::check($dir);
    foreach ($violations as $line) {
        echo "::error::OSS purity: {$line}\n";
    }
    if ($violations !== []) {
        exit(1);
    }
    echo "OSS purity: only " . implode(', ', oss_purity::ALLOWED_PACKAGES) . " among the middag-io packages; no schema or unprovided script.\n";
}
