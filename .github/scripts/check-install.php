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
 * CI check: the plugin is installed and db/install.xml created its tables.
 *
 * Usage: php check-install.php /path/to/moodle/config.php
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require($argv[1] ?? throw new InvalidArgumentException('Pass the path of Moodle config.php.'));

$version = get_config('local_middagboilerplate', 'version');
if (!$version) {
    fwrite(STDERR, "local_middagboilerplate is not installed.\n");
    exit(1);
}
foreach (['local_middagboilerplate_widget', 'local_middagboilerplate_failed'] as $table) {
    if (!$DB->get_manager()->table_exists($table)) {
        fwrite(STDERR, "Table {$table} (db/install.xml) is missing.\n");
        exit(1);
    }
}

// The render gate checks the plugin under Boost, the theme most sites run and
// the one whose CSS the UI's isolation is written against. A fresh install
// defaults to it; fail loudly if that default ever changes, so the screenshots
// never silently move to another theme.
$theme = (string) get_config('core', 'theme');
if ($theme !== 'boost') {
    fwrite(STDERR, "The render gate expects the Boost theme; this site uses '{$theme}'.\n");
    exit(1);
}

// Proves the CI error log is wired: the gate's last step looks for this line.
error_log('render-gate-marker: PHP error log is wired');

echo "local_middagboilerplate {$version} installed under {$theme}; its tables exist.\n";
