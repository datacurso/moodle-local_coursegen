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

namespace local_coursegen\output;

use local_coursegen\local\models\template_space;
use local_coursegen\local\service\teacher_space_options;

/**
 * Unit tests for template_row_options — no course/modinfo involved, just the
 * option-array builders in isolation.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\output\template_row_options
 */
final class template_row_options_test extends \advanced_testcase {
    /**
     * The space action is offered for a file resource only.
     */
    public function test_activity_actions_offer_space_only_for_a_resource(): void {
        $resource = array_column(template_row_options::activity_actions(1, 'resource'), 'value');
        $page = array_column(template_row_options::activity_actions(2, 'page'), 'value');
        $forum = array_column(template_row_options::activity_actions(3, 'forum'), 'value');
        $lti = array_column(template_row_options::activity_actions(4, 'lti'), 'value');

        $this->assertContains('space', $resource);
        $this->assertNotContains('space', $page);
        $this->assertNotContains('space', $forum);
        $this->assertNotContains('space', $lti);
    }

    /**
     * A space saved on a type that cannot be one preselects exclude, not keep.
     */
    public function test_saved_space_on_another_type_preselects_exclude(): void {
        $options = template_row_options::activity_actions(5, 'forum', 'space');

        $active = $this->active_options($options);
        $this->assertCount(1, $active);
        $this->assertSame('exclude', $active[0]['value']);
    }

    /**
     * A space saved on a resource stays preselected.
     */
    public function test_saved_space_on_a_resource_stays_preselected(): void {
        $options = template_row_options::activity_actions(6, 'resource', 'space');

        $active = $this->active_options($options);
        $this->assertSame('space', $active[0]['value']);
    }

    /**
     * An unrecognised scope value (never persisted by save_template, but
     * this class must still be defensive on its own) falls back to
     * "course" rather than being echoed back as the active option.
     */
    public function test_template_scope_options_falls_back_to_course_on_invalid_value(): void {
        $options = template_row_options::template_scope_options(42, 'nonsense');

        $this->assertCount(2, $options);
        $active = $this->active_options($options);
        $this->assertCount(1, $active);
        $this->assertSame('course', $active[0]['value']);
    }

    /**
     * An empty-string scope value also falls back to "course".
     */
    public function test_template_scope_options_falls_back_to_course_on_empty_value(): void {
        $options = template_row_options::template_scope_options(42, '');

        $active = $this->active_options($options);
        $this->assertSame('course', $active[0]['value']);
    }

    /**
     * "section" is preserved as the active option when it is a recognised
     * value.
     */
    public function test_template_scope_options_preserves_section_scope(): void {
        $options = template_row_options::template_scope_options(42, 'section');

        $active = $this->active_options($options);
        $this->assertSame('section', $active[0]['value']);
    }

    /**
     * active_action() returns the value flagged active, defaulting to
     * "keep" if somehow none of the options carry that flag.
     */
    public function test_active_action_returns_the_flagged_value(): void {
        $flagged = template_row_options::active_action([
            ['value' => 'keep', 'active' => false],
            ['value' => 'template', 'active' => true],
        ]);
        $this->assertSame('template', $flagged);

        $none = template_row_options::active_action([
            ['value' => 'keep', 'active' => false],
            ['value' => 'template', 'active' => false],
        ]);
        $this->assertSame('keep', $none);

        $empty = template_row_options::active_action([]);
        $this->assertSame('keep', $empty);
    }

    /**
     * activity_actions() never offers "instance", for either an
     * AI-supported type or an unsupported one — "template" and "aimodify" are the
     * actions gated to ai_activity_types::MODNAMES, and "space" is offered only for
     * a file resource (space_rules).
     */
    public function test_activity_actions_never_offers_instance(): void {
        $supported = template_row_options::activity_actions(1, 'page');
        $supportedvalues = array_column($supported, 'value');
        $this->assertSame(['template', 'aimodify', 'keep', 'reference', 'exclude'], $supportedvalues);

        $unsupported = template_row_options::activity_actions(1, 'lti');
        $unsupportedvalues = array_column($unsupported, 'value');
        $this->assertSame(['keep', 'reference', 'exclude'], $unsupportedvalues);
    }

