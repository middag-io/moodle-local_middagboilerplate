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
 * Example: the handler of {@see ExampleCommand}, run by cron through the queue.
 *
 * `#[AsMessageHandler]` is all the wiring: service discovery registers the
 * class and the framework's Messenger autoconfiguration tags it. To make the
 * run observable it counts its calls and keeps the last note and the id of the
 * user it ran as in the plugin's config; a real handler does the plugin's work
 * instead. The user is the one who queued the command: the adapter applies the
 * user context the envelope carries.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[AsMessageHandler]
final class ExampleCommandHandler {
    /** Config key with the number of handled commands. */
    public const COUNT = 'example_handled';

    /** Config key with the note of the last handled command. */
    public const NOTE = 'example_note';

    /** Config key with the id of the user the last command ran as. */
    public const USER = 'example_user';

    /**
     * Record the command.
     *
     * @param ExampleCommand $command
     * @return void
     */
    public function __invoke(ExampleCommand $command): void {
        $component = \local_middagboilerplate\app\Bootstrap::COMPONENT;
        set_config(self::COUNT, (int) get_config($component, self::COUNT) + 1, $component);
        set_config(self::NOTE, $command->note, $component);
        set_config(self::USER, (int) ($GLOBALS['USER']->id ?? 0), $component);
    }
}
