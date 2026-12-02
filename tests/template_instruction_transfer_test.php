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
use local_coursegen\local\service\template_config_transfer;
use local_coursegen\local\service\template_persistence_service;

/**
 * The instruction settings of a template carried by the export and read back by the import.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\template_config_transfer
 */
final class template_instruction_transfer_test extends \advanced_testcase {
    /**
     * A template over a fresh course, with the given instruction settings.
     *
     * @param string $mode
     * @param int $systeminstructionid
     * @param string $instruction
     * @param bool $allowchange
     * @return template
     */
    private function template(string $mode, int $systeminstructionid, string $instruction, bool $allowchange): template {
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $template = new template(0, (object) ['name' => 'Transfer', 'courseid' => $course->id]);
        template_persistence_service::apply_instruction_settings(
            $template,
            $mode,
            $systeminstructionid,
            $instruction,
            FORMAT_HTML,
            $allowchange
        );
        $template->create();
        return $template;
    }

    /**
     * The instruction settings of a template, as compared after a round trip.
     *
     * @param int $templateid
     * @return array
     */
    private function settings(int $templateid): array {
        $template = new template($templateid);
        return [
            'instructionmode' => $template->get('instructionmode'),
            'systeminstructionid' => (int) $template->get('systeminstructionid'),
            'instruction' => $template->get('instruction'),
            'instructionformat' => (int) $template->get('instructionformat'),
            'allowguidelinechange' => (int) $template->get('allowguidelinechange'),
        ];
    }

    /**
     * Put a template back to the defaults, so an import has to bring every setting back.
     *
     * @param template $template
     */
    private function reset_settings(template $template): void {
        template_persistence_service::apply_instruction_settings($template, '', 0, '', FORMAT_MOODLE, false);
        $template->update();
    }

    /**
     * Exporting and importing a template keeps its settings, in each mode and with each checkbox value.
     */
    public function test_each_mode_survives_the_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $tied = (int) system_instruction_service::create(['name' => 'Formal tone', 'content' => 'Be formal.'])->get('id');
        $cases = [
            ['', 0, '', true],
            ['', 0, '', false],
            ['system', $tied, '', true],
            ['system', $tied, '', false],
            ['general', 0, '<p>Use <em>short</em> sentences.</p>', false],
        ];
        foreach ($cases as [$mode, $id, $text, $allow]) {
            $template = $this->template($mode, $id, $text, $allow);
            $templateid = (int) $template->get('id');
            $before = $this->settings($templateid);
            $json = json_encode(template_config_transfer::export($templateid));
            $this->reset_settings($template);

            $result = template_config_transfer::import((int) $template->get('courseid'), template_config_transfer::parse($json));

            $this->assertTrue($result['ok'], $mode);
            $this->assertSame($templateid, $result['templateid']);
            $this->assertSame($before, $this->settings($templateid), json_encode([$mode, $allow]));
        }
    }

    /**
     * The system instruction travels by its name, never by its id.
     */
    public function test_the_system_instruction_travels_by_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $tied = (int) system_instruction_service::create(['name' => 'Formal tone', 'content' => 'Be formal.'])->get('id');
        $template = $this->template('system', $tied, '', true);

        $data = template_config_transfer::export((int) $template->get('id'));

        $this->assertSame('system', $data['template']['instructionmode']);
        $this->assertSame('Formal tone', $data['template']['systeminstruction']);
        $this->assertArrayNotHasKey('systeminstructionid', $data['template']);
        $this->assertSame(1, $data['template']['allowguidelinechange']);
    }

    /**
     * On a site whose instruction of that name has another id, the import ties that one.
     */
    public function test_import_matches_the_instruction_by_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $tied = (int) system_instruction_service::create(['name' => 'Formal tone', 'content' => 'Be formal.'])->get('id');
        $template = $this->template('system', $tied, '', false);
        $data = template_config_transfer::export((int) $template->get('id'));
        system_instruction_service::delete($tied);
        $recreated = (int) system_instruction_service::create(['name' => 'Formal tone', 'content' => 'Be formal again.'])->get('id');

        template_config_transfer::import((int) $template->get('courseid'), $data);

        $settings = $this->settings((int) $template->get('id'));
        $this->assertSame('system', $settings['instructionmode']);
        $this->assertSame($recreated, $settings['systeminstructionid']);
    }

    /**
     * When the site has no instruction of that name, the template is imported in the empty mode, never with a dangling id.
     */
    public function test_an_unmatched_name_imports_in_the_empty_mode(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $tied = (int) system_instruction_service::create(['name' => 'Formal tone', 'content' => 'Be formal.'])->get('id');
        $template = $this->template('system', $tied, '', true);
        $data = template_config_transfer::export((int) $template->get('id'));
        $data['template']['systeminstruction'] = 'Not on this site';

        $result = template_config_transfer::import((int) $template->get('courseid'), $data);

        $this->assertTrue($result['ok']);
        $settings = $this->settings((int) $template->get('id'));
        $this->assertSame('', $settings['instructionmode']);
        $this->assertSame(0, $settings['systeminstructionid']);
        $this->assertSame(1, $settings['allowguidelinechange']);
    }

    /**
     * A file exported before these settings existed still imports, and leaves the defaults: empty mode, unchecked.
     */
    public function test_an_older_export_imports_with_the_defaults(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $template = $this->template('general', 0, '<p>Old text.</p>', true);
        $data = template_config_transfer::export((int) $template->get('id'));
        foreach (['instructionmode', 'systeminstruction', 'instruction', 'instructionformat', 'allowguidelinechange'] as $key) {
            unset($data['template'][$key]);
        }

        $parsed = template_config_transfer::parse(json_encode($data));
        $result = template_config_transfer::import((int) $template->get('courseid'), $parsed);

        $this->assertTrue($result['ok']);
        $settings = $this->settings((int) $template->get('id'));
        $this->assertSame('', $settings['instructionmode']);
        $this->assertSame(0, $settings['systeminstructionid']);
        $this->assertNull($settings['instruction']);
        $this->assertSame(0, $settings['allowguidelinechange']);
    }

    /**
     * An unknown mode in a file is imported as the empty mode instead of failing the import.
     */
    public function test_an_unknown_mode_imports_in_the_empty_mode(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $template = $this->template('', 0, '', false);
        $data = template_config_transfer::export((int) $template->get('id'));
        $data['template']['instructionmode'] = 'something';

        $result = template_config_transfer::import((int) $template->get('courseid'), $data);

        $this->assertTrue($result['ok']);
        $this->assertSame('', $this->settings((int) $template->get('id'))['instructionmode']);
    }
}
