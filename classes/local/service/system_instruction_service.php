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
use local_coursegen\local\tenancy;

/**
 * Tenant-aware service for system instructions.
 *
 * Every instruction belongs to exactly one tenant and is private to it: a
 * tenant only sees, uses, edits and deletes its own instructions. Names are
 * unique per tenant. Wherever the tenant is optional, null means the tenant of
 * the current user (tenant 0 when Workplace tenancy is not available).
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_instruction_service {
    /**
     * The tenant to work in: the given one, or the one of the current user.
     *
     * @param int|null $tenantid Tenant id, null for the current user's tenant.
     * @return int
     */
    private static function tenant(?int $tenantid): int {
        return $tenantid ?? tenancy::get_tenant_id();
    }

    /**
     * Create a new system instruction owned by a tenant.
     *
     * @param array $data Instruction data: name (string) and content (string).
     * @param int|null $tenantid Owning tenant, null for the current user's tenant.
     * @return system_instruction
     * @throws \moodle_exception When the name is empty or already used in the tenant.
     */
    public static function create(array $data, ?int $tenantid = null): system_instruction {
        global $USER;

        $tenantid = self::tenant($tenantid);
        $name = trim((string) ($data['name'] ?? ''));
        if (!self::validate_unique_name($name, $tenantid)) {
            throw new \moodle_exception('systeminstructionnameexists', 'local_coursegen');
        }

        $now = time();
        $record = (object) [
            'name' => $name,
            'content' => (string) ($data['content'] ?? ''),
            'deleted' => 0,
            'tenantid' => $tenantid,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => $USER->id,
        ];

        $instruction = new system_instruction(0, $record);
        $instruction->create();

        return $instruction;
    }

    /**
     * Update a system instruction owned by the tenant.
     *
     * @param int $id Instruction id.
     * @param array $data Instruction data: name (string) and content (string).
     * @param int|null $tenantid Tenant performing the update, null for the current user's; it must own the instruction.
     * @return system_instruction
     * @throws \moodle_exception When the instruction is not owned by the tenant or the name is taken.
     */
    public static function update(int $id, array $data, ?int $tenantid = null): system_instruction {
        global $USER;

        $tenantid = self::tenant($tenantid);
        $instruction = self::require_owned($id, $tenantid);

        $name = trim((string) ($data['name'] ?? ''));
        if (!self::validate_unique_name($name, $tenantid, $id)) {
            throw new \moodle_exception('systeminstructionnameexists', 'local_coursegen');
        }

        $instruction->set('name', $name);
        $instruction->set('content', (string) ($data['content'] ?? ''));
        $instruction->set('timemodified', time());
        $instruction->set('usermodified', $USER->id);
        $instruction->update();

        return $instruction;
    }

    /**
     * Soft delete a system instruction owned by the tenant, untying it from every template it was tied to.
     *
     * Each of those templates goes back to the empty mode; whether it lets the course creator change the
     * guideline stays as it was.
     *
     * @param int $id Instruction id.
     * @param int|null $tenantid Tenant performing the deletion, null for the current user's; it must own the instruction.
     * @return bool False when no active instruction has that id.
     * @throws \moodle_exception When the instruction belongs to another tenant.
     */
    public static function delete(int $id, ?int $tenantid = null): bool {
        global $DB;

        if (!system_instruction::get_record(['id' => $id, 'deleted' => 0])) {
            return false;
        }
        self::require_owned($id, self::tenant($tenantid));

        $transaction = $DB->start_delegated_transaction();
        self::untie_templates(self::linked_templates($id));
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
     * The id of the active system instruction of a tenant with a name, 0 when the tenant has none.
     *
     * @param string $name
     * @param int|null $tenantid Tenant id, null for the current user's tenant.
     * @return int
     */
    public static function id_by_name(string $name, ?int $tenantid = null): int {
        $name = trim($name);
        if ($name === '') {
            return 0;
        }
        $instruction = system_instruction::get_record([
            'name' => $name,
            'deleted' => 0,
            'tenantid' => self::tenant($tenantid),
        ]);
        if (!$instruction) {
            return 0;
        }
        return (int) $instruction->get('id');
    }

    /**
     * The active system instructions of a tenant as a list of choices, ordered by name.
     *
     * @param int|null $tenantid Tenant id, null for the current user's tenant.
     * @return array<int,string> Name by id.
     */
    public static function options(?int $tenantid = null): array {
        $options = [];
        foreach (self::get_available(self::tenant($tenantid)) as $record) {
            $options[(int) $record->id] = format_string($record->name);
        }
        return $options;
    }

    /**
     * Active (non deleted) instructions owned by a tenant, newest first.
     *
     * @param int $tenantid Tenant id.
     * @return system_instruction[]
     */
    public static function get_all(int $tenantid): array {
        return system_instruction::get_records(['deleted' => 0, 'tenantid' => $tenantid], 'timecreated', 'DESC');
    }

    /**
     * Active instructions a tenant may use (its own), ordered by name.
     *
     * @param int $tenantid Tenant id.
     * @return \stdClass[] Records with every table column, keyed by instruction id.
     */
    public static function get_available(int $tenantid): array {
        global $DB;

        return $DB->get_records(
            system_instruction::TABLE,
            ['deleted' => 0, 'tenantid' => $tenantid],
            'name ASC, id ASC'
        );
    }

    /**
     * An active instruction owned by the tenant, or null.
     *
     * @param int $id Instruction id.
     * @param int|null $tenantid Tenant id, null for the current user's tenant.
     * @return system_instruction|null
     */
    public static function get_by_id(int $id, ?int $tenantid = null): ?system_instruction {
        $instruction = system_instruction::get_record(['id' => $id, 'deleted' => 0, 'tenantid' => self::tenant($tenantid)]);
        return $instruction ?: null;
    }

    /**
     * An active instruction owned by the tenant.
     *
     * @param int $id Instruction id.
     * @param int $tenantid Tenant that must own the instruction.
     * @return system_instruction
     * @throws \moodle_exception When the instruction does not exist, is deleted or belongs to someone else.
     */
    public static function require_owned(int $id, int $tenantid): system_instruction {
        $instruction = system_instruction::get_record(['id' => $id, 'deleted' => 0]);
        if (!$instruction || (int) $instruction->get('tenantid') !== $tenantid) {
            throw new \moodle_exception('invalidsysteminstruction', 'local_coursegen');
        }
        return $instruction;
    }

    /**
     * The active guidelines of a tenant as the creation page lists them, ordered by name.
     *
     * @param int|null $tenantid Tenant whose guidelines are listed, null for the current user's tenant.
     * @return array[] Items with id ('si_<id>'), name, category, description (as stored) and
     *                 descriptionhtml (the same content cleaned, ready to show).
     */
    public static function page_items(?int $tenantid = null): array {
        $items = [];
        foreach (self::get_available(self::tenant($tenantid)) as $record) {
            $items[] = [
                'id' => 'si_' . $record->id,
                'name' => $record->name,
                // The table has no category field, so every guideline is listed under the default.
                'category' => 'General',
                'description' => $record->content ?? '',
                'descriptionhtml' => self::content_as_html((string) ($record->content ?? '')),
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
     * otherwise the run uses the instruction tied to the template, or none. The caller still resolves the id
     * within the tenant of the run.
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
     * Ensure a tenant may use an instruction: it must be an active instruction of its own.
     *
     * @param int $id Instruction id.
     * @param int $tenantid Tenant id.
     * @return void
     * @throws \invalid_parameter_exception When the instruction is deleted, missing or belongs to another tenant.
     */
    public static function assert_accessible(int $id, int $tenantid): void {
        if (self::get_by_id($id, $tenantid) === null) {
            throw new \invalid_parameter_exception('The system instruction is not available for this tenant.');
        }
    }

    /**
     * Content of an instruction by id, empty when it does not exist or has no content.
     *
     * Callers resolve access first ({@see assert_accessible()}): the instruction
     * referenced by a course keeps being read by id whatever tenant reads it.
     *
     * @param int $id Instruction id.
     * @return string
     */
    public static function get_instruction_content(int $id): string {
        $instruction = system_instruction::get_record(['id' => $id, 'deleted' => 0]);
        if (!$instruction) {
            return '';
        }
        $content = $instruction->get('content');
        return $content ? (string) $content : '';
    }

    /**
     * Whether a name is free among the active instructions of a tenant.
     *
     * @param string $name Instruction name (trimmed before comparing).
     * @param int $tenantid Tenant id.
     * @param int|null $excludeid Instruction to ignore (the one being updated).
     * @return bool False for an empty name or a name already used in the tenant.
     */
    public static function validate_unique_name(string $name, int $tenantid, ?int $excludeid = null): bool {
        global $DB;

        $name = trim($name);
        if ($name === '') {
            return false;
        }

        $sql = 'name = :name AND deleted = 0 AND tenantid = :tenantid';
        $params = ['name' => $name, 'tenantid' => $tenantid];
        if ($excludeid) {
            $sql .= ' AND id <> :id';
            $params['id'] = $excludeid;
        }

        return !$DB->record_exists_select(system_instruction::TABLE, $sql, $params);
    }
}
