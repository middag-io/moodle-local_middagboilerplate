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
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\RouteAccessReport;
use Middag\Framework\Http\Security\RouteAccessRow;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

defined('MOODLE_INTERNAL') || die();

/**
 * Route contract of the plugin's controllers: every route names its methods,
 * every name is unique, the declared method matches and another one answers
 * 405 with Allow (GET-only and POST-only routes alike), every route that
 * changes state keeps the CSRF check, and every route declares its access.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class route_contract_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();
    }

    protected function tearDown(): void {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function test_every_route_declares_its_methods(): void {
        $missing = [];
        foreach ($this->route_attributes() as $where => [$class, $route]) {
            // A route without methods answers every method, so each route names
            // its own. A class-level list would merge into every route of the
            // class and widen it, so the class prefix names none.
            if ($route->methods === []) {
                $missing[] = $where;
            }
            $this->assertSame([], $class->methods, "{$where}: class-level #[Route] with methods");
        }

        $this->assertNotEmpty($this->route_attributes());
        $this->assertSame([], $missing, '#[Route] without methods');
        foreach ($this->routes()->all() as $name => $route) {
            $this->assertNotSame([], $route->getMethods(), "{$name} answers every method");
        }
    }

    public function test_route_names_are_unique(): void {
        $names = [];
        foreach ($this->route_attributes() as [$class, $route]) {
            $this->assertNotNull($route->name, 'every route is named');
            $names[] = ($class->name ?? '') . $route->name;
        }

        $this->assertSame(array_values(array_unique($names)), $names);
        $loaded = array_keys($this->routes()->all());
        sort($loaded);
        sort($names);
        $this->assertSame($names, $loaded);
        foreach ($loaded as $name) {
            $this->assertStringStartsWith('boilerplate_', $name);
        }
    }

    public function test_declared_method_matches_and_another_method_is_405_with_allow(): void {
        $routes = $this->routes();
        $methods = [];

        foreach ($routes->all() as $name => $route) {
            $declared = $route->getMethods();
            $methods = [...$methods, ...$declared];
            $match = (new UrlMatcher($routes, (new RequestContext())->setMethod($declared[0])))->match($route->getPath());
            $this->assertSame($name, $match['_route'], "{$declared[0]} {$route->getPath()}");

            // A method the route does not declare: POST for a GET route, GET for a POST one.
            $other = array_values(array_diff(['GET', 'POST', 'PUT', 'DELETE'], $declared))[0];
            $request = Request::create($route->getPath(), $other);
            $listener = new RouterListener(new UrlMatcher($routes, new RequestContext()), new RequestStack());
            try {
                $listener->onKernelRequest(new RequestEvent($this->http_kernel(), $request, HttpKernelInterface::MAIN_REQUEST));
                $this->fail("{$other} {$route->getPath()} matched {$name}");
            } catch (MethodNotAllowedHttpException $exception) {
                $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $exception->getStatusCode());
                $this->assertSame(implode(', ', $declared), $exception->getHeaders()['Allow']);
            }
        }

        // The contract covers both kinds of route the plugin has.
        $this->assertContains('GET', $methods);
        $this->assertContains('POST', $methods);
    }

    public function test_every_route_that_changes_state_keeps_the_csrf_check(): void {
        $unsafe = 0;
        foreach (RouteAccessReport::fromRoutes($this->routes(), new AccessRequirementReader(), true, true) as $row) {
            if (array_diff($row->methods, ['GET', 'HEAD', 'OPTIONS']) === []) {
                continue;
            }
            $unsafe++;
            $this->assertSame(RouteAccessRow::CSRF_CHECKED, $row->csrf, "{$row->name} is exempt from the CSRF check");
        }

        $this->assertGreaterThan(0, $unsafe);
    }

    public function test_no_route_depends_on_the_access_default(): void {
        $rows = RouteAccessReport::fromRoutes($this->routes(), new AccessRequirementReader(), true, true);

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertFalse($row->dependsOnTheDefault(), "{$row->name} relies on the access default");
            $this->assertSame('declared', $row->source, $row->name);
            $this->assertSame('login+capability', $row->access, $row->name);
            $this->assertContains('local/middagboilerplate:view', array_keys(Bootstrap::CAPABILITIES));
            if ($row->name === HomeController::ROUTE_QUEUE) {
                // Queuing work is a write: the read capability is not enough.
                $this->assertContains('local/middagboilerplate:manage', $row->capabilities, $row->name);
            } else {
                $this->assertSame(['local/middagboilerplate:view'], $row->capabilities, $row->name);
            }
        }
    }

    /**
     * The routes the kernel loaded from the controllers.
     *
     * @return RouteCollection
     */
    private function routes(): RouteCollection {
        return Kernel::routing()->getRoutes();
    }

    /**
     * Every method-level #[Route] of the controllers, with its class-level #[Route].
     *
     * @return array<string, array{0: Route, 1: Route}>
     */
    private function route_attributes(): array {
        $found = [];
        foreach (Bootstrap::CONTROLLERS as $controller) {
            $reflection = new \ReflectionClass($controller);
            $classroutes = $reflection->getAttributes(Route::class);
            $classroute = $classroutes === [] ? new Route() : $classroutes[0]->newInstance();
            foreach ($reflection->getMethods() as $method) {
                foreach ($method->getAttributes(Route::class) as $attribute) {
                    $found[$controller . '::' . $method->getName()] = [$classroute, $attribute->newInstance()];
                }
            }
        }

        return $found;
    }

    /**
     * A kernel the router listener can be handed; it is never called.
     *
     * @return HttpKernelInterface
     */
    private function http_kernel(): HttpKernelInterface {
        return new class implements HttpKernelInterface {
            /**
             * Never called.
             *
             * @param Request $request
             * @param int $type
             * @param bool $catch
             * @return Response
             */
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response {
                throw new \LogicException('not called');
            }
        };
    }
}
