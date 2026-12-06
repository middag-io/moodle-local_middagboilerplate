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

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * Example: a command that runs on a schedule.
 *
 * `#[RecurringCommand]` declares the schedule once. db/tasks.php projects it
 * into Moodle's scheduled task row with `ScheduledTaskProjection::row()`, so
 * the cron fields come from this attribute and nowhere else, and
 * {@see \local_middagboilerplate\task\example_recurring_task} dispatches it on
 * the default bus when Moodle's cron runs the task. Only what Moodle's cron
 * can express is accepted: five cron fields, no `every:`, time zone or jitter.
 *
 * Delete it, its handler, the task and the row of db/tasks.php when the plugin
 * has no scheduled work.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RecurringCommand(cron: '17 3 * * *')]
final readonly class ExampleRecurringCommand implements CommandInterface {
    /**
     * The payload: none.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array {
        return [];
    }

    /**
     * Rebuild the command.
     *
     * @param array<string, mixed> $payload
     * @return static
     */
    public static function fromPayload(array $payload): static {
        return new self();
    }
}
