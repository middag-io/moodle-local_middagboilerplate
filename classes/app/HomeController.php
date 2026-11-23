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

use Middag\Framework\Exception\MiddagValidationException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Session\FlashBag;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Page\PageContract;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The one Inertia page of the plugin, and two round trips to it.
 *
 * `index` answers with an Inertia response whose `contract` prop is a
 * middag-io/ui PageContract; the adapter adds the shared props (auth, theme,
 * flash, errors, navigation, ...) and @middag-io/react renders it. `flash`
 * leaves a message in the FlashBag and redirects back, so the next render
 * carries a non-empty `flash` prop. `invalid` fails validation the way a form
 * action does, so the kernel flashes the field errors and redirects back
 * (303 to the referer): the next render carries a non-empty `errors` prop.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Auth(login: true)]
final class HomeController extends AbstractController {
    /** Route names, shared with the navigation registry. */
    public const ROUTE_INDEX = 'index';
    public const ROUTE_FLASH = 'flash';
    public const ROUTE_INVALID = 'invalid';

    /** Inertia component name; ui/src/main.tsx renders it with ContractPage. */
    public const COMPONENT = 'Page';

    /** Message the flash route leaves for the next render. */
    public const FLASH_MESSAGE = 'Flash message delivered through the Moodle session.';

    /** Summary of the validation failure the invalid route raises. */
    public const INVALID_MESSAGE = 'The render gate form is invalid.';

    /**
     * Field errors the invalid route raises: one field with a single message,
     * one with a list, so both FieldError shapes reach the wire.
     */
    public const INVALID_ERRORS = [
        'title' => 'Title is required.',
        'tags' => ['Pick at least one tag.', 'Tags must be unique.'],
    ];

    /**
     * Render the page contract.
     *
     * @return Response
     */
    #[Route('/', name: self::ROUTE_INDEX, methods: ['GET'])]
    public function index(): Response {
        $title = get_string('pagetitle', 'local_middagboilerplate');
        $this->setPageTitle($title);
        $this->setPageHeading($title);

        return $this->inertia(self::COMPONENT, ['contract' => $this->contract($title)]);
    }

    /**
     * Leave a flash message and redirect to the page (post/redirect/get).
     *
     * @return Response
     */
    #[Route('/flash', name: self::ROUTE_FLASH, methods: ['GET'])]
    public function flash(): Response {
        $this->handle();

        $bag = $this->getService(FlashBag::class);
        if (!$bag instanceof FlashBag) {
            throw new \coding_exception('FlashBag is not registered in the container.');
        }
        $bag->add('success', self::FLASH_MESSAGE);

        return $this->inertiaRedirect(self::ROUTE_INDEX);
    }

    /**
     * Fail validation; the kernel flashes the errors and redirects back.
     *
     * The kernel's validation path (not this controller) shapes the flashed
     * errors, so the gate checks what a real form action would emit.
     *
     * @return Response never returns normally
     */
    #[Route('/invalid', name: self::ROUTE_INVALID, methods: ['GET'])]
    public function invalid(): Response {
        $this->handle();

        throw new MiddagValidationException(self::INVALID_MESSAGE, self::INVALID_ERRORS);
    }

    /**
     * The page contract: free shell and layout, two free blocks.
     *
     * @param string $title page title
     * @return PageContract
     */
    private function contract(string $title): PageContract {
        global $CFG;

        return PageBuilder::page('boilerplate.home')
            ->shell('basic')
            ->layout('stack')
            ->title($title)
            ->subtitle(get_string('pagesubtitle', 'local_middagboilerplate'))
            ->region('content', [
                BlockBuilder::metricCard('moodle', (string) $CFG->release, 'Moodle release', icon: 'server'),
                BlockBuilder::markdownPanel('about', get_string('pagebody', 'local_middagboilerplate')),
            ])
            ->build();
    }
}
