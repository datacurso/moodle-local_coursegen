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
 * Select-option builders for the "Course sections" review rows.
 *
 * Extracted out of sections_config so that file stays focused on assembling
 * the render context; this class only ever builds small option arrays for a
 * single row, with no knowledge of modinfo or the overall page.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\output;

use local_coursegen\form\template_config_form;
use local_coursegen\local\ai_activity_types;
use local_coursegen\local\models\template_activity;
use local_coursegen\local\models\template_instance;
use local_coursegen\local\models\template_section;
use local_coursegen\local\models\template_space;
use local_coursegen\local\service\teacher_space_options;
use local_coursegen\local\space\space_rules;

/**
 * Builds the per-row select options for sections_config.
 */
class template_row_options {
    /**
     * Build the per-section behavior select options (custom/keep/exclude).
     *
     * Same action values and lang keys as the previous 3-dot menu items;
     * "custom" stays the default (preselected) behavior for a new template.
     *
     * @param int $sectionid Base course section id.
     * @param string $behavior The behavior to preselect (a saved one when
     *     editing an existing template, "custom" otherwise).
     * @return array Select option contexts.
     */
    public static function section_actions(int $sectionid, string $behavior = template_section::BEHAVIOR_AI_MODIFY): array {
        $valid = template_section::BEHAVIORS;
        if (!in_array($behavior, $valid, true)) {
            $behavior = template_section::BEHAVIOR_AI_MODIFY;
        }

        // "exclude" is not offered in the UI any more: it only renders (and
        // preselects) when an existing template already saved it, so
        // edit-mode hydration never lies about the stored state. The backend
        // keeps accepting and processing it untouched.
        $keys = [template_section::BEHAVIOR_AI_MODIFY, template_section::BEHAVIOR_KEEP, template_section::BEHAVIOR_TEMPLATE];
        if ($behavior === template_section::BEHAVIOR_EXCLUDE) {
            $keys = $valid;
        }

        $items = [];
        foreach ($keys as $key) {
            $label = get_string('template_section_' . $key, 'local_coursegen');
            $tip = get_string('template_section_' . $key . '_tip', 'local_coursegen');
            $items[] = [
                'value' => $key,
                'sectionid' => $sectionid,
                'label' => $label,
                'tip' => $tip,
                'active' => $key === $behavior,
            ];
        }
        return $items;
    }

    /**
     * Build the per-activity action select options.
     *
     * "Space" (the professor brings a file for this activity) is offered only
     * for a file resource, see space_rules. A space saved on any other type
     * is read as exclude.
     *
     * Template is the only other action gated to a module type in
     * ai_activity_types::MODNAMES — the real AI service's full content
     * contract, never a constant scoped to whichever implementation currently
     * satisfies it. Anything NOT in that contract
     * only offers Keep / Reference / Exclude. Every row's default is Keep.
     *
     * When editing an existing template, the activity's SAVED action wins
     * over the default — unless it is no longer offered for this row (a
     * saved "template" on a type the generator cannot handle degrades to
     * "keep").
     *
     * @param int $cmid Course module id.
     * @param string $modname Module type name.
     * @param string|null $savedaction The template's saved action for this
     *     cmid, null when there is none (new template, or a new activity).
     * @return array Select option contexts.
     */
    public static function activity_actions(int $cmid, string $modname, ?string $savedaction = null): array {
        $keys = [
            template_activity::ACTION_TEMPLATE,
            template_activity::ACTION_AIMODIFY,
            template_activity::ACTION_KEEP,
            template_activity::ACTION_REFERENCE,
            template_activity::ACTION_EXCLUDE,
        ];
        $cansupporttemplate = in_array($modname, ai_activity_types::MODNAMES, true);
        if (!$cansupporttemplate) {
            $keys = [
                template_activity::ACTION_KEEP,
                template_activity::ACTION_REFERENCE,
                template_activity::ACTION_EXCLUDE,
            ];
        }
        if (space_rules::allows($modname)) {
            $keys[] = template_activity::ACTION_SPACE;
        }
        $default = template_activity::ACTION_KEEP;
        if ($savedaction !== null) {
            $savedaction = space_rules::effective_action($savedaction, $modname);
        }
        if ($savedaction !== null && in_array($savedaction, $keys, true)) {
            $default = $savedaction;
        }

        $items = [];
        foreach ($keys as $key) {
            $label = get_string('template_activity_' . $key, 'local_coursegen');
            $tip = get_string('template_activity_' . $key . '_tip', 'local_coursegen');
            $items[] = [
                'value' => $key,
                'cmid' => $cmid,
                'label' => $label,
                'tip' => $tip,
                'active' => $key === $default,
            ];
        }
        return $items;
    }

