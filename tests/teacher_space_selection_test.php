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
 * The rules the admin sets for each activity of a space, and how the teacher picks one or decides on each.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\teacher_space_options
 * @covers     \local_coursegen\local\service\teacher_space_choices
 */
final class teacher_space_selection_test extends \advanced_testcase {
    /**
     * A space of before (a list of activities of the AI) is one where the teacher picks one, with an optional
     * instruction and no hint, and it is kept as it was.
     */
    public function test_a_space_of_before_keeps_its_behaviour(): void {
        $json = json_encode([
            ['modname' => 'quiz', 'instruction' => 'Ten questions', 'name' => ''],
            ['modname' => 'forum', 'instruction' => 'A debate', 'name' => 'Debate'],
        ]);

        $options = teacher_space_options::decode($json);

        $this->assertSame('one', teacher_space_options::selection_of($json));
        $this->assertSame(['teacher_ai', 'teacher_ai'], array_column($options, 'mode'));
        $this->assertSame([false, false], array_column($options, 'required'));
        $this->assertSame(['optional', 'optional'], array_column($options, 'teacherinstruction'));
        $this->assertSame(['', ''], array_column($options, 'teacherhint'));
        $this->assertTrue(array_is_list(json_decode(teacher_space_options::clean($json), true)));
    }

    /**
     * The rules are cleaned: an unknown instruction rule is optional, and an activity the AI always creates has no
     * teacher rules.
     */
    public function test_the_rules_of_each_activity_are_cleaned(): void {
        $json = json_encode(['selection' => 'each', 'options' => [
            ['modname' => 'h5pactivity', 'mode' => 'teacher_ai', 'required' => 1, 'teacherinstruction' => 'maybe',
                'teacherhint' => ' Say the topic '],
            ['modname' => 'label', 'mode' => 'ai', 'required' => true, 'teacherinstruction' => 'required',
                'teacherhint' => 'Ignored'],
        ]]);

        $options = array_column(teacher_space_options::decode($json), null, 'modname');
        $kept = json_decode(teacher_space_options::clean($json), true);

        $this->assertSame('each', $kept['selection']);
        $this->assertTrue($options['h5pactivity']['required']);
        $this->assertSame('optional', $options['h5pactivity']['teacherinstruction']);
        $this->assertSame('Say the topic', $options['h5pactivity']['teacherhint']);
        $this->assertSame('ai', $options['label']['mode']);
        $this->assertFalse($options['label']['required']);
        $this->assertSame('', $options['label']['teacherhint']);
    }

    /**
     * Where the teacher picks one, a second activity of the same space is refused, and a required instruction cannot be
     * left empty.
     */
    public function test_a_space_where_the_teacher_picks_one(): void {
        [$templateid, $uid] = $this->template_with([
            ['modname' => 'quiz', 'mode' => 'teacher_ai', 'teacherinstruction' => 'required'],
            ['modname' => 'forum', 'mode' => 'teacher_ai'],
        ], 'one', 1);

        $chosen = teacher_space_choices::validated($templateid, [['uid' => $uid, 'modname' => 'forum']]);
        $this->assertSame([$uid], array_keys($chosen));

        $this->assert_refused(
            'courseai_template_choice_space_invalid',
            $templateid,
            [['uid' => $uid, 'modname' => 'forum'], ['uid' => $uid, 'modname' => 'quiz', 'instruction' => 'Topic']]
        );
        $this->assert_refused(
            'courseai_template_choice_space_instruction_error',
            $templateid,
            [['uid' => $uid, 'modname' => 'quiz', 'instruction' => ' ']]
        );
        $this->assert_refused('courseai_template_choice_space_missing_error', $templateid, []);
    }

