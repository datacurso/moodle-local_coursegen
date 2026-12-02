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

/**
 * Template name and description form.
 *
 * @package    local_coursegen
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for naming a course template.
 */
class template_name_form extends \moodleform {
    /** The data-form hook of this form, read by the template editor script. */
    const HOOK_FORM = 'local_coursegen/template/name-form';

    /** The data-region hook of the name field. */
    const HOOK_NAME = 'local_coursegen/template/template-name';

    /** The data-region hook of the description field. */
    const HOOK_DESCRIPTION = 'local_coursegen/template/template-description';

    /** The data-region hook of the instruction mode select. */
    const HOOK_INSTRUCTION_MODE = 'local_coursegen/template/instruction-mode';

    /** The data-region hook of the system instruction select. */
    const HOOK_SYSTEM_INSTRUCTION = 'local_coursegen/template/system-instruction';

    /** The data-region hook of the link that opens the selected system instruction for editing. */
    const HOOK_SYSTEM_INSTRUCTION_EDIT = 'local_coursegen/template/system-instruction-edit';

    /** The data-region hook of the checkbox that lets the course creator change the guideline. */
    const HOOK_ALLOW_GUIDELINE_CHANGE = 'local_coursegen/template/allow-guideline-change';

    /** The name of the general instruction editor. */
    const EDITOR_INSTRUCTION = 'templateinstruction';

    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        // Change tracking stays ENABLED (Moodle's default) — see the
        // matching note on course_picker_form::definition() for why.

        $mform->updateAttributes(['data-form' => self::HOOK_FORM]);

        $nameattributes = ['size' => 60, 'data-region' => self::HOOK_NAME];
        $namelabel = get_string('template_name', 'local_coursegen');
        $mform->addElement('text', 'templatename', $namelabel, $nameattributes);
        $mform->setType('templatename', PARAM_TEXT);
        $requiredmessage = get_string('required');
        $mform->addRule('templatename', $requiredmessage, 'required', null, 'client');
        $mform->addHelpButton('templatename', 'template_name', 'local_coursegen');

        $descattributes = ['rows' => 3, 'cols' => 60, 'data-region' => self::HOOK_DESCRIPTION];
        $desclabel = get_string('template_description', 'local_coursegen');
        $mform->addElement('textarea', 'templatedesc', $desclabel, $descattributes);
        $mform->setType('templatedesc', PARAM_TEXT);

