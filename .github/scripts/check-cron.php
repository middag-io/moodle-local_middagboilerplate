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
 * CI check of the queue and schedule examples around a real cron run.
 *
 * Usage: php check-cron.php /path/to/moodle/config.php queued|ran
 *
 * - queued: after the render gate posted to the queue route once, exactly one
 *   adhoc task of the example queue task waits, its envelope carries the
 *   user who queued it, and its handler has not run;
 *   the scheduled task projected from #[RecurringCommand] is registered.
 * - ran: after admin/cli/adhoc_task.php, the handler ran exactly once, with the
 *   note the page sent, as the user who queued it, and no adhoc task of the
 *   example is left.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require($argv[1] ?? throw new InvalidArgumentException('Pass the path of Moodle config.php.'));
$phase = $argv[2] ?? throw new InvalidArgumentException('Pass the phase: queued or ran.');

$component = 'local_middagboilerplate';
$taskclass = '\\local_middagboilerplate\\task\\example_queue_task';
$failures = [];

$waiting = count(\core\task\manager::get_adhoc_tasks($taskclass));
$handled = (int) get_config($component, 'example_handled');

$scheduled = array_map(
    static fn (\core\task\scheduled_task $task): string => '\\' . ltrim(get_class($task), '\\'),
    \core\task\manager::get_all_scheduled_tasks(),
);
if (!in_array('\\local_middagboilerplate\\task\\example_recurring_task', $scheduled, true)) {
    $failures[] = 'the projected scheduled task is not in get_all_scheduled_tasks()';
}

if ($phase === 'queued') {
    if ($waiting !== 1) {
        $failures[] = "expected 1 queued adhoc task of the example, found {$waiting}";
    }
    // The user who queued the command travels in the envelope as its
    // UserContextStamp; the task row carries no user.
    class_exists(\local_middagboilerplate\app\Kernel::class); // Loads the plugin's vendor/autoload.php.
    $serializer = new \Middag\Framework\Bus\Command\CommandSerializer();
    $owners = [];
    foreach ($DB->get_records('task_adhoc', ['classname' => $taskclass]) as $row) {
        $data = json_decode((string) $row->customdata, true);
        $envelope = $serializer->decode(['body' => $data['body'] ?? null, 'headers' => $data['headers'] ?? null]);
        $stamp = $envelope->last(\Middag\Framework\Bus\Context\UserContextStamp::class);
        $owners[] = $stamp instanceof \Middag\Framework\Bus\Context\UserContextStamp ? (int) $stamp->getUserId() : null;
    }
    $admin = (int) $DB->get_field('user', 'id', ['username' => getenv('MOODLE_ADMIN_USER') ?: 'admin']);
    if ($owners !== [$admin]) {
        $failures[] = 'the envelope of the queued task does not carry the user who queued it';
    }
    if ($handled !== 0) {
        $failures[] = "the handler ran {$handled} time(s) before cron";
    }
} else if ($phase === 'ran') {
    if ($waiting !== 0) {
        $failures[] = "{$waiting} adhoc task(s) of the example left after cron";
    }
    if ($handled !== 1) {
        $failures[] = "expected the handler to run once, it ran {$handled} time(s)";
    }
    $ranas = (int) get_config($component, 'example_user');
    $admin = (int) $DB->get_field('user', 'id', ['username' => getenv('MOODLE_ADMIN_USER') ?: 'admin']);
    if ($ranas !== $admin) {
        $failures[] = "the handler ran as user {$ranas}, not as the admin who queued it";
    }
    $note = (string) get_config($component, 'example_note');
    if ($note !== 'queued from the boilerplate page') {
        $failures[] = "the handler recorded the note \"{$note}\"";
    }
} else {
    throw new InvalidArgumentException("Unknown phase {$phase}.");
}

foreach ($failures as $failure) {
    echo "::error::Cron check ({$phase}): {$failure}\n";
}
if ($failures !== []) {
    exit(1);
}

echo "Cron check ({$phase}): {$waiting} queued, handler ran {$handled} time(s), the projected scheduled task is registered.\n";
