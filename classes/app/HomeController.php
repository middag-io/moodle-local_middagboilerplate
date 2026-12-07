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

use local_middagboilerplate\example\ExampleCommand;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Exception\MiddagValidationException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Ui\Action\Action;
use Middag\Ui\Action\ActionTarget;
use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Block\BlockDescriptor;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Page\PageContract;
use Middag\Ui\Shared\Enum\ActionIntent;
use Middag\Ui\Shared\Enum\HttpMethod;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The one Inertia page of the plugin, and three form actions that post to it.
 *
 * `index` answers with an Inertia response whose `contract` prop is a
 * middag-io/ui PageContract; the adapter adds the shared props (auth, theme,
 * flash, errors, navigation, ...) and @middag-io/react renders it. `flash`
 * leaves a message in the session's flash bag and redirects back with a 303,
 * so the next render carries a non-empty `flash` prop. `invalid` fails
 * validation the way a form action does, so the kernel flashes the field
 * errors and redirects back (303 to the referer): the next render carries a
 * non-empty `errors` prop. `queue` dispatches the example command, which the
 * composition root routes to the queue: cron runs it later as an adhoc task.
 * Queuing work is a write, so `queue` also needs `local/middagboilerplate:manage`.
 *
 * The actions change state, so they take POST only. The framework's access
 * gate checks the CSRF token (the Moodle sesskey) of every request that is not
 * GET, HEAD or OPTIONS before the action runs; no attribute is needed for it,
 * and a missing or wrong token is a 403 with the code `csrf_token_mismatch`.
 * The page's buttons post through Inertia, which sends the `XSRF-TOKEN` cookie
 * the library sets back as the `X-XSRF-TOKEN` header.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Auth(login: true, capabilities: ['local/middagboilerplate:view'])]
#[Route(name: 'boilerplate_')]
final class HomeController extends AbstractController {
    /** Full route names (class prefix + action name), shared with the navigation registry. */
    public const ROUTE_INDEX = 'boilerplate_index';
    public const ROUTE_FLASH = 'boilerplate_flash';
    public const ROUTE_INVALID = 'boilerplate_invalid';
    public const ROUTE_QUEUE = 'boilerplate_queue';

    /** Inertia component name; ui/src/main.tsx renders it with ContractPage. */
    public const COMPONENT = 'Page';

    /** Message the flash route leaves for the next render. */
    public const FLASH_MESSAGE = 'Flash message delivered through the Moodle session.';

    /** Message the queue route leaves for the next render. */
    public const QUEUE_MESSAGE = 'Example command queued: cron runs it as an adhoc task.';

    /** Note the queued example command carries. */
    public const QUEUE_NOTE = 'queued from the boilerplate page';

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
     * @param MessageBusInterface $bus the plugin's default bus
     */
    public function __construct(
        /** @var MessageBusInterface the plugin's default bus */
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * Render the page contract; the kernel turns it into the HTTP response.
     *
     * @return InertiaResponse
     */
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(): InertiaResponse {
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
    #[Route('/flash', name: 'flash', methods: ['POST'])]
    public function leaveFlash(): Response {
        $this->handle();

        // The flash bag of the session the kernel attached to the request.
        $this->flash('success', self::FLASH_MESSAGE);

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
    #[Route('/invalid', name: 'invalid', methods: ['POST'])]
    public function invalid(): Response {
        $this->handle();

        throw new MiddagValidationException(self::INVALID_MESSAGE, self::INVALID_ERRORS);
    }

    /**
     * Example: queue a command and redirect to the page.
     *
     * The bus sends the command to the `async` transport, which stores it as
     * an adhoc task; nothing runs it in this request.
     *
     * @return Response
     */
    #[Auth(login: true, capabilities: ['local/middagboilerplate:manage'])]
    #[Route('/queue', name: 'queue', methods: ['POST'])]
    public function queue(): Response {
        $this->handle();

        $this->bus->dispatch(new ExampleCommand(self::QUEUE_NOTE), self::queue_stamps());
        $this->flash('success', self::QUEUE_MESSAGE);

        return $this->inertiaRedirect(self::ROUTE_INDEX);
    }

    /**
     * The stamps of a queued command: the user it is sent for.
     *
     * The user travels in the envelope, and the adapter runs the handler as
     * that user under cron; a message with no user runs as no user, never as
     * the cron user. A row the worker moves to the failure table keeps the
     * stamp, so it stays this user's for the privacy provider. The framework
     * also stamps the acting user on a send from a web request; the explicit
     * stamp says it in the example and holds in a CLI script too. Under
     * login-as the adapter refuses it, as it refuses the send.
     *
     * @return UserContextStamp[]
     */
    public static function queue_stamps(): array {
        global $USER;

        return [new UserContextStamp((int) $USER->id)];
    }

    /**
     * The page contract: free shell and layout, three free blocks.
     *
     * @param string $title page title
     * @return PageContract
     */
    private function contract(string $title): PageContract {
        return PageBuilder::page('boilerplate.home')
            ->shell('basic')
            ->layout('stack')
            ->title($title)
            ->subtitle(get_string('pagesubtitle', 'local_middagboilerplate'))
            ->region('content', [
                BlockBuilder::metricCard('release', Bootstrap::release(), 'Plugin release', icon: 'server'),
                BlockBuilder::markdownPanel('about', get_string('pagebody', 'local_middagboilerplate')),
                $this->actions(),
            ])
            ->build();
    }

    /**
     * The form actions of the page: buttons that post to the POST routes.
     *
     * @return BlockDescriptor
     */
    private function actions(): BlockDescriptor {
        $item = fn (string $id, string $route, string $icon, ActionIntent $intent): array => [
            ...(new Action(
                id: $id,
                label: get_string("action{$id}", 'local_middagboilerplate'),
                target: ActionTarget::request($this->generateUrl($route), HttpMethod::Post),
                intent: $intent,
                icon: $icon,
            ))->jsonSerialize(),
            'title' => get_string("action{$id}_title", 'local_middagboilerplate'),
            'description' => get_string("action{$id}_description", 'local_middagboilerplate'),
        ];

        return BlockBuilder::actionGrid('actions', [
            $item('flash', self::ROUTE_FLASH, 'bell', ActionIntent::Primary),
            $item('invalid', self::ROUTE_INVALID, 'alert-circle', ActionIntent::Secondary),
            $item('queue', self::ROUTE_QUEUE, 'clock', ActionIntent::Secondary),
        ]);
    }
}