        $this->add_instruction_elements();
    }

    /**
     * The instruction the template brings: none, a tied system instruction or a general instruction of its own,
     * and whether the course creator may change the guideline.
     */
    private function add_instruction_elements(): void {
        $mform = $this->_form;
        $template = \local_coursegen\local\models\template::class;

        $modes = [
            $template::INSTRUCTION_MODE_NONE => get_string('template_instruction_mode_none', 'local_coursegen'),
            $template::INSTRUCTION_MODE_SYSTEM => get_string('template_instruction_mode_system', 'local_coursegen'),
            $template::INSTRUCTION_MODE_GENERAL => get_string('template_instruction_mode_general', 'local_coursegen'),
        ];
        $modelabel = get_string('template_instruction_mode', 'local_coursegen');
        $mform->addElement('select', 'instructionmode', $modelabel, $modes, ['data-region' => self::HOOK_INSTRUCTION_MODE]);
        $mform->setType('instructionmode', PARAM_ALPHA);
        $mform->setDefault('instructionmode', $template::INSTRUCTION_MODE_NONE);
        $mform->addHelpButton('instructionmode', 'template_instruction_mode', 'local_coursegen');

        $this->add_system_instruction_element();

        $editorlabel = get_string('template_instruction_general', 'local_coursegen');
        $editoroptions = ['maxfiles' => 0, 'autosave' => false, 'enable_filemanagement' => false];
        $mform->addElement('editor', self::EDITOR_INSTRUCTION, $editorlabel, ['rows' => 6], $editoroptions);
        $mform->setType(self::EDITOR_INSTRUCTION, PARAM_RAW);
        $mform->addHelpButton(self::EDITOR_INSTRUCTION, 'template_instruction_general', 'local_coursegen');
        $mform->hideIf(self::EDITOR_INSTRUCTION, 'instructionmode', 'neq', $template::INSTRUCTION_MODE_GENERAL);

        $allowlabel = get_string('template_allow_guideline_change', 'local_coursegen');
        $allowattributes = ['data-region' => self::HOOK_ALLOW_GUIDELINE_CHANGE];
        $mform->addElement('advcheckbox', 'allowguidelinechange', $allowlabel, '', $allowattributes, [0, 1]);
        $mform->setDefault('allowguidelinechange', 0);
        $mform->addHelpButton('allowguidelinechange', 'template_allow_guideline_change', 'local_coursegen');
        $mform->hideIf('allowguidelinechange', 'instructionmode', 'eq', $template::INSTRUCTION_MODE_GENERAL);
    }

    /**
     * The select of the system instruction tied to the template, or a card asking to create one when there is none.
     */
    private function add_system_instruction_element(): void {
        global $OUTPUT;

        $mform = $this->_form;
        $systemmode = \local_coursegen\local\models\template::INSTRUCTION_MODE_SYSTEM;
        $options = \local_coursegen\local\service\system_instruction_service::options();
        if ($options === []) {
            $createurl = '';
            if (has_capability('local/coursegen:createsysteminstructions', \context_system::instance())) {
                $url = new \moodle_url('/local/coursegen/edit_system_instruction.php');
                $createurl = $url->out(false);
            }
            $card = $OUTPUT->render_from_template('local_coursegen/template_instruction_missing', ['createurl' => $createurl]);
            $mform->addElement('static', 'systeminstructionmissing', '', $card);
            $mform->hideIf('systeminstructionmissing', 'instructionmode', 'neq', $systemmode);
            return;
        }
        $label = get_string('template_instruction_system', 'local_coursegen');
        $attributes = ['data-region' => self::HOOK_SYSTEM_INSTRUCTION];
        $mform->addElement('select', 'systeminstructionid', $label, $options, $attributes);
        $mform->setType('systeminstructionid', PARAM_INT);
        $mform->hideIf('systeminstructionid', 'instructionmode', 'neq', $systemmode);
        $this->add_system_instruction_edit_link();
    }

    /**
     * The link that opens the selected system instruction in its edit page, for whoever may edit instructions.
     *
     * It opens in a new tab so the template being edited is not left; its address follows the select
     * (amd/src/local/template/instruction_link.js).
     */
    private function add_system_instruction_edit_link(): void {
        global $PAGE;

        if (!has_capability('local/coursegen:editsysteminstructions', \context_system::instance())) {
            return;
        }
        $mform = $this->_form;
        $base = new \moodle_url('/local/coursegen/edit_system_instruction.php');
        $link = \html_writer::link('#', get_string('template_instruction_system_edit', 'local_coursegen'), [
            'data-region' => self::HOOK_SYSTEM_INSTRUCTION_EDIT,
            'data-baseurl' => $base->out(false),
            'target' => '_blank',
            'rel' => 'noopener',
            'hidden' => 'hidden',
        ]);
        $mform->addElement('static', 'systeminstructionedit', '', $link);
        $systemmode = \local_coursegen\local\models\template::INSTRUCTION_MODE_SYSTEM;
        $mform->hideIf('systeminstructionedit', 'instructionmode', 'neq', $systemmode);
        $PAGE->requires->js_call_amd('local_coursegen/local/template/instruction_link', 'init');
    }

    /**
     * The values of the form for a saved template's instruction settings.
     *
     * @param \local_coursegen\local\models\template $template
     * @return array
     */
    public static function instruction_data(\local_coursegen\local\models\template $template): array {
        return [
            'instructionmode' => (string) $template->get('instructionmode'),
            'systeminstructionid' => (int) $template->get('systeminstructionid'),
            self::EDITOR_INSTRUCTION => [
                'text' => (string) $template->get('instruction'),
                'format' => (int) $template->get('instructionformat'),
            ],
            'allowguidelinechange' => (int) $template->get('allowguidelinechange'),
        ];
    }
}
