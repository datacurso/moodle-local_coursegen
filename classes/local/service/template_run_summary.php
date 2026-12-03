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

namespace local_coursegen\local\service;

use local_coursegen\local\models\template;

/**
 * What a course made from a template was generated with, as the first message of its thread.
 *
 * The run keeps the payload it was given and the name of the attached syllabus with its session, so a course reopened
 * later still says which template, language, syllabus and instruction it was made from.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_run_summary {
    /**
     * The context of the local_coursegen/template_run_summary template, read from a session's stored data.
     *
     * The three instructions of a run are told apart: the system instruction the run followed (the one tied to the
     * template, or the one the professor chose when the template lets them), the template's own general instruction,
     * and what the professor typed. A session started before they were kept apart shows the whole instruction it was
     * given as the general one, and says the professor's own text was not recorded.
     *
     * @param array $coursedata The session's coursedata, decoded.
     * @return array
     */
    public static function from_coursedata(array $coursedata): array {
        $payload = $coursedata['payload'] ?? [];
        $templateid = (int) ($coursedata['templateid'] ?? 0);
        $record = $templateid ? template::get_record(['id' => $templateid]) : false;
        // A session started before the syllabus name was kept does not know it, and says so.
        $syllabus = array_key_exists('syllabus', $coursedata) ? (string) $coursedata['syllabus'] : null;
        $apart = array_key_exists('teacherprompt', $coursedata);
        return self::context(
            $record ? format_string($record->get('name')) : '',
            !empty($payload['lang_auto'])
                ? get_string('courseai_lang_auto', 'local_coursegen')
                : self::language_name((string) ($payload['lang'] ?? '')),
            $syllabus,
            [
                'system' => self::system_instruction($coursedata),
                'general' => $apart
                    ? (string) ($coursedata['templateinstruction'] ?? '')
                    : (string) ($payload['general_instruction'] ?? ''),
                'teacher' => $apart ? (string) $coursedata['teacherprompt'] : null,
            ],
            !empty($payload['with_images'])
        );
    }

    /**
     * The template context for the given values.
     *
     * @param string $template Template name.
     * @param string $language Language as the selector names it.
     * @param string|null $syllabus Attached syllabus file name, '' for none, null when unknown.
     * @param array $instructions {system: {name, text}, general: string, teacher: string|null (null when not recorded)}.
     * @param bool $images Whether the pictures are made.
     * @return array
     */
    public static function context(
        string $template,
        string $language,
        ?string $syllabus,
        array $instructions,
        bool $images = false
    ): array {
        $system = (array) ($instructions['system'] ?? []);
        $teacher = $instructions['teacher'] ?? null;
        return [
            'template' => $template,
            'language' => $language,
            'syllabusknown' => $syllabus !== null,
            'syllabus' => (string) $syllabus,
            'instructionsknown' => true,
            'systemname' => trim((string) ($system['name'] ?? '')),
            'systemtext' => trim((string) ($system['text'] ?? '')),
            'generalinstruction' => trim((string) ($instructions['general'] ?? '')),
            'teacherknown' => $teacher !== null,
            'teacherinstruction' => trim((string) $teacher),
            'images' => $images,
        ];
    }

    /**
     * The system instruction a run followed: its name and the text it was given, empty when it followed none.
     *
     * @param array $coursedata
     * @return array {name, text}
     */
    private static function system_instruction(array $coursedata): array {
        $text = (string) ($coursedata['payload']['instructions'] ?? '');
        $id = (int) ($coursedata['local_coursegen_select_system_instruction'] ?? 0);
        if ($id <= 0 || trim($text) === '') {
            return ['name' => '', 'text' => ''];
        }
        $record = system_instruction_service::get_by_id($id);
        return [
            'name' => $record ? format_string($record->get('name')) : '',
            'text' => content_to_text($text, FORMAT_HTML),
        ];
    }

    /**
     * A language code as the language selector of the page shows it.
     *
     * @param string $code
     * @return string
     */
    private static function language_name(string $code): string {
        if ($code === '') {
            return '';
        }
        $languages = get_string_manager()->get_list_of_languages(null, 'iso6391');
        if (!isset($languages[$code])) {
            return $code;
        }
        return $languages[$code] . ' (' . strtoupper($code) . ')';
    }
}
