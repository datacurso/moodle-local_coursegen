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
use local_coursegen\local\service\template_persistence_service;
use local_coursegen\local\service\template_syllabus_file;

/**
 * The kept file resources marked for it show the syllabus the professor uploaded.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\template_syllabus_file
 */
final class template_syllabus_file_test extends \advanced_testcase {
    /** @var array Base course cmid => cmid of its copy in the new course. */
    private array $keptcms = [];

    /** @var array Names => cmids of the copies in the new course. */
    private array $copies = [];

    /** @var int The template. */
    private int $templateid = 0;

    /**
     * A template that keeps two file resources, one marked to show the syllabus, and a new course with their copies.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $base = $generator->create_course(['numsections' => 1]);
        $marked = $generator->create_module('resource', ['course' => $base->id, 'section' => 1, 'name' => 'Syllabus']);
        $plain = $generator->create_module('resource', ['course' => $base->id, 'section' => 1, 'name' => 'Rules']);
        $template = new template(0);
        $template->set('name', 'Template');
        $template->set('courseid', (int) $base->id);
        $template->create();
        $this->templateid = (int) $template->get('id');
        template_persistence_service::save_sections($this->templateid, [[
            'sectionid' => (int) get_fast_modinfo($base)->get_section_info(1)->id,
            'sectionnum' => 1,
            'behavior' => 'keep',
            'activities' => [
                ['cmid' => (int) $marked->cmid, 'action' => 'keep', 'useasreference' => true, 'syllabusfile' => true,
                    'templatescope' => 'course', 'prompt' => ''],
                ['cmid' => (int) $plain->cmid, 'action' => 'keep', 'useasreference' => true, 'syllabusfile' => false,
                    'templatescope' => 'course', 'prompt' => ''],
            ],
            'instances' => [],
            'spaces' => [],
        ]]);

        // The copies the keep copier would have made in the new course.
        $target = $generator->create_course(['numsections' => 1]);
        $markedcopy = $generator->create_module('resource', ['course' => $target->id, 'section' => 1, 'name' => 'Syllabus']);
        $plaincopy = $generator->create_module('resource', ['course' => $target->id, 'section' => 1, 'name' => 'Rules']);
        $this->keptcms = [(int) $marked->cmid => (int) $markedcopy->cmid, (int) $plain->cmid => (int) $plaincopy->cmid];
        $this->copies = ['marked' => (int) $markedcopy->cmid, 'plain' => (int) $plaincopy->cmid];
    }

    /**
     * The syllabus a professor uploaded, where the plugin keeps it.
     *
     * @return \stored_file
     */
    private function syllabus(): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'local_coursegen',
            'filearea' => 'syllabus',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'my-syllabus.pdf',
        ], 'syllabus content');
    }

    /**
     * The files of a resource's content area: filename => sortorder.
     *
     * @param int $cmid
     * @return array
     */
    private function content_files(int $cmid): array {
        $context = \context_module::instance($cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'filename', false);
        $names = [];
        foreach ($files as $file) {
            $names[$file->get_filename()] = (int) $file->get_sortorder();
        }
        return $names;
    }

    /**
     * The revision of a resource.
     *
     * @param int $cmid
     * @return int
     */
    private function revision(int $cmid): int {
        global $DB;
        $cm = get_coursemodule_from_id('resource', $cmid, 0, false, MUST_EXIST);
        return (int) $DB->get_field('resource', 'revision', ['id' => $cm->instance]);
    }

    /**
     * The marked copy shows only the syllabus, as its main file, with a new revision; the other copy is untouched.
     */
    public function test_the_marked_resource_shows_the_syllabus(): void {
        $plainfiles = $this->content_files($this->copies['plain']);
        $markedrevision = $this->revision($this->copies['marked']);
        $plainrevision = $this->revision($this->copies['plain']);

        $replaced = template_syllabus_file::apply($this->templateid, $this->keptcms, [], $this->syllabus());

        $this->assertSame([$this->copies['marked']], $replaced);
        $this->assertSame(['my-syllabus.pdf' => 1], $this->content_files($this->copies['marked']));
        $this->assertSame($markedrevision + 1, $this->revision($this->copies['marked']));
        $this->assertSame($plainfiles, $this->content_files($this->copies['plain']));
        $this->assertSame($plainrevision, $this->revision($this->copies['plain']));
    }

    /**
     * The copy of a repeated unit shows the syllabus too.
     */
    public function test_the_copy_of_a_repeated_unit_shows_the_syllabus(): void {
        $basecmid = array_search($this->copies['marked'], $this->keptcms, true);
        $clonecms = [2 => [$basecmid => $this->copies['plain']]];

        template_syllabus_file::apply($this->templateid, [], $clonecms, $this->syllabus());

        $this->assertSame(['my-syllabus.pdf' => 1], $this->content_files($this->copies['plain']));
    }

    /**
     * Without an uploaded syllabus the marked copy keeps the template's file.
     */
    public function test_without_a_syllabus_the_file_stays(): void {
        $before = $this->content_files($this->copies['marked']);
        $revision = $this->revision($this->copies['marked']);

        $replaced = template_syllabus_file::apply($this->templateid, $this->keptcms, [], null);

        $this->assertSame([], $replaced);
        $this->assertNotEmpty($before);
        $this->assertSame($before, $this->content_files($this->copies['marked']));
        $this->assertSame($revision, $this->revision($this->copies['marked']));
    }
}
