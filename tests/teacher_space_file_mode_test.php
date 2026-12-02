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

use local_coursegen\local\models\template;
use local_coursegen\local\models\template_space;
use local_coursegen\local\service\teacher_space_choices;
use local_coursegen\local\service\teacher_space_options;

/**
 * Who provides the File of a space: the AI, the teacher, or the teacher's decision when creating the course.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\teacher_space_options
 * @covers     \local_coursegen\local\service\teacher_space_choices
 */
final class teacher_space_file_mode_test extends \advanced_testcase {
    /**
     * Only a File keeps the modes "teacher" and "choice"; any other type, or an unknown mode, is written by the AI.
     */
    public function test_only_a_file_keeps_the_teacher_and_choice_modes(): void {
        $json = json_encode([
            ['modname' => 'resource', 'instruction' => 'Goals', 'name' => 'Goals', 'mode' => 'choice'],
            ['modname' => 'h5pactivity', 'instruction' => 'Quiz', 'name' => '', 'mode' => 'choice'],
            ['modname' => 'label', 'instruction' => 'Welcome', 'name' => '', 'mode' => 'teacher'],
            ['modname' => 'page', 'instruction' => 'Page', 'name' => '', 'mode' => 'other'],
        ]);

        $modes = array_column(teacher_space_options::decode($json), 'mode', 'modname');
        $cleaned = array_column(json_decode(teacher_space_options::clean($json), true), 'mode', 'modname');

        // In a space where the teacher picks one, an activity of the AI is one the teacher adds ("teacher_ai").
        $expected = ['resource' => 'choice', 'h5pactivity' => 'teacher_ai', 'label' => 'teacher_ai', 'page' => 'teacher_ai'];
        $this->assertSame($expected, $modes);
        $this->assertSame($expected, $cleaned);
    }

    /**
     * The modes of before keep working: a File the teacher uploads is still one, and its option is the one uploaded.
     */
    public function test_the_teacher_and_ai_modes_of_before_are_kept(): void {
        $teacher = json_encode([['modname' => 'resource', 'instruction' => 'Syllabus', 'mode' => 'teacher']]);
        $ai = json_encode([['modname' => 'resource', 'instruction' => 'Summary', 'mode' => 'ai']]);
        $choice = json_encode([['modname' => 'resource', 'instruction' => 'Goals', 'mode' => 'choice']]);

        $this->assertSame('teacher', teacher_space_options::decode($teacher)[0]['mode']);
        $this->assertSame('teacher', teacher_space_options::upload_option($teacher)['mode']);
        $this->assertNull(teacher_space_options::upload_option($ai));
        // A File the teacher decides on can be uploaded: its space takes the file.
        $this->assertSame('choice', teacher_space_options::upload_option($choice)['mode']);
    }

    /**
     * A File the teacher decides on resolves to "teacher" or "ai", as the teacher sent it, and with no mode to "ai".
     */
    public function test_a_choice_file_resolves_to_what_the_teacher_did(): void {
        [$templateid, $uid] = $this->template_with_space('choice');

        $uploaded = teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'resource', 'mode' => 'teacher']]);
        $written = teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'resource', 'mode' => 'ai']]);
        $unsent = teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'resource']]);

        $this->assertSame('teacher', $uploaded[$uid]['mode']);
        $this->assertSame('ai', $written[$uid]['mode']);
        $this->assertSame('ai', $unsent[$uid]['mode']);
        // Uploaded, the File is not one the AI writes; left to the AI, it is.
        $this->assertSame([], teacher_space_choices::payload_entries($uploaded, []));
        $entries = teacher_space_choices::payload_entries($written, []);
        $this->assertCount(1, $entries);
        $this->assertSame('resource', $entries[0]['resource_type']);
        $this->assertSame('Goals', $entries[0]['template_behavior']['prompt']);
    }

    /**
     * A File of the AI cannot be uploaded by the teacher.
     */
    public function test_a_file_of_the_ai_refuses_an_upload(): void {
        [$templateid, $uid] = $this->template_with_space('ai');

        $this->expectException(\moodle_exception::class);
        teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'resource', 'mode' => 'teacher']]);
    }

    /**
     * A File the teacher uploads cannot be left to the AI, and an unknown mode is refused.
     */
    public function test_a_file_of_the_teacher_refuses_the_ai_and_unknown_modes(): void {
        [$templateid, $uid] = $this->template_with_space('teacher');

        $unsent = teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'resource']]);
        $this->assertSame('teacher', $unsent[$uid]['mode']);
        foreach (['ai', 'choice'] as $mode) {
            try {
                teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'resource', 'mode' => $mode]]);
                $this->fail("The mode {$mode} was accepted.");
            } catch (\moodle_exception $e) {
                $this->assertSame('courseai_template_choice_space_invalid', $e->errorcode);
            }
        }
    }

    /**
     * A template with one optional space that offers a File of the given mode.
     *
     * @param string $mode
     * @return array{0: int, 1: string} The template's id and the space's uid.
     */
    private function template_with_space(string $mode): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $template = new template(0);
        $template->set('name', 'Spaces');
        $template->set('courseid', (int) $course->id);
        $template->create();
        $uid = \core\uuid::generate();
        $space = new template_space(0);
        $space->set('uid', $uid);
        $space->set('templateid', (int) $template->get('id'));
        $space->set('sectionid', (int) get_fast_modinfo($course)->get_section_info(1)->id);
        $space->set('modname', 'resource');
        $space->set('required', 0);
        $space->set('options', teacher_space_options::clean(json_encode([
            ['modname' => 'resource', 'instruction' => 'Goals', 'name' => '', 'mode' => $mode],
        ])));
        $space->set('aftercmid', 0);
        $space->set('sortorder', 0);
        $space->create();
        return [(int) $template->get('id'), $uid];
    }
}
