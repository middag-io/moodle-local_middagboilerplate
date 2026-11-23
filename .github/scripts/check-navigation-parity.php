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
 * CI check: the plugin's NavigationRegistry keeps the parameter names, order
 * and optionality of every NavigationRegistryInterface method of the installed
 * middag-io/ui. Named arguments bind to the runtime class, so a renamed or
 * reordered parameter breaks callers even though PHP accepts the class.
 *
 * Usage: php .github/scripts/check-navigation-parity.php
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../classes/app/NavigationRegistry.php';

use local_middagboilerplate\app\NavigationRegistry;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;

$interface = new ReflectionClass(NavigationRegistryInterface::class);
$class = new ReflectionClass(NavigationRegistry::class);
$failures = [];

foreach ($interface->getMethods() as $contract) {
    $impl = $class->getMethod($contract->getName());
    $expected = $contract->getParameters();
    $actual = $impl->getParameters();
    foreach ($expected as $i => $param) {
        $mine = $actual[$i] ?? null;
        if ($mine === null || $mine->getName() !== $param->getName()) {
            $failures[] = sprintf('%s(): parameter %d is $%s, expected $%s', $contract->getName(), $i + 1,
                $mine?->getName() ?? '(missing)', $param->getName());
            continue;
        }
        if ($mine->isOptional() !== $param->isOptional()) {
            $failures[] = sprintf('%s(): $%s optionality differs from the interface', $contract->getName(), $param->getName());
        }
    }
    foreach (array_slice($actual, count($expected)) as $extra) {
        if (!$extra->isOptional()) {
            $failures[] = sprintf('%s(): extra parameter $%s must be optional', $contract->getName(), $extra->getName());
        }
    }
}

if ($failures !== []) {
    fwrite(STDERR, "NavigationRegistry drifts from NavigationRegistryInterface:\n  " . implode("\n  ", $failures) . "\n");
    exit(1);
}
echo "NavigationRegistry matches NavigationRegistryInterface (" . count($interface->getMethods()) . " methods).\n";
