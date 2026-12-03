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

namespace local_coursegen;

/**
 * The words that explain the reference marker, in both languages the plugin ships.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\form\template_config_form
 */
final class template_reference_marker_strings_test extends \advanced_testcase {
    /**
     * The keys the form and the template screen read.
     *
     * @return array
     */
    public static function key_provider(): array {
        return [
            ['template_markers_title'],
            ['template_reference_marker'],
            ['template_reference_marker_example'],
            ['template_reference_marker_help'],
            ['template_video_marker'],
            ['template_video_marker_example'],
            ['template_video_marker_help'],
            ['courseai_template_video_missing'],
        ];
    }

    /**
     * Every string exists in English and in Spanish.
     *
     * @dataProvider key_provider
     * @param string $key
     */
    public function test_the_string_exists_in_both_languages(string $key): void {
        $manager = get_string_manager();

        $this->assertTrue($manager->string_exists($key, 'local_coursegen'));
        $english = $manager->get_string($key, 'local_coursegen', null, 'en');
        $spanish = $manager->get_string($key, 'local_coursegen', null, 'es');

        $this->assertNotSame('', $english);
        $this->assertNotSame('', $spanish);
    }

    /**
     * The help names the marker the way an author types it, in both languages.
     */
    public function test_the_help_names_the_marker_syntax(): void {
        $manager = get_string_manager();

        $english = $manager->get_string('template_reference_marker_help', 'local_coursegen', null, 'en');
        $spanish = $manager->get_string('template_reference_marker_help', 'local_coursegen', null, 'es');

        $this->assertStringContainsString('[[coursegen:reference:', $english);
        $this->assertStringContainsString('[[coursegen:reference:', $spanish);
    }

    /**
     * The strings this plugin ships for a language, read from its own language file.
     *
     * A site without the language pack falls back to English, so the file is read directly.
     *
     * @param string $lang Language code.
     * @return array<string, string> Key => text.
     */
    private function shipped_strings(string $lang): array {
        $string = [];
        include(__DIR__ . '/../lang/' . $lang . '/local_coursegen.php');
        return $string;
    }

    /**
     * The reference marker is told as a style reference the AI draws a new image from, never as a file the teacher brings.
     */
    public function test_the_reference_marker_is_a_style_reference(): void {
        $expected = [
            'en' => ['label' => 'Style reference image', 'help' => 'new image', 'not' => 'bring their own file'],
            'es' => ['label' => 'Imagen de referencia de estilo', 'help' => 'imagen nueva', 'not' => 'aportar su propio archivo'],
        ];

        foreach ($expected as $lang => $words) {
            $strings = $this->shipped_strings($lang);

            $this->assertSame($words['label'], $strings['template_reference_marker']);
            $this->assertStringContainsString($words['help'], $strings['template_reference_marker_help']);
            $this->assertStringNotContainsString($words['not'], $strings['template_reference_marker_help']);
        }
    }

    /**
     * The help names the video slot the way an author types it, and the rule that tells it from a link, in both languages.
     */
    public function test_the_video_help_names_the_syntax_and_the_rule_by_tag(): void {
        $manager = get_string_manager();

        foreach (['en', 'es'] as $lang) {
            $help = $manager->get_string('template_video_marker_help', 'local_coursegen', null, $lang);

            $this->assertStringContainsString('[[coursegen:aiprompt:', $help);
            $this->assertStringContainsString('<iframe>', $help);
            $this->assertStringContainsString('`href`', $help);
        }
    }

    /**
     * The notice of a missing video names the video the teacher asked for, in both languages.
     */
    public function test_the_missing_video_notice_carries_the_instruction(): void {
        $manager = get_string_manager();

        foreach (['en', 'es'] as $lang) {
            $notice = $manager->get_string('courseai_template_video_missing', 'local_coursegen', 'un video corto', $lang);

            $this->assertStringContainsString('un video corto', $notice);
        }
    }
}
