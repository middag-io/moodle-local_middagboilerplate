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
 * #[Table] fixtures of the schema test: a table the XML lacks, and the
 * widget table with one column changed only in the class.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_middagboilerplate\fixtures;

use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Key;
use Middag\Framework\Database\Attribute\Table;

/**
 * A #[Table] class with no table in install.xml.
 */
#[Table('local_middagboilerplate_ghost')]
#[Column('id', 'int', length: 10, notnull: true, sequence: true)]
#[Key('primary', ['id'], name: 'primary')]
final class ghost_table {
}

/**
 * The widget table with the name column shortened only in the class.
 */
#[Table('local_middagboilerplate_widget', comment: 'Example widgets for the middag boilerplate plugin')]
#[Column('id', 'int', length: 10, notnull: true, sequence: true)]
#[Column('name', 'char', length: 100, notnull: true, comment: 'Widget display name')]
#[Key('primary', ['id'], name: 'primary')]
final class drifted_widget {
}
