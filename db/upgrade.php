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
 * Upgrade steps of local_middagboilerplate.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin from an older version.
 *
 * @param int $oldversion version the site has installed
 * @return bool
 */
function xmldb_local_middagboilerplate_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026120601) {
        // 0.3.0 added the Messenger failure table to install.xml; a site that
        // installed 0.2.0 or earlier never ran it. The definition is read from
        // install.xml, so the two cannot drift.
        if (!$dbman->table_exists('local_middagboilerplate_failed')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_middagboilerplate_failed');
        }

        upgrade_plugin_savepoint(true, 2026120601, 'local', 'middagboilerplate');
    }

    if ($oldversion < 2026120800) {
        // middag-io/moodle 2.0.0-rc.21 reads only the failed messages whose
        // delay is over: the failure table gains availableat and its index.
        // Rows already kept get 0 and stay available.
        $table = new xmldb_table('local_middagboilerplate_failed');
        $field = new xmldb_field('availableat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat']);

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026120800, 'local', 'middagboilerplate');
    }

    return true;
}
