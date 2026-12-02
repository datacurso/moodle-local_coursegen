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

namespace local_coursegen;

use local_coursegen\external\get_template_structure;
use local_coursegen\external\save_template;
use local_coursegen\local\models\template;
use local_coursegen\local\service\system_instruction_service;
use local_coursegen\local\service\template_persistence_service;

/**
 * Saving and reading the instruction a template brings: none, a tied system instruction or its own general one.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\template_persistence_service
 * @covers     \local_coursegen\external\save_template
 * @covers     \local_coursegen\external\get_template_structure
 * @covers     \local_coursegen\local\models\template
 */
final class template_instruction_settings_test extends \advanced_testcase {
    /**
     * Save a template through the web service, with the given instruction settings.
     *
     * @param int $courseid
     * @param int $id 0 for a new template.
     * @param array $settings Trailing arguments of save_template::execute(), none for a call made before they existed.
     * @return template
     */
    private function save(int $courseid, int $id = 0, array $settings = []): template {
        $saved = save_template::execute($id, 'Instruction template', '', $courseid, 0, true, '', 1, [], ...$settings);
        return new template((int) $saved['id']);
    }

    /**
     * A new template ties nothing and does not let the course creator change the guideline.
     */
    public function test_a_new_template_defaults_to_the_empty_mode_without_change(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $template = $this->save((int) $course->id);

        $this->assertSame(template::INSTRUCTION_MODE_NONE, $template->get('instructionmode'));
        $this->assertSame(0, (int) $template->get('systeminstructionid'));
        $this->assertNull($template->get('instruction'));
        $this->assertSame(0, (int) $template->get('allowguidelinechange'));
    }

    /**
     * The empty mode keeps the checkbox and nothing else.
     */
    public function test_the_empty_mode_saves_only_the_checkbox(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instruction = system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.']);

        $template = $this->save((int) $course->id, 0, ['', (int) $instruction->get('id'), '<p>Ignored</p>', FORMAT_HTML, true]);

        $this->assertSame(template::INSTRUCTION_MODE_NONE, $template->get('instructionmode'));
        $this->assertSame(0, (int) $template->get('systeminstructionid'));
        $this->assertNull($template->get('instruction'));
        $this->assertSame(1, (int) $template->get('allowguidelinechange'));
    }

    /**
     * The system mode ties the chosen instruction, and drops a general text sent with it.
     */
    public function test_the_system_mode_ties_the_instruction(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instruction = system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.']);
        $id = (int) $instruction->get('id');

        $template = $this->save((int) $course->id, 0, ['system', $id, '<p>Ignored</p>', FORMAT_HTML, false]);

        $this->assertSame(template::INSTRUCTION_MODE_SYSTEM, $template->get('instructionmode'));
        $this->assertSame($id, (int) $template->get('systeminstructionid'));
        $this->assertNull($template->get('instruction'));
        $this->assertSame(0, (int) $template->get('allowguidelinechange'));
    }

    /**
     * The general mode keeps its text and format, and no system instruction.
     */
    public function test_the_general_mode_keeps_its_text(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instruction = system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.']);

        $template = $this->save((int) $course->id, 0, [
            'general', (int) $instruction->get('id'), '<p>Use short sentences.</p>', FORMAT_HTML, true,
        ]);

        $this->assertSame(template::INSTRUCTION_MODE_GENERAL, $template->get('instructionmode'));
        $this->assertSame(0, (int) $template->get('systeminstructionid'));
        $this->assertSame('<p>Use short sentences.</p>', $template->get('instruction'));
        $this->assertSame((int) FORMAT_HTML, (int) $template->get('instructionformat'));
    }

    /**
     * The system mode needs an existing instruction: none, a missing one and a deleted one are all refused.
     */
    public function test_the_system_mode_requires_an_existing_instruction(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $deleted = system_instruction_service::create(['name' => 'Gone', 'content' => 'Old.']);
        system_instruction_service::delete((int) $deleted->get('id'));

        foreach ([0, 99999, (int) $deleted->get('id')] as $id) {
            try {
                $this->save((int) $course->id, 0, ['system', $id, '', FORMAT_HTML, false]);
                $this->fail('A system mode without an existing instruction was saved: ' . $id);
            } catch (\moodle_exception $e) {
                $this->assertSame('template_instruction_system_required', $e->errorcode);
            }
        }
    }