    /**
     * A brand-new row (no saved action) always defaults to "keep", whether
     * or not the module type supports "template".
     */
    public function test_activity_actions_defaults_to_keep_regardless_of_ai_support(): void {
        $supported = template_row_options::activity_actions(1, 'page');
        $supportedaction = template_row_options::active_action($supported);
        $this->assertSame('keep', $supportedaction);

        $unsupported = template_row_options::activity_actions(1, 'lti');
        $unsupportedaction = template_row_options::active_action($unsupported);
        $this->assertSame('keep', $unsupportedaction);
    }

    /**
     * A saved "template" action on an unsupported type degrades to "keep".
     */
    public function test_activity_actions_degrades_saved_template_on_unsupported_type(): void {
        $options = template_row_options::activity_actions(1, 'lti', 'template');
        $action = template_row_options::active_action($options);
        $this->assertSame('keep', $action);
    }

    /**
     * A saved action of "instance" (never offered for a real activity)
     * degrades to "keep" on re-render, for both an AI-supported and an
     * unsupported module type — the hydration guard simply finds "instance"
     * is not in the offered keys and falls through to the default.
     */
    public function test_activity_actions_degrades_saved_instance_to_keep(): void {
        $supported = template_row_options::activity_actions(1, 'page', 'instance');
        $supportedaction = template_row_options::active_action($supported);
        $this->assertSame('keep', $supportedaction);

        $unsupported = template_row_options::activity_actions(1, 'lti', 'instance');
        $unsupportedaction = template_row_options::active_action($unsupported);
        $this->assertSame('keep', $unsupportedaction);
    }

    /**
     * active_scope_label() returns the label of whichever option is
     * flagged active.
     */
    public function test_active_scope_label_returns_the_flagged_options_label(): void {
        $options = template_row_options::template_scope_options(1, 'section');
        $expected = get_string('template_activity_scope_section', 'local_coursegen');
        $label = template_row_options::active_scope_label($options);
        $this->assertSame($expected, $label);
    }

    /**
     * With no option flagged active (an empty array, defensively), the
     * label falls back to "Whole course" rather than throwing or returning
     * nothing.
     */
    public function test_active_scope_label_falls_back_to_course_when_none_flagged(): void {
        $expected = get_string('template_activity_scope_course', 'local_coursegen');
        $label = template_row_options::active_scope_label([]);
        $this->assertSame($expected, $label);
    }

    /**
     * The options flagged active, in their original order.
     *
     * @param array $options Select option contexts.
     * @return array
     */
    private function active_options(array $options): array {
        $active = [];
        foreach ($options as $option) {
            if ($option['active']) {
                $active[] = $option;
            }
        }
        return $active;
    }

    /**
     * A section can be made a template section, and a saved one comes back selected.
     */
    public function test_section_actions_offer_the_template_section(): void {
        $items = template_row_options::section_actions(7, 'template');

        $this->assertSame(['aimodify', 'keep', 'template'], array_column($items, 'value'));
        $this->assertSame('template', template_row_options::active_action($items));
    }

    /**
     * Build an unsaved space with the given options, enough for its row context.
     *
     * @param string $modname
     * @param array $options
     * @return template_space
     */
    private function space_with(string $modname, array $options): template_space {
        return new template_space(0, (object) [
            'uid' => 'space-x',
            'modname' => $modname,
            'required' => 0,
            'instruction' => '',
            'options' => $options ? teacher_space_options::clean(json_encode($options)) : '',
        ]);
    }

