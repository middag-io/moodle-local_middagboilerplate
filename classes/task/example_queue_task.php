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


namespace local_middagboilerplate\task;

// Registers the Composer autoloader of the plugin: Moodle's cron loads this
// class without lib.php, and its parent comes from middag-io/moodle. Without
// vendor/ the class fails to load with an error cron catches, not a fatal one.
if (is_readable(__DIR__ . '/../../vendor/autoload.php')) {
    require_once(__DIR__ . '/../../vendor/autoload.php');
}

use local_middagboilerplate\app\Kernel;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;

/**
 * Example: the adhoc task behind the `async` queue of the plugin.
 *
 * The `moodle-adhoc://async` transport stores each envelope as one adhoc task
 * of this class; when cron runs it, the library's base hands the envelope to
 * the framework's worker, in this plugin's own kernel, so Symfony's retry and
 * failure listeners apply. The subclass only names the kernel.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class example_queue_task extends AbstractMessengerAdhocTask {
    /**
     * The kernel whose container holds the queue and its handlers.
     *
     * @return string
     */
    protected static function kernelClass(): string {
        return Kernel::class;
    }
}