    /**
     * A mode the template does not know is refused.
     */
    public function test_an_unknown_mode_is_refused(): void {
        $this->resetAfterTest();
        $template = new template(0, (object) ['name' => 'T', 'courseid' => 1]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('template_instruction_mode_invalid', 'local_coursegen'));
        template_persistence_service::apply_instruction_settings($template, 'other', 0, '', FORMAT_HTML, false);
    }

    /**
     * A save made without the settings, as before they existed, keeps the saved ones.
     */
    public function test_a_save_without_the_settings_keeps_the_saved_ones(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $saved = $this->save((int) $course->id, 0, ['general', 0, '<p>Keep me.</p>', FORMAT_HTML, true]);

        $template = $this->save((int) $course->id, (int) $saved->get('id'));

        $this->assertSame(template::INSTRUCTION_MODE_GENERAL, $template->get('instructionmode'));
        $this->assertSame('<p>Keep me.</p>', $template->get('instruction'));
        $this->assertSame(1, (int) $template->get('allowguidelinechange'));
    }

    /**
     * The new parameters of the save are optional, so an older call keeps working.
     */
    public function test_the_save_parameters_are_optional(): void {
        $keys = save_template::execute_parameters()->keys;
        foreach (['instructionmode', 'systeminstructionid', 'instruction', 'instructionformat', 'allowguidelinechange'] as $key) {
            $this->assertSame(VALUE_DEFAULT, $keys[$key]->required, $key);
        }
        $this->assertNull($keys['instructionmode']->default);
    }

    /**
     * The course creator page reads what the template says of the guideline in each mode.
     */
    public function test_the_structure_tells_the_page_the_guideline_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $instruction = system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.']);
        $id = (int) $instruction->get('id');
        $cases = [
            [['', 0, '', FORMAT_HTML, true], ['allowchange' => true, 'systeminstructionid' => 0]],
            [['', 0, '', FORMAT_HTML, false], ['allowchange' => false, 'systeminstructionid' => 0]],
            [['system', $id, '', FORMAT_HTML, true], ['allowchange' => true, 'systeminstructionid' => $id]],
            [['system', $id, '', FORMAT_HTML, false], ['allowchange' => false, 'systeminstructionid' => $id]],
            [['general', 0, '<p>Text</p>', FORMAT_HTML, true], ['allowchange' => false, 'systeminstructionid' => 0]],
        ];
        $templateid = 0;
        foreach ($cases as [$settings, $expected]) {
            $templateid = (int) $this->save((int) $course->id, $templateid, $settings)->get('id');
            $result = get_template_structure::execute($templateid);
            $result = \core_external\external_api::clean_returnvalue(get_template_structure::execute_returns(), $result);
            $this->assertSame($expected, $result['guideline'], json_encode($settings));
        }
    }

    /**
     * Whoever may edit system instructions gets the link that opens the selected one; nobody else does.
     *
     * @covers \local_coursegen\form\template_name_form
     */
    public function test_the_selected_system_instruction_can_be_opened_for_editing(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/coursegen/edit_template.php');
        system_instruction_service::create(['name' => 'Lineamientos', 'content' => '<p>Tono cercano</p>']);
        $course = $this->getDataGenerator()->create_course();
        $saved = $this->save((int) $course->id);

        $html = (new \local_coursegen\form\template_name_form(null, ['template' => $saved]))->render();
        $this->assertStringContainsString('data-region="local_coursegen/template/system-instruction-edit"', $html);
        $this->assertStringContainsString('local/coursegen/edit_system_instruction.php', $html);
        $this->assertStringContainsString(get_string('template_instruction_system_edit', 'local_coursegen'), $html);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $html = (new \local_coursegen\form\template_name_form(null, ['template' => $saved]))->render();
        $this->assertStringNotContainsString('system-instruction-edit', $html);
    }
}
