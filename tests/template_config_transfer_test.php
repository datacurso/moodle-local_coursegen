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
use local_coursegen\local\service\teacher_space_options;
use local_coursegen\local\service\template_config_transfer;
use local_coursegen\local\service\template_import_match;
use local_coursegen\local\service\template_persistence_service;

/**
 * Exporting a template and importing it over a course that has the same structure.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\template_config_transfer
 */
final class template_config_transfer_test extends \advanced_testcase {
    /**
     * A course with a page and a forum in its first section, and a template that keeps the page
     * and has one instance of the forum with an instruction.
     *
     * @return array{0: \stdClass, 1: int} The course and the template's id.
     */
    private function create_template(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $page = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Intro']);
        $forum = $generator->create_module('forum', ['course' => $course->id, 'section' => 1, 'name' => 'Talk']);
        $sectionid = (int) get_fast_modinfo($course)->get_section_info(1)->id;

        $template = new template(0);
        $template->set('name', 'Original');
        $template->set('courseid', (int) $course->id);
        $template->create();
        template_persistence_service::save_sections((int) $template->get('id'), [[
            'sectionid' => $sectionid,
            'sectionnum' => 1,
            'behavior' => 'aimodify',
            'activities' => [
                ['cmid' => (int) $page->cmid, 'action' => 'keep', 'useasreference' => true,
                    'templatescope' => 'course', 'prompt' => ''],
            ],
            'instances' => [[
                'sourcecmid' => (int) $forum->cmid, 'sourcename' => 'Talk', 'name' => 'Talk', 'typelabel' => 'Forum',
                'modname' => 'forum', 'prompt' => 'Ask about the topic', 'aftercmid' => (int) $forum->cmid,
                'sortorder' => 0,
            ]],
            'spaces' => [],
        ]]);
        return [$course, (int) $template->get('id')];
    }

