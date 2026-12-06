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


namespace local_middagboilerplate\privacy;

use core\context;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;

/**
 * Personal data of the Messenger failure table.
 *
 * A row keeps the encoded envelope of a message the worker could not deliver.
 * The user it was sent for is the user context stamp the serializer writes
 * into the headers; a row without that stamp belongs to no user and is
 * removed only with the whole system context. The rows are read from the
 * headers as stored, not decoded into messages, so a row whose message class
 * no longer exists is still found and deleted.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class failed_message_repository implements PrivacyRepositoryInterface {
    /** Header of the user context stamp, as the framework's command serializer writes it. */
    public const USER_HEADER = 'X-Message-Stamp-user-context';

    /**
     * @param string $table the failure table of db/install.xml
     */
    public function __construct(
        /** @var string the failure table of db/install.xml */
        private readonly string $table,
    ) {
    }

    public function addContextsForUserid(int $userid, contextlist $contextlist): void {
        if ($this->rows_of([$userid]) !== []) {
            $contextlist->add_system_context();
        }
    }

    public function exportUserData(approved_contextlist $contextlist): void {
        if (!self::has_system_context($contextlist->get_contexts())) {
            return;
        }
        $messages = [];
        global $DB;
        $ids = array_map(static fn (\stdClass $row): int => (int) $row->id, $this->rows_of([(int) $contextlist->get_user()->id]));
        $rows = $ids === [] ? [] : $DB->get_records_list($this->table, 'id', $ids, 'id ASC');
        foreach ($rows as $row) {
            $messages[] = (object) [
                'transport' => $row->transport,
                'timecreated' => transform::datetime((int) $row->timecreated),
                'body' => $row->body,
                'headers' => $row->headers,
            ];
        }
        if ($messages === []) {
            return;
        }

        writer::with_context(\context_system::instance())->export_data(
            [get_string('privacy:path:failed', 'local_middagboilerplate')],
            (object) ['messages' => $messages],
        );
    }

    public function deleteDataForAllUsersInContext(context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->delete_records($this->table);
        }
    }

    public function deleteDataForUser(approved_contextlist $contextlist): void {
        if (self::has_system_context($contextlist->get_contexts())) {
            $this->delete_rows($this->rows_of([(int) $contextlist->get_user()->id]));
        }
    }

    public function addUsersInContext(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        $users = [];
        $this->each_row(static function (\stdClass $row) use (&$users): void {
            $user = self::user_of((string) $row->headers);
            if ($user !== null) {
                $users[$user] = $user;
            }
        });
        $userlist->add_users(array_values($users));
    }

    public function deleteDataForUsers(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel == CONTEXT_SYSTEM) {
            $this->delete_rows($this->rows_of(array_map('intval', $userlist->get_userids())));
        }
    }

    /**
     * The user a row was sent for: the last user context stamp of its headers.
     *
     * @param string $headers the JSON headers column
     * @return int|null the user id, or null for a row without a user
     */
    public static function user_of(string $headers): ?int {
        $decoded = json_decode($headers, true);
        $stamps = is_array($decoded) && is_string($decoded[self::USER_HEADER] ?? null)
            ? json_decode($decoded[self::USER_HEADER], true)
            : null;
        if (!is_array($stamps) || $stamps === []) {
            return null;
        }
        $last = end($stamps);
        $id = is_array($last) ? ($last['userId'] ?? null) : null;

        return match (true) {
            is_int($id) && $id > 0 => $id,
            is_string($id) && preg_match('/^[1-9][0-9]*$/', $id) === 1 && (string) (int) $id === $id => (int) $id,
            default => null,
        };
    }

    /**
     * The ids of the rows sent for one of the users.
     *
     * @param int[] $userids
     * @return \stdClass[] rows with id and headers only
     */
    private function rows_of(array $userids): array {
        $rows = [];
        $this->each_row(static function (\stdClass $row) use (&$rows, $userids): void {
            if (in_array(self::user_of((string) $row->headers), $userids, true)) {
                $rows[] = $row;
            }
        });

        return $rows;
    }

    /**
     * Walk the table one row at a time, reading only the id and the headers;
     * the body is read for the rows an export needs.
     *
     * @param callable(\stdClass): void $visit
     * @return void
     */
    private function each_row(callable $visit): void {
        global $DB;
        $records = $DB->get_recordset($this->table, null, 'id ASC', 'id, headers');
        try {
            foreach ($records as $row) {
                $visit($row);
            }
        } finally {
            $records->close();
        }
    }

    /**
     * Delete rows by id.
     *
     * @param \stdClass[] $rows
     * @return void
     */
    private function delete_rows(array $rows): void {
        global $DB;
        if ($rows !== []) {
            $DB->delete_records_list($this->table, 'id', array_map(static fn (\stdClass $row): int => (int) $row->id, $rows));
        }
    }

    /**
     * Whether the system context is among the approved contexts.
     *
     * @param \context[] $contexts
     * @return bool
     */
    private static function has_system_context(array $contexts): bool {
        foreach ($contexts as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                return true;
            }
        }

        return false;
    }
}
