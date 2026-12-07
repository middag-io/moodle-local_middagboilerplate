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
 * A second plugin in the same process, for the slot isolation test.
 *
 * It names the same Moodle component (a plugin needs one on disk) but is
 * its own Kernel class with its own facade base, hook facade and Model base,
 * so the base kernel gives it its own instance, container and slots.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_middagboilerplate\fixtures;

use Closure;
use local_middagboilerplate\app\Bootstrap;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Facade\HookFacade;
use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\OwnsModelSlot;
use Middag\Moodle\Http\Contract\RouterInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * Facade base of the second plugin.
 */
abstract class second_facade extends AbstractFacade {
    /**
     * The second plugin's slot.
     *
     * @return string
     */
    protected static function facadeSlot(): string {
        return self::class;
    }
}

/**
 * Hook facade in the second plugin's slot.
 */
final class second_hook_facade extends HookFacade {
    /**
     * The second plugin's slot.
     *
     * @return string
     */
    protected static function facadeSlot(): string {
        return second_facade::class;
    }
}

/**
 * Model base of the second plugin.
 */
abstract class second_model extends Model {
    use OwnsModelSlot;
}

/**
 * Kernel of the second plugin: a fresh compile of the same root, never dumped.
 */
final class second_kernel extends \Middag\Moodle\Runtime\Kernel {
    /**
     * Component on disk.
     *
     * @return string
     */
    protected static function componentName(): string {
        return Bootstrap::COMPONENT;
    }

    /**
     * Facade base.
     *
     * @return string
     */
    protected static function facadeBase(): string {
        return second_facade::class;
    }

    /**
     * Model base.
     *
     * @return string
     */
    protected static function modelBase(): string {
        return second_model::class;
    }

    /**
     * Builder.
     *
     * @return Closure
     */
    protected static function builder(): Closure {
        return static function (RouterInterface $router): ContainerBuilder {
            $builder = Bootstrap::definitions();
            $builder->setParameter(FacadeSwapPass::FACADE_BASE_PARAMETER, second_facade::class);
            $builder->compile();
            $builder->set(RouterInterface::class, $router);
            $builder->set(RouteCollection::class, new RouteCollection());

            return $builder;
        };
    }
}