    /**
     * What an export holds can be imported over the same course without any problem.
     */
    public function test_an_export_matches_its_own_course(): void {
        [$course, $templateid] = $this->create_template();

        $data = template_config_transfer::parse(json_encode(template_config_transfer::export($templateid)));
        $result = template_config_transfer::import((int) $course->id, $data, '', true);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['problems']);
        $this->assertSame(1, $result['counts']['instances']);
    }

    /**
     * Importing rebuilds the template with its instruction, under the name asked for.
     */
    public function test_import_rebuilds_the_template_with_its_instruction(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);

        $result = template_config_transfer::import((int) $course->id, $data, 'Imported', false, $templateid);

        $this->assertTrue($result['ok']);
        $this->assertSame($templateid, $result['templateid']);
        $this->assertSame('Imported', $DB->get_field('local_coursegen_template', 'name', ['id' => $templateid]));
        $prompts = $DB->get_fieldset_select('local_coursegen_tpl_instance', 'prompt', 'templateid = ?', [$templateid]);
        $this->assertSame(['Ask about the topic'], array_values($prompts));
    }

    /**
     * Whether the template is offered when creating a course travels with it.
     */
    public function test_the_visibility_of_the_template_travels_with_it(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $DB->set_field('local_coursegen_template', 'visible', 0, ['id' => $templateid]);
        $data = template_config_transfer::export($templateid);
        $this->assertSame(0, $data['template']['visible']);

        $DB->set_field('local_coursegen_template', 'visible', 1, ['id' => $templateid]);
        $result = template_config_transfer::import((int) $course->id, $data, 'Imported', false, $templateid);

        $this->assertTrue($result['ok']);
        $this->assertEquals(0, $DB->get_field('local_coursegen_template', 'visible', ['id' => $result['templateid']]));
    }

    /**
     * A file written before the visibility travelled keeps the visibility the template already has.
     */
    public function test_a_file_without_the_visibility_keeps_the_one_of_the_template(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);
        unset($data['template']['visible']);
        $DB->set_field('local_coursegen_template', 'visible', 0, ['id' => $templateid]);

        $result = template_config_transfer::import((int) $course->id, $data, 'Imported', false, $templateid);

        $this->assertTrue($result['ok']);
        $this->assertEquals(0, $DB->get_field('local_coursegen_template', 'visible', ['id' => $result['templateid']]));
    }

    /**
     * A file whose activities have empty fields, as one exported from a site where they were empty, still imports.
     */
    public function test_a_file_with_empty_fields_imports(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);
        foreach ($data['activities'] as &$activity) {
            $activity['templatescope'] = null;
            unset($activity['prompt'], $activity['useasreference']);
        }
        unset($activity);

        $result = template_config_transfer::import((int) $course->id, $data, 'Imported', false, $templateid);

        $this->assertTrue($result['ok']);
        $scopes = $DB->get_fieldset_select('local_coursegen_tpl_activity', 'templatescope', 'templateid = ?', [$templateid]);
        $this->assertNotEmpty($scopes);
        $this->assertSame(['course'], array_values(array_unique($scopes)));
    }

    /**
     * A course that lacks an activity of the template gets nothing written, and the activity is named.
     */
    public function test_a_missing_activity_stops_the_import(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);
        $forum = array_values(get_fast_modinfo($course)->get_instances_of('forum'))[0];
        course_delete_module($forum->id);
        $DB->set_field('local_coursegen_template', 'name', 'Untouched', ['id' => $templateid]);

        $result = template_config_transfer::import((int) $course->id, $data, 'Changed', false, $templateid);

        $this->assertFalse($result['ok']);
        $this->assertNull($result['templateid']);
        $this->assertSame('forum', $result['problems'][0]['modname']);
        $this->assertSame('Talk', $result['problems'][0]['name']);
        $this->assertSame('Untouched', $DB->get_field('local_coursegen_template', 'name', ['id' => $templateid]));
    }

    /**
     * A kept file resource marked to show the syllabus keeps the mark through an export and an import.
     */
    public function test_the_syllabus_file_option_travels_with_the_template(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $resource = $generator->create_module('resource', ['course' => $course->id, 'section' => 1, 'name' => 'Syllabus']);
        $page = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Intro']);
        $sectionid = (int) get_fast_modinfo($course)->get_section_info(1)->id;
        $template = new template(0);
        $template->set('name', 'Original');
        $template->set('courseid', (int) $course->id);
        $template->create();
        $templateid = (int) $template->get('id');
        template_persistence_service::save_sections($templateid, [[
            'sectionid' => $sectionid,
            'sectionnum' => 1,
            'behavior' => 'aimodify',
            'activities' => [
                ['cmid' => (int) $resource->cmid, 'action' => 'keep', 'useasreference' => true, 'syllabusfile' => true,
                    'templatescope' => 'course', 'prompt' => ''],
                // Only a file resource can show the syllabus: the mark of a page is not kept.
                ['cmid' => (int) $page->cmid, 'action' => 'keep', 'useasreference' => true, 'syllabusfile' => true,
                    'templatescope' => 'course', 'prompt' => ''],
            ],
            'instances' => [],
            'spaces' => [],
        ]]);

        $data = template_config_transfer::parse(json_encode(template_config_transfer::export($templateid)));
        $exported = array_column($data['activities'], 'syllabusfile');
        $DB->set_field('local_coursegen_tpl_activity', 'syllabusfile', 0, ['templateid' => $templateid]);
        $result = template_config_transfer::import((int) $course->id, $data, 'Imported', false, $templateid);

        $this->assertSame([1, 0], $exported);
        $this->assertTrue($result['ok']);
        $marks = $DB->get_records_menu('local_coursegen_tpl_activity', ['templateid' => $templateid], '', 'cmid, syllabusfile');
        $this->assertEquals(1, $marks[$resource->cmid]);
        $this->assertEquals(0, $marks[$page->cmid]);
    }

    /**
     * The selection of a space and every rule of its activities (mode, required, instruction, hint) travel with the template.
     */
    public function test_the_choice_mode_of_a_file_travels_with_the_template(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $sectionid = (int) get_fast_modinfo($course)->get_section_info(1)->id;
        $options = json_encode(['selection' => 'each', 'options' => [
            ['modname' => 'resource', 'instruction' => 'One page with the goals', 'name' => '', 'mode' => 'choice',
                'required' => false, 'teacherinstruction' => 'optional', 'teacherhint' => 'Upload the goals'],
            ['modname' => 'h5pactivity', 'instruction' => 'A short interactive task', 'name' => '', 'mode' => 'teacher_ai',
                'required' => true, 'teacherinstruction' => 'required', 'teacherhint' => 'Say the topic'],
            ['modname' => 'label', 'instruction' => 'A welcome', 'name' => '', 'mode' => 'ai'],
        ]]);
        template_persistence_service::save_sections($templateid, [[
            'sectionid' => $sectionid,
            'sectionnum' => 1,
            'behavior' => 'aimodify',
            'activities' => [],
            'instances' => [],
            'spaces' => [[
                'modname' => 'resource', 'required' => 0, 'instruction' => '', 'options' => $options,
                'aftercmid' => 0, 'sortorder' => 0,
            ]],
        ]]);

        $data = template_config_transfer::parse(json_encode(template_config_transfer::export($templateid)));
        $DB->delete_records('local_coursegen_tpl_space', ['templateid' => $templateid]);
        $result = template_config_transfer::import((int) $course->id, $data, 'Imported', false, $templateid);

        $this->assertTrue($result['ok']);
        $stored = $DB->get_field('local_coursegen_tpl_space', 'options', ['templateid' => $templateid]);
        $options = teacher_space_options::decode($stored);
        $this->assertSame('each', teacher_space_options::selection_of($stored));
        $this->assertSame(
            ['resource' => 'choice', 'h5pactivity' => 'teacher_ai', 'label' => 'ai'],
            array_column($options, 'mode', 'modname')
        );
        $this->assertSame([false, true, false], array_column($options, 'required'));
        $this->assertSame(['optional', 'required', 'optional'], array_column($options, 'teacherinstruction'));
        $this->assertSame(['Upload the goals', 'Say the topic', ''], array_column($options, 'teacherhint'));
    }

    /**
     * Content that is not a configuration of this plugin is refused.
     */
    public function test_a_file_that_is_not_a_configuration_is_refused(): void {
        $this->expectException(\moodle_exception::class);
        template_config_transfer::parse('{"format": 99}');
    }

    /**
     * Importing over a course that already has a template makes a new one unless one of the course is chosen.
     */
    public function test_import_without_a_target_makes_a_new_template_beside_the_one_of_the_course(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);

        $result = template_config_transfer::import((int) $course->id, $data, 'Second');

        $this->assertTrue($result['ok']);
        $this->assertNotSame($templateid, $result['templateid']);
        $this->assertSame('Original', $DB->get_field('local_coursegen_template', 'name', ['id' => $templateid]));
        $this->assertSame('Second', $DB->get_field('local_coursegen_template', 'name', ['id' => $result['templateid']]));
        $this->assertSame(2, $DB->count_records('local_coursegen_template', ['courseid' => $course->id]));
    }

    /**
     * A template of another course is never replaced by an import over this one.
     */
    public function test_a_target_of_another_course_is_refused(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);
        $other = $this->getDataGenerator()->create_course();
        $DB->set_field('local_coursegen_template', 'courseid', $other->id, ['id' => $templateid]);

        $result = template_config_transfer::import((int) $course->id, $data, 'Changed', false, $templateid);

        $this->assertFalse($result['ok']);
        $this->assertSame('target', $result['problems'][0]['type']);
        $this->assertSame('Original', $DB->get_field('local_coursegen_template', 'name', ['id' => $templateid]));
    }

    /**
     * The template of the course with the name and the structure of the file is suggested; with neither, a new one.
     */
    public function test_the_closest_template_of_the_course_is_suggested(): void {
        global $DB;

        [$course, $templateid] = $this->create_template();
        $data = template_config_transfer::export($templateid);
        $empty = new template(0);
        $empty->set('name', 'Other');
        $empty->set('courseid', (int) $course->id);
        $empty->create();

        $candidates = template_import_match::candidates((int) $course->id, $data);
        $this->assertSame($templateid, $candidates[0]['id']);
        $this->assertTrue($candidates[0]['samename']);
        $this->assertEquals(1.0, $candidates[0]['similarity']);
        $this->assertSame($templateid, template_import_match::suggested($candidates));

        $DB->delete_records('local_coursegen_tpl_instance', ['templateid' => $templateid]);
        $DB->delete_records('local_coursegen_tpl_activity', ['templateid' => $templateid]);
        $DB->delete_records('local_coursegen_tpl_section', ['templateid' => $templateid]);
        $candidates = template_import_match::candidates((int) $course->id, $data, 'Renamed');
        $this->assertSame(0, template_import_match::suggested($candidates));
    }
}
