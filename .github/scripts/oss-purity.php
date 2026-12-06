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
 * schema script names and on a script that runs a binary, a php file or a
 * `composer exec` binary that neither composer.lock nor the repository
 * provides. The namespace scan fails on a reference to a Middag\* namespace
 * outside the public list, in any letter case. The PHPUnit suite runs the
 * same class over fixtures.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_middagboilerplate\ci;

/**
 * The checks of the OSS purity step.
 */
final class oss_purity {
    /** The only middag-io/* Composer packages the boilerplate may depend on. */
    public const ALLOWED_PACKAGES = ['middag-io/framework', 'middag-io/moodle', 'middag-io/ui'];

    /** The only Middag\* namespaces plugin code may reference (PHP namespaces ignore case). */
    public const ALLOWED_NAMESPACES = ['Framework', 'Moodle', 'Ui'];

    /** Script names a schema generator would use; the boilerplate declares none. */
    public const FORBIDDEN_SCRIPTS = ['build:schema', 'check:schema'];

    /** Options of the php binary that take the next word as their value. */
    private const PHP_VALUE_OPTIONS = ['-d', '-c', '-z'];

    /** Options of the php binary that run inline code instead of a file. */
    private const PHP_CODE_OPTIONS = ['-r', '-R', '-B', '-E'];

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
     * Schema script names, and scripts that run code that neither a locked
     * package nor the repository provides.
     *
     * A script segment runs, by its first word: a binary, which a package of
     * the lock must provide (`bin`); `php` or `@php` with a file, which must be
     * a binary of a locked package (`vendor/bin/...`), a file of a locked
     * package (`vendor/<vendor>/<package>/...`) or a file of the repository;
     * `composer exec` with a binary, which a package of the lock must provide.
     * `@name` script references, `php -r` inline code and the other `composer`
     * commands run nothing from outside.
     *
     * @param array $json decoded composer.json
     * @param array|null $lock decoded composer.lock, null when there is none
     * @param string|null $root the repository directory, for files a script runs with php; null accepts none
     * @return string[] one line per violation
     */
    public static function script_violations(array $json, ?array $lock, ?string $root = null): array {
        $bins = [];
        $packages = [];
        foreach (['packages', 'packages-dev'] as $section) {
            foreach ($lock[$section] ?? [] as $package) {
                $packages[strtolower((string) ($package['name'] ?? ''))] = true;
                foreach ((array) ($package['bin'] ?? []) as $bin) {
                    $bins[basename((string) $bin)] = true;
                }
            }
        }

        $violations = [];
        foreach ($json['scripts'] ?? [] as $name => $commands) {
            if (in_array($name, self::FORBIDDEN_SCRIPTS, true)) {
                $violations[] = "script {$name}: a schema generator script is not allowed";
            }
            foreach ((array) $commands as $command) {
                if (str_contains((string) $command, '$(') || str_contains((string) $command, '`')) {
                    $violations[] = "script {$name}: uses command substitution, which the check cannot follow";
                    continue;
                }
                foreach (self::segments((string) $command) as $words) {
                    $problem = self::segment_problem($words, $bins, $packages, $root);
                    if ($problem !== null) {
                        $violations[] = "script {$name}: {$problem}";
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * References to a Middag\* namespace outside the allowlist, case ignored.
     *
     * @param string[] $files PHP files to scan
     * @return string[] one line per violation
     */
    public static function namespace_violations(array $files): array {
        $allowed = array_map('strtolower', self::ALLOWED_NAMESPACES);
        $violations = [];
        foreach ($files as $file) {
            $names = self::middag_namespaces((string) file_get_contents($file));
            foreach (array_unique($names) as $namespace) {
                if (!in_array(strtolower($namespace), $allowed, true)) {
                    $violations[] = basename($file) . ": references Middag\\{$namespace}, which is not a public middag-io namespace";
                }
            }
        }

        return $violations;
    }

    /**
     * The second segment of every name under Middag\ the source references,
     * read from PHP's tokens, so comments and whitespace inside a name or a
     * group use change nothing. In a group use (`use Middag\{A\B, function
     * C\d, const E\F};`) each item names its own first segment; the `function`
     * and `const` keywords are not names.
     *
     * @param string $source PHP source
     * @return string[] in order of appearance
     */
    public static function middag_namespaces(string $source): array {
        $nametokens = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
        $segments = static fn (string $name): array => explode('\\', ltrim($name, '\\'));
        $names = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || !in_array($token[0], $nametokens, true)) {
                continue;
            }
            $parts = $segments($token[1]);
            // A name split by a separator token: `Middag \ Acme` or `Middag\ {`.
            $next = $tokens[$i + 1] ?? null;
            if (is_array($next) && $next[0] === T_NS_SEPARATOR) {
                $after = $tokens[$i + 2] ?? null;
                if ($after === '{') {
                    if (strtolower($parts[0]) !== 'middag') {
                        continue;
                    }
                    if (count($parts) >= 2) {
                        $names[] = $parts[1];
                        continue;
                    }
                    // Group use under Middag\ itself: each item names its first segment.
                    for ($j = $i + 3, $start = true; $j < $count && $tokens[$j] !== '}'; $j++) {
                        $item = $tokens[$j];
                        if ($item === ',') {
                            $start = true;
                        } else if ($start && is_array($item) && in_array($item[0], [T_FUNCTION, T_CONST], true)) {
                            continue;
                        } else if ($start && is_array($item) && in_array($item[0], $nametokens, true)) {
                            $names[] = $segments($item[1])[0];
                            $start = false;
                        } else {
                            $start = false;
                        }
                    }
                    $i = $j;
                    continue;
                }
                if (is_array($after) && in_array($after[0], $nametokens, true) && count($parts) === 1) {
                    $parts = [$parts[0], ...$segments($after[1])];
                }
            }
            if (count($parts) >= 2 && strtolower($parts[0]) === 'middag') {
                $names[] = $parts[1];
            }
        }

        return $names;
    }

    /**
     * The plugin's PHP files: classes/, the entry points and db/.
     *
     * @param string $dir plugin directory
     * @return string[]
     */
    public static function plugin_files(string $dir): array {
        $files = [];
        if (is_dir($dir . '/classes')) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/classes', \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        foreach (['lib.php', 'index.php', 'ajax.php'] as $entry) {
            if (is_file($dir . '/' . $entry)) {
                $files[] = $dir . '/' . $entry;
            }
        }
        sort($files);

        return [...$files, ...(glob($dir . '/db/*.php') ?: [])];
    }

    /**
     * Every check over a plugin directory.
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

        return [
            ...self::composer_violations($json, $lock),
            ...self::script_violations($json, $lock, $dir),
            ...self::namespace_violations(self::plugin_files($dir)),
        ];
    }

    /**
     * Whether a package name is a middag-io package outside the allowlist.
     *
     * @param string $name
     * @return bool
     */
    private static function is_forbidden_package(string $name): bool {
        $name = strtolower(trim($name));

        return str_starts_with($name, 'middag-io/') && !in_array($name, self::ALLOWED_PACKAGES, true);
    }

    /**
     * What one shell segment runs that nothing provides, or null.
     *
     * @param string[] $words the words of the segment
     * @param array<string, true> $bins binaries of the locked packages
     * @param array<string, true> $packages names of the locked packages
     * @param string|null $root repository directory
     * @return string|null
     */
    private static function segment_problem(array $words, array $bins, array $packages, ?string $root): ?string {
        // Leading VAR=value assignments are not the program.
        while ($words !== [] && preg_match('/^[A-Za-z_][A-Za-z0-9_]*=/', $words[0]) === 1) {
            array_shift($words);
        }
        $program = array_shift($words) ?? '';
        if ($program === '') {
            return null;
        }
        $runner = match (true) {
            $program === '@php', basename($program) === 'php' => 'php',
            $program === '@composer', basename($program) === 'composer' => 'composer',
            str_starts_with($program, '@') => 'reference',
            default => 'binary',
        };

        if ($runner === 'php') {
            $file = self::php_file($words);
            if ($file === null || self::file_is_provided($file, $bins, $packages, $root)) {
                return null;
            }

            return "runs {$file} with php, which neither a package of composer.lock nor the repository provides";
        }
        if ($runner === 'composer') {
            if (($words[0] ?? '') !== 'exec') {
                return null;
            }
            $bin = self::first_argument(array_slice($words, 1));
            if ($bin === null || isset($bins[basename($bin)])) {
                return null;
            }

            return "runs {$bin} with composer exec, which no package of composer.lock provides";
        }
        if ($runner === 'binary' && !isset($bins[basename($program)])) {
            return 'runs ' . basename($program) . ', which no package of composer.lock provides';
        }

        return null;
    }

    /**
     * The file a php command line runs, or null for inline code or none.
     *
     * @param string[] $words the words after the php binary
     * @return string|null
     */
    private static function php_file(array $words): ?string {
        for ($i = 0; $i < count($words); $i++) {
            $word = $words[$i];
            if (in_array($word, self::PHP_CODE_OPTIONS, true)) {
                return null;
            }
            if ($word === '-f') {
                return $words[$i + 1] ?? null;
            }
            if (in_array($word, self::PHP_VALUE_OPTIONS, true)) {
                $i++;
                continue;
            }
            if ($word === '--' || str_starts_with($word, '-')) {
                continue;
            }

            return $word;
        }

        return null;
    }

    /**
     * The first word that is not an option.
     *
     * @param string[] $words
     * @return string|null
     */
    private static function first_argument(array $words): ?string {
        foreach ($words as $word) {
            if (!str_starts_with($word, '-')) {
                return $word;
            }
        }

        return null;
    }

    /**
     * Whether a file a script runs with php comes from the lock or the repository.
     *
     * @param string $file
     * @param array<string, true> $bins
     * @param array<string, true> $packages
     * @param string|null $root
     * @return bool
     */
    private static function file_is_provided(string $file, array $bins, array $packages, ?string $root): bool {
        $file = preg_replace('#^(\./)+#', '', $file) ?? $file;
        if (str_starts_with($file, 'vendor/bin/')) {
            return isset($bins[basename($file)]);
        }
        if (str_starts_with($file, 'vendor/')) {
            $parts = explode('/', $file);

            return count($parts) > 3 && isset($packages[strtolower($parts[1] . '/' . $parts[2])]);
        }
        if ($root === null || str_starts_with($file, '/') || str_contains($file, '..')) {
            return false;
        }

        return is_file($root . '/' . $file);
    }

    /**
     * The words of each shell segment of a command, split on `&&`, `||`, `;`,
     * `|`, `&` and line breaks outside quotes; quotes are removed from the words.
     *
     * @param string $command
     * @return list<list<string>>
     */
    private static function segments(string $command): array {
        $segments = [];
        $words = [];
        $word = null;
        $quote = null;
        $length = strlen($command);
        for ($i = 0; $i < $length; $i++) {
            $char = $command[$i];
            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                } else {
                    $word .= $char;
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
                $word ??= '';
                continue;
            }
            if ($char === "\n" || $char === "\r") {
                $char = ';';
            }
            if (ctype_space($char)) {
                if ($word !== null) {
                    $words[] = $word;
                    $word = null;
                }
                continue;
            }
            if ($char === ';' || $char === '|' || $char === '&') {
                if ($word !== null) {
                    $words[] = $word;
                    $word = null;
                }
                $segments[] = $words;
                $words = [];
                if (($char === '&' || $char === '|') && ($command[$i + 1] ?? '') === $char) {
                    $i++;
                }
                continue;
            }
            $word .= $char;
        }
        if ($word !== null) {
            $words[] = $word;
        }
        $segments[] = $words;

        return array_values(array_filter($segments, static fn (array $segment): bool => $segment !== []));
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
    echo "OSS purity: only " . implode(', ', oss_purity::ALLOWED_PACKAGES) . " among the middag-io packages and "
        . "their namespaces; no schema or unprovided script.\n";
}
