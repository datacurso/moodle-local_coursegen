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

use local_coursegen\form\template_config_form;
use local_coursegen\local\models\template;
use local_coursegen\local\models\template_activity;
use local_coursegen\local\models\template_instance;
use local_coursegen\local\models\template_section;
use local_coursegen\local\service\template_export_service;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/flexsections_required_trait.php');

/**
 * Unit tests for template_export_service::build_init_payload().
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\template_export_service
 *
 * @runTestsInSeparateProcesses
 */
final class template_export_service_test extends \advanced_testcase {
    use flexsections_required_trait;

    /**
     * A real activity's own entry carries a random UUID uid, not the old
     * "cm-{templateid}-{cmid}" derived key.
     */
    public function test_real_activity_entry_carries_a_random_uuid_uid(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $template = $this->create_template($course->id);
        $templateid = $template->get('id');

        $payload = template_export_service::build_init_payload($templateid);
        $entry = $this->find_activity($payload, (int) $page->cmid);

        $this->assertNotNull($entry);
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
        $matched = preg_match($pattern, $entry['uid']);
        $this->assertSame(1, $matched);
    }

    /**
     * The language the professor picked wins over the template course's own and over the session's, and an empty one
     * leaves the template course's language as it was.
     */
    public function test_the_picked_language_is_the_language_of_the_payload(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['lang' => 'en']);
        $templateid = $this->create_template($course->id)->get('id');

        $picked = template_export_service::build_init_payload($templateid, '', 'es');
        $this->assertSame('es', $picked['lang']);
        $this->assertSame('es', $picked['course_configuration']['lang']);
        $this->assertFalse($picked['lang_auto']);

