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

// Moodle includes this file on every request. Without vendor/ (a checkout
// where `composer install` has not run) it registers no autoloader and the
// callbacks below fall back, so a missing install never stops the site.
if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    // Registers the Composer autoloader of the plugin; boots nothing.
    require_once(__DIR__ . '/vendor/autoload.php');
}

/**
 * Status checks of the plugin: the library version check of its kernel, or,
 * without the Composer dependencies, the check that tells the admin to install them.
 *
 * @return \core\check\check[]
 */
function local_middagboilerplate_status_checks(): array {
    if (!class_exists(\Middag\Moodle\Runtime\MoodleLibraryVersionCheck::class)) {
        return [new \local_middagboilerplate\check\dependencies(__DIR__ . '/vendor/autoload.php')];
    }

    return [new \Middag\Moodle\Runtime\MoodleLibraryVersionCheck(\local_middagboilerplate\app\Kernel::class)];
}
