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

use local_coursegen\local\models\template_space;

/**
 * The activities a teacher adds in the spaces of a template when they create a course, of the types the admin allowed
 * there: one per space where the teacher picks one, or each one they add where they decide on each. The AI writes them
 * from the teacher's instruction, which starts as the admin's default for that type, or the admin's when it is empty.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_space_choices {
    /** The placeholder course module ids of the activities of the spaces start here, below every instance's. */
    const CMID_BASE = 1000000000;

    /** The placeholder course module ids of each activity of a space where the teacher decides on each start here. */
    const CMID_EACH_BASE = 1500000000;

    /** How many placeholder ids each such space has: one per type the AI can write. */
    const CMID_EACH_SPAN = 32;

    /**
     * The name a space shows to the teacher: the name the admin gave every option, or the generic one.
     *
     * The admin names each activity a space offers. When all of them carry the same name (the space has one
     * purpose, such as "Práctica guiada", whatever activity the teacher picks), that name tells the teacher what
     * the space is for; otherwise the space is shown as an activity to choose.
     *
     * @param array[] $options Each with its name.
     * @return string
     */
    public static function display_name(array $options): string {
        $names = array_unique(array_map(static fn(array $option): string => trim((string) ($option['name'] ?? '')), $options));
        if (count($names) === 1 && reset($names) !== '') {
            return format_string(reset($names));
        }
        return get_string('courseai_template_choice_space_name', 'local_coursegen');
    }

    /**
     * The choices, checked against the spaces of the template.
     *
     * In a space where the teacher picks one, one choice at most, required when the space is. In a space where the
     * teacher decides on each, one choice per activity, every required one present, and the activities the AI always
     * creates there added without the teacher. A File the teacher decides on (mode "choice") comes with what they did:
     * "teacher" (they upload the file) or "ai"; each choice keeps that resolved mode, so what follows only sees
     * "teacher" or "ai". With no mode, an option keeps its own one ("ai" for a "choice"), as the creation screen of before
     * sent it. When the admin asks for it, the teacher's instruction of an activity the AI writes cannot be empty (the
     * admin's default, which the teacher's field starts with, counts).
     *
     * @param int $templateid
     * @param array $picked Each {uid, modname, instruction, mode}, as the creation screen sent them.
     * @return array[] Choice uid => {uid, cmid, space: template_space, modname, instruction, admininstruction, name, mode}.
     *     The choice uid is the space's in a space where the teacher picks one, and space uid + "_" + modname otherwise.
     * @throws \moodle_exception When a choice is not allowed in its space, or something required is missing.
     */
    public static function validated(int $templateid, array $picked): array {
        $spaces = self::spaces_of($templateid);
        $chosen = [];
        foreach ($picked as $entry) {
            $space = $spaces[(string) ($entry['uid'] ?? '')] ?? null;
            $option = $space ? self::option_of($space, (string) ($entry['modname'] ?? '')) : null;
            if ($option === null) {
                throw new \moodle_exception('courseai_template_choice_space_invalid', 'local_coursegen');
            }
            $choice = self::choice_of($space, $option, $entry);
            if (isset($chosen[$choice['uid']]) || !self::teacher_adds($space, $option)) {
                throw new \moodle_exception('courseai_template_choice_space_invalid', 'local_coursegen');
            }
            $chosen[$choice['uid']] = $choice;
        }
        foreach ($spaces as $uid => $space) {
            $selection = teacher_space_options::selection_of($space->get('options'));
            if ($selection === teacher_space_options::SELECTION_ONE) {
                if ((int) $space->get('required') === 1 && !isset($chosen[$uid])) {
                    throw new \moodle_exception('courseai_template_choice_space_missing_error', 'local_coursegen');
                }
                continue;
            }
            foreach (teacher_space_options::decode($space->get('options')) as $option) {
                $key = self::choice_uid($space, $option['modname']);
                if (!self::teacher_adds($space, $option)) {
                    // The AI always creates it, without the teacher.
                    $chosen[$key] = self::choice_of($space, $option, ['mode' => teacher_space_options::MODE_AI]);
                } else if ($option['required'] && !isset($chosen[$key])) {
                    throw new \moodle_exception('courseai_template_choice_space_required_error', 'local_coursegen');
                }
            }
        }
        return $chosen;
    }

    /**
     * One choice of the teacher, checked against its option.
     *
     * @param template_space $space
     * @param array $option The decoded option.
     * @param array $entry {instruction, mode} as the creation screen sent it.
     * @return array {uid, cmid, space, modname, instruction, admininstruction, name, mode}
     * @throws \moodle_exception When the mode is not one the option allows or a required instruction is empty.
     */
    private static function choice_of(template_space $space, array $option, array $entry): array {
        $mode = self::resolved_mode($option['mode'], (string) ($entry['mode'] ?? ''));
        if (!teacher_space_options::allows($option['mode'], $mode)) {
            throw new \moodle_exception('courseai_template_choice_space_invalid', 'local_coursegen');
        }
        $instruction = $mode === teacher_space_options::MODE_TEACHER ? '' : trim((string) ($entry['instruction'] ?? ''));
        $asks = $option['teacherinstruction'] === teacher_space_options::INSTRUCTION_REQUIRED;
        if ($mode === teacher_space_options::MODE_AI && $asks && $instruction === '') {
            throw new \moodle_exception('courseai_template_choice_space_instruction_error', 'local_coursegen');
        }
        return [
            'uid' => self::choice_uid($space, $option['modname']),
            'cmid' => self::option_cmid($space, $option['modname']),
            'space' => $space,
            'modname' => $option['modname'],
            'instruction' => $instruction,
            'admininstruction' => $option['instruction'],
            'name' => $option['name'],
            'mode' => $mode,
        ];
    }

    /**
     * Whether the teacher adds an option (or not): every option of a space where they pick one, and the ones of a space
     * where they decide on each that the AI does not always create.
     *
     * @param template_space $space
     * @param array $option The decoded option.
     * @return bool
     */
    private static function teacher_adds(template_space $space, array $option): bool {
        return teacher_space_options::involves_teacher($option, teacher_space_options::selection_of($space->get('options')));
    }

    /**
     * The uid an activity of a space answers to in the generation: the space's own where the teacher picks one, and
     * space uid + "_" + modname where they decide on each.
     *
     * @param template_space $space
     * @param string $modname
     * @return string
     */
    public static function choice_uid(template_space $space, string $modname): string {
        $uid = (string) $space->get('uid');
        $each = teacher_space_options::selection_of($space->get('options')) === teacher_space_options::SELECTION_EACH;
        return $each ? $uid . '_' . $modname : $uid;
    }

    /**
     * The placeholder course module id of an activity of a space in the generation: the space's own where the teacher
     * picks one, and for the File (whose upload goes under the space's own); one of each activity otherwise.
     *
     * @param template_space $space
     * @param string $modname
     * @return int
     */
    public static function option_cmid(template_space $space, string $modname): int {
        $each = teacher_space_options::selection_of($space->get('options')) === teacher_space_options::SELECTION_EACH;
        if (!$each || $modname === teacher_space_options::UPLOADABLE) {
            return self::cmid_of($space);
        }
        $index = (int) array_search($modname, \local_coursegen\local\ai_activity_types::MODNAMES, true);
        return -(self::CMID_EACH_BASE + (int) $space->get('id') * self::CMID_EACH_SPAN + $index);
    }

    /**
     * The placeholder course module ids of the activities of a space, by modname.
     *
     * @param template_space $space
     * @return array<string,int>
     */
    public static function option_cmids(template_space $space): array {
        $cmids = [];
        foreach (teacher_space_options::decode($space->get('options')) as $option) {
            $cmids[$option['modname']] = self::option_cmid($space, $option['modname']);
        }
        return $cmids;
    }

    /**
     * The mode a choice resolves to: what the teacher sent, or the option's own when they sent none.
     *
     * @param string $optionmode ai, teacher_ai, teacher or choice.
     * @param string $sent What the creation screen sent; may be empty.
     * @return string
     */
    private static function resolved_mode(string $optionmode, string $sent): string {
        if ($sent !== '') {
            return $sent;
        }
        return $optionmode === teacher_space_options::MODE_TEACHER ? teacher_space_options::MODE_TEACHER
            : teacher_space_options::MODE_AI;
    }

    /**
     * The activities of the spaces, as activities of the generation: written freely by the AI from the teacher's
     * instruction (which starts as the admin's and the teacher may change) or the admin's when it is empty, named by the
     * admin or by the AI, in the place of their space. A File the teacher uploads is not one of them.
     *
     * @param array[] $chosen What {@see self::validated()} returned.
     * @param array $sectionnums Section id => section number of the template course.
     * @return array[] Activity entries of the init payload.
     */
    public static function payload_entries(array $chosen, array $sectionnums): array {
        $entries = [];
        $counts = [];
        foreach ($chosen as $choice) {
            if ($choice['mode'] === teacher_space_options::MODE_TEACHER) {
                // The teacher uploads this one: no AI, its File is created from the file (upload_spaces).
                continue;
            }
            $space = $choice['space'];
            $modname = $choice['modname'];
            $counts[$modname] = ($counts[$modname] ?? 0) + 1;
            $name = $choice['name'];
            if ($name === '') {
                $name = get_string('modulename', 'mod_' . $modname) . ' ' . $counts[$modname];
            }
            // The teacher's field comes with the admin's instruction as its default: what they leave there is what the
            // AI is asked; an empty field (or an activity the teacher does not see) keeps the admin's.
            $prompt = $choice['instruction'] !== '' ? $choice['instruction'] : $choice['admininstruction'];
            $entries[] = [
                'resource_type' => $modname,
                'uid' => (string) $choice['uid'],
                'cmid' => (int) $choice['cmid'],
                'parameters' => [
                    'name' => $name,
                    'section' => $sectionnums[(int) $space->get('sectionid')] ?? 0,
                ],
                'template_behavior' => [
                    'action' => 'instance',
                    'useasreference' => true,
                    'prompt' => $prompt,
                    'template_source_cmid' => 0,
                    'name_from_ai' => $choice['name'] === '',
                ],
            ];
        }
        return $entries;
    }

    /**
     * The placeholder course module id of the activity of a space in the generation.
     *
     * @param template_space $space
     * @return int
     */
    public static function cmid_of(template_space $space): int {
        return -(self::CMID_BASE + (int) $space->get('id'));
    }

    /**
     * The spaces of the template that offer activities to the teacher, by uid.
     *
     * @param int $templateid
     * @return array<string,template_space>
     */
    public static function spaces_of(int $templateid): array {
        $spaces = [];
        foreach (template_space::get_records(['templateid' => $templateid]) as $space) {
            if (teacher_space_options::decode($space->get('options'))) {
                $spaces[(string) $space->get('uid')] = $space;
            }
        }
        return $spaces;
    }

    /**
     * The option of a space for a type, or null when the space does not offer it.
     *
     * @param template_space $space
     * @param string $modname
     * @return array|null {modname, instruction, name, mode}
     */
    private static function option_of(template_space $space, string $modname): ?array {
        foreach (teacher_space_options::decode($space->get('options')) as $option) {
            if ($option['modname'] === $modname) {
                return $option;
            }
        }
        return null;
    }
}
