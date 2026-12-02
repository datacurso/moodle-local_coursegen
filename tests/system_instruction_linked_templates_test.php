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
use local_coursegen\local\service\system_instruction_service;

/**
 * Deleting a system instruction tied to templates: listing them first, and untying them on delete.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\system_instruction_service
 */
final class system_instruction_linked_templates_test extends \advanced_testcase {
    /**
     * A template with the given name and instruction settings.
     *
     * @param string $name
     * @param string $mode
     * @param int $systeminstructionid
     * @param bool $allowchange
     * @return template
     */
    private function template(string $name, string $mode, int $systeminstructionid, bool $allowchange): template {
        $course = $this->getDataGenerator()->create_course();
        $template = new template(0, (object) [
            'name' => $name,
            'courseid' => $course->id,
            'instructionmode' => $mode,
            'systeminstructionid' => $systeminstructionid,
            'allowguidelinechange' => (int) $allowchange,
        ]);
        $template->create();
        return $template;
    }

    /**
     * The linked templates are the ones in the system mode tied to the instruction, ordered by name.
     */
    public function test_linked_templates_lists_only_the_tied_ones(): void {
        $this->resetAfterTest();
        $id = (int) system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.'])->get('id');
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other.'])->get('id');
        $this->template('Zeta', template::INSTRUCTION_MODE_SYSTEM, $id, false);
        $this->template('Alpha', template::INSTRUCTION_MODE_SYSTEM, $id, true);
        $this->template('Other one', template::INSTRUCTION_MODE_SYSTEM, $other, false);
        $this->template('Free', template::INSTRUCTION_MODE_NONE, 0, true);

        $names = array_map(fn(template $template) => $template->get('name'), system_instruction_service::linked_templates($id));

        $this->assertSame(['Alpha', 'Zeta'], $names);
        $this->assertSame([], system_instruction_service::linked_templates(0));
    }

    /**
     * An instruction tied to no template lists none.
     */
    public function test_an_untied_instruction_lists_no_template(): void {
        $this->resetAfterTest();
        $id = (int) system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.'])->get('id');
        $this->template('Free', template::INSTRUCTION_MODE_NONE, 0, true);

        $this->assertSame([], system_instruction_service::linked_templates($id));
    }

    /**
     * Deleting unties every tied template, back to the empty mode, and keeps each one's checkbox as it was.
     */
    public function test_delete_unties_the_templates_and_keeps_their_checkbox(): void {
        $this->resetAfterTest();
        $id = (int) system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.'])->get('id');
        $other = (int) system_instruction_service::create(['name' => 'Other', 'content' => 'Other.'])->get('id');
        $allowing = $this->template('Allowing', template::INSTRUCTION_MODE_SYSTEM, $id, true);
        $locked = $this->template('Locked', template::INSTRUCTION_MODE_SYSTEM, $id, false);
        $untouched = $this->template('Untouched', template::INSTRUCTION_MODE_SYSTEM, $other, false);

        $this->assertTrue(system_instruction_service::delete($id));

        $allowing->read();
        $locked->read();
        $untouched->read();
        $this->assertSame(template::INSTRUCTION_MODE_NONE, $allowing->get('instructionmode'));
        $this->assertSame(0, (int) $allowing->get('systeminstructionid'));
        $this->assertSame(1, (int) $allowing->get('allowguidelinechange'));
        $this->assertSame(template::INSTRUCTION_MODE_NONE, $locked->get('instructionmode'));
        $this->assertSame(0, (int) $locked->get('allowguidelinechange'));
        $this->assertSame(template::INSTRUCTION_MODE_SYSTEM, $untouched->get('instructionmode'));
        $this->assertSame($other, (int) $untouched->get('systeminstructionid'));
        $this->assertNull(system_instruction_service::get_by_id($id));
        $this->assertSame([], system_instruction_service::linked_templates($id));
    }

    /**
     * Deleting an instruction that does not exist changes nothing.
     */
    public function test_deleting_a_missing_instruction_changes_nothing(): void {
        $this->resetAfterTest();
        $id = (int) system_instruction_service::create(['name' => 'Tone', 'content' => 'Be formal.'])->get('id');
        $template = $this->template('Tied', template::INSTRUCTION_MODE_SYSTEM, $id, false);

        $this->assertFalse(system_instruction_service::delete(99999));

        $template->read();
        $this->assertSame($id, (int) $template->get('systeminstructionid'));
    }

    /**
     * The choices of the template form are the active instructions by name; the name lookup ignores deleted ones.
     */
    public function test_options_and_name_lookup_ignore_deleted_instructions(): void {
        $this->resetAfterTest();
        $beta = (int) system_instruction_service::create(['name' => 'Beta', 'content' => 'B.'])->get('id');
        $alpha = (int) system_instruction_service::create(['name' => 'Alpha', 'content' => 'A.'])->get('id');
        $gone = (int) system_instruction_service::create(['name' => 'Gone', 'content' => 'G.'])->get('id');
        system_instruction_service::delete($gone);

        $this->assertSame([$alpha => 'Alpha', $beta => 'Beta'], system_instruction_service::options());
        $this->assertSame($beta, system_instruction_service::id_by_name(' Beta '));
        $this->assertSame(0, system_instruction_service::id_by_name('Gone'));
        $this->assertSame(0, system_instruction_service::id_by_name(''));
    }
}
