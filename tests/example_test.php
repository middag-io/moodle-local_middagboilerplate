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
use local_middagboilerplate\app\HomeController;
use local_middagboilerplate\app\Kernel;
use local_middagboilerplate\example\ExampleCommand;
use local_middagboilerplate\example\ExampleCommandHandler;
use local_middagboilerplate\example\ExampleEvent;
use local_middagboilerplate\example\ExampleEventListener;
use local_middagboilerplate\example\ExampleRecurringCommand;
use local_middagboilerplate\example\ExampleRecurringCommandHandler;
use local_middagboilerplate\task\example_queue_task;
use local_middagboilerplate\task\example_recurring_task;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;

defined('MOODLE_INTERNAL') || die();

/**
 * The minimal examples: an event listener, a queued command and a recurring command.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_middagboilerplate\example\ExampleEventListener
 * @covers     \local_middagboilerplate\example\ExampleCommandHandler
 * @covers     \local_middagboilerplate\example\ExampleRecurringCommandHandler
 * @covers     \local_middagboilerplate\task\example_queue_task
 * @covers     \local_middagboilerplate\task\example_recurring_task
 */
final class example_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();
    }

    protected function tearDown(): void {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function test_listener_receives_the_event_dispatched_by_the_kernel(): void {
        $event = Kernel::dispatch(new ExampleEvent('boilerplate'));

        $this->assertInstanceOf(ExampleEvent::class, $event);
        $this->assertSame([ExampleEventListener::class], $event->receivedBy);
    }

    public function test_queued_command_runs_once_through_the_adhoc_task(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        Kernel::get('messenger.bus.default')->dispatch(new ExampleCommand('from the test'), HomeController::queue_stamps());

        // Queued, not handled: the bus routed the command to the adhoc transport,
        // as a task owned by the user who queued it.
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(example_queue_task::class));
        $this->assertSame([(int) $user->id], array_map('intval', $DB->get_fieldset_select(
            'task_adhoc', 'userid', 'classname = ?', ['\\' . example_queue_task::class],
        )));
        $this->assertSame(0, (int) get_config(Bootstrap::COMPONENT, ExampleCommandHandler::COUNT));

        $this->runAdhocTasks(example_queue_task::class);

        $this->assertSame(1, (int) get_config(Bootstrap::COMPONENT, ExampleCommandHandler::COUNT));
        $this->assertSame('from the test', get_config(Bootstrap::COMPONENT, ExampleCommandHandler::NOTE));
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(example_queue_task::class));
        // The bus and the worker log the message at info, which Moodle's logger
        // reports through debugging() on a developer site.
        $this->resetDebugging();
    }

    public function test_tasks_file_projects_the_recurring_command(): void {
        $tasks = [];
        include(__DIR__ . '/../db/tasks.php');

        $this->assertSame([[
            'classname' => example_recurring_task::class,
            'blocking' => 0,
            'minute' => '17',
            'hour' => '3',
            'day' => '*',
            'month' => '*',
            'dayofweek' => '*',
            'disabled' => 0,
        ]], $tasks);

        // Every recurring command of the catalog has its row, and no other.
        $catalog = Kernel::get(RecurringCommandCatalog::class);
        $commands = array_map(static fn (RecurringCommandDeclaration $d): string => $d->commandClass, $catalog->all());
        $rows = array_map(static fn (array $row): string => $row['classname']::commandClass(), $tasks);
        $this->assertSame([ExampleRecurringCommand::class], $commands);
        $this->assertSame($commands, $rows);
    }

    public function test_scheduled_task_is_registered_and_dispatches_its_command(): void {
        $classes = array_map(
            static fn (\core\task\scheduled_task $task): string => ltrim(get_class($task), '\\'),
            \core\task\manager::get_all_scheduled_tasks(),
        );
        $this->assertContains(example_recurring_task::class, $classes);

        $this->assertFalse(get_config(Bootstrap::COMPONENT, ExampleRecurringCommandHandler::LAST_RUN));
        (new example_recurring_task())->execute();
        $this->assertNotEmpty(get_config(Bootstrap::COMPONENT, ExampleRecurringCommandHandler::LAST_RUN));
        // The bus logs the handled message at info, through debugging().
        $this->resetDebugging();
    }
}
