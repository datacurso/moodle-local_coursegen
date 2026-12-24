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

use local_coursegen\local\service\create_mod_service;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/aiprovider_datacurso_stub.php');

/**
 * An AI result without mod_settings creates its activity cleanly.
 *
 * The course service leaves mod_settings out for the activity types that need none.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\create_mod_service
 */
final class create_mod_without_settings_test extends \advanced_testcase {
    /**
     * A page without mod_settings is created and raises no PHP warning.
     */
    public function test_page_without_mod_settings_is_created(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $PAGE->set_course($course);

        $warnings = [];
        set_error_handler(function (int $number, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        }, E_WARNING);
        try {
            create_mod_service::create_from_ai_result(['resource_type' => 'page', 'parameters' => [
                'modulename' => 'page',
                'name' => 'Parts of a volcano',
                'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                'visible' => 1,
                'cmidnumber' => '',
                'page' => ['text' => '<p>The crater</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
                'content' => '<p>The crater</p>',
                'display' => 5,
                'printintro' => 0,
                'printlastmodified' => 1,
            ]], $course, 1);
        } finally {
            restore_error_handler();
        }

        $mentions = array_filter($warnings, static fn(string $message): bool => str_contains($message, 'mod_settings'));
        $this->assertSame([], array_values($mentions));
        $this->assertTrue($DB->record_exists('page', ['course' => $course->id, 'name' => 'Parts of a volcano']));
    }
}
