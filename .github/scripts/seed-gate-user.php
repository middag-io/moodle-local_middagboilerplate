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
 * CI fixture: a user who is logged in but lacks the plugin's view capability.
 *
 * Usage: MOODLE_NOCAP_USER=... MOODLE_NOCAP_PASS=... php seed-gate-user.php /path/to/moodle/config.php
 *
 * The user gets a role, assigned in the system context, that prohibits
 * local/middagboilerplate:view, so the gate can check the 403 of a route
 * that requires it.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require($argv[1] ?? throw new InvalidArgumentException('Pass the path of Moodle config.php.'));
require_once($CFG->dirroot . '/user/lib.php');

$username = getenv('MOODLE_NOCAP_USER') ?: throw new InvalidArgumentException('Set MOODLE_NOCAP_USER.');
$password = getenv('MOODLE_NOCAP_PASS') ?: throw new InvalidArgumentException('Set MOODLE_NOCAP_PASS.');
$system = context_system::instance();
// A fixture, not plugin code: Moodle 5.3 reports a deprecation from user_create_user()
// through debugging(), which would trip the gate's PHP error check.
$CFG->debug = 0;

$userid = (int) $DB->get_field('user', 'id', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
if ($userid === 0) {
    $userid = user_create_user((object) [
        'username' => $username,
        'password' => $password,
        'firstname' => 'Gate',
        'lastname' => 'Without capability',
        'email' => $username . '@example.com',
        'auth' => 'manual',
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
    ]);
}

$roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'gatenocap']);
if ($roleid === 0) {
    $roleid = create_role('Gate: no boilerplate view', 'gatenocap', 'Prohibits local/middagboilerplate:view.');
    set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
}
assign_capability('local/middagboilerplate:view', CAP_PROHIBIT, $roleid, $system->id, true);
role_assign($roleid, $userid, $system->id);
accesslib_clear_all_caches(true);

if (has_capability('local/middagboilerplate:view', $system, $userid)) {
    fwrite(STDERR, "{$username} still holds local/middagboilerplate:view.\n");
    exit(1);
}

echo "{$username} exists without local/middagboilerplate:view.\n";
