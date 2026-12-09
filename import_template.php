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
 * Import the configuration of a template over a restored copy of its course.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_coursegen\form\template_transfer_import_form;
use local_coursegen\form\template_transfer_target_form;
use local_coursegen\local\service\template_config_transfer;
use local_coursegen\local\service\template_import_match;

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_coursegen_import_template');

$context = context_system::instance();
require_capability('local/coursegen:edittemplates', $context);

$PAGE->set_url('/local/coursegen/import_template.php');
$PAGE->set_title(get_string('template_import', 'local_coursegen'));
$PAGE->set_heading(get_string('template_import', 'local_coursegen'));

// First the course and the file; once the course has the structure of the file, whether it makes a new template or
// replaces one the course already has, since a course can hold several.
$form = new template_transfer_import_form($PAGE->url);
$target = null;
$notification = '';
$step = optional_param('step', '', PARAM_ALPHA);
try {
    if ($step === 'target') {
        $courseid = required_param('courseid', PARAM_INT);
        $draftid = required_param('configfile', PARAM_INT);
        $name = trim(optional_param('templatename', '', PARAM_TEXT));
        $data = template_config_transfer::parse(local_coursegen_draft_content($draftid));
        $target = local_coursegen_target_form($courseid, $data, $name);
        if ($target->is_cancelled()) {
            redirect($PAGE->url);
        }
        if ($chosen = $target->get_data()) {
            $result = template_config_transfer::import($courseid, $data, $name, false, (int) $chosen->targetid);
            $notification = local_coursegen_transfer_result($result, $courseid);
            $target = null;
        }
    } else if ($formdata = $form->get_data()) {
        $courseid = (int) $formdata->courseid;
        $name = trim((string) $formdata->templatename);
        $data = template_config_transfer::parse((string) $form->get_file_content('configfile'));
        $check = template_config_transfer::import($courseid, $data, $name, true);
        if (!$check['ok']) {
            $notification = local_coursegen_transfer_result($check, $courseid);
        } else {
            $target = local_coursegen_target_form($courseid, $data, $name);
            $target->set_data(['courseid' => $courseid, 'configfile' => (int) $formdata->configfile, 'templatename' => $name]);
        }
    }
} catch (moodle_exception $error) {
    $notification = $OUTPUT->notification($error->getMessage(), \core\output\notification::NOTIFY_ERROR);
    $target = null;
}

echo $OUTPUT->header();
echo $notification;

if ($target) {
    echo html_writer::tag('p', get_string('template_transfer_target_help', 'local_coursegen'));
    $target->display();
} else {
    echo html_writer::tag('p', get_string('template_transfer_import_help', 'local_coursegen'));
    $form->display();
}

echo $OUTPUT->footer();

/**
 * The message that tells what an import did.
 *
 * @param array $result What template_config_transfer::import() returned.
 * @param int $courseid
 * @return string
 */
function local_coursegen_transfer_result(array $result, int $courseid): string {
    global $OUTPUT;

    if ($result['ok']) {
        $a = (object) [
            'name' => s($result['name']),
            'course' => format_string(get_course($courseid)->fullname),
        ];
        $message = get_string('template_transfer_done', 'local_coursegen', $a);
        $edit = new moodle_url('/local/coursegen/edit_template.php', ['id' => $result['templateid']]);
        $message .= ' ' . html_writer::link($edit, get_string('template_transfer_open', 'local_coursegen'));
        return $OUTPUT->notification($message, \core\output\notification::NOTIFY_SUCCESS);
    }
    $lines = [];
    foreach ($result['problems'] as $problem) {
        if ($problem['type'] === 'target') {
            $lines[] = get_string('template_transfer_missing_target', 'local_coursegen');
        } else if ($problem['type'] === 'section') {
            $lines[] = get_string('template_transfer_missing_section', 'local_coursegen', $problem['section']);
        } else {
            $lines[] = get_string('template_transfer_missing_activity', 'local_coursegen', (object) [
                'modname' => s($problem['modname']),
                'name' => s($problem['name']),
                'position' => $problem['position'],
                'section' => $problem['section'],
            ]);
        }
    }
    $message = get_string('template_transfer_mismatch', 'local_coursegen') . html_writer::alist($lines);
    return $OUTPUT->notification($message, \core\output\notification::NOTIFY_ERROR);
}

/**
 * The second step of the import, with the templates of the course closest to the file first.
 *
 * @param int $courseid
 * @param array $data The configuration the file holds.
 * @param string $name The name chosen in the first step, or empty.
 * @return template_transfer_target_form
 */
function local_coursegen_target_form(int $courseid, array $data, string $name): template_transfer_target_form {
    global $PAGE;

    $candidates = template_import_match::candidates($courseid, $data, $name);
    $url = new moodle_url($PAGE->url, ['step' => 'target']);
    return new template_transfer_target_form($url, [
        'candidates' => $candidates,
        'suggested' => template_import_match::suggested($candidates),
    ]);
}

/**
 * The content of the file uploaded in the first step, still in the draft area of the person importing.
 *
 * @param int $draftid
 * @return string
 * @throws moodle_exception When the file is no longer there.
 */
function local_coursegen_draft_content(int $draftid): string {
    global $USER;

    $files = get_file_storage()->get_area_files(
        context_user::instance($USER->id)->id, 'user', 'draft', $draftid, 'id DESC', false
    );
    $file = reset($files);
    if (!$file) {
        throw new moodle_exception('template_transfer_invalid', 'local_coursegen');
    }
    return $file->get_content();
}
