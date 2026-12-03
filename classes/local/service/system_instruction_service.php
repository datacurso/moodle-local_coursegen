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

use local_coursegen\local\models\system_instruction;
use local_coursegen\local\models\template;

/**
 * Service class for handling system instructions using the persistent model.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_instruction_service {
    /**
     * Create a new system instruction.
     *
     * @param string $name Instruction name
     * @param string $content Instruction content
     * @return system_instruction
     */
    public static function create(string $name, string $content): system_instruction {
        global $USER;

        if (!self::validate_unique_name($name)) {
            throw new \moodle_exception('systeminstructionnameexists', 'local_coursegen');
        }

        $now = time();

        $record = (object) [
            'name' => trim($name),
            'content' => $content,
            'deleted' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => $USER->id,
        ];

        $instruction = new system_instruction(0, $record);
        $instruction->create();

        return $instruction;
    }

    /**
     * Update an existing system instruction.
     *
     * @param int $id Instruction ID
     * @param string $name Instruction name
     * @param string $content Instruction content
     * @return system_instruction
     */
    public static function update(int $id, string $name, string $content): system_instruction {
        global $USER;

        $instruction = self::get_by_id($id);
        if (!$instruction) {
            throw new \moodle_exception('invalidrecord', 'error');
        }

        if (!self::validate_unique_name($name, $id)) {
            throw new \moodle_exception('systeminstructionnameexists', 'local_coursegen');
        }

        $now = time();

        $instruction->set('name', trim($name));
        $instruction->set('content', $content);
        $instruction->set('timemodified', $now);
        $instruction->set('usermodified', $USER->id);

        $instruction->update();

        return $instruction;
    }

    /**
     * Soft delete a system instruction, untying it from every template it was tied to.
     *
     * Each of those templates goes back to the empty mode; whether it lets the course creator change the
     * guideline stays as it was.
     *
     * @param int $id Instruction ID
     * @return bool
     */
    public static function delete(int $id): bool {
        global $DB;

        $instruction = self::get_by_id($id);
        if (!$instruction) {
            return false;
        }

        $transaction = $DB->start_delegated_transaction();
        $linked = self::linked_templates($id);
        self::untie_templates($linked);
        $DB->set_field(system_instruction::TABLE, 'deleted', 1, ['id' => $id]);
        $transaction->allow_commit();
        return true;
    }

    /**
     * The templates a system instruction is tied to, ordered by name.
     *
     * @param int $id Instruction ID
     * @return template[]
     */
    public static function linked_templates(int $id): array {
        if ($id <= 0) {
            return [];
        }
        $conditions = ['instructionmode' => template::INSTRUCTION_MODE_SYSTEM, 'systeminstructionid' => $id];
        return template::get_records($conditions, 'name', 'ASC');
    }

    /**
     * Put templates back in the empty mode, with no system instruction tied.
     *
     * @param template[] $templates
     */
    private static function untie_templates(array $templates): void {
        foreach ($templates as $template) {
            $template->set('instructionmode', template::INSTRUCTION_MODE_NONE);
            $template->set('systeminstructionid', 0);
            $template->update();
        }
    }

    /**
     * The id of the active system instruction with a name, 0 when the site has none.
     *
     * @param string $name
     * @return int
     */
    public static function id_by_name(string $name): int {
        $name = trim($name);
        if ($name === '') {
            return 0;
        }
        $instruction = system_instruction::get_record(['name' => $name, 'deleted' => 0]);
        if (!$instruction) {
            return 0;
        }
        return (int) $instruction->get('id');
    }

    /**
     * The active system instructions as a list of choices, ordered by name.
     *
     * @return array<int,string> Name by id.
     */
    public static function options(): array {
        $options = [];
        $records = system_instruction::get_records(['deleted' => 0], 'name', 'ASC');
        foreach ($records as $record) {
            $options[(int) $record->get('id')] = format_string($record->get('name'));
        }
        return $options;
    }

    /**
     * Get all active (non deleted) system instructions.
     *
     * @return system_instruction[]
     */
    public static function get_all(): array {
        return system_instruction::get_records(['deleted' => 0], 'timecreated', 'DESC');
    }

    /**
     * Get a system instruction by ID.
     *
     * @param int $id Instruction ID
     * @return system_instruction|null
     */
    public static function get_by_id(int $id): ?system_instruction {
        $instruction = system_instruction::get_record(['id' => $id, 'deleted' => 0]);
        return $instruction ?: null;
    }

    /**
     * Get the content of a system instruction by ID.
     *
     * Returns an empty string if the instruction does not exist or has empty content.
     *
     * @param int $id Instruction ID
     * @return string
     */
    public static function get_instruction_content(int $id): string {
        $instruction = self::get_by_id($id);

        if (!$instruction) {
            return '';
        }

        $content = $instruction->get('content');
        if (!$content) {
            return '';
        }

        return (string)$content;
    }

    /**
     * The active guidelines as the creation page lists them, ordered by name.
     *
     * @return array[] Items with id ('si_<id>'), name, category, description (as stored) and
     *                 descriptionhtml (the same content cleaned, ready to show).
     */
    public static function page_items(): array {
        $items = [];
        $records = system_instruction::get_records(['deleted' => 0], 'name', 'ASC');
        foreach ($records as $record) {
            $items[] = [
                'id' => 'si_' . $record->get('id'),
                'name' => $record->get('name'),
                // The table has no category field, so every guideline is listed under the default.
                'category' => 'General',
                'description' => $record->get('content') ?? '',
                'descriptionhtml' => self::content_as_html((string) ($record->get('content') ?? '')),
            ];
        }
        return $items;
    }

    /**
     * Guideline content as clean HTML for display.
     *
     * The editor stores HTML, but older guidelines were saved as plain text, whose line breaks
     * would be lost if shown as HTML.
     *
     * @param string $content Content as stored.
     * @return string
     */
    private static function content_as_html(string $content): string {
        $format = $content === strip_tags($content) ? FORMAT_PLAIN : FORMAT_HTML;
        return format_text($content, $format, ['context' => \context_system::instance()]);
    }

    /**
     * Whether the course creator may change the guideline of a run made from a template.
     *
     * The general mode never lets it: its own instruction is the one the template brings.
     *
     * @param template $template
     * @return bool
     */
    public static function template_allows_guideline_change(template $template): bool {
        if ($template->get('instructionmode') === template::INSTRUCTION_MODE_GENERAL) {
            return false;
        }
        return (bool) $template->get('allowguidelinechange');
    }

    /**
     * The guideline a run made from a template uses, decided from the template and never from the client alone.
     *
     * The id the client asked for is only taken when the template lets the course creator change the guideline;
     * otherwise the run uses the instruction tied to the template, or none.
     *
     * @param template $template
     * @param int $requestedid The id the client asked for, 0 for none.
     * @return int The id of the guideline, 0 for none.
     */
    public static function guideline_for_template(template $template, int $requestedid): int {
        if (self::template_allows_guideline_change($template)) {
            return max(0, $requestedid);
        }
        if ($template->get('instructionmode') === template::INSTRUCTION_MODE_SYSTEM) {
            return (int) $template->get('systeminstructionid');
        }
        return 0;
    }

    /**
     * The general instruction of a run: the template's own instruction first, then the course creator's text.
     *
     * Only a template in the general mode adds its instruction, as plain text, separated by a blank line.
     *
     * @param template $template
     * @param string $prompt The course creator's general instruction.
     * @return string
     */
    public static function prompt_with_template_instruction(template $template, string $prompt): string {
        $text = self::template_instruction_text($template);
        if ($text === '') {
            return $prompt;
        }
        if (trim($prompt) === '') {
            return $text;
        }
        return $text . "\n\n" . $prompt;
    }

    /**
     * The template's own general instruction as plain text, empty when the template is not in the general mode.
     *
     * @param template $template
     * @return string
     */
    public static function template_instruction_text(template $template): string {
        if ($template->get('instructionmode') !== template::INSTRUCTION_MODE_GENERAL) {
            return '';
        }
        $html = (string) $template->get('instruction');
        return trim(content_to_text($html, (int) $template->get('instructionformat')));
    }

    /**
     * What the course creator page needs to know of a template's guideline.
     *
     * @param template $template
     * @return array {allowchange: bool, systeminstructionid: int} The tied id only in the system mode, 0 otherwise.
     */
    public static function template_guideline_settings(template $template): array {
        $tiedid = 0;
        if ($template->get('instructionmode') === template::INSTRUCTION_MODE_SYSTEM) {
            $tiedid = (int) $template->get('systeminstructionid');
        }
        return [
            'allowchange' => self::template_allows_guideline_change($template),
            'systeminstructionid' => $tiedid,
        ];
    }

    /**
     * Validate that a system instruction name is unique (among non deleted records).
     *
     * @param string $name Instruction name
     * @param int|null $excludeid ID to exclude from the check (for updates)
     * @return bool
     */
    private static function validate_unique_name(string $name, ?int $excludeid = null): bool {
        global $DB;

        $name = trim($name);
        if ($name === '') {
            return false;
        }

        if ($excludeid) {
            $sql = "name = :name AND deleted = 0 AND id <> :id";
            $params = ['name' => $name, 'id' => $excludeid];
        } else {
            $sql = "name = :name AND deleted = 0";
            $params = ['name' => $name];
        }

        return !$DB->record_exists_select(system_instruction::TABLE, $sql, $params);
    }
}
