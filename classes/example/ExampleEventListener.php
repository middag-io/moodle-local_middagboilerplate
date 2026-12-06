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

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Example: a listener of {@see ExampleEvent}.
 *
 * `#[AsEventListener]` is all the wiring: service discovery registers the
 * class and the framework's dispatcher registrar tags it, with the event taken
 * from the type of `__invoke()`.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[AsEventListener]
final class ExampleEventListener {
    /**
     * Mark the event as received.
     *
     * @param ExampleEvent $event
     * @return void
     */
    public function __invoke(ExampleEvent $event): void {
        $event->receivedBy[] = self::class;
    }
}