    /**
     * Resolve which action out of activity_actions() is actually preselected.
     *
     * @param array $actionoptions Return value of self::activity_actions().
     * @return string The active action value, "keep" if somehow none is.
     */
    public static function active_action(array $actionoptions): string {
        foreach ($actionoptions as $option) {
            if (!empty($option['active'])) {
                return $option['value'];
            }
        }
        return template_activity::ACTION_KEEP;
    }

    /**
     * The naming fields of a template section: the pattern select, its custom text and the first number.
     *
     * A saved pattern that is one of the options selects it; any other one goes through the custom option with
     * the pattern in its text field. A section with no pattern starts with the first preset.
     *
     * @param array $saved [pattern, first number] as the section keeps them.
     * @return array
     */
    public static function naming_context(array $saved): array {
        [$pattern, $start] = $saved + ['', 1];
        $options = template_config_form::naming_options();
        $custom = '';
        $selected = $pattern === '' ? template_config_form::default_naming_pattern() : $pattern;
        if (!array_key_exists($selected, $options)) {
            $custom = $selected;
            $selected = template_config_form::NAMING_CUSTOM;
        }
        $items = [];
        foreach ($options as $value => $label) {
            $items[] = ['value' => $value, 'label' => $label, 'selected' => $value === $selected];
        }
        return [
            'options' => $items,
            'customvalue' => template_config_form::NAMING_CUSTOM,
            'custom' => $custom,
            'customhidden' => $selected !== template_config_form::NAMING_CUSTOM,
            'starts' => [
                ['value' => 1, 'selected' => (int) $start !== 0],
                ['value' => 0, 'selected' => (int) $start === 0],
            ],
        ];
    }

    /**
     * Build the template-scope select options for a row marked action=template.
     *
     * @param int $cmid Course module id.
     * @param string $scope The scope to preselect; an unrecognised value
     *     falls back to "course".
     * @return array Select option contexts.
     */
    public static function template_scope_options(int $cmid, string $scope = template_activity::SCOPE_COURSE): array {
        if (!in_array($scope, template_activity::SCOPES, true)) {
            $scope = template_activity::SCOPE_COURSE;
        }

        $items = [];
        foreach (template_activity::SCOPES as $key) {
            $label = get_string('template_activity_scope_' . $key, 'local_coursegen');
            $tip = get_string('template_activity_scope_' . $key . '_tip', 'local_coursegen');
            $items[] = [
                'value' => $key,
                'cmid' => $cmid,
                'label' => $label,
                'tip' => $tip,
                'active' => $key === $scope,
            ];
        }
        return $items;
    }

    /**
     * Resolve the label of the currently active scope option.
     *
     * @param array $scopeoptions Return value of self::template_scope_options().
     * @return string The active option's label, or the "course" option's
     *     label if none is flagged active.
     */
    public static function active_scope_label(array $scopeoptions): string {
        foreach ($scopeoptions as $option) {
            if (!empty($option['active'])) {
                return $option['label'];
            }
        }
        return get_string('template_activity_scope_course', 'local_coursegen');
    }

    /**
     * Build the render context for one virtual instance row.
     *
     * @param template_instance $instance
     * @return array
     */
    public static function instance_row_context(template_instance $instance): array {
        $name = $instance->get('name');
        $typelabel = $instance->get('typelabel');
        $sourcename = $instance->get('sourcename');
        $modname = $instance->get('modname');
        $iconurl = self::instance_icon_url($modname);
        // An instance with no template activity behind it is an activity the AI always creates from its instruction.
        $generated = (int) $instance->get('sourcecmid') === 0;
        return [
            'generated' => $generated,
            // An activity of the AI shows its instruction under its name, like a space: its text box stays closed.
            'promptopen' => false,
            'instanceid' => (int) $instance->get('id'),
            'name' => $name,
            'ainame' => (int) $instance->get('ainame'),
            'typelabel' => $typelabel,
            'prompt' => (string) $instance->get('prompt'),
            'sourcecmid' => (int) $instance->get('sourcecmid'),
            'sourcename' => $sourcename,
            'modname' => (string) $modname,
            'iconurl' => $iconurl,
        ];
    }

