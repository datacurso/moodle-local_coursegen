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

use local_coursegen\local\models\template_instance;

/**
 * Gives a course built from a template the grade categories of the template's course and their weights.
 *
 * The categories are created with the names, aggregation, hidden flags and the settings of their grade item
 * (weight, weight override, grade to pass) the template's have, under the same parents. Then each grade item of
 * the new course goes where its template counterpart is:
 *
 * - an item of an activity created from a template activity (copied, rewritten, or a copy of a unit) goes into the
 *   category of the template activity's item with the same number, with its weight;
 * - an item of a generated activity that stands for a template activity without being its copy (the owner of its
 *   template instance) goes into the owner's category; it takes the owner's weight when it is of the same module,
 *   and no weight when it is of another (an exercise added to a lesson);
 * - any other item of an activity (the formative activities the generation adds to a lesson) stays in the course
 *   category with no weight, so it does not change the weighting of the template.
 *
 * "No weight" is a weight override of 0 under natural aggregation and a coefficient of 0 under weighted mean; the
 * other aggregations have no weight, so the item is left as it is. A template whose course has no category of its
 * own changes nothing. Running it again on the same course reuses the categories it created.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_grade_categories {
    /** @var string[] The settings of a category that are copied. */
    private const CATEGORY_FIELDS = ['aggregation', 'keephigh', 'droplow', 'aggregateonlygraded', 'aggregateoutcomes'];

    /** @var string[] The settings of a category's grade item that are copied. */
    private const CATEGORY_ITEM_FIELDS = [
        'idnumber', 'gradetype', 'grademax', 'grademin', 'gradepass', 'multfactor', 'plusfactor', 'display',
        'decimals', 'aggregationcoef', 'aggregationcoef2', 'weightoverride', 'hidden',
    ];

    /** @var string[] The settings of an item that say its weight in its category. */
    private const WEIGHT_FIELDS = ['aggregationcoef', 'aggregationcoef2', 'weightoverride'];

    /**
     * Copy the grade categories of the template's course into the new course and place its grade items in them.
     *
     * @param int $basecourseid The template's course.
     * @param int $courseid The new course.
     * @param array $created Template cmid => created cmids, for the activities created from a template activity.
     * @param array $owners Created cmid => template cmid it stands for, for generated activities without a source.
     */
    public static function copy(int $basecourseid, int $courseid, array $created, array $owners = []): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $sources = \grade_category::fetch_all(['courseid' => $basecourseid]) ?: [];
        if (count($sources) <= 1) {
            return;
        }
        $categories = self::copy_tree($sources, $courseid);
        $placed = [];
        foreach ($created as $sourcecmid => $cmids) {
            foreach ($cmids as $cmid) {
                $placed += self::place_counterpart((int) $sourcecmid, (int) $cmid, $courseid, $categories, true);
            }
        }
        foreach ($owners as $cmid => $ownercmid) {
            $placed += self::place_counterpart((int) $ownercmid, (int) $cmid, $courseid, $categories, false);
        }
        self::unweight_the_rest($courseid, $placed);
        grade_regrade_final_grades($courseid);
    }

    /**
     * The template activity each generated activity without a source stands for: the owner of its template instance.
     *
     * @param array $payloadactivities Every activity entry of the result.
     * @param array $generatedcms Activity key (generated_activity_key) => created cmid.
     * @return array<int,int> Created cmid => template cmid.
     */
    public static function owners(array $payloadactivities, array $generatedcms): array {
        global $DB;

        $cmidbyuid = [];
        foreach ($payloadactivities as $entry) {
            $behavior = $entry['template_behavior'] ?? [];
            if (($behavior['action'] ?? '') !== 'instance' || (int) ($behavior['template_source_cmid'] ?? 0) !== 0) {
                continue;
            }
            $uid = trim((string) ($entry['uid'] ?? ''));
            $cmid = (int) ($generatedcms[generated_activity_key::of($entry)] ?? 0);
            if ($uid !== '' && $cmid > 0) {
                $cmidbyuid[$uid] = $cmid;
            }
        }
        $owners = [];
        foreach (array_chunk(array_keys($cmidbyuid), 200) as $uids) {
            [$insql, $params] = $DB->get_in_or_equal($uids);
            foreach (template_instance::get_records_select("uid $insql AND ownercmid > 0", $params) as $instance) {
                $owners[$cmidbyuid[(string) $instance->get('uid')]] = (int) $instance->get('ownercmid');
            }
        }
        return $owners;
    }

    /**
     * Create (or find) in the new course each category of the template's course, parents first.
     *
     * @param \grade_category[] $sources The categories of the template's course.
     * @param int $courseid
     * @return array<int,\grade_category> Template category id => category of the new course.
     */
    private static function copy_tree(array $sources, int $courseid): array {
        usort($sources, static fn($a, $b) => [(int) $a->depth, (int) $a->id] <=> [(int) $b->depth, (int) $b->id]);
        $map = [];
        foreach ($sources as $source) {
            if (empty($source->parent)) {
                $target = \grade_category::fetch_course_category($courseid);
                self::copy_fields($source, $target, self::CATEGORY_FIELDS);
                $target->update('local_coursegen');
                $map[(int) $source->id] = $target;
                continue;
            }
            $parent = $map[(int) $source->parent] ?? null;
            if ($parent === null) {
                continue;
            }
            $map[(int) $source->id] = self::copy_category($source, $parent, $courseid);
        }
        return $map;
    }

    /**
     * Create one category under its parent, or update the one with its name already there, with the template's settings.
     *
     * @param \grade_category $source
     * @param \grade_category $parent The category of the new course it goes under.
     * @param int $courseid
     * @return \grade_category
     */
    private static function copy_category(\grade_category $source, \grade_category $parent, int $courseid): \grade_category {
        $target = \grade_category::fetch(['courseid' => $courseid, 'parent' => $parent->id, 'fullname' => $source->fullname]);
        if (!$target) {
            $target = new \grade_category(['courseid' => $courseid, 'parent' => $parent->id], false);
            $target->apply_default_settings();
            $target->fullname = $source->fullname;
            self::copy_fields($source, $target, self::CATEGORY_FIELDS);
            $target->insert('local_coursegen');
        } else {
            self::copy_fields($source, $target, self::CATEGORY_FIELDS);
        }
        $target->hidden = $source->hidden;
        $target->update('local_coursegen');

        $sourceitem = $source->load_grade_item();
        $targetitem = $target->load_grade_item();
        self::copy_fields($sourceitem, $targetitem, self::CATEGORY_ITEM_FIELDS);
        $targetitem->update('local_coursegen');
        return $target;
    }

    /**
     * Put the grade items of a created activity in the categories of the template activity it comes from.
     *
     * @param int $sourcecmid The template activity.
     * @param int $cmid The activity of the new course.
     * @param int $courseid
     * @param array $categories Template category id => category of the new course.
     * @param bool $copy Whether the activity is a copy of the template activity (and not only stands for it).
     * @return array<int,bool> The ids of the grade items placed.
     */
    private static function place_counterpart(int $sourcecmid, int $cmid, int $courseid, array $categories, bool $copy): array {
        $source = self::activity($sourcecmid);
        $target = self::activity($cmid);
        if ($source === null || $target === null || (int) $target->course !== $courseid) {
            return [];
        }
        $sameactivity = $source->modname === $target->modname;
        if ($copy && !$sameactivity) {
            return [];
        }
        $sourceitems = self::items_by_number($source);
        $fallback = $sourceitems[0] ?? reset($sourceitems);
        $placed = [];
        foreach (self::items_by_number($target) as $number => $item) {
            $sourceitem = $sameactivity ? ($sourceitems[$number] ?? null) : $fallback;
            $category = $sourceitem ? ($categories[(int) $sourceitem->categoryid] ?? null) : null;
            if ($category === null) {
                continue;
            }
            $item->set_parent($category->id);
            if ($sameactivity) {
                self::copy_fields($sourceitem, $item, self::WEIGHT_FIELDS);
            } else {
                self::clear_weight($item, (int) $category->aggregation);
            }
            $item->update('local_coursegen');
            $placed[(int) $item->id] = true;
        }
        return $placed;
    }

    /**
     * Take the weight away from the activity items of the course category that have no template counterpart.
     *
     * @param int $courseid
     * @param array $placed The ids of the grade items already placed.
     */
    private static function unweight_the_rest(int $courseid, array $placed): void {
        $root = \grade_category::fetch_course_category($courseid);
        $items = \grade_item::fetch_all(['courseid' => $courseid, 'itemtype' => 'mod', 'categoryid' => $root->id]) ?: [];
        foreach ($items as $item) {
            if (isset($placed[(int) $item->id])) {
                continue;
            }
            self::clear_weight($item, (int) $root->aggregation);
            $item->update('local_coursegen');
        }
    }

    /**
     * Give an item no weight in a category with the given aggregation, when the aggregation has weights.
     *
     * @param \grade_item $item
     * @param int $aggregation
     */
    private static function clear_weight(\grade_item $item, int $aggregation): void {
        if ($aggregation === GRADE_AGGREGATE_SUM) {
            $item->weightoverride = 1;
            $item->aggregationcoef2 = 0;
            $item->aggregationcoef = 0;
        } else if ($aggregation === GRADE_AGGREGATE_WEIGHTED_MEAN) {
            $item->aggregationcoef = 0;
        }
    }

    /**
     * The grade items of an activity, by their number.
     *
     * @param \stdClass $cm With modname, instance and course.
     * @return array<int,\grade_item>
     */
    private static function items_by_number(\stdClass $cm): array {
        $items = \grade_item::fetch_all([
            'courseid' => $cm->course,
            'itemtype' => 'mod',
            'itemmodule' => $cm->modname,
            'iteminstance' => $cm->instance,
        ]) ?: [];
        $bynumber = [];
        foreach ($items as $item) {
            $bynumber[(int) $item->itemnumber] = $item;
        }
        ksort($bynumber);
        return $bynumber;
    }

    /**
     * The record of an activity with the name of its module.
     *
     * @param int $cmid
     * @return \stdClass|null
     */
    private static function activity(int $cmid): ?\stdClass {
        global $DB;

        $sql = "SELECT cm.id, cm.course, cm.instance, m.name AS modname
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.id = :id";
        return $DB->get_record_sql($sql, ['id' => $cmid]) ?: null;
    }

    /**
     * Copy the named properties of one grade object onto another.
     *
     * @param object $from
     * @param object $to
     * @param string[] $fields
     */
    private static function copy_fields(object $from, object $to, array $fields): void {
        foreach ($fields as $field) {
            if (property_exists($from, $field)) {
                $to->$field = $from->$field;
            }
        }
    }
}