        $kept = template_export_service::build_init_payload($templateid);
        $this->assertSame('en', $kept['lang']);
        $this->assertSame('en', $kept['course_configuration']['lang']);
        // No language picked: the service detects it, and the template course's one is only the fallback.
        $this->assertTrue($kept['lang_auto']);
    }

    /**
     * The images are generated only when the professor asked for them.
     */
    public function test_images_follow_the_professors_choice(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $templateid = $this->create_template($course->id)->get('id');

        $this->assertFalse(template_export_service::build_init_payload($templateid)['with_images']);
        $this->assertTrue(template_export_service::build_init_payload($templateid, '', '', true)['with_images']);
    }

    /**
     * The mold of an H5P activity lists the images its package holds, and nothing else does.
     */
    public function test_an_h5p_mold_lists_the_images_of_its_package(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $mold = $generator->create_module('h5pactivity', [
            'course' => $course->id,
            'packagefilepath' => $CFG->dirroot . '/h5p/tests/fixtures/guess-the-answer.h5p',
        ]);
        $kept = $generator->create_module('h5pactivity', [
            'course' => $course->id,
            'packagefilepath' => $CFG->dirroot . '/h5p/tests/fixtures/guess-the-answer.h5p',
        ]);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $templateid = $this->create_template($course->id)->get('id');
        $this->mark_with_action($templateid, (int) $mold->cmid, 'template');

        $payload = template_export_service::build_init_payload($templateid);

        $images = $this->find_activity($payload, (int) $mold->cmid)['parameters']['package_images'];
        $this->assertCount(1, $images);
        $this->assertSame(['path', 'mime', 'width', 'height'], array_keys($images[0]));
        $this->assertArrayNotHasKey('package_images', $this->find_activity($payload, (int) $kept->cmid)['parameters']);
        $this->assertArrayNotHasKey('package_images', $this->find_activity($payload, (int) $page->cmid)['parameters']);
    }

    /**
     * The payload carries the template course's format, its language and the
     * course settings the new course takes as they are.
     */
    public function test_course_configuration_carries_the_format_and_settings(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course([
            'format' => 'topics',
            'lang' => 'es',
            'newsitems' => 0,
            'showreports' => 1,
            'enablecompletion' => 1,
        ]);
        $template = $this->create_template($course->id);

        $payload = template_export_service::build_init_payload($template->get('id'));
        $configuration = $payload['course_configuration'];

        $this->assertSame('topics', $configuration['format']);
        $this->assertSame(1, $configuration['enablecompletion']);
        $this->assertSame('es', $configuration['course_settings']['lang']);
        $this->assertEquals(0, $configuration['course_settings']['newsitems']);
        $this->assertEquals(1, $configuration['course_settings']['showreports']);
    }

    /**
     * A language the template leaves open travels as open, not as the language of the person exporting.
     */
    public function test_course_settings_keep_an_open_language_open(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['lang' => '']);
        $template = $this->create_template($course->id);

        $payload = template_export_service::build_init_payload($template->get('id'));

        $this->assertSame('', $payload['course_configuration']['course_settings']['lang']);
    }

    /**
     * An activity saved with action "exclude" never reaches the payload.
     */
    public function test_excluded_activity_is_left_out_of_the_payload(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $template = $this->create_template($course->id);
        $templateid = $template->get('id');
        $this->mark_excluded($templateid, (int) $page->cmid);

        $payload = template_export_service::build_init_payload($templateid);
        $entry = $this->find_activity($payload, (int) $page->cmid);

        $this->assertNull($entry);
    }

    /**
     * An activity saved with action "space" is for the professor to provide,
     * so it never reaches the payload the AI service is asked about, while
     * a neighbouring activity that is kept still does.
     */
    public function test_space_activity_is_left_out_of_the_payload(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $template = $this->create_template($course->id);
        $templateid = $template->get('id');
        $this->mark_with_action($templateid, (int) $page->cmid, 'space');

        $payload = template_export_service::build_init_payload($templateid);

        $pageentry = $this->find_activity($payload, (int) $page->cmid);
        $forumentry = $this->find_activity($payload, (int) $forum->cmid);
        $this->assertNull($pageentry);
        $this->assertNotNull($forumentry);
    }

    /**
     * A file resource marked "space" never reaches the payload either, and a
     * space saved on any other type is read as exclude, so it stays out too.
     */
    public function test_space_on_a_resource_or_on_another_type_is_left_out_of_the_payload(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $resource = $generator->create_module('resource', ['course' => $course->id]);
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $template = $this->create_template($course->id);
        $templateid = $template->get('id');
        $this->mark_with_action($templateid, (int) $resource->cmid, 'space');
        $this->mark_with_action($templateid, (int) $forum->cmid, 'space');

        $payload = template_export_service::build_init_payload($templateid);

        $this->assertNull($this->find_activity($payload, (int) $resource->cmid));
        $this->assertNull($this->find_activity($payload, (int) $forum->cmid));
    }

    /**
     * No two entries of the same payload - activities or sections - ever
     * share a uid.
     */
    public function test_every_uid_in_the_payload_is_unique(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 2]);
        $generator->create_module('page', ['course' => $course->id]);
        $generator->create_module('forum', ['course' => $course->id]);
        $template = $this->create_template($course->id);
        $templateid = $template->get('id');

        $payload = template_export_service::build_init_payload($templateid);

        $activityuids = array_column($payload['activities'], 'uid');
        $sectionuids = array_column($payload['sections_info'], 'uid');
        $uids = array_merge($activityuids, $sectionuids);

        $uniqueuids = array_unique($uids);
        $expectedcount = count($uids);
        $this->assertCount($expectedcount, $uniqueuids);
    }

    /**
     * A template instance travels with action "instance", the cmid of the
     * source it was made from and its own prompt, and never with the retired
     * "modify" action.
     */
    public function test_instance_entry_carries_the_instance_action_and_its_source(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $template = $this->create_template($course->id);
        $templateid = $template->get('id');
        $this->mark_with_action($templateid, (int) $page->cmid, 'template');
        $instance = $this->create_instance($templateid, (int) $page->cmid);
        $instanceuid = $instance->get('uid');

        $payload = template_export_service::build_init_payload($templateid);

        $entry = $this->find_activity_by_uid($payload, $instanceuid);
        $this->assertNotNull($entry);
        $this->assertSame('instance', $entry['template_behavior']['action']);
        $this->assertSame((int) $page->cmid, $entry['template_behavior']['template_source_cmid']);
        $this->assertSame('Write the intro', $entry['template_behavior']['prompt']);
        $actions = array_column(array_column($payload['activities'], 'template_behavior'), 'action');
        $this->assertNotContains('modify', $actions);
    }

    /**
     * A throwaway template pointing at the given course, with no saved
     * activity/section rows - every activity defaults to "keep".
     *
     * @param int $courseid
     * @return template
     */
    private function create_template(int $courseid): template {
        $template = new template(0, (object) [
            'name' => 'Test template',
            'courseid' => $courseid,
        ]);
        $template->create();
        return $template;
    }

    /**
     * A flexsections course: 1 and 4 are units (children 2, 3 and 5, 6), 7 closes the course.
     *
     * @return \stdClass
     */
    private function create_flexsections_course(): \stdClass {
        $this->require_flexsections();
        $course = $this->getDataGenerator()->create_course(['format' => 'flexsections', 'numsections' => 0]);
        $format = course_get_format($course);
        $parents = [1 => 0, 2 => 1, 3 => 1, 4 => 0, 5 => 4, 6 => 4, 7 => 0];
        foreach ($parents as $number => $parent) {
            $section = course_create_section($course, $number);
            $format->update_section_format_options(['id' => $section->id, 'parent' => $parent]);
        }
        rebuild_course_cache($course->id, true);
        return get_course($course->id);
    }

    /**
     * Asking for more units than a flexsections template has clones the last unit and moves the closing section.
     */
    public function test_a_flexsections_template_is_expanded_to_the_units_asked_for(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->create_flexsections_course();
        $template = $this->create_template($course->id);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 5]);
        $this->mark_with_action($template->get('id'), (int) $page->cmid, 'template');
        $instance = $this->create_instance($template->get('id'), (int) $page->cmid);
        $instance->set('sectionid', $DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 5]));
        $instance->update();

        $payload = template_export_service::build_init_payload($template->get('id'), '', '', false, 3);

        $sections = $payload['sections_info'];
        $this->assertCount(11, $sections);
        $this->assertSame(10, $payload['course_configuration']['numsections']);
        $this->assertSame([0, 0, 1, 1, 0, 4, 4, 0, 7, 7, 0], array_column($sections, 'parent_section'));
        $this->assertSame(7, $sections[10]['source_section']);
        $instances = array_filter($payload['activities'], static fn($a) => $a['template_behavior']['action'] === 'instance');
        $this->assertSame([5, 8], array_column(array_column($instances, 'parameters'), 'section'));
    }

    /**
     * A template section saved with no naming pattern is sent with the preset its select shows, so the units are numbered.
     */
    public function test_a_template_section_without_a_saved_pattern_is_sent_with_the_default_pattern(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $template = $this->create_template($course->id);
        $sectionid = (int) $DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 1]);
        (new template_section(0, (object) [
            'templateid' => $template->get('id'),
            'sectionid' => $sectionid,
            'sectionnum' => 1,
            'behavior' => template_section::BEHAVIOR_TEMPLATE,
            'namingpattern' => '',
            'namingstart' => 1,
        ]))->create();

        $payload = template_export_service::build_init_payload($template->get('id'));

        $behavior = $payload['sections_info'][1]['template_behavior'];
        $this->assertSame(template_config_form::default_naming_pattern(), $behavior['naming_pattern']);
        $this->assertSame(1, $behavior['naming_start']);
    }

    /**
     * A pattern the teacher saved is sent as it is.
     */
    public function test_a_saved_pattern_is_sent_unchanged(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $template = $this->create_template($course->id);
        $sectionid = (int) $DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 1]);
        (new template_section(0, (object) [
            'templateid' => $template->get('id'),
            'sectionid' => $sectionid,
            'sectionnum' => 1,
            'behavior' => template_section::BEHAVIOR_TEMPLATE,
            'namingpattern' => 'Tema {N}: {name}',
            'namingstart' => 1,
        ]))->create();

        $payload = template_export_service::build_init_payload($template->get('id'));

        $this->assertSame('Tema {N}: {name}', $payload['sections_info'][1]['template_behavior']['naming_pattern']);
    }

    /**
     * Without a count, or for another format, the sections are the template's own.
     */
    public function test_the_units_asked_for_change_nothing_unless_the_format_is_flexsections(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $flex = $this->create_flexsections_course();
        $same = template_export_service::build_init_payload($this->create_template($flex->id)->get('id'));
        $this->assertCount(8, $same['sections_info']);
        $this->assertArrayNotHasKey('source_section', $same['sections_info'][1]);

        $topics = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 3]);
        $payload = template_export_service::build_init_payload($this->create_template($topics->id)->get('id'), '', '', false, 6);
        $this->assertCount(4, $payload['sections_info']);
    }

    /**
     * Save an "exclude" action for one cmid of this template.
     *
     * @param int $templateid
     * @param int $cmid
     */
    private function mark_excluded(int $templateid, int $cmid): void {
        $this->mark_with_action($templateid, $cmid, 'exclude');
    }

    /**
     * Save an action for one cmid of this template.
     *
     * @param int $templateid
     * @param int $cmid
     * @param string $action
     */
    private function mark_with_action(int $templateid, int $cmid, string $action): void {
        $activity = new template_activity(0, (object) [
            'templateid' => $templateid,
            'sectionid' => 0,
            'cmid' => $cmid,
            'action' => $action,
        ]);
        $activity->create();
    }

    /**
     * Save one virtual instance of the given source for this template.
     *
     * @param int $templateid
     * @param int $sourcecmid
     * @return template_instance
     */
    private function create_instance(int $templateid, int $sourcecmid): template_instance {
        $instance = new template_instance(0, (object) [
            'uid' => 'instance-test-uid',
            'templateid' => $templateid,
            'sectionid' => 0,
            'sourcecmid' => $sourcecmid,
            'sourcename' => 'Source page',
            'name' => 'Instance page',
            'typelabel' => 'Page',
            'modname' => 'page',
            'prompt' => 'Write the intro',
        ]);
        $instance->create();
        return $instance;
    }

    /**
     * The payload's own entry for one uid, or null if it is not there.
     *
     * @param array $payload
     * @param string $uid
     * @return array|null
     */
    private function find_activity_by_uid(array $payload, string $uid): ?array {
        $activities = $payload['activities'] ?? [];
        foreach ($activities as $activity) {
            if (($activity['uid'] ?? '') === $uid) {
                return $activity;
            }
        }
        return null;
    }

    /**
     * The payload's own entry for one cmid, or null if it is not there.
     *
     * @param array $payload
     * @param int $cmid
     * @return array|null
     */
    private function find_activity(array $payload, int $cmid): ?array {
        $activities = $payload['activities'] ?? [];
        foreach ($activities as $activity) {
            $activitycmid = $activity['cmid'] ?? 0;
            $activitycmid = (int) $activitycmid;
            if ($activitycmid === $cmid) {
                return $activity;
            }
        }
        return null;
    }

    /**
     * The pictures of the course go with the run even without images, since the run can turn them on later.
     */
    public function test_pictures_of_the_course_go_with_the_run_whether_or_not_images_are_on(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course([
            'summary' => '<p>Welcome</p>[[coursegen:reference: a calm cover]]',
        ]);
        $templateid = $this->create_template($course->id)->get('id');

        $without = template_export_service::build_init_payload($templateid, '', '', false);
        $this->assertCount(1, $without['image_slots']);

        $with = template_export_service::build_init_payload($templateid, '', '', true);
        $this->assertCount(1, $with['image_slots']);
    }
}
