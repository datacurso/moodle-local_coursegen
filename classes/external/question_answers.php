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

/**
 * The answers to the questions of the activity and free course modes, as the service takes them.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\service\draft_file;

/**
 * Shared by the answer functions of the activity and free course modes: the shape of the answers they take and return,
 * and the decoding of each answer.
 *
 * Each answer arrives as JSON. A file answer arrives as the draft item the person picked: it is uploaded to the
 * generation first, and the answer sent to the service names the upload, never a path.
 */
class question_answers {
    /**
     * The answers parameter.
     *
     * @return external_multiple_structure
     */
    public static function parameter(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'questionid' => new external_value(PARAM_ALPHANUMEXT, 'Question id'),
                'value' => new external_value(PARAM_RAW, 'The answer, as JSON'),
            ]),
            'Answers by question',
            VALUE_DEFAULT,
            []
        );
    }

    /**
     * The answers as the service takes them.
     *
     * @param array $answers The validated answers parameter.
     * @param callable $upload Uploads a stored_file to the generation and returns the service's reply.
     * @return array List of ['question_id' => string, 'value' => mixed].
     */
    public static function decode(array $answers, callable $upload): array {
        $sent = [];
        foreach ($answers as $answer) {
            $value = json_decode($answer['value'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \invalid_parameter_exception('The answer to ' . $answer['questionid'] . ' is not valid JSON');
            }
            if (is_array($value) && array_key_exists('draftitemid', $value)) {
                $value = self::upload_file((int) $value['draftitemid'], $upload);
            }
            $sent[] = ['question_id' => $answer['questionid'], 'value' => $value];
        }
        return $sent;
    }

    /**
     * Whether the answers turn the images on.
     *
     * @param array $sent The decoded answers.
     * @return bool
     */
    public static function asks_images(array $sent): bool {
        foreach ($sent as $answer) {
            if ($answer['question_id'] === 'images' && in_array($answer['value'], [true, 'yes'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * What the answer functions return.
     *
     * @param array $reply The reply of the service.
     * @return array
     */
    public static function result(array $reply): array {
        $settings = (array) ($reply['settings'] ?? []);
        return [
            'settled' => !empty($reply['settled']),
            'answered' => (int) ($reply['answered'] ?? 0),
            'images' => !empty($settings['with_images']),
        ];
    }

    /**
     * The description of what the answer functions return.
     *
     * @return external_single_structure
     */
    public static function returns(): external_single_structure {
        return new external_single_structure([
            'settled' => new external_value(PARAM_BOOL, 'Whether the generation had already taken its answers'),
            'answered' => new external_value(PARAM_INT, 'How many questions were answered'),
            'images' => new external_value(PARAM_BOOL, 'Whether images are generated once the answers are taken'),
        ]);
    }

    /**
     * Upload the picked file to the generation.
     *
     * @param int $draftitemid
     * @param callable $upload
     * @return array The answer to send: the upload's id and the file's name.
     */
    private static function upload_file(int $draftitemid, callable $upload): array {
        $file = draft_file::first($draftitemid);
        if ($file === null) {
            throw new \invalid_parameter_exception('There is no file in that draft item');
        }
        $uploaded = (array) $upload($file);
        return ['file_id' => (string) ($uploaded['file_id'] ?? ''), 'filename' => $file->get_filename()];
    }
}
