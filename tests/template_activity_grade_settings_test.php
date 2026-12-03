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

use local_coursegen\local\service\template_activity_export;

/**
 * The grade to pass of a template activity travels with its settings.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\template_activity_export
 */
final class template_activity_grade_settings_test extends \advanced_testcase {
    /**
     * A quiz's grade to pass, kept in its grade item, is in the root of its tree.
     */
    public function test_a_quiz_grade_to_pass_is_in_its_settings(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'grade' => 100, 'gradepass' => 71]);
        $cm = get_fast_modinfo($course)->get_cm($quiz->cmid);

        $parameters = template_activity_export::parameters_for($cm);

        $this->assertSame(71.0, $parameters['structure']['quiz'][0]['gradepass']);
        // The module's own settings are still there.
        $this->assertEquals(100, $parameters['structure']['quiz'][0]['grade']);
    }

    /**
     * An activity with no grade item gets no grade to pass.
     */
    public function test_an_ungraded_activity_has_no_grade_to_pass(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($page->cmid);

        $parameters = template_activity_export::parameters_for($cm);

        $this->assertArrayNotHasKey('gradepass', $parameters['structure']['page'][0]);
    }
}
