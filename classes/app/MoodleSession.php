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

namespace local_middagboilerplate\app;

use Middag\Framework\Http\Contract\SessionInterface;

/**
 * Framework session port backed by Moodle's own session ($SESSION).
 *
 * Moodle starts and owns the PHP session, so this adapter never touches it
 * directly: values live in one namespaced array on $SESSION, which is enough
 * for the framework FlashBag (flash messages and validation errors across a
 * redirect). The OSS adapter ships no session implementation.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class MoodleSession implements SessionInterface {
    /** Property on $SESSION holding this plugin's values. */
    private const BUCKET = 'local_middagboilerplate';

    public function start(): void {
        // Moodle has already started the session in config.php.
    }

    public function has(string $key): bool {
        return array_key_exists($key, $this->all());
    }

    public function get(string $key, mixed $default = null): mixed {
        return $this->all()[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void {
        $this->replace([...$this->all(), $key => $value]);
    }

    public function remove(string $key): void {
        $values = $this->all();
        unset($values[$key]);
        $this->replace($values);
    }

    public function clear(): void {
        $this->replace([]);
    }

    public function regenerate(bool $deleteOld = true): void {
        // Moodle rotates the session id itself on login and logout; a plugin
        // must not regenerate it behind Moodle's session manager.
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array {
        global $SESSION;

        $values = $SESSION->{self::BUCKET} ?? [];

        return is_array($values) ? $values : [];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function replace(array $values): void {
        global $SESSION;

        $SESSION->{self::BUCKET} = $values;
    }
}
