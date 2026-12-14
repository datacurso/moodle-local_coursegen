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

use local_coursegen\event\activity_creation_failed;

/**
 * What a created course really has, and what could not be created in it.
 *
 * The completion of a free course says what Moodle built, never what the plan promised: the counts are read from the
 * course, and each activity that could not be created is listed with a reason a person can read. The technical
 * detail stays in the site log.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class created_activities {
    /** @var string Prefix of the key of a declared subsection that could not be created. */
    public const SUBSECTION_PREFIX = 'subsection:';

    /** @var string Prefix of the key of an activity that has neither a uid nor an id: its place in the result. */
    private const POSITION_PREFIX = 'position:';

    /**
     * The key of a generated activity, its place in the result when it has no other.
     *
     * @param array $activity A result activity entry.
     * @param int|string $position Its index in generated_activities.
     * @return string
     */
    public static function key_of(array $activity, $position): string {
        $key = generated_activity_key::of($activity);
        return $key !== '' ? $key : self::POSITION_PREFIX . $position;
    }

    /**
     * How many of the generated activities the course has, and in how many of its sections.
     *
     * Only the activities of the result are counted, found in the course as existing_cms finds them: what Moodle adds
     * to any course (the announcements forum) is not something the AI made. An activity in a subsection counts in the
     * section that holds the subsection.
     *
     * @param int $courseid
     * @param array $activities The result's generated activities.
     * @return array{activities: int, sections: int}
     */
    public static function counts(int $courseid, array $activities): array {
        $modinfo = get_fast_modinfo($courseid);
        $found = self::existing_cms($courseid, array_filter($activities, 'is_array'));
        $sections = [];
        foreach ($found as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $sections[self::top_section_of($modinfo->get_section_info_by_id((int) $cm->section))] = true;
        }
        return ['activities' => count($found), 'sections' => count($sections)];
    }

    /**
     * The section of the course page that holds a section: its own number, or that of the section of its subsection.
     *
     * @param \section_info|null $section
     * @return int
     */
    private static function top_section_of(?\section_info $section): int {
        if ($section === null) {
            return 0;
        }
        $delegate = $section->is_delegated() ? $section->get_component_instance() : null;
        if ($delegate instanceof \core_courseformat\sectiondelegatemodule) {
            $parent = $delegate->get_parent_section();
            if ($parent !== null) {
                return (int) $parent->section;
            }
        }
        return (int) $section->section;
    }

    /**
     * The activities that could not be created, as the person reads them.
     *
     * @param array $activityerrors Errors of create_course_service (title, key, cause, resource_type).
     * @return array<int, array{key: string, title: string, reason: string}>
     */
    public static function failures(array $activityerrors): array {
        $failed = [];
        foreach ($activityerrors as $error) {
            $key = (string) ($error['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $title = trim((string) ($error['title'] ?? ''));
            $failed[] = [
                'key' => $key,
                'title' => $title !== '' ? $title : get_string('activity_failed_untitled', 'local_coursegen'),
                'reason' => get_string('activity_failed_reason_' . self::reason_of($error), 'local_coursegen'),
            ];
        }
        return $failed;
    }

    /**
     * Which reason a failure reads.
     *
     * @param array $error
     * @return string download, subsection or other.
     */
    private static function reason_of(array $error): string {
        if (($error['cause'] ?? '') === 'download') {
            return 'download';
        }
        return !empty($error['flattened']) ? 'subsection' : 'other';
    }

    /**
     * The activities of a result that the course already has, by key.
     *
     * An activity is found by its module and its name; each course module stands for one activity only, so two
     * activities with the same name are both found only when both were created.
     *
     * @param int $courseid
     * @param array $activities The result's generated activities, by their index.
     * @return array<string, int> Key (see key_of) => course module id.
     */
    public static function existing_cms(int $courseid, array $activities): array {
        $available = [];
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if (empty($cm->deletioninprogress)) {
                $available[$cm->modname . '|' . self::normalised((string) $cm->name)][] = (int) $cm->id;
            }
        }
        $found = [];
        foreach ($activities as $position => $activity) {
            $name = (string) ($activity['parameters']['name'] ?? $activity['parameters']['title'] ?? '');
            $slot = (string) ($activity['resource_type'] ?? '') . '|' . self::normalised($name);
            if (!empty($available[$slot])) {
                $found[self::key_of($activity, $position)] = array_shift($available[$slot]);
            }
        }
        return $found;
    }

    /**
     * A name as it compares: no markup, no surrounding or repeated spaces, no case.
     *
     * @param string $name
     * @return string
     */
    private static function normalised(string $name): string {
        $text = html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return \core_text::strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * Keep in the site log that an activity could not be created, with the class of the error.
     *
     * Only the class travels: an error message may carry content of the service. The message itself is left to the
     * developer debugging of the caller.
     *
     * @param int $courseid
     * @param string $resourcetype
     * @param \Throwable $error
     * @return void
     */
    public static function log_failure(int $courseid, string $resourcetype, \Throwable $error): void {
        try {
            activity_creation_failed::create([
                'context' => \context_course::instance($courseid),
                'other' => [
                    'resourcetype' => $resourcetype,
                    'reason' => get_class($error),
                ],
            ])->trigger();
        } catch (\Throwable $logerror) {
            debugging('local_coursegen: the failed activity could not be logged. ' . $logerror->getMessage());
        }
    }
}
