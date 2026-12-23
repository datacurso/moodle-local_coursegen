<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_coursegen\local;

/**
 * Tells apart the 429 of the request limit that the AI provider raises as a plain HTTP error.
 *
 * The services count the requests of each user and refuse the ones over the limit, or a second one while the first is
 * running, with a 429. The Moodle 5.x releases of the provider that do not know that answer raise it as `httperror`
 * with the status, so the user would read "HTTP error 429" instead of what happened.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class too_many_requests {
    /** @var string Error code of the exception raised in place of the HTTP error. */
    public const ERROR_CODE = 'error_ai_request_limit';

    /**
     * Whether an error is a 429 that the provider raised as a plain HTTP error.
     *
     * @param \Throwable $error The error.
     * @return bool
     */
    public static function matches(\Throwable $error): bool {
        return $error instanceof \moodle_exception
            && $error->module === 'aiprovider_datacurso'
            && $error->errorcode === 'httperror'
            && (int) $error->a === 429;
    }

    /**
     * The message for the user, or null when the error is another one.
     *
     * @param \Throwable $error The error.
     * @return string|null
     */
    public static function message(\Throwable $error): ?string {
        return self::matches($error) ? get_string(self::ERROR_CODE, 'local_coursegen') : null;
    }
}
