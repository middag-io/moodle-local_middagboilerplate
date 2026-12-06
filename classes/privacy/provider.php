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

// Registers the Composer autoloader of the plugin: Moodle's privacy manager
// loads this class without lib.php. get_metadata() needs nothing from vendor/.
if (is_readable(__DIR__ . '/../../vendor/autoload.php')) {
    require_once(__DIR__ . '/../../vendor/autoload.php');
}

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use local_middagboilerplate\app\Bootstrap;
use local_middagboilerplate\app\Kernel;
use Middag\Moodle\Privacy\PrivacyProvider;

/**
 * Privacy provider of local_middagboilerplate.
 *
 * The plugin stores personal data in one place: the Messenger failure table,
 * whose rows keep the body and the headers of a message the worker could not
 * deliver, and with them the user the message was sent for. The metadata
 * declares that table; the request methods hand the plugin's own Kernel to the
 * library's delegate, which calls the repository the composition root binds
 * ({@see failed_message_repository}).
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * The failure table and its columns. Moodle asks for metadata on pages
     * that boot no kernel, so this method reads no service.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(Bootstrap::FAILURE_TABLE, [
            'body' => 'privacy:metadata:failed:body',
            'headers' => 'privacy:metadata:failed:headers',
            'transport' => 'privacy:metadata:failed:transport',
            'timecreated' => 'privacy:metadata:failed:timecreated',
        ], 'privacy:metadata:failed');

        return $collection;
    }

    /**
     * The system context, when a failed message was sent for the user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        self::require_library();
        return PrivacyProvider::get_contexts_for_userid(Kernel::class, $userid);
    }

    /**
     * Export the user's failed messages.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        self::require_library();
        PrivacyProvider::export_user_data(Kernel::class, $contextlist);
    }

    /**
     * Delete every failed message, for the system context.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        self::require_library();
        PrivacyProvider::delete_data_for_all_users_in_context(Kernel::class, $context);
    }

    /**
     * Delete the user's failed messages.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        self::require_library();
        PrivacyProvider::delete_data_for_user(Kernel::class, $contextlist);
    }

    /**
     * The users with a failed message, for the system context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        self::require_library();
        PrivacyProvider::get_users_in_context(Kernel::class, $userlist);
    }

    /**
     * Delete the failed messages of the listed users.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::require_library();
        PrivacyProvider::delete_data_for_users(Kernel::class, $userlist);
    }

    /**
     * Refuse a privacy request when the Composer dependencies are missing.
     *
     * Moodle's privacy manager walks every component, so a missing library
     * class would fail every export and deletion of the site with a bare
     * error. This one says what to do, and a deletion is never skipped
     * silently.
     *
     * @param string $class the library class the request needs
     * @return void
     * @throws \moodle_exception
     */
    public static function require_library(string $class = PrivacyProvider::class): void {
        if (!class_exists($class)) {
            throw new \moodle_exception('privacy:nodependencies', 'local_middagboilerplate');
        }
    }
}
