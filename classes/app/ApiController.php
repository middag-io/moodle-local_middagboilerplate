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

use local_middagboilerplate\example\EchoRequest;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Example: a JSON API of the plugin, served by ajax.php.
 *
 * An API controller answers JSON only, in the library's envelope
 * (`success` plus the payload). Its access is declared like a page's: login and
 * the view capability. A refusal is JSON too: 401 for a caller who is not
 * logged in, 403 without the capability, and a POST from a logged-in session
 * needs the CSRF token like a page action.
 *
 * Keep it as the starting point of the plugin's API, or delete it, ajax.php
 * and its entry in Bootstrap::CONTROLLERS.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Auth(login: true, capabilities: ['local/middagboilerplate:view'])]
#[Route('/api', name: 'boilerplate_api_')]
final class ApiController extends AbstractApiController {
    /** Full route names. */
    public const ROUTE_STATUS = 'boilerplate_api_status';
    public const ROUTE_ECHO = 'boilerplate_api_echo';

    /**
     * The plugin's status, for the logged-in user.
     *
     * @return JsonResponse
     */
    #[Route('/status', name: 'status', methods: ['GET'])]
    public function status(): JsonResponse {
        global $CFG, $USER;

        return $this->jsonResponse(['data' => [
            'component' => Bootstrap::COMPONENT,
            'moodle' => (string) $CFG->release,
            'userid' => (int) $USER->id,
        ]]);
    }

    /**
     * Echo the message of a JSON body the kernel mapped and validated.
     *
     * @param EchoRequest $request
     * @return JsonResponse
     */
    #[Route('/echo', name: 'echo', methods: ['POST'])]
    public function echo(#[MapRequestPayload] EchoRequest $request): JsonResponse {
        return $this->jsonResponse(['data' => ['message' => $request->message]]);
    }
}
