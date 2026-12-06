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
 * Library functions for local_middagboilerplate.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Registers the Composer autoloader of the plugin; boots nothing.
require_once(__DIR__ . '/vendor/autoload.php');

/**
 * Status checks of the plugin: the library version check of its kernel.
 *
 * @return \core\check\check[]
 */
function local_middagboilerplate_status_checks(): array {
    return [new \Middag\Moodle\Runtime\MoodleLibraryVersionCheck(\local_middagboilerplate\app\Kernel::class)];
}
