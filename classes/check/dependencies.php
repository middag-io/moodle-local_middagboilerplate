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


namespace local_middagboilerplate\check;

use core\check\check;
use core\check\result;

/**
 * Status check shown when the plugin's Composer dependencies are missing.
 *
 * lib.php returns it from `local_middagboilerplate_status_checks()` instead of
 * the library version check when `vendor/autoload.php` is not there, so the
 * admin sees, on the system status report, what to run, and the site keeps
 * working with the plugin's callbacks skipped.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dependencies extends check {
    /**
     * @param string $autoload path of the plugin's vendor/autoload.php
     */
    public function __construct(
        /** @var string path of the plugin's vendor/autoload.php */
        private readonly string $autoload,
    ) {
    }

    /**
     * Error while the autoloader is missing, OK once it is there.
     *
     * @return result
     */
    public function get_result(): result {
        if (is_readable($this->autoload)) {
            return new result(result::OK, get_string('checkdependencies_ok', 'local_middagboilerplate'));
        }

        return new result(
            result::ERROR,
            get_string('checkdependencies_missing', 'local_middagboilerplate'),
            get_string('checkdependencies_details', 'local_middagboilerplate'),
        );
    }
}
