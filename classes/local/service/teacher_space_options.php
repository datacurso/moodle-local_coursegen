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

use local_coursegen\local\ai_activity_types;
use local_coursegen\local\text\plain_name;

/**
 * The activities a teacher can add in a space of a template, as the space keeps them: a JSON list of options, only of
 * the types the AI can write, each type once; or, for a space where the teacher decides on each activity, an object
 * {selection: "each", options: [...]}. A list is a space where the teacher picks one ("one"), as every space of before.
 *
 * Each option is {modname, instruction, name, mode, required, teacherinstruction, teacherhint}:
 * - mode "ai": the AI writes it. In a space where the teacher picks one it is one of the activities to pick, with an
 *   optional instruction of the teacher, as before ("teacher_ai" with its defaults); in a space where the teacher decides
 *   on each, it is always created, without the teacher.
 * - mode "teacher_ai": the teacher adds it (or not) with their own instruction, and the AI writes it.
 * - mode "teacher" (File only): the teacher uploads it. "choice" (File only): the teacher uploads it or lets the AI write it.
 * - required: in a space where the teacher decides on each, whether the teacher must add it.
 * - teacherinstruction: "required" or "optional", whether the teacher must write their instruction when the AI writes it.
 * - teacherhint: what the admin tells the teacher next to their instruction or the upload.
 * Absent, they keep what a space of before did: not required, optional instruction, no hint.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_space_options {
    /** @var string The only type the teacher can upload in place of the AI. */
    const UPLOADABLE = 'resource';

    /** @var string The AI writes the option. */
    const MODE_AI = 'ai';

    /** @var string The teacher adds the option with their instruction, and the AI writes it. */
    const MODE_TEACHER_AI = 'teacher_ai';

    /** @var string The teacher uploads the file of the option. */
    const MODE_TEACHER = 'teacher';

    /** @var string The teacher decides when creating the course: upload the file, or let the AI write it. */
    const MODE_CHOICE = 'choice';

    /** @var string The teacher picks one of the options of the space. */
    const SELECTION_ONE = 'one';

    /** @var string The teacher decides on each option of the space. */
    const SELECTION_EACH = 'each';

    /** @var string The teacher must write their instruction. */
    const INSTRUCTION_REQUIRED = 'required';

    /** @var string The teacher may write their instruction. */
    const INSTRUCTION_OPTIONAL = 'optional';

    /**
     * The option a teacher can upload in a space (mode "teacher" or "choice"), or null when every option is written by
     * the AI.
     *
     * @param string|null $json What the space keeps.
     * @return array|null The option.
     */
    public static function upload_option(?string $json): ?array {
        foreach (self::decode($json) as $option) {
            if (self::allows($option['mode'], self::MODE_TEACHER)) {
                return $option;
            }
        }
        return null;
    }

    /**
     * Whether an option of a mode can be resolved, when the course is created, to a resolved mode ("teacher" or "ai").
     *
     * @param string $mode The mode of the option: ai, teacher_ai, teacher or choice.
     * @param string $resolved What the teacher did: teacher (uploaded the file) or ai.
     * @return bool
     */
    public static function allows(string $mode, string $resolved): bool {
        if ($resolved === self::MODE_AI) {
            return $mode !== self::MODE_TEACHER;
        }
        return $resolved === self::MODE_TEACHER && in_array($mode, [self::MODE_TEACHER, self::MODE_CHOICE], true);
    }

    /**
     * Whether the teacher takes part in an option: they add it, or not, when creating the course.
     *
     * @param array $option A decoded option.
     * @param string $selection The selection of its space.
     * @return bool
     */
    public static function involves_teacher(array $option, string $selection): bool {
        return $option['mode'] !== self::MODE_AI || $selection === self::SELECTION_ONE;
    }

    /**
     * The options as they are kept, or null when there are none (a space of the earlier kind).
     *
     * @param string $json What the editor sent.
     * @return string|null
     */
    public static function clean(string $json): ?string {
        $options = self::decode($json);
        return $options ? self::encode($options, self::selection_of($json)) : null;
    }

    /**
     * The JSON a space keeps for its options: the list, or {selection, options} for a space where the teacher decides
     * on each.
     *
     * @param array[] $options Decoded options.
     * @param string $selection
     * @return string
     */
    public static function encode(array $options, string $selection): string {
        $kept = $selection === self::SELECTION_EACH ? ['selection' => self::SELECTION_EACH, 'options' => $options] : $options;
        return json_encode($kept, JSON_UNESCAPED_UNICODE);
    }

    /**
     * How the teacher chooses among the options of a space: "one" (pick one, as before) or "each".
     *
     * @param string|null $json What the space keeps.
     * @return string
     */
    public static function selection_of(?string $json): string {
        $decoded = json_decode((string) $json, true);
        $each = is_array($decoded) && ($decoded['selection'] ?? '') === self::SELECTION_EACH;
        return $each ? self::SELECTION_EACH : self::SELECTION_ONE;
    }

    /**
     * The options of a space.
     *
     * @param string|null $json What the space keeps.
     * @return array[] Each {modname, instruction, name, mode, required, teacherinstruction, teacherhint}.
     */
    public static function decode(?string $json): array {
        $decoded = json_decode((string) $json, true);
        if (is_array($decoded) && isset($decoded['options'])) {
            $decoded = $decoded['options'];
        }
        if (!is_array($decoded)) {
            return [];
        }
        $selection = self::selection_of($json);
        $options = [];
        foreach ($decoded as $entry) {
            $modname = is_array($entry) ? (string) ($entry['modname'] ?? '') : '';
            if (!in_array($modname, ai_activity_types::MODNAMES, true) || isset($options[$modname])) {
                continue;
            }
            $mode = self::mode_of($modname, (string) ($entry['mode'] ?? ''), $selection);
            $asks = ($entry['teacherinstruction'] ?? '') === self::INSTRUCTION_REQUIRED && $mode !== self::MODE_TEACHER;
            $options[$modname] = [
                'modname' => $modname,
                'instruction' => trim((string) ($entry['instruction'] ?? '')),
                'name' => $mode === self::MODE_TEACHER ? '' : plain_name::of((string) ($entry['name'] ?? '')),
                'mode' => $mode,
                'required' => !empty($entry['required']) && $mode !== self::MODE_AI,
                'teacherinstruction' => $asks ? self::INSTRUCTION_REQUIRED : self::INSTRUCTION_OPTIONAL,
                'teacherhint' => $mode === self::MODE_AI ? '' : trim((string) ($entry['teacherhint'] ?? '')),
            ];
        }
        return array_values($options);
    }

    /**
     * The mode of an option: only a File can be uploaded, and in a space where the teacher picks one, an activity of the
     * AI is one the teacher adds ("teacher_ai").
     *
     * @param string $modname
     * @param string $requested The mode the editor sent.
     * @param string $selection The selection of its space.
     * @return string
     */
    private static function mode_of(string $modname, string $requested, string $selection): string {
        $mode = self::MODE_AI;
        if ($requested === self::MODE_TEACHER_AI) {
            $mode = self::MODE_TEACHER_AI;
        } else if ($modname === self::UPLOADABLE && in_array($requested, [self::MODE_TEACHER, self::MODE_CHOICE], true)) {
            $mode = $requested;
        }
        if ($mode === self::MODE_AI && $selection === self::SELECTION_ONE) {
            $mode = self::MODE_TEACHER_AI;
        }
        return $mode;
    }
}
