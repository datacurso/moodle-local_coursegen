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
 * AI Course Creation Wizard - Step 1: Context
 *
 * @package    local_coursegen
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use aiprovider_datacurso\local\plugin_settings;

require('../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_login();
plugin_settings::require_enabled('local_coursegen');

// Check permissions: the full creation set (a fixed list of four capabilities)
// in at least one category, the same gate as the button and the web services
// of the flow. It is checked per category, so Workplace tenant administrators
// and teachers who hold it only in the categories of their tenant are accepted.
\local_coursegen\local\service\creation_permissions::require_anywhere();

// Set up the page through the admin tree entry registered in settings.php (the
// Workplace page, or the core page gated by the capability on plain Moodle LMS).
\local_coursegen\admin\external_page::setup('local_coursegen_addnewcourseai', ['pagelayout' => 'popup']);
$systemcontext = context_system::instance();
$url = new moodle_url('/local/coursegen/aicoursecreation.php');
$PAGE->set_title(get_string('createwithai', 'local_coursegen'));
// Boost's popup layout still reserves margin-top on #page for a site navbar
// that this page never renders (nonavbar) — drop it so the app layout can
// reach the true top of the viewport (see aicoursecreation.css).
$PAGE->add_body_class('local-coursegen-aicoursecreation');

// This page is the whole screen of the course creator: the HTML the site adds to every page (support and chat
// widgets, social buttons, banners) is left out of it for this request only.
$CFG->additionalhtmlhead = '';
$CFG->additionalhtmltopofbody = '';
$CFG->additionalhtmlfooter = '';

// Load courseai CSS + sidebar CSS. Direct plugin stylesheets get NO revision
// from Moodle's cache pipeline, so browsers keep stale copies across plugin
// upgrades — bust them with the plugin version.
$cssrev = get_config('local_coursegen', 'version');
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/aicoursecreation.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/chatui.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/sidebar.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_mode_prompt.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_space_card.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_left_column.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_left_cards.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_top_bar.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_images_panel.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/template_repeat_count.css', ['v' => $cssrev]));
$PAGE->requires->css(new moodle_url('/local/coursegen/styles/start_chooser.css', ['v' => $cssrev]));

use local_coursegen\local\models\course_session;
use local_coursegen\local\service\course_session_service;
use local_coursegen\local\service\system_instruction_service;
use local_coursegen\local\tenancy;

$resumesessionid = optional_param('sessionid', 0, PARAM_INT);
// The session open on the page, marked in the list of recent courses.
$selectedsessionid = $resumesessionid;
$templatesession = null;
$templaterunsummary = null;
$showsessionsview = optional_param('view', '', PARAM_ALPHA) === 'courses';
// A fresh visit opens on the choice of starting point: the parameter being
// absent is what means "nothing chosen yet", so a card writes its own value
// (free or template) and the old ?mode=template link keeps landing straight
// on the template column.
$modeparam = optional_param('mode', null, PARAM_ALPHA);
// A generation made from a template has its own page: its session id in the address is not the resume of a free-mode
// plan, so it opens the template mode and the free-mode resume is left alone.
if ($resumesessionid > 0) {
    $opened = $DB->get_record(
        'local_coursegen_course_sessions',
        ['id' => $resumesessionid, 'userid' => $USER->id],
        'id, templateid, coursedata'
    );
    if ($opened && !empty($opened->templateid)) {
        $resumesessionid = 0;
        $modeparam = 'template';
        $templatesession = ['id' => (int) $opened->id, 'created' => false];
        $openedrecord = new course_session((int) $opened->id);
        $createdcourseid = (int) ($openedrecord->get('courseid') ?? 0);
        if (
            (int) $openedrecord->get('status') === course_session::STATUS_CREATED && $createdcourseid > 0
                && $DB->record_exists('course', ['id' => $createdcourseid])
        ) {
            // What the finished course holds, counted in the course itself: every section, the general one too, as
            // the live run counts the sections of the template.
            $modinfo = get_fast_modinfo($createdcourseid, -1);
            $templatesession = [
                'id' => (int) $opened->id,
                'created' => true,
                'courseurl' => (new moodle_url('/course/view.php', ['id' => $createdcourseid]))->out(false),
                'sections' => count($modinfo->get_section_info_all()),
                'activities' => count($modinfo->get_cms()),
                // The conversation of the run, replayed in the thread under its first message.
                'history' => \local_coursegen\local\service\template_run_history::for_page($openedrecord),
            ];
            // What the course was generated with, as the first message of its thread.
            $templaterunsummary = \local_coursegen\local\service\template_run_summary::from_coursedata(
                (array) json_decode((string) $opened->coursedata, true)
            );
        } else {
            // A run that did not finish opens where it was, paused, for the person to resume it.
            $templatesession = \local_coursegen\local\service\template_resume::for_page(
                $openedrecord,
                (array) json_decode((string) $opened->coursedata, true)
            ) ?? $templatesession;
        }
    }
}
$templatemodeactive = $modeparam === 'template';

// Each way of creating a course is its own capability. A user who has only one of
// them is taken to that mode and is not offered the other, nor the choice.
// Each mode is offered where the user holds the full creation set with its capability, checked per category
// so the capabilities held only in the categories of a Workplace tenant count too.
$canfree = \local_coursegen\local\service\creation_permissions::can_create_anywhere(
    null,
    [\local_coursegen\local\service\creation_permissions::FREE_CAPABILITY]
);
$cantemplate = \local_coursegen\local\service\creation_permissions::can_create_anywhere(
    null,
    [\local_coursegen\local\service\creation_permissions::TEMPLATE_CAPABILITY]
);
if (!$canfree) {
    $templatemodeactive = true;
}
if (!$cantemplate) {
    $templatemodeactive = false;
}
$hasbothmodes = $canfree && $cantemplate;

// A resumed session skips the choice, as it was already made.
$startchooser = $hasbothmodes && !$resumesessionid && $modeparam === null;

// Load the institutional guidelines the user's tenant may use.
$systeminstructions = system_instruction_service::page_items(tenancy::get_tenant_id());

// Load available course templates.
$coursetemplates = [];
$tplrecords = [];
if ($cantemplate) {
    // A hidden template is kept but not offered.
    $tplrecords = \local_coursegen\local\models\template::get_records(['visible' => 1], 'name', 'ASC');
}
foreach ($tplrecords as $tpl) {
    $tplcourse = $DB->get_record('course', ['id' => $tpl->get('courseid')], 'id, fullname', IGNORE_MISSING);
    $tplcoursefullname = '';
    if ($tplcourse) {
        $tplcoursefullname = format_string($tplcourse->fullname);
    }
    $coursetemplates[] = [
        'id' => (int) $tpl->get('id'),
        'name' => $tpl->get('name'),
        'courseid' => (int) $tpl->get('courseid'),
        'coursefullname' => $tplcoursefullname,
        'description' => $tpl->get('description') ?? '',
    ];
}

// Get available languages (only those supported by the plugin).
$supportedlangs = ['es', 'en', 'de', 'ru', 'pt', 'fr', 'id'];
$alllanguages = get_string_manager()->get_list_of_languages(null, 'iso6391');

$languageoptions = [];
foreach ($supportedlangs as $code) {
    if (isset($alllanguages[$code])) {
        $languageoptions[] = [
            'code' => $code,
            'name' => $alllanguages[$code] . ' (' . strtoupper($code) . ')',
        ];
    }
}

// Helper to build session data array.
$buildsessiondata = function ($session, $maxtitle = 50) use ($selectedsessionid) {
    $istemplate = !empty($session->get('templateid'));
    // A run made from a template is writing the course the whole time it is pending: it is not planning it.
    $statuslabels = [
        course_session::STATUS_PENDING => get_string($istemplate ? 'status_generating' : 'status_pending', 'local_coursegen'),
        course_session::STATUS_CREATING => get_string('status_creating', 'local_coursegen'),
        course_session::STATUS_FAILED => get_string('status_failed', 'local_coursegen'),
    ];
    $coursedata = json_decode($session->get('coursedata') ?? '{}', true) ?: [];
    $rawtitle = $session->get('title') ?: ($coursedata['fullname'] ?? $coursedata['local_coursegen_custom_prompt'] ?? '');
    $title = \core_text::str_max_bytes($rawtitle, $maxtitle);
    if (empty($title)) {
        $title = get_string('courseai_untitled', 'local_coursegen');
    }
    return [
        'id' => $session->get('id'),
        'title' => $title,
        'selected' => (int) $session->get('id') === $selectedsessionid,
        // The whole name, for the tooltip of an entry whose title is cut.
        'fulltitle' => $rawtitle !== '' ? $rawtitle : $title,
        'shortname' => $session->get('shortname') ?: ($coursedata['shortname'] ?? ''),
        'statuslabel' => $statuslabels[$session->get('status')] ?? '',
        'status' => $session->get('status'),
        'timecreated' => userdate($session->get('timecreated'), get_string('strftimedatetimeshort', 'langconfig')),
    ];
};

// Get recent 5 sessions for sidebar (including already created ones).
$recentrecords = course_session_service::get_user_inprogress_sessions($USER->id, 5, true);
$recent5 = [];
foreach ($recentrecords as $session) {
    $recent5[] = $buildsessiondata($session, 50);
}

// Get ALL sessions for the full list view.
$allrecords = course_session_service::get_user_inprogress_sessions($USER->id);
$allsessionsdata = [];
foreach ($allrecords as $session) {
    $allsessionsdata[] = $buildsessiondata($session, 80);
}

// Subsections toggle only renders when the feature is enabled and mod_subsection is available.
$subsectionsenabled = \local_coursegen\local\service\course_planning_service::subsections_available();

// Get logo URL (sidebar top bar, left of the collapse toggle).
$logourl = new moodle_url('/local/coursegen/pix/logo.png');

// The sidebar's pinned/closed state is a per-user preference: read it here so
// the first render already carries the right class, with no flash and no
// dependency on browser storage (see lib.php's local_coursegen_user_preferences()).
$sidebarpinned = (bool) get_user_preferences('local_coursegen_sidebar_pinned', true);

// Native Moodle form (single autocomplete field) for the template-mode picker.
$templatepickerform = new \local_coursegen\form\course_template_picker_form(
    null,
    ['templates' => $coursetemplates],
    'post',
    '',
    ['id' => 'tpl-select-form']
);
ob_start();
$templatepickerform->display();
$templatepickerformhtml = ob_get_clean();

// Native Moodle "info" notification (same alert-info markup report builder
// uses for "Nothing to display") shown until a template is picked.
$templateemptystatehtml = $OUTPUT->notification(
    get_string('courseai_template_empty_state', 'local_coursegen'),
    'info',
    false
);

// Import-into-existing-course controls render only when the site opted in and the user holds the
// full import capability set on at least one course (ticket #9539).
$importexistingenabled = \local_coursegen\local\service\import_permissions::is_offered($USER->id);

// The import help describes the configured content mode: append for "add", replace otherwise.
$importcontentmodeadd = \local_coursegen\local\service\course_import_service::get_content_mode()
    === \local_coursegen\local\service\course_import_service::CONTENT_MODE_ADD;

// Prepare template context.
$templatecontext = [
    'guidelines' => json_encode($systeminstructions),
    'coursetemplates' => $coursetemplates,
    'templatepickerformhtml' => $templatepickerformhtml,
    'templaterunsummary' => $templaterunsummary,
    'templateemptystatehtml' => $templateemptystatehtml,
    'hascoursetemplates' => !empty($coursetemplates),
    'languages' => json_encode($languageoptions),
    'defaultlang' => current_language(),
    'logourl' => $logourl->out(),
    'hassessions' => !empty($recent5),
    'sessions' => $recent5,
    'allsessions' => $allsessionsdata,
    'isresuming' => $resumesessionid > 0,
    'showsessionsview' => $showsessionsview,
    'templatemodeactive' => $templatemodeactive,
    'startchooser' => $startchooser,
    'freemodeactive' => !$startchooser && !$templatemodeactive,
    'showstartcrumb' => $hasbothmodes && !$startchooser,
    'startcrumblocked' => $resumesessionid > 0,
    'canuploadsyllabus' => \local_coursegen\local\permission::can_create_course_with(['local/coursegen:uploadcoursesyllabus']),
    'cangeneratecourseimages' => \local_coursegen\local\image_generation\activities::images_enabled()
        && \local_coursegen\local\permission::can_create_course_with(['local/coursegen:generatecourseimages']),
    'subsectionsenabled' => $subsectionsenabled,
    'closeurl' => (new moodle_url('/my/courses.php'))->out(false),
    'sidebarclosed' => !$sidebarpinned,
    'importexistingenabled' => $importexistingenabled,
    'importcontentmodeadd' => $importcontentmodeadd,
    // Initial (empty) guideline listboxes; JavaScript re-renders them from the same templates.
    'guidelinelist' => [
        'listlabel' => get_string('courseai_guidelines_list_label', 'local_coursegen'),
        'emptytext' => get_string('courseai_no_results', 'local_coursegen'),
        'hasitems' => false,
        'items' => [],
    ],
    'bs' => \local_coursegen\local\bootstrap_classes::get(),
];

echo $OUTPUT->header();

echo $OUTPUT->render_from_template('local_coursegen/courseai_page', $templatecontext);

// Initialize JavaScript modules.
$PAGE->requires->js_call_amd('local_coursegen/local/courseai/start_path', 'init');
$PAGE->requires->js_call_amd('local_coursegen/courseai', 'init', [
    [
        'guidelines' => $systeminstructions,
        'coursetemplates' => $coursetemplates,
        'languages' => $languageoptions,
        'defaultlang' => current_language(),
        'sessions' => $allsessionsdata,
        'resumesessionid' => $resumesessionid,
        'isresuming' => $resumesessionid > 0,
        'templatesession' => $templatesession,
    ],
]);

echo $OUTPUT->footer();
