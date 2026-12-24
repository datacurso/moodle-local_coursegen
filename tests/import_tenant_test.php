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

use local_coursegen\external\search_target_courses;
use local_coursegen\local\role_installer;
use local_coursegen\local\service\course_import_service;
use local_coursegen\local\service\creation_permissions;
use local_coursegen\local\service\import_permissions;
use local_coursegen\local\tenant_config;

/**
 * Workplace: the import into an existing course follows the settings and the category of each tenant.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\external\search_target_courses
 * @covers     \local_coursegen\local\role_installer
 * @covers     \local_coursegen\local\service\course_import_service
 * @covers     \local_coursegen\local\service\creation_permissions
 * @covers     \local_coursegen\local\service\import_permissions
 * @covers     \local_coursegen\local\tenant_config
 */
final class import_tenant_test extends \advanced_testcase {
    use \local_coursegen\tests\requires_workplace;

    /** @var \stdClass[] Tenant data by name: id, category, course and user. */
    private array $tenants = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->require_tool_tenant();
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['A', 'B'] as $name) {
            $this->tenants[$name] = $this->create_tenant_with_importer($name);
        }
    }

    /**
     * Create a tenant with its category, a course in it and a user who may import, only in that category.
     *
     * @param string $name Tenant name.
     * @return \stdClass
     */
    private function create_tenant_with_importer(string $name): \stdClass {
        $generator = $this->getDataGenerator();
        $tenantgenerator = $generator->get_plugin_generator('tool_tenant');
        $category = $generator->create_category(['name' => "Category {$name}"]);
        $tenantid = (int) $tenantgenerator->create_tenant(['name' => $name, 'categoryid' => $category->id])->id;
        $user = $generator->create_user();
        $tenantgenerator->allocate_user((int) $user->id, $tenantid);

        $context = \context_coursecat::instance($category->id);
        $roleid = $generator->create_role(['shortname' => 'importer' . $name, 'archetype' => 'manager']);
        foreach (['moodle/backup:userinfo', 'moodle/restore:userinfo'] as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $context->id, true);
        }
        role_assign($roleid, $user->id, $context->id);
        return (object) [
            'id' => $tenantid,
            'category' => $category,
            'course' => $generator->create_course(['category' => $category->id, 'fullname' => "Course {$name}"]),
            'user' => $user,
        ];
    }

    /**
     * Only the users of the tenant that enabled the import are offered it, whoever asks.
     */
    public function test_import_is_offered_only_in_the_tenant_that_enabled_it(): void {
        [$a, $b] = [$this->tenants['A'], $this->tenants['B']];
        tenant_config::set('enableimportexisting', 1, $a->id);

        $this->assertTrue(import_permissions::is_offered((int) $a->user->id));
        $this->assertFalse(import_permissions::is_offered((int) $b->user->id));
    }

    /**
     * The search finds the courses of the user's tenant, and refuses the category of another tenant.
     */
    public function test_search_does_not_cross_tenants(): void {
        [$a, $b] = [$this->tenants['A'], $this->tenants['B']];
        tenant_config::set('enableimportexisting', 1, $a->id);
        tenant_config::set('enableimportexisting', 1, $b->id);
        $this->setUser($a->user);

        $found = search_target_courses::execute((int) $a->category->id);
        $this->assertSame([(int) $a->course->id], array_column($found, 'id'));

        $this->expectException(\required_capability_exception::class);
        search_target_courses::execute((int) $b->category->id);
    }

    /**
     * A user whose tenant did not enable the import cannot search target courses.
     */
    public function test_search_is_refused_in_a_tenant_without_the_import(): void {
        [$a, $b] = [$this->tenants['A'], $this->tenants['B']];
        tenant_config::set('enableimportexisting', 1, $a->id);
        $this->setUser($b->user);

        try {
            search_target_courses::execute((int) $b->category->id);
            $this->fail('The import is off in this tenant.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_import_existing_disabled', $e->errorcode);
        }
    }

    /**
     * Each tenant has its own content mode.
     */
    public function test_content_mode_is_the_one_of_the_tenant(): void {
        [$a, $b] = [$this->tenants['A'], $this->tenants['B']];
        tenant_config::set('importcontentmode', 'add', $a->id);

        $this->assertSame(
            course_import_service::CONTENT_MODE_ADD,
            course_import_service::get_content_mode((int) $a->user->id)
        );
        $this->assertSame(
            course_import_service::CONTENT_MODE_REPLACE,
            course_import_service::get_content_mode((int) $b->user->id)
        );
    }

    /**
     * A user with the creation set in the category of their tenant creates there and nowhere else.
     */
    public function test_creation_stays_in_the_category_of_the_tenant(): void {
        [$a, $b] = [$this->tenants['A'], $this->tenants['B']];

        $this->assertTrue(creation_permissions::can_create_in((int) $a->category->id, (int) $a->user->id));
        $this->assertFalse(creation_permissions::can_create_in((int) $b->category->id, (int) $a->user->id));
        $this->assertSame((int) $b->category->id, creation_permissions::first_allowed_category((int) $b->user->id));
    }

    /**
     * A Workplace tenant administrator may create courses with AI in the category of the tenant.
     */
    public function test_tenant_administrator_may_create_in_the_tenant(): void {
        [$a, $b] = [$this->tenants['A'], $this->tenants['B']];
        $admin = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->get_plugin_generator('tool_tenant')->allocate_user((int) $admin->id, $a->id);
        (new \tool_tenant\manager())->assign_tenant_admin_role($a->id, [(int) $admin->id]);

        $this->assertTrue(creation_permissions::can_create_in((int) $a->category->id, (int) $admin->id));
        $this->assertFalse(creation_permissions::can_create_in((int) $b->category->id, (int) $admin->id));
    }

    /**
     * The importer role, shared by the whole site, is created once any tenant enables the import.
     */
    public function test_importer_role_is_created_when_any_tenant_enables_the_import(): void {
        global $DB;
        $filter = ['shortname' => role_installer::IMPORTER_SHORTNAME];
        role_installer::install_missing_roles();
        $this->assertFalse($DB->record_exists('role', $filter));

        tenant_config::set('enableimportexisting', 0, $this->tenants['A']->id);
        role_installer::install_missing_roles();
        $this->assertFalse($DB->record_exists('role', $filter));

        tenant_config::set('enableimportexisting', 1, $this->tenants['B']->id);
        role_installer::install_missing_roles();
        $this->assertTrue($DB->record_exists('role', $filter));
    }
}
