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

use local_coursegen\local\service\course_import_service;
use local_coursegen\local\service\import_permissions;

/**
 * Rendering tests for the course AI page template (import-into-existing-course panel).
 *
 * aicoursecreation.php renders local_coursegen/courseai_page with an
 * importexistingenabled flag computed by import_permissions::is_offered():
 * the enableimportexisting setting on and the user able to import into at
 * least one course.
 * Rendering the template server-side with that flag checks the markup
 * contract the review-panel JavaScript and the Behat feature rely on
 * (ticket #9539).
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Josue Condori <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class courseai_page_template_test extends \advanced_testcase {
    /**
     * Render the page template with the context shape aicoursecreation.php builds.
     *
     * @param bool $importexistingenabled Value of the importexistingenabled flag.
     * @param bool $importcontentmodeadd Value of the importcontentmodeadd flag.
     * @return string Rendered HTML.
     */
    private function render(bool $importexistingenabled, bool $importcontentmodeadd = false): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_coursegen/courseai_page', [
            'guidelines' => '[]',
            'languages' => '[]',
            'defaultlang' => 'en',
            'logourl' => 'https://example.com/logo.png',
            'hassessions' => false,
            'sessions' => [],
            'allsessions' => [],
            'isresuming' => false,
            'subsectionsenabled' => false,
            'importexistingenabled' => $importexistingenabled,
            'importcontentmodeadd' => $importcontentmodeadd,
            'guidelinelist' => [
                'listlabel' => 'Guidelines list',
                'emptytext' => 'No results',
                'hasitems' => false,
                'items' => [],
            ],
        ]);
    }

    /**
     * Both prompt boxes warn the teacher that what they write is sent to the AI service (LCG-PRIV-005).
     *
     * @return void
     */
    public function test_free_text_notice_is_shown_next_to_the_prompts(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->render(false);

        $notice = get_string('freetextnotice', 'local_coursegen');
        $this->assertSame(2, substr_count($html, $notice));
    }

    /**
     * The review panel carries the target-mode select and the import fields only when the setting is on.
     *
     * @return void
     */
    public function test_import_controls_render_only_when_enabled(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->render(true);
        $this->assertStringContainsString('data-import-existing-enabled="1"', $html);
        $this->assertStringContainsString('id="targetMode"', $html);
        $this->assertStringContainsString('id="importTargetFields"', $html);
        $this->assertStringContainsString('id="importCategory"', $html);
        $this->assertStringContainsString('id="importCourse"', $html);
        $this->assertStringContainsString('id="importProgressView"', $html);
        // The existing new-course fields stay in place.
        $this->assertStringContainsString('id="reviewCategory"', $html);
        $this->assertStringContainsString('id="reviewShortname"', $html);

        $html = $this->render(false);
        $this->assertStringContainsString('data-import-existing-enabled="0"', $html);
        $this->assertStringNotContainsString('id="targetMode"', $html);
        $this->assertStringNotContainsString('id="importTargetFields"', $html);
        $this->assertStringNotContainsString('id="importCourse"', $html);
        // The existing new-course fields are untouched by the flag.
        $this->assertStringContainsString('id="reviewCategory"', $html);
        $this->assertStringContainsString('id="reviewShortname"', $html);
    }

    /**
     * aicoursecreation.php feeds the flag from import_permissions::is_offered(): with the setting
     * on, a user who may open the page (createcoursewithai) but cannot complete an import in any
     * course gets the panel without the target-mode select; a user holding the full capability
     * set on a course gets it (ticket #9539).
     *
     * @return void
     */
    public function test_target_mode_select_is_offered_only_to_users_who_can_import(): void {
        $this->resetAfterTest();
        \local_coursegen\local\tenant_config::set('enableimportexisting', 1, \local_coursegen\local\tenancy::get_tenant_id());
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $systemcontext = \context_system::instance();

        $pageonly = $generator->create_user();
        $roleid = $generator->create_role(['shortname' => 'pageonly']);
        assign_capability('local/coursegen:createcoursewithai', CAP_ALLOW, $roleid, $systemcontext->id, true);
        assign_capability('moodle/course:create', CAP_ALLOW, $roleid, $systemcontext->id, true);
        role_assign($roleid, $pageonly->id, $systemcontext->id);

        $importer = $generator->create_user();
        $roleid = $generator->create_role(['shortname' => 'importer']);
        $importercapabilities = array_merge(
            ['local/coursegen:createcoursewithai'],
            import_permissions::COURSE_CAPABILITIES,
            import_permissions::CATEGORY_CAPABILITIES
        );
        foreach ($importercapabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $systemcontext->id, true);
        }
        role_assign($roleid, $importer->id, $systemcontext->id);

        $this->setUser($pageonly);
        $html = $this->render(import_permissions::is_offered($pageonly->id));
        $this->assertStringContainsString('data-import-existing-enabled="0"', $html);
        $this->assertStringNotContainsString('id="targetMode"', $html);
        $this->assertStringNotContainsString('id="importTargetFields"', $html);

        $this->setUser($importer);
        $html = $this->render(import_permissions::is_offered($importer->id));
        $this->assertStringContainsString('data-import-existing-enabled="1"', $html);
        $this->assertStringContainsString('id="targetMode"', $html);
        $this->assertStringContainsString('id="importTargetFields"', $html);
    }

    /**
     * The course full name field is wrapped in its own group (#reviewFullnameGroup) so the
     * review-panel JavaScript can hide it in import mode, like the short name and category
     * groups. The group renders in both flag states and keeps the #reviewFullname input.
     *
     * @return void
     */
    public function test_fullname_field_is_wrapped_in_a_group(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        foreach ([true, false] as $enabled) {
            $html = $this->render($enabled);
            $this->assertMatchesRegularExpression(
                '/<div[^>]*id="reviewFullnameGroup"[^>]*>(?:(?!<\/div>).)*<input[^>]*id="reviewFullname"/s',
                $html,
                'Flag ' . var_export($enabled, true)
            );
            $this->assertMatchesRegularExpression('/<div[^>]*id="reviewShortnameGroup"/', $html);
            $this->assertMatchesRegularExpression('/<div[^>]*id="reviewCategoryGroup"/', $html);
        }
    }

    /**
     * The target-mode select offers "new" (selected by default) and "import", and is the
     * first field of the panel, above the course full name.
     *
     * @return void
     */
    public function test_target_mode_select_offers_both_modes_above_fullname(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->render(true);

        $this->assertMatchesRegularExpression('/<select[^>]*id="targetMode"/', $html);
        $this->assertMatchesRegularExpression('/<option[^>]*value="new"[^>]*selected/', $html);
        $this->assertMatchesRegularExpression('/<option[^>]*value="import"(?![^>]*selected)[^>]*>/', $html);
        // No trace of the former radio group.
        $this->assertStringNotContainsString('coursegen-targetmode', $html);
        $this->assertStringNotContainsString('id="targetModeNew"', $html);
        $this->assertStringNotContainsString('id="targetModeImport"', $html);

        // The select comes before the course full name field, both inside the review panel.
        $panelpos = strpos($html, 'id="courseReviewPanel"');
        $selectpos = strpos($html, 'id="targetMode"');
        $fullnamepos = strpos($html, 'id="reviewFullname"');
        $this->assertNotFalse($panelpos);
        $this->assertNotFalse($selectpos);
        $this->assertNotFalse($fullnamepos);
        $this->assertGreaterThan($panelpos, $selectpos);
        $this->assertLessThan($fullnamepos, $selectpos);
    }

    /**
     * The import progress card is part of the page regardless of the flag: a session
     * started while the setting was on may be resumed after it was switched off.
     *
     * @return void
     */
    public function test_import_progress_view_always_renders(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->render(false);
        $this->assertStringContainsString('id="importProgressView"', $html);
        $this->assertStringContainsString('id="btnOpenGeneratedCourse"', $html);
        // The done state reuses the completion card, whose title and button label are swapped by JS.
        $this->assertStringContainsString('id="completionTitle"', $html);
        $this->assertStringContainsString('id="btnOpenMoodleCourseLabel"', $html);
    }

    /**
     * Values of the importcontentmode setting and the help string the import panel must show.
     *
     * @return array
     */
    public static function import_help_provider(): array {
        return [
            'add' => ['add', 'courseai_import_help_add', 'courseai_import_help_replace'],
            'replace' => ['replace', 'courseai_import_help_replace', 'courseai_import_help_add'],
            'unset' => [null, 'courseai_import_help_replace', 'courseai_import_help_add'],
            'unknown value' => ['merge', 'courseai_import_help_replace', 'courseai_import_help_add'],
        ];
    }

    /**
     * The import panel help describes the configured import content mode: aicoursecreation.php
     * feeds the importcontentmodeadd flag from course_import_service::get_content_mode(), and any
     * value other than "add" describes a replace.
     *
     * @dataProvider import_help_provider
     * @param string|null $mode Value of local_coursegen/importcontentmode, null to leave it unset.
     * @param string $expected String identifier of the help that must render.
     * @param string $unexpected String identifier of the help that must not render.
     * @return void
     */
    public function test_import_help_matches_import_content_mode(?string $mode, string $expected, string $unexpected): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        if ($mode === null) {
            \local_coursegen\local\tenant_config::unset('importcontentmode', \local_coursegen\local\tenancy::get_tenant_id());
        } else {
            \local_coursegen\local\tenant_config::set('importcontentmode', $mode, \local_coursegen\local\tenancy::get_tenant_id());
        }

        $isadd = course_import_service::get_content_mode() === course_import_service::CONTENT_MODE_ADD;
        $html = $this->render(true, $isadd);

        $this->assertStringContainsString(s(get_string($expected, 'local_coursegen')), $html);
        $this->assertStringNotContainsString(s(get_string($unexpected, 'local_coursegen')), $html);
        $this->assertDebuggingNotCalled();
    }
}
