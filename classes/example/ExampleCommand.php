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

use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * Example: a command that goes through the queue.
 *
 * The composition root routes it to the `async` transport, whose DSN
 * (`moodle-adhoc://async`) stores it as a Moodle adhoc task of
 * {@see \local_middagboilerplate\task\example_queue_task}; cron runs that task,
 * which hands the envelope to {@see ExampleCommandHandler}. A command crosses
 * the queue as its payload, so it carries plain values only.
 *
 * Delete it, its handler, the queue task and the routing entry in
 * Bootstrap::definitions() when the plugin has no queued work.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final readonly class ExampleCommand implements CommandInterface {
    /**
     * @param string $note a value the handler records
     */
    public function __construct(
        /** @var string a value the handler records */
        public string $note,
    ) {
    }

    /**
     * The payload the queue stores.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array {
        return ['note' => $this->note];
    }

    /**
     * Rebuild the command from its payload.
     *
     * @param array<string, mixed> $payload
     * @return static
     */
    public static function fromPayload(array $payload): static {
        return new self((string) ($payload['note'] ?? ''));
    }
}
