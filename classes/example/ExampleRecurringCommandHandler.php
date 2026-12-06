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


namespace local_middagboilerplate\example;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Example: the handler of {@see ExampleRecurringCommand}.
 *
 * It keeps the time of its last run in the plugin's config; a real handler
 * does the plugin's periodic work instead.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[AsMessageHandler]
final class ExampleRecurringCommandHandler {
    /** Config key with the time of the last run. */
    public const LAST_RUN = 'example_recurring_lastrun';

    /**
     * Record the run.
     *
     * @param ExampleRecurringCommand $command
     * @return void
     */
    public function __invoke(ExampleRecurringCommand $command): void {
        set_config(self::LAST_RUN, time(), \local_middagboilerplate\app\Bootstrap::COMPONENT);
    }
}
