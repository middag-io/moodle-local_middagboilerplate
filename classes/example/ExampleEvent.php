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

/**
 * Example: an event the plugin dispatches through its own kernel.
 *
 * `Kernel::dispatch(new ExampleEvent(...))` sends it to the product's event
 * dispatcher, which calls every `#[AsEventListener]` for this class
 * ({@see ExampleEventListener}). The dispatcher lives in the plugin's
 * container: it does not reach Moodle's events or hooks, and another plugin's
 * listeners never see it.
 *
 * Delete it and its listener when the plugin dispatches no event of its own.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ExampleEvent {
    /** @var string[] the listeners that received the event, in call order */
    public array $receivedBy = [];

    /**
     * @param string $subject what the event is about
     */
    public function __construct(
        /** @var string what the event is about */
        public readonly string $subject,
    ) {
    }
}
