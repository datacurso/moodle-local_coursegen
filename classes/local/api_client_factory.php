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

namespace local_coursegen\local;

use aiprovider_datacurso\httpclient\ai_course_api;

/**
 * Factory for Datacurso AI API clients.
 *
 * Centralizes client construction so PHPUnit tests can inject a test double
 * instead of a real HTTP client. Production behavior is unchanged: outside
 * of PHPUnit runs this factory always builds a real client.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_client_factory {
    /** Name this plugin gives the services, which accept or refuse requests by plugin and release. */
    public const COMPONENT = 'local_coursegen';

    /** @var object|null Test double injected from PHPUnit, if any. */
    private static ?object $testclient = null;

    /** @var array|null Last base URLs passed to ai_course_api() (recorded in PHPUnit runs only). */
    private static ?array $lasturls = null;

    /** @var string|null Last licence passed to ai_course_api() (recorded in PHPUnit runs only). */
    private static ?string $lastlicence = null;

    /**
     * Build (or return the injected test double for) the AI course API client.
     *
     * @param string|null $baseurl Optional standard-region base URL override.
     * @param string|null $baseurleu Optional EU-region base URL override.
     * @param string|null $licensekey Licence to send, or null for the licence of the current user's tenant.
     * @return ai_course_api
     */
    public static function ai_course_api(?string $baseurl, ?string $baseurleu, ?string $licensekey = null): ai_course_api {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            self::$lasturls = ['baseurl' => $baseurl, 'baseurleu' => $baseurleu];
            self::$lastlicence = $licensekey;
            if (self::$testclient !== null) {
                return self::$testclient;
            }
        }

        return new ai_course_api($licensekey, $baseurl, $baseurleu, self::COMPONENT);
    }

    /**
     * Build the AI course API client with the service URLs of the current user's tenant.
     *
     * The URLs are the values of the tenant (tenant_config); an empty or missing
     * value falls back to the client defaults.
     *
     * @return ai_course_api
     */
    public static function ai_course_api_for_current_tenant(): ai_course_api {
        $baseurl = tenant_config::get('datacurso_service_url') ?: null;
        $baseurleu = tenant_config::get('datacurso_service_url_eu') ?: null;

        return self::ai_course_api($baseurl, $baseurleu);
    }

    /**
     * Inject a test double to be returned by ai_course_api(). PHPUnit only.
     *
     * Pass null to remove the injected double and restore real construction.
     *
     * @param object|null $client Test double (mock of ai_course_api) or null to reset.
     * @return void
     * @throws \coding_exception When called outside a PHPUnit run.
     */
    public static function set_test_client(?object $client): void {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            throw new \coding_exception('api_client_factory::set_test_client() can only be used in PHPUnit tests.');
        }

        self::$testclient = $client;
        if ($client === null) {
            self::$lasturls = null;
            self::$lastlicence = null;
        }
    }

    /**
     * Return the base URLs received by the last ai_course_api() call. PHPUnit only.
     *
     * @return array|null Array with 'baseurl' and 'baseurleu' keys, or null when no call was made.
     * @throws \coding_exception When called outside a PHPUnit run.
     */
    public static function get_last_urls(): ?array {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            throw new \coding_exception('api_client_factory::get_last_urls() can only be used in PHPUnit tests.');
        }

        return self::$lasturls;
    }

    /**
     * Return the licence received by the last ai_course_api() call. PHPUnit only.
     *
     * @return string|null The licence, or null when the client resolves it from the current user's tenant.
     * @throws \coding_exception When called outside a PHPUnit run.
     */
    public static function get_last_licence(): ?string {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            throw new \coding_exception('api_client_factory::get_last_licence() can only be used in PHPUnit tests.');
        }

        return self::$lastlicence;
    }
}
