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

namespace local_middagboilerplate\app;

// Registers the Composer autoloader of the plugin; boots nothing.
require_once(__DIR__ . '/../../vendor/autoload.php');

use Closure;

/**
 * The product kernel of the plugin.
 *
 * Every entry point (index.php, lib.php callbacks) calls a static method of
 * this class. The base kernel keeps one instance per product class, so the
 * first call boots it and every later call reaches the same instance, with its
 * own container, facade slot and Model slot.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class Kernel extends \Middag\Moodle\Runtime\Kernel {
    /**
     * Frankenstyle name of the plugin.
     *
     * @return string
     */
    protected static function componentName(): string {
        return Bootstrap::COMPONENT;
    }

    /**
     * The product's facade base, which declares its own slot.
     *
     * @return string
     */
    protected static function facadeBase(): string {
        return ProductFacade::class;
    }

    /**
     * The product's Model base, which owns its Model slot.
     *
     * @return string
     */
    protected static function modelBase(): string {
        return ProductModel::class;
    }

    /**
     * The composition root that builds the container.
     *
     * @return Closure
     */
    protected static function builder(): Closure {
        return Bootstrap::build(...);
    }
}
