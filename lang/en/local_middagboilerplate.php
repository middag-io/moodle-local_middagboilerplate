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
 * English strings for local_middagboilerplate.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actionflash'] = 'Leave a flash message';
$string['actionflash_description'] = 'Posts to the flash route, which leaves a message in the session and redirects back.';
$string['actionflash_title'] = 'Flash round trip';
$string['actioninvalid'] = 'Submit an invalid form';
$string['actioninvalid_description'] = 'Posts to the invalid route, whose validation fails, so the kernel flashes the field errors and redirects back.';
$string['actioninvalid_title'] = 'Validation round trip';
$string['actionqueue'] = 'Queue the example command';
$string['actionqueue_description'] = 'Dispatches the example command to the queue; cron runs it as an adhoc task and its handler records the run.';
$string['actionqueue_title'] = 'Queue round trip';
$string['cachedef_app'] = 'Application cache of the MIDDAG boilerplate';
$string['checkdependencies'] = 'Composer dependencies of the MIDDAG boilerplate';
$string['checkdependencies_details'] = 'Run <code>composer install --no-dev</code> in local/middagboilerplate, then reload this page. Until then the plugin registers no callback and its pages do not load.';
$string['checkdependencies_missing'] = 'The Composer dependencies are not installed: vendor/autoload.php is missing.';
$string['checkdependencies_ok'] = 'The Composer dependencies are installed.';
$string['middagboilerplate:manage'] = 'Run the write actions of the MIDDAG boilerplate';
$string['middagboilerplate:view'] = 'View the MIDDAG boilerplate page';
$string['pagebody'] = 'This page is a PageContract built by middag-io/ui, sent as an Inertia response by middag-io/moodle and rendered by @middag-io/react. No proprietary code is involved.';
$string['pagesubtitle'] = 'Rendered with the OSS stack only';
$string['pagetitle'] = 'MIDDAG render gate';
$string['pluginname'] = 'MIDDAG boilerplate';
$string['privacy:metadata:failed'] = 'Messages the queue worker could not deliver, kept so an administrator can retry or remove them. A message keeps the user it was sent for.';
$string['privacy:metadata:failed:body'] = 'The encoded message, which may contain personal data the message carries.';
$string['privacy:metadata:failed:headers'] = 'The encoded message headers, including the id of the user the message was sent for.';
$string['privacy:metadata:failed:timecreated'] = 'The time the message failed.';
$string['privacy:metadata:failed:transport'] = 'The name of the queue the message came from.';
$string['privacy:nodependencies'] = 'The privacy request cannot run: the Composer dependencies of the MIDDAG boilerplate are not installed. Run composer install --no-dev in local/middagboilerplate and repeat the request.';
$string['privacy:path:failed'] = 'Failed messages';
$string['taskexamplerecurring'] = 'Example recurring command of the MIDDAG boilerplate';
