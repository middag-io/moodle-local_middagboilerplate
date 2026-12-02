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

use Middag\Framework\Http\Contract\SessionInterface;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Framework\Http\Session\FlashBag;
use Middag\Moodle\Config\ComponentContext;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\ContainerFactory;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Security\Authentication;
use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Middag\Moodle\Security\Contract\CapabilityInterface;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Composition root of the plugin on top of the OSS stack only.
 *
 * middag-io/moodle ships no container builder on purpose: whoever starts the
 * kernel supplies one. This class is that supplier for a plain third-party
 * plugin, with no proprietary core: it names the component, sets the SPA mount
 * id shared with ui/src/main.tsx, and registers the few services the adapter
 * and the page need. Everything else (Inertia wiring, shared props, routing,
 * HTTP kernel) is the adapter's own boot.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class Bootstrap {
    /** Frankenstyle name of this plugin. */
    public const COMPONENT = 'local_middagboilerplate';

    /** DOM id of the mount point; must equal `createInertiaApp({ id })` in ui/src/main.tsx. */
    public const APP_ID = 'middag-app';

    /** Controllers whose #[Route] attributes are loaded into the router. */
    private const CONTROLLERS = [HomeController::class];

    /**
     * Configure the adapter seams. Idempotent; call before Kernel::handle().
     */
    public static function register(): void {
        ComponentContext::configure(self::COMPONENT);
        InertiaFactory::setAppId(self::APP_ID);
        ContainerFactory::setBuilder(
            static fn (Kernel $kernel, RouterInterface $router): ContainerBuilder => self::build($router),
        );
    }

    /**
     * Build and compile the service container, loading the routes on the way.
     *
     * @param RouterInterface $router the adapter router the kernel created
     * @return ContainerBuilder
     */
    private static function build(RouterInterface $router): ContainerBuilder {
        $container = new ContainerBuilder();

        $container->register(AuthenticationInterface::class, Authentication::class)->setPublic(true);
        $container->register(CapabilityInterface::class, MoodleCapabilityChecker::class)->setPublic(true);
        $container->register(SessionInterface::class, MoodleSession::class)->setPublic(true);
        $container->register(FlashBag::class, FlashBag::class)->setAutowired(true)->setPublic(true);
        $container->register(NavigationRegistryInterface::class, NavigationRegistry::class)
            ->setFactory([self::class, 'navigation'])
            ->setPublic(true);

        $router->registerDefaultRoutes();
        foreach (self::CONTROLLERS as $controller) {
            // The loader autowires each controller as a public service while the
            // container is still open, so the scan must run before compile().
            $router->scanAnnotations($container, $controller);
        }

        $container->compile();

        return $container;
    }

    /**
     * The plugin's navigation, as the adapter's `navigation` shared prop reads it.
     *
     * @return NavigationRegistryInterface
     */
    public static function navigation(): NavigationRegistryInterface {
        return (new NavigationRegistry(
            static fn (string $route, array $params): string => Kernel::routing()->generateUrl($route, $params),
            static fn (string $capability): bool => has_capability($capability, \context_system::instance()),
        ))
            ->group('boilerplate', 'Boilerplate', 'layout-dashboard')
            ->section('boilerplate.pages', 'Pages', 'layers')
            ->item('boilerplate.pages.home', 'Render gate', HomeController::ROUTE_INDEX, [], 'home', 10)
            ->item('boilerplate.pages.flash', 'Flash round trip', HomeController::ROUTE_FLASH, [], 'bell', 20)
            ->capability('boilerplate', 'local/middagboilerplate:view');
    }
}
