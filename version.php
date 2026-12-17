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
 * Version metadata for local_middagboilerplate.
 *
 * OSS boilerplate for the middag-io stack: an Inertia page rendered by
 * @middag-io/react, on a plugin kernel built from the public packages only.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_middagboilerplate';
$plugin->version   = 2026121400;
$plugin->requires  = 2024100700;
$plugin->maturity  = MATURITY_RC;
$plugin->release   = '2.0.0-rc.4'; // Release-please bumps it: x-release-please-version.
$plugin->supported = [405, 503];
