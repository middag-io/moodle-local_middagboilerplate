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

use Closure;
use InvalidArgumentException;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Middag\Ui\Navigation\NavigationNode;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Routing\Contract\UrlResolverInterface;
use Middag\Ui\Shared\Enum\Emphasis;
use Middag\Ui\Shared\Enum\Tone;
use Middag\Ui\Shared\ValueObject\Translatable;

/**
 * Minimal navigation registry producing the middag-io/ui NavigationTree.
 *
 * The OSS libraries define the registry contract but ship no implementation,
 * so a plugin without the proprietary core brings its own. Keys are
 * dot-separated: `group`, `group.section`, `group.section.item`; a node's
 * parent is its key without the last segment. Route names become URLs through
 * the ui `UrlResolverInterface` (the same seam a page author uses for an
 * action), and capability tokens are checked through a closure the host
 * passes, which keeps this class free of host calls.
 *
 * Every registration returns a new registry (immutable fluent API).
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class NavigationRegistry implements NavigationRegistryInterface {
    /** Depth (number of key segments) of a group, a section and an item. */
    private const DEPTH_GROUP = 1;
    private const DEPTH_SECTION = 2;
    private const DEPTH_ITEM = 3;

    /**
     * Registered nodes, keyed by dot-notation key.
     *
     * @var array<string, array{label: string|Translatable, icon: ?string, weight: int, route: ?string, href: ?string,
     *     params: array<string, mixed>, capability: ?string, collapsible: bool, defaultOpen: bool, drilldown: bool,
     *     badge: ?Closure, entityType: ?string, badgeEmphasis: ?Emphasis, tone: ?Tone, target: ?string}>
     */
    private array $nodes = [];

    /**
     * @param UrlResolverInterface $urls route name and parameters to a root-relative URL
     * @param Closure(string): bool $isAllowed capability token check for the current user
     */
    public function __construct(
        private readonly UrlResolverInterface $urls,
        private readonly Closure $isAllowed,
    ) {
    }

    public function group(
        string $key,
        string|Translatable $label,
        ?string $icon = null,
        int $weight = 50,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
    ): static {
        return $this->with($key, self::DEPTH_GROUP, $label, $icon, $weight, null, [], [
            'entityType' => $entityType,
            'badgeEmphasis' => $badgeEmphasis,
            'tone' => $tone,
        ]);
    }

    public function section(
        string $key,
        string|Translatable $label,
        ?string $icon = null,
        int $weight = 50,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
    ): static {
        return $this->with($key, self::DEPTH_SECTION, $label, $icon, $weight, null, [], [
            'entityType' => $entityType,
            'badgeEmphasis' => $badgeEmphasis,
            'tone' => $tone,
        ]);
    }

    /**
     * An item links either to a route or to an external `$href` (an absolute
     * lowercase `http://` or `https://` URL), never both.
     *
     * @param array<string, mixed> $routeParams
     */
    public function item(
        string $key,
        string|Translatable $label,
        ?string $route,
        array $routeParams = [],
        ?string $icon = null,
        int $weight = 50,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
        ?string $target = null,
        ?string $href = null,
    ): static {
        if (($route === null) === ($href === null)) {
            throw new InvalidArgumentException(sprintf('Navigation item "%s" needs exactly one of a route or an href.', $key));
        }
        if ($href !== null && $routeParams !== []) {
            throw new InvalidArgumentException(sprintf('Navigation item "%s" takes route parameters only with a route.', $key));
        }
        if ($href !== null && !self::isAbsoluteHttpUrl($href)) {
            throw new InvalidArgumentException(sprintf('Navigation item "%s" href must be an absolute http:// or https:// URL.', $key));
        }

        return $this->with($key, self::DEPTH_ITEM, $label, $icon, $weight, $route, $routeParams, [
            'entityType' => $entityType,
            'badgeEmphasis' => $badgeEmphasis,
            'tone' => $tone,
            'target' => $target,
            'href' => $href,
        ]);
    }

    public function capability(string $nodeKey, string $capability): static {
        return $this->patch($nodeKey, ['capability' => $capability]);
    }

    public function collapsible(string $groupKey, bool $defaultOpen = false): static {
        return $this->patch($groupKey, ['collapsible' => true, 'defaultOpen' => $defaultOpen]);
    }

    public function drilldown(string $nodeKey): static {
        return $this->patch($nodeKey, ['drilldown' => true]);
    }

    public function badge(string $nodeKey, Closure $resolver): static {
        return $this->patch($nodeKey, ['badge' => $resolver]);
    }

    public function build(string $activeRoute): NavigationTree {
        $activeKey = '';
        foreach ($this->nodes as $key => $node) {
            if ($activeRoute !== '' && $node['route'] === $activeRoute && $this->visible($key)) {
                $activeKey = $key;
                break;
            }
        }

        return new NavigationTree(tree: $this->children('', $activeKey), activeKey: $activeKey);
    }

    /**
     * Visible child nodes of `$parent` ('' = roots), sorted by weight then key.
     *
     * @return list<NavigationNode>
     */
    private function children(string $parent, string $activeKey): array {
        $keys = array_filter(
            array_keys($this->nodes),
            fn (string $key): bool => $this->parentOf($key) === $parent && $this->visible($key),
        );
        usort($keys, fn (string $a, string $b): int => [$this->nodes[$a]['weight'], $a] <=> [$this->nodes[$b]['weight'], $b]);

        return array_map(fn (string $key): NavigationNode => $this->node($key, $activeKey), $keys);
    }

    private function node(string $key, string $activeKey): NavigationNode {
        $node = $this->nodes[$key];
        $badge = $node['badge'] instanceof Closure ? ($node['badge'])() : null;

        return new NavigationNode(
            key: $key,
            label: $node['label'],
            icon: $node['icon'],
            href: $node['href'] ?? ($node['route'] === null ? null : $this->urls->url($node['route'], $node['params'])),
            badge: $badge === null ? null : (string) $badge,
            active: $key === $activeKey,
            drilldown: $node['drilldown'],
            collapsible: $node['collapsible'],
            defaultOpen: $node['defaultOpen'],
            children: $this->children($key, $activeKey),
            weight: $node['weight'],
            capability: $node['capability'],
            entityType: $node['entityType'],
            badgeEmphasis: $node['badgeEmphasis'],
            tone: $node['tone'],
            target: $node['target'],
        );
    }

    /** A node is visible when it and every ancestor pass their capability check. */
    private function visible(string $key): bool {
        for ($current = $key; $current !== ''; $current = $this->parentOf($current)) {
            $capability = $this->nodes[$current]['capability'] ?? null;
            if ($capability !== null && !($this->isAllowed)($capability)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lowercase `http://` or `https://` prefix, a non-empty host, and no
     * whitespace or control characters (the registry contract for `$href`).
     */
    private static function isAbsoluteHttpUrl(string $href): bool {
        if (!str_starts_with($href, 'http://') && !str_starts_with($href, 'https://')) {
            return false;
        }
        if (preg_match('/[\x00-\x20\x7F]/', $href) === 1) {
            return false;
        }
        $host = parse_url($href, PHP_URL_HOST);

        return is_string($host) && $host !== '';
    }

    private function parentOf(string $key): string {
        $pos = strrpos($key, '.');

        return $pos === false ? '' : substr($key, 0, $pos);
    }

    /**
     * @param array<string, mixed>   $params
     * @param array<string, Emphasis|Tone|string|null> $extra optional styling and link fields
     */
    private function with(
        string $key,
        int $depth,
        string|Translatable $label,
        ?string $icon,
        int $weight,
        ?string $route,
        array $params,
        array $extra = [],
    ): static {
        if (count(explode('.', $key)) !== $depth) {
            throw new InvalidArgumentException(sprintf('Navigation key "%s" must have %d dot-separated segment(s).', $key, $depth));
        }
        $parent = $this->parentOf($key);
        if ($parent !== '' && !isset($this->nodes[$parent])) {
            throw new InvalidArgumentException(sprintf('Navigation key "%s" has no registered parent "%s".', $key, $parent));
        }

        $clone = clone $this;
        $clone->nodes[$key] = [
            'label' => $label,
            'icon' => $icon,
            'weight' => $weight,
            'route' => $route,
            'params' => $params,
            'capability' => null,
            'collapsible' => false,
            'defaultOpen' => false,
            'drilldown' => false,
            'badge' => null,
            'entityType' => $extra['entityType'] ?? null,
            'badgeEmphasis' => $extra['badgeEmphasis'] ?? null,
            'tone' => $extra['tone'] ?? null,
            'target' => $extra['target'] ?? null,
            'href' => $extra['href'] ?? null,
        ];

        return $clone;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function patch(string $key, array $changes): static {
        if (!isset($this->nodes[$key])) {
            throw new InvalidArgumentException(sprintf('Navigation key "%s" is not registered.', $key));
        }

        $clone = clone $this;
        $clone->nodes[$key] = array_merge($this->nodes[$key], $changes);

        return $clone;
    }
}
