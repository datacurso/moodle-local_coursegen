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

/**
 * Create again, in a free course already created, the activities that could not be created.
 *
 * Only the activities the person asked for are made, and only when the course does not have them yet: trying again
 * twice never leaves two copies of one activity. They go where the creation would have put them, with the settings
 * and unit locks the guideline asked for.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class free_course_activity_retry {
    /**
     * Create the asked-for activities that the course does not have.
     *
     * @param int $courseid The free course the session created.
     * @param array $resultdata The result of the AI service the course was created from.
     * @param string[] $keys Keys of the activities (and subsections) that could not be created.
     * @return array Activity creation errors, as create_course_service reports them.
     */
    public static function create(int $courseid, array $resultdata, array $keys): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        \core_php_time_limit::raise();
        raise_memory_limit(MEMORY_EXTRA);

        // The same numbering the creation used, so each activity goes to the section it was planned in.
        $resultdata = create_course_service::move_plan_out_of_general_section($resultdata);
        $activities = array_filter((array) ($resultdata['generated_activities'] ?? []), 'is_array');
        $wanted = array_flip(array_map('strval', $keys));
        $existing = created_activities::existing_cms($courseid, $activities);

        $missing = [];
        foreach ($activities as $position => $activity) {
            $key = created_activities::key_of($activity, $position);
            if (isset($wanted[$key]) && !isset($existing[$key])) {
                $missing[$position] = $activity;
            }
        }

        $subsections = self::subsections_of($courseid, (array) ($resultdata['subsections_info'] ?? []));
        $generatedcms = [];
        $errors = [];
        if ($missing !== []) {
            $errors = create_course_service::process_generated_activities($courseid, $missing, $subsections, $generatedcms);
        }
        $askedsubsections = array_filter(
            $subsections,
            static fn(string $id): bool => isset($wanted[created_activities::SUBSECTION_PREFIX . $id]),
            ARRAY_FILTER_USE_KEY
        );
        create_course_service::materialize_remaining_subsections($courseid, $askedsubsections, $errors);

        if ($generatedcms !== []) {
            guideline_activity_settings::apply($courseid, $activities, $generatedcms);
            // The locks are written again with every activity the course has now.
            $allcms = array_merge(self::generated_keys_of($activities, $existing), $generatedcms);
            guideline_unit_locks::apply($courseid, (array) ($resultdata['sections_info'] ?? []), $activities, $allcms);
        }
        rebuild_course_cache($courseid, true);

        return $errors;
    }

    /**
     * The declared subsections, with the delegated section of each one the course already has.
     *
     * @param int $courseid
     * @param array $subsectionsinfo The result's subsections_info.
     * @return array As create_course_service::index_declared_subsections, delegatedsectionnum set when it exists.
     */
    private static function subsections_of(int $courseid, array $subsectionsinfo): array {
        global $DB;

        $subsections = create_course_service::index_declared_subsections($subsectionsinfo);
        if ($subsections === []) {
            return [];
        }
        $modinfo = get_fast_modinfo($courseid);
        $used = [];
        foreach ($subsections as $id => $subsection) {
            foreach ($modinfo->get_instances_of('subsection') as $cm) {
                if (isset($used[$cm->id]) || (int) $cm->sectionnum !== $subsection['parentsection']
                        || trim((string) $cm->name) !== $subsection['name']) {
                    continue;
                }
                $delegated = $DB->get_field('course_sections', 'section', [
                    'course' => $courseid,
                    'component' => 'mod_subsection',
                    'itemid' => (int) $cm->instance,
                ]);
                if ($delegated !== false) {
                    $used[$cm->id] = true;
                    $subsections[$id]['delegatedsectionnum'] = (int) $delegated;
                    break;
                }
            }
        }
        return $subsections;
    }

    /**
     * The existing course modules by the key the guideline maps use (generated_activity_key).
     *
     * @param array $activities The result's generated activities, by their index.
     * @param array $existing Key (created_activities::key_of) => course module id.
     * @return array<string, int>
     */
    private static function generated_keys_of(array $activities, array $existing): array {
        $cms = [];
        foreach ($activities as $position => $activity) {
            $key = created_activities::key_of($activity, $position);
            $generatedkey = generated_activity_key::of($activity);
            if ($generatedkey !== '' && isset($existing[$key])) {
                $cms[$generatedkey] = $existing[$key];
            }
        }
        return $cms;
    }
}