    /**
     * A space with one activity shows only that type in the Type column and keeps that type's own icon.
     */
    public function test_one_type_space_shows_only_the_type_and_its_icon(): void {
        $this->resetAfterTest();
        $context = template_row_options::space_row_context($this->space_with('h5pactivity', [['modname' => 'h5pactivity']]));

        $this->assertSame(template_row_options::module_type_name('h5pactivity'), $context['typelabel']);
        $this->assertFalse($context['ismulti']);
        $this->assertNotSame('', $context['iconurl']);
        $this->assertSame(
            get_string('template_teacher_space_name', 'local_coursegen', $context['typelabel']),
            $context['name']
        );
    }

    /**
     * A space with several activities lists the type titles and keeps the generic icon.
     */
    public function test_several_types_space_lists_the_titles_with_the_generic_icon(): void {
        $this->resetAfterTest();
        $context = template_row_options::space_row_context(
            $this->space_with('h5pactivity', [['modname' => 'h5pactivity'], ['modname' => 'book']])
        );

        $this->assertSame(
            template_row_options::module_type_name('h5pactivity') . ', ' . template_row_options::module_type_name('book'),
            $context['typelabel']
        );
        $this->assertTrue($context['ismulti']);
    }

    /**
     * A plain space on one type keeps its type name and icon.
     */
    public function test_plain_space_keeps_its_type_name(): void {
        $this->resetAfterTest();
        $context = template_row_options::space_row_context($this->space_with('resource', []));

        $this->assertSame(template_row_options::module_type_name('resource'), $context['typelabel']);
        $this->assertFalse($context['ismulti']);
    }

    /**
     * Each case of the label a space row shows for one option: its own name, with the type title when it lacks it.
     *
     * @return array
     */
    public static function option_label_provider(): array {
        return [
            'named option without the type' => ['Tarjetas de estudio: {name}', 'H5P', 'Tarjetas de estudio H5P'],
            'user case' => ['Deslizador de imágenes: {name}', 'H5P', 'Deslizador de imágenes H5P'],
            'name equal to the type' => ['Tarea: {name}', 'Tarea', 'Tarea'],
            'name containing the type, any case' => ['Mi tarea semanal {N}', 'Tarea', 'Mi tarea semanal'],
            'option without a name' => ['', 'H5P', 'H5P'],
            'only markers' => ['{name}', 'H5P', 'H5P'],
            'markers and a colon' => [' : {#} ', 'Book', 'Book'],
            'plain name' => ['Glosario del tema', 'Glossary', 'Glosario del tema Glossary'],
        ];
    }

    /**
     * The label of a space option is its name without the counter, or the title when nothing else is left.
     *
     * @dataProvider option_label_provider
     * @param string $name
     * @param string $title
     * @param string $expected
     */
    public function test_space_option_label(string $name, string $title, string $expected): void {
        $this->assertSame($expected, template_row_options::space_option_label($name, $title));
    }

    /**
     * Several options are joined with a comma.
     */
    public function test_space_label_joins_every_option(): void {
        $this->assertSame(
            'Tarjetas de estudio H5P, Tarea',
            template_row_options::space_label([
                ['name' => 'Tarjetas de estudio: {name}', 'title' => 'H5P'],
                ['name' => 'Tarea: {name}', 'title' => 'Tarea'],
            ])
        );
    }

    /**
     * The row of a saved space shows the name of its option in the wrapper, and the Type column only the title.
     */
    public function test_space_row_shows_the_option_name_and_keeps_the_type_column(): void {
        $this->resetAfterTest();
        $title = template_row_options::module_type_name('h5pactivity');
        $context = template_row_options::space_row_context(
            $this->space_with('h5pactivity', [['modname' => 'h5pactivity', 'name' => 'Deslizador de imágenes: {name}']])
        );

        $this->assertSame($title, $context['typelabel']);
        $this->assertSame(
            get_string('template_teacher_space_name', 'local_coursegen', 'Deslizador de imágenes ' . $title),
            $context['name']
        );
    }
}
