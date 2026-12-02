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

use local_coursegen\external\start_template_generation;
use local_coursegen\local\models\template;
use local_coursegen\local\service\system_instruction_service;

/**
 * The guideline and the general instruction of a run, decided on the server from the template's settings.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\system_instruction_service
 * @covers     \local_coursegen\external\start_template_generation
 */
final class template_instruction_run_test extends \advanced_testcase {
    /**
     * A template over a fresh course, with the given instruction settings.
     *
     * @param string $mode
     * @param int $systeminstructionid
     * @param bool $allowchange
     * @param string $instruction
     * @return template
     */
    private function template(string $mode, int $systeminstructionid, bool $allowchange, string $instruction = ''): template {
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $template = new template(0, (object) [
            'name' => 'Run fixture',
            'courseid' => $course->id,
            'instructionmode' => $mode,
            'systeminstructionid' => $systeminstructionid,
            'instruction' => $instruction,
            'instructionformat' => FORMAT_HTML,
            'allowguidelinechange' => (int) $allowchange,
        ]);
        $template->create();
        return $template;
    }

    /**
     * A tied instruction the course creator may change: the client's choice is used, also to clear it.
     */
    public function test_system_mode_with_change_takes_the_client_choice(): void {
        $this->resetAfterTest();
        $tied = (int) system_instruction_service::create(['name' => 'Tied', 'content' => 'Tied text.'])->get('id');
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other text.'])->get('id');
        $template = $this->template(template::INSTRUCTION_MODE_SYSTEM, $tied, true);

        $this->assertSame($other, system_instruction_service::guideline_for_template($template, $other));
        $this->assertSame($tied, system_instruction_service::guideline_for_template($template, $tied));
        $this->assertSame(0, system_instruction_service::guideline_for_template($template, 0));
    }

    /**
     * A tied instruction the course creator may not change is always the one used, whatever the client sends.
     */
    public function test_system_mode_without_change_always_uses_the_tied_instruction(): void {
        $this->resetAfterTest();
        $tied = (int) system_instruction_service::create(['name' => 'Tied', 'content' => 'Tied text.'])->get('id');
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other text.'])->get('id');
        $template = $this->template(template::INSTRUCTION_MODE_SYSTEM, $tied, false);

        foreach ([0, $other, -1, 99999] as $requested) {
            $this->assertSame($tied, system_instruction_service::guideline_for_template($template, $requested));
        }
    }

    /**
     * The empty mode with changing allowed keeps the behaviour from before: the client picks any or none.
     */
    public function test_empty_mode_with_change_takes_the_client_choice(): void {
        $this->resetAfterTest();
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other text.'])->get('id');
        $template = $this->template(template::INSTRUCTION_MODE_NONE, 0, true);

        $this->assertSame($other, system_instruction_service::guideline_for_template($template, $other));
        $this->assertSame(0, system_instruction_service::guideline_for_template($template, 0));
        $this->assertSame(0, system_instruction_service::guideline_for_template($template, -5));
    }

    /**
     * The empty mode without changing allowed runs with no guideline, whatever the client sends.
     */
    public function test_empty_mode_without_change_uses_no_guideline(): void {
        $this->resetAfterTest();
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other text.'])->get('id');
        $template = $this->template(template::INSTRUCTION_MODE_NONE, 0, false);

        $this->assertSame(0, system_instruction_service::guideline_for_template($template, $other));
    }

    /**
     * The general mode runs with no guideline, even when its checkbox was left checked.
     */
    public function test_general_mode_uses_no_guideline(): void {
        $this->resetAfterTest();
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other text.'])->get('id');
        $template = $this->template(template::INSTRUCTION_MODE_GENERAL, 0, true, '<p>Own.</p>');

        $this->assertSame(0, system_instruction_service::guideline_for_template($template, $other));
        $this->assertFalse(system_instruction_service::template_allows_guideline_change($template));
    }

    /**
     * The general instruction goes first, as plain text, then a blank line and the course creator's text.
     */
    public function test_general_mode_puts_its_text_before_the_prompt(): void {
        $this->resetAfterTest();
        $template = $this->template(template::INSTRUCTION_MODE_GENERAL, 0, false, '<p>Use <strong>short</strong> sentences.</p>');

        $joined = system_instruction_service::prompt_with_template_instruction($template, 'Focus on sales.');
        $alone = system_instruction_service::prompt_with_template_instruction($template, '  ');

        $this->assertSame("Use SHORT sentences.\n\nFocus on sales.", $joined);
        $this->assertSame('Use SHORT sentences.', $alone);
    }

    /**
     * Only the general mode adds a text: the other modes, or an empty general text, leave the prompt as it is.
     */
    public function test_other_modes_leave_the_prompt_as_it_is(): void {
        $this->resetAfterTest();
        $tied = (int) system_instruction_service::create(['name' => 'Tied', 'content' => 'Tied text.'])->get('id');
        $templates = [
            $this->template(template::INSTRUCTION_MODE_NONE, 0, true),
            $this->template(template::INSTRUCTION_MODE_SYSTEM, $tied, false),
            $this->template(template::INSTRUCTION_MODE_GENERAL, 0, false, '<p> </p>'),
        ];
        foreach ($templates as $template) {
            $prompt = system_instruction_service::prompt_with_template_instruction($template, 'Focus on sales.');
            $this->assertSame('Focus on sales.', $prompt);
        }
    }

    /**
     * The joined text reaches the payload as the run's general instruction, which the service sends to every activity.
     */
    public function test_the_joined_text_reaches_the_payload(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $template = $this->template(template::INSTRUCTION_MODE_GENERAL, 0, false, '<p>Use short sentences.</p>');
        $prompt = system_instruction_service::prompt_with_template_instruction($template, 'Focus on sales.');

        $payload = start_template_generation::payload_for((int) $template->get('id'), $prompt, '', false, null);

        $this->assertSame("Use short sentences.\n\nFocus on sales.", $payload['general_instruction']);
    }

    /**
     * An existing template (changing allowed, empty mode) still runs with the guideline the teacher chose.
     */
    public function test_an_existing_template_still_uses_the_teacher_guideline(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $chosen = (int) system_instruction_service::create(['name' => 'Chosen', 'content' => 'Always be formal.'])->get('id');
        $template = $this->template(template::INSTRUCTION_MODE_NONE, 0, true);

        $guideline = system_instruction_service::guideline_for_template($template, $chosen);
        $templateid = (int) $template->get('id');
        [$payload, $coursedata] = start_template_generation::prepare($templateid, 'adapt', '', false, null, $guideline);

        $this->assertSame('Always be formal.', $payload['instructions']);
        $this->assertSame('adapt', $payload['general_instruction']);
        $this->assertSame($chosen, $coursedata['local_coursegen_select_system_instruction']);
    }
}
