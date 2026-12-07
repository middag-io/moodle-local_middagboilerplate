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

namespace local_middagboilerplate;

use local_middagboilerplate\app\Bootstrap;
use local_middagboilerplate\app\HomeController;
use local_middagboilerplate\app\Kernel;
use local_middagboilerplate\app\PluginFacade;
use local_middagboilerplate\app\PluginHookFacade;
use local_middagboilerplate\app\PluginModel;
use local_middagboilerplate\fixtures\second_facade;
use local_middagboilerplate\fixtures\second_hook_facade;
use local_middagboilerplate\fixtures\second_kernel;
use local_middagboilerplate\fixtures\second_model;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/second_plugin.php');

/**
 * The plugin kernel and the composition root follow the library's boot contract.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_middagboilerplate\app\Bootstrap
 * @covers     \local_middagboilerplate\app\Kernel
 */
final class bootstrap_test extends \advanced_testcase {
    /** Plugin directory. */
    private const ROOT = __DIR__ . '/..';

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();
    }

    protected function tearDown(): void {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function test_kernel_is_created_once_with_its_slots(): void {
        $this->assertTrue(is_subclass_of(Kernel::class, \Middag\Moodle\Runtime\Kernel::class));
        $this->assertTrue((new \ReflectionClass(Kernel::class))->isFinal());

        Kernel::init();
        $container = Kernel::container();

        $this->assertSame($container, Kernel::container());
        $this->assertSame(Kernel::get(HookManagerInterface::class), Kernel::get(HookManagerInterface::class));
        $this->assertSame(Bootstrap::COMPONENT, Kernel::component()->componentName());
        $this->assertSame(PluginFacade::class, \Middag\Framework\Kernel\Facade\AbstractFacade::slotOf(PluginHookFacade::class));
        $this->assertSame($container->get(HookManagerInterface::class), PluginHookFacade::getFacadeRoot());
        $this->assertNotNull(PluginModel::getConnectionResolver());
    }

    public function test_kernel_slot_per_plugin(): void {
        Kernel::init();
        second_kernel::init();

        $this->assertNotSame(Kernel::container(), second_kernel::container());

        // A static entry on the library's base class reaches no plugin.
        $this->expectException(\LogicException::class);
        \Middag\Moodle\Runtime\Kernel::container();
    }

    public function test_di_callback_registers_without_booting(): void {
        $hook = new \core\hook\di_configuration(new \DI\ContainerBuilder());

        Bootstrap::exportToMoodleDi($hook);

        // swap() never boots: before a boot it refuses.
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('before the kernel');
        Kernel::swap(HookManagerInterface::class, new \stdClass());
    }

    public function test_status_checks_returns_the_library_version_check(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/middagboilerplate/lib.php');

        $checks = local_middagboilerplate_status_checks();

        $this->assertCount(1, $checks);
        $this->assertInstanceOf(MoodleLibraryVersionCheck::class, $checks[0]);
        $kernelclass = new \ReflectionProperty(MoodleLibraryVersionCheck::class, 'kernelClass');
        $this->assertSame(Kernel::class, $kernelclass->getValue($checks[0]));
    }

    public function test_lib_and_root_load_without_the_composer_dependencies(): void {
        $dir = make_request_directory();
        mkdir($dir . '/classes/app', 0777, true);
        copy(self::ROOT . '/lib.php', $dir . '/lib.php');
        copy(self::ROOT . '/classes/app/Bootstrap.php', $dir . '/classes/app/Bootstrap.php');

        // A PHP process with no autoloader, as Moodle's own include of lib.php
        // would see a checkout where `composer install` has not run.
        $code = 'define("MOODLE_INTERNAL", true); require $argv[1]; require $argv[2];'
            . ' echo function_exists("local_middagboilerplate_status_checks") ? "loaded" : "missing";';
        $command = escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code) . ' '
            . escapeshellarg($dir . '/lib.php') . ' ' . escapeshellarg($dir . '/classes/app/Bootstrap.php') . ' 2>&1';
        exec($command, $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame(['loaded'], $output);
    }

    public function test_privacy_requests_without_the_composer_dependencies_fail_loudly(): void {
        $dir = make_request_directory();
        mkdir($dir . '/classes/privacy', 0777, true);
        copy(self::ROOT . '/classes/privacy/provider.php', $dir . '/classes/privacy/provider.php');
        // Moodle's privacy API, reduced to the names the provider declares.
        file_put_contents($dir . '/stubs.php', '<?php
            namespace core_privacy\local\metadata { interface provider {} class collection {} }
            namespace core_privacy\local\request { interface core_userlist_provider {} class approved_contextlist {}
                class contextlist {} class userlist {} class approved_userlist {} }
            namespace core_privacy\local\request\plugin { interface provider {} }
            namespace { class moodle_exception extends Exception {
                public function __construct(string $code, string $module = "") { parent::__construct($module . ":" . $code); } } }');

        $code = 'define("MOODLE_INTERNAL", true); require $argv[1]; require $argv[2];'
            . ' try { local_middagboilerplate\privacy\provider::delete_data_for_user(new core_privacy\local\request\approved_contextlist());'
            . ' echo "deleted nothing"; } catch (moodle_exception $e) { echo $e->getMessage(); }';
        $command = escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code) . ' '
            . escapeshellarg($dir . '/stubs.php') . ' ' . escapeshellarg($dir . '/classes/privacy/provider.php') . ' 2>&1';
        exec($command, $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame(['local_middagboilerplate:privacy:nodependencies'], $output);
    }

    public function test_dependencies_check_reports_a_missing_autoloader(): void {
        $missing = new \local_middagboilerplate\check\dependencies(make_request_directory() . '/vendor/autoload.php');
        $present = new \local_middagboilerplate\check\dependencies(self::ROOT . '/vendor/autoload.php');

        $this->assertSame(\core\check\result::ERROR, $missing->get_result()->get_status());
        $this->assertSame(\core\check\result::OK, $present->get_result()->get_status());
    }

    public function test_build_registers_the_inertia_listener(): void {
        $builder = Bootstrap::compile();

        $this->assertTrue($builder->hasDefinition(HttpKernelFactory::INERTIA_REQUEST_LISTENER_ID));
        $this->assertSame([Bootstrap::class, 'inertiaConfiguration'], $builder->getDefinition(InertiaConfiguration::class)->getFactory());
        $this->assertSame(Bootstrap::APP_ID, Bootstrap::inertiaConfiguration(new MoodleRouter(Bootstrap::COMPONENT))->appId);
    }

    public function test_build_registers_passes_last_and_compiles(): void {
        $builder = Bootstrap::compile();

        $this->assertTrue($builder->isCompiled());
        $this->assertTrue($builder->has(FacadeSwapPass::REGISTRY_ID), 'KernelPasses::register() ran');

        $body = $this->method_body(Bootstrap::class, 'definitions');
        $this->assertStringContainsString('self::definitions()', $this->method_body(Bootstrap::class, 'compile'));
        $this->assertStringContainsString('->compile()', $this->method_body(Bootstrap::class, 'compile'));
        $passes = strpos($body, 'KernelPasses::register(');
        $this->assertNotFalse($passes);
        $this->assertStringNotContainsString('->compile()', $body);
        foreach (['->register(', 'ServiceDiscovery::register(', 'FrameworkDefaults::register(', '->configure('] as $step) {
            $this->assertLessThan($passes, strrpos($body, $step), "{$step} comes before KernelPasses::register()");
        }
        $this->assertSame(1, substr_count($body, 'KernelPasses::register('));
    }

    public function test_entry_points_call_only_kernel(): void {
        foreach (['index.php', 'ajax.php'] as $entry) {
            $code = $this->code(self::ROOT . '/' . $entry);
            preg_match_all('/([\\\\\w]+)::(\w+)\(/', $code, $calls, PREG_SET_ORDER);
            $this->assertNotEmpty($calls, $entry);
            foreach ($calls as [, $class, $method]) {
                $this->assertSame('\\local_middagboilerplate\\app\\Kernel', $class, $entry);
                $this->assertContains($method, ['handle', 'get', 'decideForAction'], $entry);
            }
        }

        $lib = $this->code(self::ROOT . '/lib.php');
        $this->assertSame(0, preg_match('/[\\\\\w]+::\w+\(/', $lib), 'lib.php calls no static method');
        $this->assertStringNotContainsString('Bootstrap', $lib);

        foreach (glob(self::ROOT . '/db/*.php') as $file) {
            $this->assertStringNotContainsString('Kernel', $this->code($file), basename($file));
        }
    }

    public function test_build_returns_a_container_interface_cold_and_warm(): void {
        $cache = new MoodleContainerCache(Bootstrap::COMPONENT, Environment::getEnvironment(), MoodleContainerCache::debug());
        @unlink($cache->path());

        $cold = Bootstrap::build(new MoodleRouter(Bootstrap::COMPONENT));
        $warm = Bootstrap::build(new MoodleRouter(Bootstrap::COMPONENT));

        $this->assertInstanceOf(ContainerInterface::class, $cold);
        $this->assertInstanceOf(ContainerBuilder::class, $cold);
        $this->assertInstanceOf(ContainerInterface::class, $warm);
        $this->assertSame($cache->className(), $warm::class);
        $this->assertTrue($warm->has(HomeController::class));
    }

    public function test_cache_app_is_bound_over_component_and_area(): void {
        // Read before the compile, which removes a private service nothing uses yet.
        $builder = Bootstrap::definitions();

        $definition = $builder->getDefinition('cache.app');
        $this->assertSame(MoodleMucAdapter::class, $definition->getClass());
        $this->assertSame([Bootstrap::COMPONENT, Bootstrap::CACHE_AREA], array_slice($definition->getArguments(), 0, 2));

        $definitions = [];
        include(self::ROOT . '/db/caches.php');
        $this->assertArrayHasKey(Bootstrap::CACHE_AREA, $definitions);
    }

    public function test_facade_base_is_passed_to_the_bootstrap(): void {
        $this->assertSame(PluginFacade::class, Bootstrap::compile()->getParameter(FacadeSwapPass::FACADE_BASE_PARAMETER));
    }

    public function test_failure_table_is_declared_and_passed_to_the_bootstrap(): void {
        $this->assertSame(Bootstrap::FAILURE_TABLE, Bootstrap::compile()->getParameter('middag.moodle.failure_table'));
        $this->assertStringContainsString(
            'new MoodleBootstrap(self::COMPONENT, failureTable: self::FAILURE_TABLE, facadeBase: PluginFacade::class)',
            $this->method_body(Bootstrap::class, 'definitions'),
        );

        global $DB;
        $this->assertTrue($DB->get_manager()->table_exists(Bootstrap::FAILURE_TABLE), 'install.xml declares the failure table');
    }

    public function test_dump_uses_the_cache_class(): void {
        $body = $this->method_body(Bootstrap::class, 'build');
        $this->assertStringContainsString('new MoodleContainerCache(', $body);
        $this->assertStringContainsString('$cache->load()', $body);
        $this->assertStringContainsString('$cache->dump(', $body);
        $source = $this->code(self::ROOT . '/classes/app/Bootstrap.php');
        foreach (['PhpDumper', 'ConfigCache', 'localcachedir', 'file_put_contents'] as $needle) {
            $this->assertStringNotContainsString($needle, $source);
        }

        $cache = new MoodleContainerCache(Bootstrap::COMPONENT, Environment::getEnvironment(), MoodleContainerCache::debug());
        @unlink($cache->path());
        Bootstrap::build(new MoodleRouter(Bootstrap::COMPONENT));
        $this->assertFileExists($cache->path());
    }

    public function test_a_second_plugin_does_not_share_slots(): void {
        Kernel::init();
        $container = Kernel::container();
        $hooks = PluginHookFacade::getFacadeRoot();
        $resolver = PluginModel::getConnectionResolver();

        second_kernel::init();

        $this->assertNotSame($container, second_kernel::container());
        $this->assertSame($container, Kernel::container());
        $this->assertSame($hooks, PluginHookFacade::getFacadeRoot());
        $this->assertSame($resolver, PluginModel::getConnectionResolver());
        $this->assertSame(second_kernel::container()->get(HookManagerInterface::class), second_hook_facade::getFacadeRoot());
        $this->assertNotSame($hooks, second_hook_facade::getFacadeRoot());
        $this->assertNotSame(PluginFacade::class, \Middag\Framework\Kernel\Facade\AbstractFacade::slotOf(second_hook_facade::class));
        $this->assertNotNull(second_model::getConnectionResolver());
        $this->assertTrue(class_exists(second_facade::class));
    }

    public function test_plugin_code_does_not_call_require_login(): void {
        $files = [self::ROOT . '/index.php', self::ROOT . '/ajax.php', self::ROOT . '/lib.php', ...glob(self::ROOT . '/db/*.php')];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/classes', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/\brequire_(course_)?login\s*\(/', $this->code($file), $file);
        }
    }

    /**
     * PHP source without comments.
     *
     * @param string $file
     * @return string
     */
    private function code(string $file): string {
        $code = '';
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }

    /**
     * Source of one method, without comments.
     *
     * @param string $class
     * @param string $method
     * @return string
     */
    private function method_body(string $class, string $method): string {
        $reflection = new \ReflectionMethod($class, $method);
        $lines = file((string) $reflection->getFileName());
        $source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

        return implode('', array_map(
            static fn ($t): string => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t,
            token_get_all('<?php ' . $source),
        ));
    }
}
