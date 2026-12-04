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

namespace local_coursegen\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The second step of an import: whether the configuration creates a new template or replaces one of the course.
 *
 * Custom data: candidates (see {@see \local_coursegen\local\service\template_import_match::candidates()}) and
 * suggested (the template chosen at first, 0 for a new one). The course, the uploaded file and the name chosen in the
 * first step travel as hidden fields.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_transfer_target_form extends \moodleform {
    /**
     * Define the fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $candidates = $this->_customdata['candidates'] ?? [];
        $suggested = (int) ($this->_customdata['suggested'] ?? 0);

        foreach (['courseid' => PARAM_INT, 'configfile' => PARAM_INT, 'templatename' => PARAM_TEXT] as $field => $type) {
            $mform->addElement('hidden', $field);
            $mform->setType($field, $type);
        }

        $choices = [];
        $choices[] = $mform->createElement('radio', 'targetid', '', self::label(
            get_string('template_transfer_target_new', 'local_coursegen'),
            $suggested === 0
        ), 0);
        foreach ($candidates as $candidate) {
            $choices[] = $mform->createElement('radio', 'targetid', '', self::label(
                get_string('template_transfer_target_update', 'local_coursegen', (object) [
                    'name' => s($candidate['name']),
                    'similarity' => (int) round($candidate['similarity'] * 100),
                ]) . ($candidate['samename'] ? ' · ' . get_string('template_transfer_target_samename', 'local_coursegen') : ''),
                $suggested === (int) $candidate['id']
            ), (int) $candidate['id']);
        }
        $mform->addGroup($choices, 'targetgroup', get_string('template_transfer_target', 'local_coursegen'), '<br>', false);
        $mform->setType('targetid', PARAM_INT);
        $mform->setDefault('targetid', $suggested);

        $this->add_action_buttons(true, get_string('template_transfer_import_button', 'local_coursegen'));
    }

    /**
     * The text of one choice, marked when it is the suggested one.
     *
     * @param string $text
     * @param bool $suggested
     * @return string
     */
    private static function label(string $text, bool $suggested): string {
        if (!$suggested) {
            return $text;
        }
        return $text . ' ' . \html_writer::span(get_string('template_transfer_target_suggested', 'local_coursegen'),
            'badge bg-success text-white');
    }
}