    /**
     * Where the teacher decides on each, they may add several, a required one cannot be missing, the activity the AI
     * always creates is added without them, and a mode the activity does not allow is refused.
     */
    public function test_a_space_where_the_teacher_decides_on_each(): void {
        [$templateid, $uid] = $this->template_with([
            ['modname' => 'resource', 'mode' => 'choice'],
            ['modname' => 'h5pactivity', 'mode' => 'teacher_ai', 'required' => true, 'teacherinstruction' => 'required'],
            ['modname' => 'label', 'mode' => 'teacher_ai'],
            ['modname' => 'page', 'mode' => 'ai'],
        ], 'each', 0);

        $chosen = teacher_space_choices::validated($templateid, [
            ['uid' => $uid, 'modname' => 'h5pactivity', 'instruction' => 'A crossword'],
            ['uid' => $uid, 'modname' => 'label', 'instruction' => ''],
            ['uid' => $uid, 'modname' => 'resource', 'mode' => 'teacher'],
        ]);

        $this->assertEqualsCanonicalizing(
            [$uid . '_h5pactivity', $uid . '_label', $uid . '_resource', $uid . '_page'],
            array_keys($chosen)
        );
        $this->assertSame('teacher', $chosen[$uid . '_resource']['mode']);
        $this->assertSame('ai', $chosen[$uid . '_page']['mode']);

        $this->assert_refused(
            'courseai_template_choice_space_required_error',
            $templateid,
            [['uid' => $uid, 'modname' => 'label']]
        );
        $this->assert_refused(
            'courseai_template_choice_space_instruction_error',
            $templateid,
            [['uid' => $uid, 'modname' => 'h5pactivity', 'instruction' => '']]
        );
        $this->assert_refused('courseai_template_choice_space_invalid', $templateid, [
            ['uid' => $uid, 'modname' => 'h5pactivity', 'instruction' => 'A crossword'],
            ['uid' => $uid, 'modname' => 'label', 'mode' => 'teacher'],
        ]);
        // The activity the AI always creates is not the teacher's to add.
        $this->assert_refused('courseai_template_choice_space_invalid', $templateid, [
            ['uid' => $uid, 'modname' => 'h5pactivity', 'instruction' => 'A crossword'],
            ['uid' => $uid, 'modname' => 'page'],
        ]);
    }

    /**
     * Each activity added where the teacher decides on each is its own activity of the generation, with its own uid and
     * placeholder and the teacher's instruction (or the admin's default when the field is empty), and the File the
     * teacher uploads is not one of them.
     */
    public function test_each_added_activity_is_its_own_entry(): void {
        [$templateid, $uid] = $this->template_with([
            ['modname' => 'resource', 'mode' => 'choice'],
            ['modname' => 'h5pactivity', 'mode' => 'teacher_ai', 'instruction' => 'Short'],
            ['modname' => 'label', 'mode' => 'teacher_ai', 'instruction' => 'A welcome'],
        ], 'each', 0);
        $chosen = teacher_space_choices::validated($templateid, [
            ['uid' => $uid, 'modname' => 'h5pactivity', 'instruction' => 'A crossword'],
            ['uid' => $uid, 'modname' => 'label'],
            ['uid' => $uid, 'modname' => 'resource', 'mode' => 'teacher'],
        ]);

        $entries = teacher_space_choices::payload_entries($chosen, []);

        $this->assertSame([$uid . '_h5pactivity', $uid . '_label'], array_column($entries, 'uid'));
        $cmids = array_column($entries, 'cmid');
        $this->assertCount(2, array_unique($cmids));
        $space = teacher_space_choices::spaces_of($templateid)[$uid];
        $this->assertNotContains(teacher_space_choices::cmid_of($space), $cmids);
        // The teacher's text replaces the admin's default; an empty field keeps the default.
        $this->assertSame('A crossword', $entries[0]['template_behavior']['prompt']);
        $this->assertSame('A welcome', $entries[1]['template_behavior']['prompt']);
    }

    /**
     * Check that the choices are refused with an error.
     *
     * @param string $errorcode
     * @param int $templateid
     * @param array $picked
     */
    private function assert_refused(string $errorcode, int $templateid, array $picked): void {
        try {
            teacher_space_choices::validated($templateid, $picked);
            $this->fail("The choices were accepted; {$errorcode} was expected.");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * A template with one space of the given options.
     *
     * @param array $options
     * @param string $selection one or each.
     * @param int $required Whether the space is required.
     * @return array{0: int, 1: string} The template's id and the space's uid.
     */
    private function template_with(array $options, string $selection, int $required): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $template = new template(0);
        $template->set('name', 'Spaces');
        $template->set('courseid', (int) $course->id);
        $template->create();
        $uid = \core\uuid::generate();
        $json = $selection === 'each' ? ['selection' => 'each', 'options' => $options] : $options;
        $space = new template_space(0);
        $space->set('uid', $uid);
        $space->set('templateid', (int) $template->get('id'));
        $space->set('sectionid', (int) get_fast_modinfo($course)->get_section_info(1)->id);
        $space->set('modname', $options[0]['modname']);
        $space->set('required', $required);
        $space->set('options', teacher_space_options::clean(json_encode($json)));
        $space->set('aftercmid', 0);
        $space->set('sortorder', 0);
        $space->create();
        return [(int) $template->get('id'), $uid];
    }
}
