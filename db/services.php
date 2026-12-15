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
 * External functions and service declaration for DataCurso
 *
 * Documentation: {@link https://moodledev.io/docs/apis/subsystems/external/description}
 *
 * @package    local_coursegen
 * @category   webservice
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_coursegen_create_mod' => [
        'classname' => 'local_coursegen\external\create_mod',
        'methodname' => 'execute',
        'description' => 'Create module for ask question to chatbot based in that information',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:manageactivities,local/coursegen:createactivitywithai',
        'loginrequired' => true,
    ],
    'local_coursegen_create_mod_stream' => [
        'classname' => 'local_coursegen\external\create_mod_stream',
        'methodname' => 'execute',
        'description' => 'Start streaming job to create module with AI and store job_id',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:manageactivities,local/coursegen:createactivitywithai',
        'loginrequired' => true,
    ],
    'local_coursegen_create_course' => [
        'classname' => 'local_coursegen\external\create_course',
        'methodname' => 'execute',
        'description' => 'Create course with AI assistance',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:create,local/coursegen:createfreecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_retry_course_activities' => [
        'classname' => 'local_coursegen\external\retry_course_activities',
        'methodname' => 'execute',
        'description' => 'Create again the activities of a free course that could not be created',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:manageactivities,local/coursegen:createfreecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_get_course_settings' => [
        'classname' => 'local_coursegen\external\get_course_settings',
        'methodname' => 'execute',
        'description' => 'Get final AI-generated course settings (fullname, shortname, category) for review',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/course:create,local/coursegen:createfreecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_course_planning_feedback' => [
        'classname' => 'local_coursegen\external\course_planning_feedback',
        'methodname' => 'execute',
        'description' => 'Send human feedback for AI course planning session',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/coursegen:createfreecoursewithai',
    ],
    'local_coursegen_activity_feedback' => [
        'classname' => 'local_coursegen\\external\\activity_feedback',
        'methodname' => 'execute',
        'description' => 'Send human feedback for AI activity generation job',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:manageactivities,local/coursegen:createactivitywithai',
        'loginrequired' => true,
    ],
    'local_coursegen_activity_filepicker_init' => [
        'classname' => 'local_coursegen\\external\\activity_filepicker_init',
        'methodname' => 'execute',
        'description' => 'Initialise filepicker draft area for AI activity file uploads',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/course:manageactivities,local/coursegen:createactivitywithai',
        'loginrequired' => true,
    ],
    'local_coursegen_activity_file_upload' => [
        'classname' => 'local_coursegen\\external\\activity_file_upload',
        'methodname' => 'execute',
        'description' => 'Upload a file for an AI activity generation thread',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:manageactivities,local/coursegen:createactivitywithai',
        'loginrequired' => true,
    ],
    'local_coursegen_manage_image_generation' => [
        'classname' => 'local_coursegen\\external\\manage_image_generation',
        'methodname' => 'execute',
        'description' => 'Save image generation settings for course and activity creation',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/site:config,local/coursegen:editimagegenerationsettings',
        'loginrequired' => true,
    ],
    'local_coursegen_start_course_planning' => [
        'classname' => 'local_coursegen\\external\\start_course_planning',
        'methodname' => 'execute',
        'description' => 'Start AI course planning session',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:create,local/coursegen:createfreecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_courseai_syllabus_upload' => [
        'classname' => 'local_coursegen\\external\\courseai_syllabus_upload',
        'methodname' => 'execute',
        'description' => 'Upload syllabus file for courseai session',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/course:create,local/coursegen:uploadcoursesyllabus',
        'loginrequired' => true,
    ],
    'local_coursegen_courseai_filepicker_init' => [
        'classname' => 'local_coursegen\\external\\courseai_filepicker_init',
        'methodname' => 'execute',
        'description' => 'Initialise filepicker draft area for courseai syllabus upload',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/course:create,local/coursegen:uploadcoursesyllabus',
        'loginrequired' => true,
    ],
    // Note: local_coursegen\external\regenerate_detailed_item is deliberately not
    // declared as a web service. Its upstream endpoint no longer exists, so the
    // class is unreachable from the browser and is kept only until it is removed.
    'local_coursegen_get_course_session_state' => [
        'classname' => 'local_coursegen\\external\\get_course_session_state',
        'methodname' => 'execute',
        'description' => 'Get resumable state for an AI course session',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/course:create,local/coursegen:createfreecoursewithai,local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_get_template_image_urls' => [
        'classname' => 'local_coursegen\\external\\get_template_image_urls',
        'methodname' => 'execute',
        'description' => 'Get the addresses of the template picture and the new picture of each picture of a template run',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_get_templates' => [
        'classname' => 'local_coursegen\\external\\get_templates',
        'methodname' => 'execute',
        'description' => 'Get all course templates',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:viewtemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_delete_template' => [
        'classname' => 'local_coursegen\\external\\delete_template',
        'methodname' => 'execute',
        'description' => 'Delete a course template',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:deletetemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_get_course_structure' => [
        'classname' => 'local_coursegen\\external\\get_course_structure',
        'methodname' => 'execute',
        'description' => 'Get course sections and activities structure',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplates,local/coursegen:edittemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_get_category_tree' => [
        'classname' => 'local_coursegen\\external\\get_category_tree',
        'methodname' => 'execute',
        'description' => 'Get category tree for template wizard',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplates,local/coursegen:edittemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_get_courses_by_category' => [
        'classname' => 'local_coursegen\\external\\get_courses_by_category',
        'methodname' => 'execute',
        'description' => 'Get courses in a category and its subcategories',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplates,local/coursegen:edittemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_get_template_structure' => [
        'classname' => 'local_coursegen\\external\\get_template_structure',
        'methodname' => 'execute',
        'description' => 'Get a template\'s guided-form structure (locked sections/activities, limits, allowed activity catalog)',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_get_course_preview' => [
        'classname' => 'local_coursegen\\external\\get_course_preview',
        'methodname' => 'execute',
        'description' => 'Render course preview using native format renderer',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplates,local/coursegen:edittemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_save_template' => [
        'classname' => 'local_coursegen\\external\\save_template',
        'methodname' => 'execute',
        'description' => 'Save a course template with section and activity configuration',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplates,local/coursegen:edittemplates',
        'loginrequired' => true,
    ],
    'local_coursegen_start_template_generation' => [
        'classname' => 'local_coursegen\\external\\start_template_generation',
        'methodname' => 'execute',
        'description' => 'Start generating a course from a saved template',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_get_space_candidates' => [
        'classname' => 'local_coursegen\\external\\get_space_candidates',
        'methodname' => 'execute',
        'description' => 'The activities of a type the teacher can bring to a space of a template',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_template_review_feedback' => [
        'classname' => 'local_coursegen\\external\\template_review_feedback',
        'methodname' => 'execute',
        'description' => 'Answer the review of a generated course made from a template',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_retry_template_generation' => [
        'classname' => 'local_coursegen\\external\\retry_template_generation',
        'methodname' => 'execute',
        'description' => 'Let a failed generation of a course made from a template go on, keeping what it already made',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_skip_failed_activities' => [
        'classname' => 'local_coursegen\\external\\skip_failed_activities',
        'methodname' => 'execute',
        'description' => 'Let a run go on without the activities it gave up on after their retries',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_coursegen_answer_template_questions' => [
        'classname' => 'local_coursegen\\external\\answer_template_questions',
        'methodname' => 'execute',
        'description' => 'Answer the questions the AI asked before it started to generate a course from a template',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_stop_template_generation' => [
        'classname' => 'local_coursegen\\external\\stop_template_generation',
        'methodname' => 'execute',
        'description' => 'Stop the generation of a course made from a template; what it made is kept',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_get_template_course_settings' => [
        'classname' => 'local_coursegen\\external\\get_template_course_settings',
        'methodname' => 'execute',
        'description' => 'Get the proposed course settings of a finished template generation',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_finish_template_generation' => [
        'classname' => 'local_coursegen\\external\\finish_template_generation',
        'methodname' => 'execute',
        'description' => 'Create the course from a finished template generation',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_name_template_session' => [
        'classname' => 'local_coursegen\\external\\name_template_session',
        'methodname' => 'execute',
        'description' => 'Keep the name the AI proposed on a template generation session',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createtemplatecoursewithai',
        'loginrequired' => true,
    ],
    'local_coursegen_search_target_courses' => [
        'classname' => 'local_coursegen\\external\\search_target_courses',
        'methodname' => 'execute',
        'description' => 'Search courses in a category the user may import an AI-generated course into',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursegen:createfreecoursewithai,moodle/course:create',
        'loginrequired' => true,
    ],
];
