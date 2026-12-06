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
 * Scheduled tasks of local_middagboilerplate.
 *
 * Each row is projected from the #[RecurringCommand] of the task's command,
 * so the cron fields live on the command and nowhere else.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The projection comes from middag-io/moodle. Without vendor/ the plugin
// declares no task; the status check of lib.php reports the missing install.
if (!is_readable(__DIR__ . '/../vendor/autoload.php')) {
    return;
}
require_once(__DIR__ . '/../vendor/autoload.php');

$tasks = [
    \Middag\Moodle\Bus\ScheduledTaskProjection::row(\local_middagboilerplate\task\example_recurring_task::class),
];
