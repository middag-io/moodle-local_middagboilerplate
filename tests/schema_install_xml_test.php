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
use Middag\Framework\Database\Attribute\Table;
use Middag\Framework\Database\Schema\SchemaAttributeReader;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/xmldb/xmldb_file.php');
require_once(__DIR__ . '/fixtures/schema_fixtures.php');

/**
 * The #[Table] descriptors under classes/schema/ equal db/install.xml.
 *
 * db/install.xml is edited with Moodle's XMLDB editor; this test is what keeps
 * the typed descriptors and the XML equal. Compared per column: name, type,
 * length, decimals, not-null, sequence, default and comment; per key: name,
 * type, fields and the referenced table and fields; per index: name, unique
 * and fields. Skipped fields: none.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class schema_install_xml_test extends \advanced_testcase {
    /** Tables of install.xml with no #[Table] class: the Messenger failure table only. */
    private const TABLES_WITHOUT_CLASS = [Bootstrap::FAILURE_TABLE];

    public function test_every_table_class_matches_install_xml(): void {
        $classes = self::table_classes();
        $this->assertNotEmpty($classes);

        $this->assertSame([], self::differences($classes, self::xml_tables()));
    }

    public function test_install_xml_has_no_table_without_a_class(): void {
        $described = [];
        foreach (self::table_classes() as $class) {
            $described[] = (new SchemaAttributeReader())->read($class)['name'];
        }

        $orphans = array_diff(array_keys(self::xml_tables()), $described, self::TABLES_WITHOUT_CLASS);
        $this->assertSame([], array_values($orphans));
        $this->assertArrayHasKey(Bootstrap::FAILURE_TABLE, self::xml_tables());

        // A table of the XML without a class is reported.
        $this->assertContains(
            'install.xml table local_middagboilerplate_widget has no #[Table] class',
            self::differences([], self::xml_tables()),
        );
    }

    public function test_mismatch_is_reported_for_a_class_missing_from_xml(): void {
        $differences = self::differences(
            [...self::table_classes(), fixtures\ghost_table::class, fixtures\drifted_widget::class],
            self::xml_tables(),
        );

        $this->assertContains('#[Table] local_middagboilerplate_ghost (' . fixtures\ghost_table::class . ') is not in install.xml', $differences);
        $this->assertContains(
            'local_middagboilerplate_widget.name: length 100 in the class, 255 in install.xml',
            $differences,
        );
    }

    /**
     * Every class under classes/schema/ that carries #[Table].
     *
     * @return string[]
     */
    private static function table_classes(): array {
        $classes = [];
        foreach (glob(__DIR__ . '/../classes/schema/*.php') as $file) {
            $class = 'local_middagboilerplate\\schema\\' . basename($file, '.php');
            if (class_exists($class) && (new \ReflectionClass($class))->getAttributes(Table::class) !== []) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * The tables of db/install.xml, loaded by Moodle's XMLDB classes.
     *
     * @return array<string, \xmldb_table>
     */
    private static function xml_tables(): array {
        $file = new \xmldb_file(__DIR__ . '/../db/install.xml');
        if (!$file->loadXMLStructure()) {
            throw new \coding_exception('db/install.xml does not load in XMLDB.');
        }
        $tables = [];
        foreach ($file->getStructure()->getTables() as $table) {
            $tables[$table->getName()] = $table;
        }

        return $tables;
    }

    /**
     * Every difference between the descriptors of the classes and the XML.
     *
     * @param string[] $classes #[Table] classes
     * @param array<string, \xmldb_table> $tables tables of install.xml
     * @return string[]
     */
    private static function differences(array $classes, array $tables): array {
        $reader = new SchemaAttributeReader();
        $differences = [];
        $described = [];
        foreach ($classes as $class) {
            $descriptor = $reader->read($class);
            $name = $descriptor['name'];
            $described[$name] = true;
            if (!isset($tables[$name])) {
                $differences[] = "#[Table] {$name} ({$class}) is not in install.xml";
                continue;
            }
            $differences = [...$differences, ...self::table_differences($descriptor, $tables[$name])];
        }
        foreach (array_keys($tables) as $name) {
            if (!isset($described[$name]) && !in_array($name, self::TABLES_WITHOUT_CLASS, true)) {
                $differences[] = "install.xml table {$name} has no #[Table] class";
            }
        }

        return $differences;
    }

    /**
     * Differences of one table.
     *
     * @param array $descriptor the reader's descriptor
     * @param \xmldb_table $table
     * @return string[]
     */
    private static function table_differences(array $descriptor, \xmldb_table $table): array {
        $name = $descriptor['name'];
        $differences = self::compare("{$name}", 'comment', $descriptor['comment'] ?? null, self::text($table->getComment()));

        $class = [];
        foreach ($descriptor['columns'] as $column) {
            $class[$column['name']] = [
                'type' => $column['type'],
                'length' => isset($column['length']) ? (string) $column['length'] : null,
                'decimals' => isset($column['decimals']) ? (string) $column['decimals'] : null,
                'notnull' => (bool) $column['notnull'],
                'sequence' => (bool) $column['sequence'],
                'default' => isset($column['default']) ? (string) $column['default'] : null,
                'comment' => $column['comment'] ?? null,
            ];
        }
        $xml = [];
        foreach ($table->getFields() as $field) {
            $xml[$field->getName()] = [
                'type' => $field->getXMLDBTypeName($field->getType()),
                'length' => self::text($field->getLength()),
                'decimals' => self::text($field->getDecimals()),
                'notnull' => (bool) $field->getNotNull(),
                'sequence' => (bool) $field->getSequence(),
                'default' => self::text($field->getDefault()),
                'comment' => self::text($field->getComment()),
            ];
        }
        $differences = [...$differences, ...self::compare_sets("{$name} column", $class, $xml)];

        $class = [];
        foreach ($descriptor['keys'] as $key) {
            $class[$key['name']] = [
                'type' => $key['type'],
                'fields' => implode(',', $key['fields']),
                'reftable' => $key['reftable'] ?? null,
                'reffields' => isset($key['reffields']) ? implode(',', $key['reffields']) : null,
            ];
        }
        $xml = [];
        foreach ($table->getKeys() as $key) {
            $xml[$key->getName()] = [
                'type' => $key->getXMLDBKeyName($key->getType()),
                'fields' => implode(',', $key->getFields()),
                'reftable' => self::text($key->getRefTable()),
                'reffields' => $key->getRefFields() ? implode(',', $key->getRefFields()) : null,
            ];
        }
        $differences = [...$differences, ...self::compare_sets("{$name} key", $class, $xml)];

        $class = [];
        foreach ($descriptor['indexes'] as $index) {
            $class[$index['name']] = ['unique' => (bool) $index['unique'], 'fields' => implode(',', $index['fields'])];
        }
        $xml = [];
        foreach ($table->getIndexes() as $index) {
            $xml[$index->getName()] = ['unique' => (bool) $index->getUnique(), 'fields' => implode(',', $index->getFields())];
        }

        return [...$differences, ...self::compare_sets("{$name} index", $class, $xml)];
    }

    /**
     * Compare two maps of named parts, attribute by attribute.
     *
     * @param string $label
     * @param array<string, array<string, mixed>> $class
     * @param array<string, array<string, mixed>> $xml
     * @return string[]
     */
    private static function compare_sets(string $label, array $class, array $xml): array {
        $differences = [];
        foreach ($class as $name => $attributes) {
            if (!isset($xml[$name])) {
                $differences[] = "{$label} {$name} is in the class, not in install.xml";
                continue;
            }
            $table = strstr($label, ' ', true);
            foreach ($attributes as $attribute => $value) {
                $differences = [...$differences, ...self::compare("{$table}.{$name}", $attribute, $value, $xml[$name][$attribute])];
            }
        }
        foreach (array_diff(array_keys($xml), array_keys($class)) as $name) {
            $differences[] = "{$label} {$name} is in install.xml, not in the class";
        }

        return $differences;
    }

    /**
     * One attribute.
     *
     * @param string $where
     * @param string $attribute
     * @param mixed $class
     * @param mixed $xml
     * @return string[]
     */
    private static function compare(string $where, string $attribute, mixed $class, mixed $xml): array {
        if ($class === $xml) {
            return [];
        }

        return [sprintf('%s: %s %s in the class, %s in install.xml', $where, $attribute, self::show($class), self::show($xml))];
    }

    /**
     * A value as the messages show it.
     *
     * @param mixed $value
     * @return string
     */
    private static function show(mixed $value): string {
        return match (true) {
            $value === null => 'none',
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };
    }

    /**
     * An XMLDB value as a string, or null when it is empty.
     *
     * @param mixed $value
     * @return string|null
     */
    private static function text(mixed $value): ?string {
        return $value === null || $value === '' || $value === false ? null : (string) $value;
    }
}
