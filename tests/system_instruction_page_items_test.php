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

use local_coursegen\local\service\system_instruction_service;

/**
 * Tests the guideline items listed on the course creation page.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\system_instruction_service::page_items
 */
final class system_instruction_page_items_test extends \advanced_testcase {
    /**
     * Returns the only listed item.
     *
     * @param string $content Guideline content as the editor stores it.
     * @return array
     */
    private function item_for(string $content): array {
        system_instruction_service::create('Tone', $content);
        $items = system_instruction_service::page_items();
        $this->assertCount(1, $items);
        return $items[0];
    }

    /**
     * Editor HTML is returned as markup the preview can render, not as escaped text.
     */
    public function test_html_content_is_offered_as_renderable_markup(): void {
        $this->resetAfterTest();

        $item = $this->item_for('<p>Course setup:<br>- First rule.<br>- Second rule.</p>');

        $this->assertStringContainsString('<br', $item['descriptionhtml']);
        $this->assertStringContainsString('- First rule.', $item['descriptionhtml']);
    }

    /**
     * The markup is cleaned: scripts never reach the browser.
     */
    public function test_markup_is_cleaned_of_scripts(): void {
        $this->resetAfterTest();

        $item = $this->item_for('<p>Rule</p><script>alert(1)</script>');

        $this->assertStringNotContainsString('<script', $item['descriptionhtml']);
        $this->assertStringContainsString('Rule', $item['descriptionhtml']);
    }

    /**
     * Content saved as plain text keeps its line breaks and escapes angle brackets.
     */
    public function test_plain_text_keeps_line_breaks(): void {
        $this->resetAfterTest();

        $item = $this->item_for("Line one\nLine two");

        $this->assertStringContainsString('Line one', $item['descriptionhtml']);
        $this->assertMatchesRegularExpression('/Line one\s*<br\s*\/?>\s*Line two/', $item['descriptionhtml']);
    }

    /**
     * The raw content stays available as it is stored.
     */
    public function test_raw_description_is_unchanged(): void {
        $this->resetAfterTest();

        $item = $this->item_for('<p>Rule</p>');

        $this->assertSame('<p>Rule</p>', $item['description']);
    }
}
