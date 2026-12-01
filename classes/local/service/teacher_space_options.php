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
 * The activities a teacher can add in a space of a template, as the space keeps them: a JSON list of
 * {modname, instruction, name, mode}, only of the types the AI can write, each type once.
 *
 * Every option is written by the AI ("ai"), with the admin's name when there is one; a File can instead be one the
 * teacher uploads ("teacher"), or one the teacher decides on when creating the course ("choice": they upload their file
 * or let the AI write it). The File is the only type with those two modes.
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

    /** @var string The teacher uploads the file of the option. */
    const MODE_TEACHER = 'teacher';

    /** @var string The teacher decides when creating the course: upload the file, or let the AI write it. */
    const MODE_CHOICE = 'choice';

    /**
     * The option a teacher can upload in a space (mode "teacher" or "choice"), or null when every option is written by
     * the AI.
     *
     * @param string|null $json What the space keeps.
     * @return array|null {modname, instruction, name, mode}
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
     * @param string $mode The mode of the option: ai, teacher or choice.
     * @param string $resolved What the teacher did: teacher (uploaded the file) or ai.
     * @return bool
     */
    public static function allows(string $mode, string $resolved): bool {
        if (!in_array($resolved, [self::MODE_TEACHER, self::MODE_AI], true)) {
            return false;
        }
        return $mode === self::MODE_CHOICE || $mode === $resolved;
    }
    /**
     * The options as they are kept, or null when there are none (a space of the earlier kind).
     *
     * @param string $json What the editor sent.
     * @return string|null
     */
    public static function clean(string $json): ?string {
        $options = self::decode($json);
        return $options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null;
    }

    /**
     * The options of a space.
     *
     * @param string|null $json What the space keeps.
     * @return array[] Each {modname, instruction, name, mode}.
     */
    public static function decode(?string $json): array {
        $decoded = json_decode((string) $json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $options = [];
        foreach ($decoded as $entry) {
            $modname = is_array($entry) ? (string) ($entry['modname'] ?? '') : '';
            if (!in_array($modname, ai_activity_types::MODNAMES, true) || isset($options[$modname])) {
                continue;
            }
            $mode = self::MODE_AI;
            $requested = (string) ($entry['mode'] ?? '');
            if ($modname === self::UPLOADABLE && in_array($requested, [self::MODE_TEACHER, self::MODE_CHOICE], true)) {
                $mode = $requested;
            }
            $options[$modname] = [
                'modname' => $modname,
                'instruction' => trim((string) ($entry['instruction'] ?? '')),
                'name' => $mode === self::MODE_TEACHER ? '' : plain_name::of((string) ($entry['name'] ?? '')),
                'mode' => $mode,
            ];
        }
        return array_values($options);
    }
}
