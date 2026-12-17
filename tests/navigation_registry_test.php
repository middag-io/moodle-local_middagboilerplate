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
use local_middagboilerplate\app\NavigationRegistry;
use Middag\Ui\Routing\Contract\UrlResolverInterface;

defined('MOODLE_INTERNAL') || die();

/**
 * The navigation registry turns route names into URLs through the ui
 * `UrlResolverInterface`, the seam a page author also uses for an action.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_middagboilerplate\app\NavigationRegistry
 */
final class navigation_registry_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();
    }

    protected function tearDown(): void {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function test_route_items_resolve_through_the_url_resolver(): void {
        $urls = new class implements UrlResolverInterface {
            /** @var list<array{string, array<string, mixed>}> */
            public array $calls = [];

            public function url(string $route, array $params = []): string {
                $this->calls[] = [$route, $params];

                return '/resolved/' . $route . '/' . http_build_query($params);
            }
        };

        $tree = (new NavigationRegistry($urls, static fn (string $capability): bool => true))
            ->group('g', 'Group')
            ->section('g.s', 'Section')
            ->item('g.s.route', 'Route', 'some_route', ['id' => 7], weight: 10)
            ->item('g.s.link', 'Link', null, href: 'https://example.com/docs', weight: 20)
            ->build('some_route');

        $items = $tree->tree[0]->children[0]->children;
        $this->assertSame('/resolved/some_route/id=7', $items[0]->href);
        $this->assertTrue($items[0]->active);
        $this->assertSame('https://example.com/docs', $items[1]->href);
        // An external href never reaches the resolver.
        $this->assertSame([['some_route', ['id' => 7]]], $urls->calls);
    }

    public function test_plugin_navigation_resolves_root_relative_urls(): void {
        $this->setAdminUser();
        Kernel::init();

        $tree = Bootstrap::navigation()->build(HomeController::ROUTE_INDEX);

        $home = $tree->tree[0]->children[0]->children[0];
        $this->assertSame('boilerplate.pages.home', $home->key);
        $this->assertNotNull($home->href);
        // MoodleUrlResolver answers root-relative URLs, as the contract requires.
        $this->assertStringStartsWith('/', $home->href);
        $this->assertStringNotContainsString('://', $home->href);
        $this->assertStringContainsString('/local/middagboilerplate/', $home->href);
    }
}