    /**
     * The badge text for a space: "Space · Required" / "Space · Optional".
     *
     * @param bool $required
     * @return string
     */
    public static function space_badge_label(bool $required): string {
        $requirement = get_string('template_space_optional', 'local_coursegen');
        if ($required) {
            $requirement = get_string('template_space_required', 'local_coursegen');
        }
        return get_string('template_space_badge', 'local_coursegen', $requirement);
    }

    /**
     * The display name of a module type, from the site's own language pack.
     *
     * @param string $modname
     * @return string The type's name, or the bare module name when that
     *     module is no longer installed.
     */
    public static function module_type_name(string $modname): string {
        if (\core_component::get_plugin_directory('mod', $modname) === null) {
            return $modname;
        }
        return get_string('modulename', 'mod_' . $modname);
    }

    /**
     * The label of one option of a space for the teacher: its own name without the naming markers, followed by the
     * type title when the name does not already contain it. Without a name it is the type title.
     *
     * The same rule as spaceLabel() in amd/src/local/template/template_space_label.js: keep both identical.
     *
     * @param string $name The name of the option, which may carry markers ("{name}", "{N}", "{#}").
     * @param string $title The title of the activity type.
     * @return string
     */
    public static function space_option_label(string $name, string $title): string {
        $cleaned = preg_replace('/\s*:?\s*\{(?:name|n|#)\}/iu', '', $name);
        $cleaned = preg_replace('/^[\s:]+|[\s:]+$/u', '', $cleaned);
        if ($cleaned === '') {
            return $title;
        }
        if (mb_stripos($cleaned, $title) !== false) {
            return $cleaned;
        }
        return $cleaned . ' ' . $title;
    }

    /**
     * The label of a space for the teacher: the label of each of its options, joined with a comma.
     *
     * @param array[] $entries Each with 'name' and 'title'.
     * @return string
     */
    public static function space_label(array $entries): string {
        return implode(', ', array_map(
            fn(array $entry): string => self::space_option_label((string) $entry['name'], (string) $entry['title']),
            $entries
        ));
    }

    /**
     * Build the render context for one virtual space row.
     *
     * @param template_space $space
     * @return array
     */
    public static function space_row_context(template_space $space): array {
        $modname = (string) $space->get('modname');
        $required = (bool) $space->get('required');
        $instruction = (string) $space->get('instruction');
        $typename = self::module_type_name($modname);
        $typelabel = $typename;
        $iconurl = self::instance_icon_url($modname);
        $badge = self::space_badge_label($required);
        $options = teacher_space_options::decode($space->get('options'));
        $selection = teacher_space_options::selection_of($space->get('options'));
        if ($options) {
            // A space for the teacher: what they can add there.
            $titles = array_map(fn($option) => self::module_type_name($option['modname']), $options);
            $typelabel = implode(', ', $titles);
            $entries = array_map(
                fn($option) => ['name' => $option['name'] ?? '', 'title' => self::module_type_name($option['modname'])],
                $options
            );
            $typename = get_string('template_teacher_space_name', 'local_coursegen', self::space_label($entries));
            if (count($options) === 1) {
                // One activity to choose from: it shows that type's own icon, like an activity the AI creates.
                $iconurl = self::instance_icon_url((string) reset($options)['modname']);
            }
        }
        return [
            'spaceid' => (int) $space->get('id'),
            'name' => $typename,
            'typelabel' => $typelabel,
            'modname' => $modname,
            'iconurl' => $iconurl,
            'required' => $required,
            'requiredvalue' => (int) $required,
            'badge' => $badge,
            'instruction' => $instruction,
            'hasinstruction' => $instruction !== '',
            'options' => $options ? teacher_space_options::encode($options, $selection) : '',
            'ismulti' => count($options) > 1,
        ];
    }

    /**
     * Resolve a virtual instance row's icon the exact same way a real
     * activity's is (cm_info::get_icon_url()'s own generic fallback) —
     * from the source template's own snapshotted module type, never a
     * stored URL that could go stale across a theme change.
     *
     * Public because the professor-facing structure endpoint
     * (external\get_template_structure) resolves its instance-row icons
     * through this exact same rule.
     *
     * @param string|null $modname Null for a row saved before this field
     *     existed.
     * @return string Empty when $modname is unknown, so the row falls back
     *     to a generic icon instead of a broken image.
     */
    public static function instance_icon_url(?string $modname): string {
        global $OUTPUT;
        if ($modname === null || $modname === '') {
            return '';
        }
        $icon = $OUTPUT->image_url('monologo', $modname);
        if (\core_component::has_monologo_icon('mod', $modname)) {
            $icon->param('filtericon', 1);
        }
        return $icon->out(false);
    }
}
