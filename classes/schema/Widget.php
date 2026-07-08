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

namespace local_middagboilerplate\schema;

use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Key;
use Middag\Framework\Database\Attribute\Table;

/**
 * Example table authored as a typed schema descriptor.
 *
 * `composer build:schema` reflects this class (and any sibling `#[Table]`
 * class under classes/schema/) into db/install.xml via the middag-io dev-tools
 * — no hand-edited XMLDB. This is the whole point of the boilerplate: a plugin
 * declares its tables as typed classes and the install.xml is generated.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Table('local_middagboilerplate_widget', comment: 'Example widgets for the middag boilerplate plugin')]
#[Column('id', 'int', length: 10, notnull: true, sequence: true)]
#[Column('name', 'char', length: 255, notnull: true, comment: 'Widget display name')]
#[Column('config', 'text', notnull: false, comment: 'Serialized widget configuration')]
#[Column('enabled', 'int', length: 1, notnull: true, default: '1', comment: 'Whether the widget is enabled')]
#[Column('timecreated', 'int', length: 10, notnull: true, default: '0', comment: 'Creation timestamp')]
#[Column('timemodified', 'int', length: 10, notnull: true, default: '0', comment: 'Last modification timestamp')]
#[Key('primary', ['id'], name: 'primary')]
#[Index('name', ['name'])]
final class Widget {}
