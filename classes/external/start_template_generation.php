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
 * Starts a course generation from a saved template.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use aiprovider_datacurso\local\plugin_settings;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\models\course_session;
use local_coursegen\local\models\template;
use local_coursegen\local\service\course_session_service;
use local_coursegen\local\service\system_instruction_service;
use local_coursegen\local\service\teacher_space_choices;
use local_coursegen\local\service\template_ai_api_service;
use local_coursegen\local\service\template_course_image_slots;
use local_coursegen\local\service\template_export_service;
use local_coursegen\local\service\template_reference_uploads;
use local_coursegen\local\service\template_run_summary;
use local_coursegen\local\service\template_units;
use local_coursegen\local\space\activity_spaces;
use local_coursegen\local\space\space_files_request;
use local_coursegen\local\tenancy;

defined('MOODLE_INTERNAL') || die();

/**
 * Exports a template, sends it to the AI service, attaches the syllabus and starts the run.
 */
class start_template_generation extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'templateid' => new external_value(PARAM_INT, 'Template ID'),
            'prompt' => new external_value(PARAM_RAW, 'The professor\'s general instruction', VALUE_DEFAULT, ''),
            'draftitemid' => new external_value(PARAM_INT, 'Draft item id of the syllabus, 0 for none', VALUE_DEFAULT, 0),
            'lang' => new external_value(
                PARAM_LANG,
                'Language of the generated course, empty for the template\'s',
                VALUE_DEFAULT,
                ''
            ),
            'withimages' => new external_value(PARAM_BOOL, 'Whether to generate images', VALUE_DEFAULT, false),
            'units' => new external_value(
                PARAM_INT,
                'Number of units wanted; only a template with units (Flexible sections) takes it, null for its own',
                VALUE_DEFAULT,
                null
            ),
            'systeminstructionid' => new external_value(
                PARAM_INT,
                'Institutional guideline (system instruction) id; its text is read here, never taken from the client',
                VALUE_DEFAULT,
                null
            ),
            'spacefiles' => new external_multiple_structure(
                new external_single_structure([
                    'cmid' => new external_value(PARAM_INT, 'Course module id of the space in the template course'),
                    'draftitemid' => new external_value(PARAM_INT, 'Draft item id of the file the teacher brought'),
                ]),
                'The files the teacher brought for the spaces of the template',
                VALUE_DEFAULT,
                []
            ),
            'spaceactivities' => new external_multiple_structure(
                new external_single_structure([
                    'uid' => new external_value(PARAM_ALPHANUMEXT, 'Uid of the space of the template'),
                    'cmid' => new external_value(PARAM_INT, 'Course module id of the activity the teacher brings'),
                ]),
                'The activities the teacher brings to the spaces of the template',
                VALUE_DEFAULT,
                []
            ),
            'spacechoices' => new external_multiple_structure(
                new external_single_structure([
                    'uid' => new external_value(PARAM_ALPHANUMEXT, 'Uid of the space of the template'),
                    'modname' => new external_value(PARAM_PLUGIN, 'The activity the teacher adds in that space'),
                    'instruction' => new external_value(PARAM_RAW, 'What the teacher asks for it', VALUE_DEFAULT, ''),
                    'mode' => new external_value(
                        PARAM_ALPHA,
                        'For a File the teacher decides on: teacher (they upload it) or ai; empty keeps the option\'s own',
                        VALUE_DEFAULT,
                        ''
                    ),
                ]),
                'The activities the teacher adds in the spaces of the template, which the AI writes',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Start the generation.
     *
     * @param int $templateid
     * @param string $prompt
     * @param int $draftitemid
     * @param string $lang
     * @param bool $withimages
     * @param int|null $units Number of units wanted, null for the template's own.
     * @param int|null $systeminstructionid Institutional guideline id, null for none.
     * @param array $spacefiles Each: cmid, draftitemid.
     * @param array $spaceactivities Each: uid (of the space), cmid (of the activity).
     * @param array $spacechoices Each: uid (of the space), modname, instruction and mode of the activity the teacher adds.
     * @return array
     */
    public static function execute(
        $templateid,
        $prompt = '',
        $draftitemid = 0,
        $lang = '',
        $withimages = false,
        $units = null,
        $systeminstructionid = null,
        $spacefiles = [],
        $spaceactivities = [],
        $spacechoices = []
    ) {
        plugin_settings::require_enabled('local_coursegen');

        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'templateid' => $templateid,
            'prompt' => $prompt,
            'draftitemid' => $draftitemid,
            'lang' => $lang,
            'withimages' => $withimages,
            'units' => $units,
            'systeminstructionid' => $systeminstructionid,
            'spacefiles' => $spacefiles,
            'spaceactivities' => $spaceactivities,
            'spacechoices' => $spacechoices,
        ]);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/coursegen:createtemplatecoursewithai', $context);
        if ($params['draftitemid'] > 0 || !empty($params['spacefiles'])) {
            require_capability('local/coursegen:uploadcoursesyllabus', $context);
        }
        // Refused before anything is sent: a space that is not the template's, or a required one with no file.
        $spaces = space_files_request::validated($params['templateid'], (int) $USER->id, $params['spacefiles']);
        // The same for the activities the teacher brings to the spaces: each one fits its space, none is missing.
        $spaceactivities = [];
        if (activity_spaces::ENABLED) {
            $spaceactivities = activity_spaces::validated($params['templateid'], (int) $USER->id, $params['spaceactivities']);
        }
        if ($params['withimages']) {
            require_capability('local/coursegen:generatecourseimages', $context);
        }
        // With the site image mode disabled no image is generated, whatever the client sent.
        $withimages = (bool) $params['withimages'] && \local_coursegen\local\image_generation\activities::images_enabled();
        // The activities the teacher adds in the spaces: each one allowed there, none of the required ones missing.
        $spacechoices = teacher_space_choices::validated($params['templateid'], $params['spacechoices']);
        $spaces = self::files_of_choices((int) $params['templateid'], $spaces, $spacechoices);
        $template = template::get_record(['id' => $params['templateid']]);
        if (!$template) {
            throw new \moodle_exception('invalidtemplate', 'local_coursegen');
        }
        // The template decides the guideline and adds its own instruction: the client's choice counts only when allowed.
        $requestedguideline = $params['systeminstructionid'] ?? 0;
        $guidelineid = system_instruction_service::guideline_for_template($template, (int) $requestedguideline);
        $prompt = system_instruction_service::prompt_with_template_instruction($template, $params['prompt']);
        [$payload, $coursedata] = self::prepare(
            (int) $params['templateid'],
            $prompt,
            $params['lang'],
            $withimages,
            $params['units'],
            $guidelineid,
            $spacechoices
        );

        // Read first: a reference marker with no usable target is refused before a session exists.
        $referenceuploads = template_reference_uploads::plan($payload);
        $slots = template_course_image_slots::for_run(get_course((int) $template->get('courseid')), $withimages);
        $referenceuploads = array_merge($referenceuploads, template_course_image_slots::uploads($slots));

        $api = new template_ai_api_service();
        $threadid = $api->init($payload);
        template_reference_uploads::send($api, $threadid, $referenceuploads);

        $file = self::draft_file($params['draftitemid']);
        if ($file !== null) {
            $api->upload_reference_file($threadid, $file);
        }

        // The exact payload the run was given, kept alongside the session:
        // a preview reading it back later must see what the run saw, not the
        // template's course as it happens to look whenever the preview loads.
        // The syllabus's name is kept too, so the course says later what it was made from.
        $coursedata['syllabus'] = $file !== null ? $file->get_filename() : '';
        // The three instructions of the run are kept apart, so the course says later which one came from where.
        $coursedata['templateinstruction'] = system_instruction_service::template_instruction_text($template);
        $coursedata['teacherprompt'] = (string) $params['prompt'];
        // Copied into the course when it is created, each in the place of its space.
        $coursedata['space_activities'] = $spaceactivities;
        $session = new course_session(0, (object) [
            'userid' => (int) $USER->id,
            'session_id' => $threadid,
            'status' => course_session::STATUS_PENDING,
            'templateid' => (int) $params['templateid'],
            'coursedata' => json_encode($coursedata),
        ]);
        $session->create();
        if ($file !== null) {
            course_session_service::keep_syllabus((int) $session->get('id'), $file);
        }
        $sessionid = (int) $session->get('id');
        space_files_request::store($spaces, (int) $USER->id, $sessionid);

        // Nothing has run yet: consuming the stream is what drives the
        // generation, so the caller opens this URL and watches it happen,
        // rather than starting a blind run and asking whether it is done.
        return [
            'threadid' => $threadid,
            'sessionid' => (int) $session->get('id'),
            'streamurl' => $api->stream_url($threadid),
            // What the run is generated with, as the first message of its thread shows it.
            'summary' => json_encode(template_run_summary::from_coursedata($coursedata)),
        ];
    }

    /**
     * The payload of the run and the data its session keeps, both built from the same guideline id.
     *
     * The syllabus name is not known yet, so it starts empty and the caller sets it once the file is attached.
     *
     * @param int $templateid
     * @param string $prompt
     * @param string $lang
     * @param bool $withimages
     * @param int|null $units
     * @param int|null $systeminstructionid Institutional guideline id, null for none.
     * @param array $spacechoices The activities the teacher adds in the spaces (teacher_space_choices::validated()).
     * @return array [payload, coursedata]
     */
    public static function prepare(
        int $templateid,
        string $prompt,
        string $lang,
        bool $withimages,
        ?int $units,
        ?int $systeminstructionid = null,
        array $spacechoices = []
    ): array {
        $guidelineid = (int) $systeminstructionid;
        $payload = self::payload_for($templateid, $prompt, $lang, $withimages, $units, $guidelineid, $spacechoices);
        // A deleted or empty guideline sends no text, so the session must not claim it was used.
        $kept = isset($payload['instructions']) ? $guidelineid : 0;
        return [$payload, self::coursedata_for($templateid, $payload, '', $kept)];
    }

    /**
     * The payload of the run, with the units the professor asked for when they differ from the template's.
     *
     * The number comes from the client, so it is kept between 1 and the maximum here, and a template
     * with no units (any other format) or an unchanged count is exported exactly as it is.
     *
     * @param int $templateid
     * @param string $prompt
     * @param string $lang
     * @param bool $withimages
     * @param int|null $units
     * @param int|null $systeminstructionid Institutional guideline id; only its stored text travels, and only when it resolves.
     * @param array $spacechoices The activities the teacher adds in the spaces (teacher_space_choices::validated()).
     * @return array
     */
    public static function payload_for(
        int $templateid,
        string $prompt,
        string $lang,
        bool $withimages,
        ?int $units,
        ?int $systeminstructionid = null,
        array $spacechoices = []
    ): array {
        $template = template::get_record(['id' => $templateid]);
        if (!$template) {
            throw new \moodle_exception('invalidtemplate', 'local_coursegen');
        }
        $modinfo = get_fast_modinfo(get_course((int) $template->get('courseid')));
        return template_export_service::build_init_payload(
            $templateid,
            $prompt,
            $lang,
            $withimages,
            template_units::requested($modinfo, $units),
            self::guideline_text((int) $systeminstructionid),
            $spacechoices
        );
    }

    /**
     * The stored text of a guideline, empty when none was chosen or it is missing, deleted or empty.
     *
     * Same resolution as the free mode, which ignores such an id silently. A guideline of another
     * Workplace tenant resolves to nothing as well: a tenant only ever reads its own guidelines.
     *
     * @param int $systeminstructionid
     * @return string
     */
    private static function guideline_text(int $systeminstructionid): string {
        if ($systeminstructionid <= 0) {
            return '';
        }
        if (system_instruction_service::get_by_id($systeminstructionid, tenancy::get_tenant_id()) === null) {
            return '';
        }
        return system_instruction_service::get_instruction_content($systeminstructionid);
    }

    /**
     * What the session keeps of the run: the template, the exact payload, the syllabus and, when chosen, the guideline.
     *
     * The guideline keys are the ones the free mode stores, and are only there when a guideline was chosen.
     *
     * @param int $templateid
     * @param array $payload
     * @param string $syllabus Name of the attached syllabus, empty for none.
     * @param int $systeminstructionid
     * @return array
     */
    public static function coursedata_for(int $templateid, array $payload, string $syllabus, int $systeminstructionid): array {
        $coursedata = [
            'templateid' => $templateid,
            'payload' => $payload,
            'syllabus' => $syllabus,
        ];
        if ($systeminstructionid > 0) {
            $coursedata['local_coursegen_use_system_instruction'] = 1;
            $coursedata['local_coursegen_select_system_instruction'] = $systeminstructionid;
        }
        return $coursedata;
    }

    /**
     * The first real file in a draft area, or null when there is none.
     *
     * @param int $draftitemid
     * @return \stored_file|null
     */
    private static function draft_file(int $draftitemid): ?\stored_file {
        return \local_coursegen\local\service\draft_file::first($draftitemid);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'threadid' => new external_value(PARAM_TEXT, 'Generation thread id'),
            'sessionid' => new external_value(PARAM_INT, 'Local session id'),
            'streamurl' => new external_value(PARAM_URL, 'SSE URL whose consumption runs the generation'),
            'summary' => new external_value(PARAM_RAW, 'JSON context of the run summary: what the run is generated with'),
        ]);
    }

    /**
     * The files of a request, checked against the choices of the teacher: the File the teacher picked to upload in a
     * space must come with its file, and the file of a space where the teacher did not pick to upload it is dropped.
     *
     * @param int $templateid
     * @param array $drafts The draft of each filled space, by cmid.
     * @param array[] $spacechoices What teacher_space_choices::validated() returned.
     * @return array<int,int>
     * @throws \moodle_exception When the File the teacher picked to upload has no file.
     */
    private static function files_of_choices(int $templateid, array $drafts, array $spacechoices): array {
        $uploads = [];
        foreach ($spacechoices as $choice) {
            if ($choice['mode'] === \local_coursegen\local\service\teacher_space_options::MODE_TEACHER) {
                $uploads[(int) $choice['cmid']] = true;
            }
        }
        foreach (array_keys($uploads) as $cmid) {
            if (!isset($drafts[$cmid])) {
                throw new \moodle_exception('courseai_template_choice_space_missing_error', 'local_coursegen');
            }
        }
        foreach (\local_coursegen\local\space\upload_spaces::choice_records_of($templateid) as $space) {
            $cmid = teacher_space_choices::cmid_of($space);
            if (!isset($uploads[$cmid])) {
                unset($drafts[$cmid]);
            }
        }
        return $drafts;
    }
}
