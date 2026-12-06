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


namespace local_middagboilerplate\example;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Example: the JSON body of the API's echo route, mapped by `#[MapRequestPayload]`.
 *
 * The framework's kernel deserializes the request body into this class and
 * validates it before the action runs; a body that fails the constraints is a
 * 422 with the list of violations, and the action never sees it.
 *
 * @package    local_middagboilerplate
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final readonly class EchoRequest {
    /**
     * @param string $message the text to echo, 1 to 200 characters
     */
    public function __construct(
        /** @var string the text to echo, 1 to 200 characters */
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $message = '',
    ) {
    }
}
