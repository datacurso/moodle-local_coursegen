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

namespace local_coursegen\local\service;

use local_coursegen\local\models\template_activity;
use local_coursegen\local\space\space_resource_file;

/**
 * Replaces the file of the kept file resources marked for it with the syllabus the professor uploaded.
 *
 * A file resource of a template that the course keeps can be marked "replace this file with the syllabus". Its copy
 * in the generated course, and the copy in every repeated unit, then shows the uploaded syllabus instead of the
 * template's file, with the name, description and display settings of the template. When no syllabus was uploaded
 * the copies keep the template's file.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_syllabus_file {
    /** @var string The only module type whose file can be replaced with the syllabus. */
    public const MODNAME = 'resource';

    /**
     * Whether an activity saved with an action can be marked to show the syllabus.
     *
     * Only a file resource the course keeps reaches the new course as a copy whose file can be replaced.
     *
     * @param string $action The saved action of the activity.
     * @param int $cmid The activity's course module id in the template's base course.
     * @return bool
     */
    public static function allowed(string $action, int $cmid): bool {
        global $DB;

        if ($action !== template_activity::ACTION_KEEP) {
            return false;
        }
        $sql = "SELECT m.name
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.id = :cmid";
        return $DB->get_field_sql($sql, ['cmid' => $cmid]) === self::MODNAME;
    }

    /**
     * Put the syllabus in the copies of the marked file resources of a template.
     *
     * @param int $templateid
     * @param array $keptcms Base course cmid => cmid of its copy in the new course (see template_keep_copier).
     * @param array $clonecms Clone section number => [base course cmid => cmid of its copy there].
     * @param \stored_file|null $syllabus The uploaded file; null when the professor uploaded none.
     * @return int[] The course module ids whose file was replaced.
     */
    public static function apply(int $templateid, array $keptcms, array $clonecms, ?\stored_file $syllabus): array {
        if ($syllabus === null) {
            return [];
        }
        $replaced = [];
        foreach (self::marked_cmids($templateid) as $basecmid) {
            foreach (self::copies_of($basecmid, $keptcms, $clonecms) as $cmid) {
                if (self::is_resource($cmid)) {
                    space_resource_file::replace($cmid, $syllabus);
                    $replaced[] = $cmid;
                }
            }
        }
        return $replaced;
    }

    /**
     * The base course cmids of the kept activities marked to show the syllabus.
     *
     * @param int $templateid
     * @return int[]
     */
    private static function marked_cmids(int $templateid): array {
        $records = template_activity::get_records([
            'templateid' => $templateid,
            'action' => template_activity::ACTION_KEEP,
            'syllabusfile' => 1,
        ]);
        $cmids = [];
        foreach ($records as $record) {
            $cmids[] = (int) $record->get('cmid');
        }
        return $cmids;
    }

    /**
     * Every copy of one base course activity in the new course.
     *
     * @param int $basecmid
     * @param array $keptcms
     * @param array $clonecms
     * @return int[]
     */
    private static function copies_of(int $basecmid, array $keptcms, array $clonecms): array {
        $copies = [];
        if (!empty($keptcms[$basecmid])) {
            $copies[] = (int) $keptcms[$basecmid];
        }
        foreach ($clonecms as $clone) {
            if (!empty($clone[$basecmid])) {
                $copies[] = (int) $clone[$basecmid];
            }
        }
        return $copies;
    }

    /**
     * Whether a course module of the new course is a file resource.
     *
     * @param int $cmid
     * @return bool
     */
    private static function is_resource(int $cmid): bool {
        return get_coursemodule_from_id(self::MODNAME, $cmid) !== false;
    }
}
