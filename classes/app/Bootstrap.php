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

// Registers the Composer autoloader of the plugin; boots nothing. Moodle loads
// this class for the di_configuration hook on any request, so a checkout
// without vendor/ must not fail here: exportToMoodleDi() then registers nothing.
if (is_readable(__DIR__ . '/../../vendor/autoload.php')) {
    require_once(__DIR__ . '/../../vendor/autoload.php');
}

use core\hook\di_configuration;
use local_middagboilerplate\example\ExampleCommand;
use local_middagboilerplate\privacy\failed_message_repository;
use local_middagboilerplate\task\example_queue_task;
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Runtime\Loader\FacadeLoader;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Support\DiBridgeSupport;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\RouteCollection;

/**
 * Composition root of the plugin on top of the OSS stack only.
 *
 * The library ships no composition root: this class is the plugin's own. The
 * plugin {@see Kernel} names {@see self::build()} as its builder and calls it
 * once, on the first boot of a request. On a warm boot the container comes
 * from the dump that MoodleContainerCache wrote under Moodle's local cache
 * directory; on a cold boot it is built, compiled and dumped.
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

    /** Messenger failure table, declared in db/install.xml. */
    public const FAILURE_TABLE = 'local_middagboilerplate_failed';

    /** Name of the queue transport, stored as adhoc tasks of {@see example_queue_task}. */
    public const QUEUE = 'async';

    /** MUC area behind `cache.app`, declared in db/caches.php. */
    public const CACHE_AREA = 'app';

    /** Domain capability keys the page shares in `auth.capabilities`, mapped to the Moodle capabilities of db/access.php. */
    public const CAPABILITIES = [
        'local/middagboilerplate:view' => 'local/middagboilerplate:view',
        'local/middagboilerplate:manage' => 'local/middagboilerplate:manage',
    ];

    /** Controllers whose #[Route] attributes are loaded into the router. */
    public const CONTROLLERS = [HomeController::class, ApiController::class];

    /**
     * Paths under classes/ that never become services: the framework's default
     * exclusions, the kernel and its slot classes, this root, the schema
     * descriptors, the navigation registry (registered with a factory below)
     * the classes Moodle instantiates or calls itself (status checks, tasks,
     * the privacy provider and its repository, registered below) and the
     * example value objects (an event and a request body).
     */
    public const DISCOVERY_EXCLUDE = [
        ...ServiceDiscovery::DEFAULT_EXCLUDE,
        'app/{Kernel,Bootstrap,PluginFacade,PluginHookFacade,PluginModel,NavigationRegistry}.php',
        'schema',
        'check',
        'privacy',
        'task',
        'example/{ExampleEvent,EchoRequest}.php',
    ];

    /**
     * The `di_configuration` callback of db/hooks.php: registers the plugin's
     * exports to Moodle's DI. It boots nothing, and without the Composer
     * dependencies it registers nothing.
     *
     * @param di_configuration $hook
     * @return void
     */
    public static function exportToMoodleDi(di_configuration $hook): void {
        if (!class_exists(DiBridgeSupport::class)) {
            // No Composer dependencies: the status check of lib.php reports it.
            return;
        }
        DiBridgeSupport::configure($hook, self::COMPONENT);
    }

    /**
     * Called by the base kernel on the first boot: the dumped container on a
     * warm boot, else the container built, compiled and dumped now.
     *
     * @param RouterInterface $router the router the kernel created
     * @return ContainerInterface
     */
    public static function build(RouterInterface $router): ContainerInterface {
        $cache = new MoodleContainerCache(self::COMPONENT, Environment::getEnvironment(), MoodleContainerCache::debug());

        $container = $cache->load();
        if ($container === null) {
            $builder = self::compile();
            $cache->dump($builder);
            $container = $builder;
        }

        return self::bindSynthetics($container, $router);
    }

    /**
     * Build and compile the container, in the build order of the library.
     *
     * @return ContainerBuilder
     */
    public static function compile(): ContainerBuilder {
        $builder = self::definitions();
        $builder->compile();

        return $builder;
    }

    /**
     * The container definitions before the compile, in the build order of the
     * library; the framework passes and the event dispatcher come last.
     *
     * @return ContainerBuilder
     */
    public static function definitions(): ContainerBuilder {
        $builder = new ContainerBuilder();
        $builder->setResourceTracking(MoodleContainerCache::debug());

        // 1. What the host hands in at boot.
        $builder->register(RouterInterface::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->register(RouteCollection::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // 2. The queue (example), then the framework defaults, then the Moodle
        // bindings, which replace a default by id. The example command goes to
        // an adhoc-task transport; a failed one ends in the failure table.
        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, new MessengerOptions(
            transports: [
                self::QUEUE => new TransportOptions(dsn: 'moodle-adhoc://' . self::QUEUE, options: ['task' => example_queue_task::class]),
                MoodleFailureTransport::NAME => new TransportOptions(dsn: 'moodle-failed://default'),
            ],
            failureTransport: MoodleFailureTransport::NAME,
            routing: [ExampleCommand::class => [self::QUEUE]],
        ));
        $facades = FrameworkDefaults::register($builder, [PluginHookFacade::class], false);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([self::CAPABILITIES]);
        $bootstrap = new MoodleBootstrap(self::COMPONENT, failureTable: self::FAILURE_TABLE, facadeBase: PluginFacade::class);
        $bootstrap->configure($builder);
        $builder->register(InertiaConfiguration::class, InertiaConfiguration::class)
            ->setFactory([self::class, 'inertiaConfiguration'])
            ->setArguments([new Reference(RouterInterface::class)]);

        // Cache area binding: the adapter needs this plugin's component and MUC area.
        $builder->register('cache.app', MoodleMucAdapter::class)
            ->setArguments([self::COMPONENT, self::CACHE_AREA]);

        // 3. Discovery over classes/, then the facade classes of classes/facade.
        $root = dirname(__DIR__, 2);
        $facades = [
            ...$facades,
            ...ServiceDiscovery::register($builder, $root, 'local_middagboilerplate',
                self::DISCOVERY_EXCLUDE, sourceDirectory: 'classes'),
            ...array_values((new FacadeLoader($root, self::COMPONENT))->getDefinitions()),
        ];

        // 4. The plugin's own services. The privacy delegate reads the
        // repository through Kernel::get(), so it is a host entry.
        $builder->register(PrivacyRepositoryInterface::class, failed_message_repository::class)
            ->setArguments([self::FAILURE_TABLE])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->register(NavigationRegistryInterface::class, NavigationRegistry::class)
            ->setFactory([self::class, 'navigation']);

        // 5. The framework passes and the event dispatcher, last before the compile.
        KernelPasses::register($builder, $facades);

        return $builder;
    }

    /**
     * The plugin's release, as version.php declares it; shown instead of
     * Moodle's own release, which the site does not hand to every user.
     *
     * @return string
     */
    public static function release(): string {
        return (string) (\core_plugin_manager::instance()->get_plugin_info(self::COMPONENT)?->release ?? '');
    }

    /**
     * The adapter's Inertia configuration, with the plugin's mount id.
     *
     * @param RouterInterface $router
     * @return InertiaConfiguration
     */
    public static function inertiaConfiguration(RouterInterface $router): InertiaConfiguration {
        $base = MoodleInertiaBootstrap::configuration($router, self::COMPONENT);

        return new InertiaConfiguration(
            version: $base->version,
            bundlePath: $base->bundlePath,
            urlGenerator: $base->urlGenerator,
            htmlBootstrap: $base->htmlBootstrap,
            appId: self::APP_ID,
        );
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
            ->capability('boilerplate', 'local/middagboilerplate:view');
    }

    /**
     * Hand the router and its routes to the container, cold or warm.
     *
     * @param ContainerInterface $container
     * @param RouterInterface $router
     * @return ContainerInterface
     */
    private static function bindSynthetics(ContainerInterface $container, RouterInterface $router): ContainerInterface {
        if (!$container instanceof \Symfony\Component\DependencyInjection\ContainerInterface) {
            throw new \coding_exception('The container of ' . self::COMPONENT . ' cannot take synthetic services.');
        }

        $container->set(RouterInterface::class, $router);
        foreach (self::CONTROLLERS as $controller) {
            $router->scanAnnotations($container, $controller);
        }
        $container->set(RouteCollection::class, $router->getRoutes());

        return $container;
    }
}
