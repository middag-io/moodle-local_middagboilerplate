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

use local_middagboilerplate\app\Bootstrap;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/middagboilerplate/db/upgrade.php');
require_once($CFG->libdir . '/upgradelib.php');

/**
 * The upgrade from 0.2.0 creates the Messenger failure table from install.xml,
 * and the upgrade from 2.0.0-rc.1 adds its availableat column and index.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::xmldb_local_middagboilerplate_upgrade
 */
final class upgrade_test extends \advanced_testcase {
    /** Version of the 0.2.0 release, which had no failure table. */
    private const VERSION_0_2_0 = 2026112300;

    /** Version of the 2.0.0-rc.1 release, whose failure table had no availableat. */
    private const VERSION_2_0_0_RC_1 = 2026120700;

    public function test_upgrade_from_0_2_0_creates_the_failure_table(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $dbman->drop_table(new \xmldb_table(Bootstrap::FAILURE_TABLE));
        set_config('version', self::VERSION_0_2_0, Bootstrap::COMPONENT);
        $this->assertFalse($dbman->table_exists(Bootstrap::FAILURE_TABLE));

        $this->assertTrue(xmldb_local_middagboilerplate_upgrade(self::VERSION_0_2_0));

        $this->assertTrue($dbman->table_exists(Bootstrap::FAILURE_TABLE));
        $columns = array_keys($DB->get_columns(Bootstrap::FAILURE_TABLE));
        sort($columns);
        $this->assertSame(['availableat', 'body', 'headers', 'id', 'timecreated', 'transport'], $columns);
        $this->assertSame('2026120800', (string) get_config(Bootstrap::COMPONENT, 'version'));
    }

    public function test_upgrade_keeps_an_existing_failure_table(): void {
        global $DB;
        $this->resetAfterTest();
        $DB->insert_record(Bootstrap::FAILURE_TABLE, (object) ['body' => '{}', 'headers' => '{}', 'transport' => 'async', 'timecreated' => 1]);
        set_config('version', self::VERSION_0_2_0, Bootstrap::COMPONENT);

        $this->assertTrue(xmldb_local_middagboilerplate_upgrade(self::VERSION_0_2_0));

        $this->assertSame(1, $DB->count_records(Bootstrap::FAILURE_TABLE));
    }

    public function test_upgrade_from_2_0_0_rc_1_adds_availableat_and_keeps_the_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $table = new \xmldb_table(Bootstrap::FAILURE_TABLE);
        $dbman->drop_index($table, new \xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat']));
        $dbman->drop_field($table, new \xmldb_field('availableat'));
        $this->assertArrayNotHasKey('availableat', $DB->get_columns(Bootstrap::FAILURE_TABLE));
        $DB->insert_record(Bootstrap::FAILURE_TABLE, (object) ['body' => '{}', 'headers' => '{}', 'transport' => 'async', 'timecreated' => 1]);
        set_config('version', self::VERSION_2_0_0_RC_1, Bootstrap::COMPONENT);

        $this->assertTrue(xmldb_local_middagboilerplate_upgrade(self::VERSION_2_0_0_RC_1));

        $this->assertArrayHasKey('availableat', $DB->get_columns(Bootstrap::FAILURE_TABLE));
        $this->assertTrue($dbman->index_exists($table, new \xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat'])));
        $rows = array_values($DB->get_records(Bootstrap::FAILURE_TABLE));
        $this->assertCount(1, $rows);
        $this->assertSame('0', (string) $rows[0]->availableat, 'a row kept before the upgrade is available at once');
        $this->assertSame('2026120800', (string) get_config(Bootstrap::COMPONENT, 'version'));
    }
}
