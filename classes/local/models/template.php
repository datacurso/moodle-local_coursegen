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

namespace local_coursegen\local\models;

use core\persistent;

/**
 * Persistent model for table local_coursegen_template.
 *
 * @package    local_coursegen
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template extends persistent {
    /** Table name for the persistent. */
    const TABLE = 'local_coursegen_template';

    /** Instruction mode: nothing is tied to the template. */
    const INSTRUCTION_MODE_NONE = '';

    /** Instruction mode: a system instruction is tied to the template. */
    const INSTRUCTION_MODE_SYSTEM = 'system';

    /** Instruction mode: the template holds its own general instruction. */
    const INSTRUCTION_MODE_GENERAL = 'general';

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties(): array {
        return [
            'name' => [
                'type' => PARAM_TEXT,
                'null' => NULL_NOT_ALLOWED,
            ],
            'description' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'courseid' => [
                'type' => PARAM_INT,
                'null' => NULL_NOT_ALLOWED,
            ],
            'maxsections' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'nolimit' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            // Legacy: no longer read or written. Every template allows all
            // the supported activity types; the column stays so existing
            // rows and installs need no schema change.
            'allowedtypes' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'namingpattern' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'namingstart' => [
                'type' => PARAM_INT,
                'default' => 1,
            ],
            // Whether the template is offered when creating a course.
            'visible' => [
                'type' => PARAM_BOOL,
                'default' => 1,
            ],
            // How the template brings an instruction to every generation made from it.
            'instructionmode' => [
                'type' => PARAM_ALPHA,
                'default' => self::INSTRUCTION_MODE_NONE,
                'choices' => [
                    self::INSTRUCTION_MODE_NONE,
                    self::INSTRUCTION_MODE_SYSTEM,
                    self::INSTRUCTION_MODE_GENERAL,
                ],
            ],
            // The system instruction tied to the template, 0 unless the mode is system.
            'systeminstructionid' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            // The template's own general instruction, only kept in the general mode.
            'instruction' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'instructionformat' => [
                'type' => PARAM_INT,
                'default' => FORMAT_HTML,
            ],
            // Whether the course creator may change the guideline of a run made from the template.
            'allowguidelinechange' => [
                'type' => PARAM_BOOL,
                'default' => 0,
            ],
        ];
    }
}
