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
 * API entry point: the JSON routes of the plugin, routed by the product kernel.
 *
 * GET  /local/middagboilerplate/ajax.php/api/status  -> route "boilerplate_api_status"
 * POST /local/middagboilerplate/ajax.php/api/echo    -> route "boilerplate_api_echo"
 *
 * The routes belong to an AbstractApiController, so every answer, a refusal
 * included, is JSON. Like index.php, this entry point hands the request to
 * the product kernel, whose router holds every route of the plugin.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- access is declared on the routes and checked by the library's authenticator.
require_once(__DIR__ . '/../../config.php');

\local_middagboilerplate\app\Kernel::handle();
