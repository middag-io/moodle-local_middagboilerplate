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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_middagboilerplate\app\Bootstrap;
use local_middagboilerplate\app\Kernel;

/**
 * The privacy provider finds, exports and deletes the failed messages of a user.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_middagboilerplate\privacy\provider
 * @covers     \local_middagboilerplate\privacy\failed_message_repository
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass user with two failed messages */
    private \stdClass $alice;

    /** @var \stdClass user with one failed message */
    private \stdClass $bob;

    /** @var \stdClass user with none */
    private \stdClass $carol;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();

        $this->alice = $this->getDataGenerator()->create_user();
        $this->bob = $this->getDataGenerator()->create_user();
        $this->carol = $this->getDataGenerator()->create_user();
        $this->failed($this->alice->id, 'alice-1');
        $this->failed((string) $this->alice->id, 'alice-2');
        $this->failed($this->bob->id, 'bob-1');
        $this->failed(null, 'nobody');
    }

    public function tearDown(): void {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function test_metadata_declares_the_failure_table(): void {
        $items = provider::get_metadata(new collection(Bootstrap::COMPONENT))->get_collection();

        $this->assertCount(1, $items);
        $this->assertSame(Bootstrap::FAILURE_TABLE, $items[0]->get_name());
        $this->assertSame(['body', 'headers', 'transport', 'timecreated'], array_keys($items[0]->get_privacy_fields()));
    }

    public function test_contexts_are_the_system_context_for_a_user_with_failed_messages(): void {
        $system = \context_system::instance();

        $this->assertSame([(int) $system->id], array_map('intval', provider::get_contexts_for_userid((int) $this->alice->id)->get_contextids()));
        $this->assertSame([], provider::get_contexts_for_userid((int) $this->carol->id)->get_contextids());
    }

    public function test_export_writes_only_the_users_messages(): void {
        $system = \context_system::instance();

        provider::export_user_data(new approved_contextlist($this->alice, Bootstrap::COMPONENT, [$system->id]));

        $data = writer::with_context($system)->get_data([get_string('privacy:path:failed', Bootstrap::COMPONENT)]);
        $bodies = array_map(static fn (\stdClass $message): string => $message->body, $data->messages);
        $this->assertSame(['{"note":"alice-1"}', '{"note":"alice-2"}'], $bodies);
    }

    public function test_delete_for_user_removes_only_that_users_messages(): void {
        $system = \context_system::instance();

        provider::delete_data_for_user(new approved_contextlist($this->alice, Bootstrap::COMPONENT, [$system->id]));

        $this->assertSame(['bob-1', 'nobody'], $this->notes());
    }

    public function test_users_in_context_and_delete_for_users(): void {
        $system = \context_system::instance();
        $userlist = new userlist($system, Bootstrap::COMPONENT);

        provider::get_users_in_context($userlist);
        $users = array_map('intval', $userlist->get_userids());
        sort($users);
        $expected = [(int) $this->alice->id, (int) $this->bob->id];
        sort($expected);
        $this->assertSame($expected, $users);

        provider::delete_data_for_users(new approved_userlist($system, Bootstrap::COMPONENT, [$this->bob->id]));
        $this->assertSame(['alice-1', 'alice-2', 'nobody'], $this->notes());
    }

    public function test_delete_for_all_users_empties_the_table_only_for_the_system_context(): void {
        $user = \context_user::instance($this->alice->id);

        provider::delete_data_for_all_users_in_context($user);
        $this->assertCount(4, $this->notes());

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame([], $this->notes());
    }

    public function test_a_row_written_by_the_failure_transport_is_found_for_its_user(): void {
        global $DB;
        $DB->delete_records(Bootstrap::FAILURE_TABLE);
        $this->setUser($this->carol);
        // As the worker writes it: the library's transport and the framework's serializer.
        $transport = new \Middag\Moodle\Bus\MoodleFailureTransport(Bootstrap::FAILURE_TABLE);
        $transport->send(new \Symfony\Component\Messenger\Envelope(
            new \local_middagboilerplate\example\ExampleCommand('real row'),
            [
                new \Middag\Framework\Bus\Context\UserContextStamp((int) $this->carol->id),
                new \Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp('async'),
            ],
        ));
        $system = \context_system::instance();

        $this->assertSame([(int) $system->id], array_map('intval', provider::get_contexts_for_userid((int) $this->carol->id)->get_contextids()));
        provider::export_user_data(new approved_contextlist($this->carol, Bootstrap::COMPONENT, [$system->id]));
        $data = writer::with_context($system)->get_data([get_string('privacy:path:failed', Bootstrap::COMPONENT)]);
        $this->assertSame('async', $data->messages[0]->transport);
        $this->assertStringContainsString('real row', $data->messages[0]->body);

        provider::delete_data_for_user(new approved_contextlist($this->carol, Bootstrap::COMPONENT, [$system->id]));
        $this->assertSame(0, $DB->count_records(Bootstrap::FAILURE_TABLE));
    }

    public function test_user_of_reads_the_last_user_context_stamp(): void {
        $this->assertSame(7, failed_message_repository::user_of(self::headers(7)));
        $this->assertSame(7, failed_message_repository::user_of(self::headers('7')));
        $this->assertNull(failed_message_repository::user_of(self::headers(null)));
        $this->assertNull(failed_message_repository::user_of(self::headers('07')));
        $this->assertNull(failed_message_repository::user_of(self::headers(0)));
        $this->assertNull(failed_message_repository::user_of(self::headers('99999999999999999999')));
        $this->assertNull(failed_message_repository::user_of('not json'));
    }

    /**
     * Insert a failed message for a user, as the failure transport writes it.
     *
     * @param int|string|null $userid
     * @param string $note
     * @return void
     */
    private function failed(int|string|null $userid, string $note): void {
        global $DB;
        $DB->insert_record(Bootstrap::FAILURE_TABLE, (object) [
            'body' => json_encode(['note' => $note]),
            'headers' => self::headers($userid),
            'transport' => 'async',
            'timecreated' => time(),
        ]);
    }

    /**
     * The headers column of a row whose message was sent for a user.
     *
     * @param int|string|null $userid
     * @return string
     */
    private static function headers(int|string|null $userid): string {
        $headers = ['type' => 'acme\\SomeCommand'];
        if ($userid !== null) {
            $headers[failed_message_repository::USER_HEADER] = json_encode([['userId' => $userid]]);
        }

        return json_encode($headers);
    }

    /**
     * The notes of the rows left, in id order.
     *
     * @return string[]
     */
    private function notes(): array {
        global $DB;

        return array_map(
            static fn (\stdClass $row): string => json_decode($row->body, true)['note'],
            array_values($DB->get_records(Bootstrap::FAILURE_TABLE, null, 'id ASC')),
        );
    }
}
