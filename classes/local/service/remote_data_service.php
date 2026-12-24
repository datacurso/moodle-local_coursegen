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

use aiprovider_datacurso\httpclient\ai_course_api;
use aiprovider_datacurso\local\tenant_config as provider_tenant_config;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\tenant_config;

/**
 * Asks the Datacurso course service to export or erase what it keeps of a person or of some threads.
 *
 * The service keeps, per planning session or activity generation (a thread), the prompt, the
 * conversation, the generated content and the files made for it, for at most its retention period
 * (30 days by default). Every request names the plugin (service_id), the user and a scope:
 * - scope "user" reaches every thread the service recorded for the user;
 * - scope "threads" reaches only the named threads, and only those of the named user.
 * The transport of aiprovider_datacurso adds the site, the user pseudonym and the licence. The
 * service only touches threads created with the licence of the request. Mindfree, LCG-PRIV-001.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remote_data_service {
    /** @var string Route that exports what the service keeps of a user. */
    public const EXPORT_PATH = '/privacy/export';

    /** @var string Route that erases what the service keeps of a user. */
    public const ERASE_PATH = '/privacy/erase';

    /** @var string Scope covering every thread of the user. */
    public const SCOPE_USER = 'user';

    /** @var string Scope covering only the named threads of the user. */
    public const SCOPE_THREADS = 'threads';

    /** @var int Most thread ids the service accepts in one request. */
    public const MAX_THREAD_IDS = 1000;

    /** @var int[] HTTP statuses that mean the request does not match the service contract. */
    private const CONTRACT_HTTP_STATUSES = [400, 404, 405, 422];

    /** @var ai_course_api Datacurso course API client. */
    private ai_course_api $client;

    /**
     * Constructor.
     *
     * In Moodle Workplace each tenant may point at its own course service (tenant_config) and have
     * its own licence, so the client is built with the service URLs and the licence of the tenant
     * the data belongs to. The service only reaches the threads created with the licence of the
     * request, and these requests often run from the cron, as a user of another tenant.
     *
     * @param ai_course_api|null $client Pre-built client (tests), or null to build it from the configuration.
     * @param int|null $tenantid Tenant whose service URLs and licence are used, or null for the current user's tenant.
     */
    public function __construct(?ai_course_api $client = null, ?int $tenantid = null) {
        if ($client !== null) {
            $this->client = $client;
            return;
        }
        $baseurl = self::configured_url('datacurso_service_url', $tenantid);
        $baseurleu = self::configured_url('datacurso_service_url_eu', $tenantid);
        $licence = self::tenant_licence($tenantid);
        $this->client = api_client_factory::ai_course_api($baseurl, $baseurleu, $licence);
    }

    /**
     * The licence of a tenant, as aiprovider_datacurso resolves it for the users of that tenant.
     *
     * The tenant's own licence, else the site licence. Null leaves the choice to the client, which
     * then uses the licence of the current user's tenant; so does a provider without licences per
     * tenant, where every request uses the site licence anyway.
     *
     * @param int|null $tenantid Tenant, or null for the current user's tenant.
     * @return string|null
     */
    private static function tenant_licence(?int $tenantid): ?string {
        if ($tenantid === null || !class_exists(provider_tenant_config::class)) {
            return null;
        }
        $sitelicence = get_config('aiprovider_datacurso', 'licensekey');
        $value = provider_tenant_config::get('aiprovider_datacurso', $tenantid, 'licensekey', $sitelicence);
        $licence = trim((string)$value);
        if ($licence === '') {
            return null;
        }
        return $licence;
    }

    /**
     * A service URL of the tenant, or null when it is empty so the client default applies.
     *
     * @param string $name Setting name.
     * @param int|null $tenantid Tenant, or null for the current user's tenant.
     * @return string|null
     */
    private static function configured_url(string $name, ?int $tenantid): ?string {
        $url = (string)tenant_config::get($name, null, $tenantid);
        if ($url === '') {
            return null;
        }
        return $url;
    }

    /**
     * Everything the service keeps of a person.
     *
     * @param int $userid
     * @return array The service data: requests, token_usage and threads lists.
     * @throws \moodle_exception When the service does not answer with an export.
     */
    public function export_user(int $userid): array {
        $response = $this->client->request('POST', self::EXPORT_PATH, [
            'userid' => (string)$userid,
            'service_id' => api_client_factory::COMPONENT,
            'scope' => self::SCOPE_USER,
        ]);
        $data = $response['data'] ?? null;
        if (($response['status'] ?? null) !== 'exported' || !is_array($data)) {
            throw new \moodle_exception('error_remote_export', 'local_coursegen');
        }
        return $data;
    }

    /**
     * How many entries the service still shows after an erasure.
     *
     * Asks for an export of the person and counts what it holds: all of it when no threads are
     * named, only the entries of the named threads otherwise (the person may have other threads).
     *
     * @param int $userid
     * @param string[]|null $threadids Threads that must be gone, or null for everything of the person.
     * @return int Entries left.
     * @throws \moodle_exception When the service does not answer with an export.
     */
    public function remaining_after_erase(int $userid, ?array $threadids = null): int {
        $data = $this->export_user($userid);
        $left = 0;
        foreach (['requests', 'token_usage', 'threads'] as $list) {
            foreach ((array)($data[$list] ?? []) as $entry) {
                $thread = is_array($entry) ? (string)($entry['thread_id'] ?? '') : '';
                if ($threadids === null || in_array($thread, $threadids, true)) {
                    $left++;
                }
            }
        }
        return $left;
    }

    /**
     * Erase at the service everything of a person, plus the named threads of that person.
     *
     * The user scope reaches the threads the service recorded for the person; naming the threads
     * the plugin holds also reaches those the service never recorded under the person.
     *
     * @param int $userid
     * @param string[] $threadids Threads of the person the plugin holds rows for.
     * @return int Number of threads the service cleared.
     */
    public function erase_user(int $userid, array $threadids): int {
        $erased = $this->erase_request((string)$userid, self::SCOPE_USER, []);
        $erased += $this->erase_named_threads($userid, $threadids);
        return $erased;
    }

    /**
     * Erase at the service the named threads, each under the user who opened it.
     *
     * @param array $threadsbyuser Map of user id => thread ids (string[]).
     * @return int Number of threads the service cleared.
     */
    public function erase_threads(array $threadsbyuser): int {
        $erased = 0;
        foreach ($threadsbyuser as $userid => $threadids) {
            $erased += $this->erase_named_threads((int)$userid, $threadids);
        }
        return $erased;
    }

    /**
     * Whether a failure means the request does not match the service contract.
     *
     * Such a failure (unknown route, rejected payload, unexpected answer) repeats on every retry.
     *
     * @param \moodle_exception $exception
     * @return bool
     */
    public static function is_contract_error(\moodle_exception $exception): bool {
        if ($exception->module === 'local_coursegen') {
            return in_array($exception->errorcode, ['error_remote_erase', 'error_remote_export'], true);
        }
        if ($exception->module !== 'aiprovider_datacurso' || $exception->errorcode !== 'httperror') {
            return false;
        }
        return in_array((int)$exception->a, self::CONTRACT_HTTP_STATUSES, true);
    }

    /**
     * Erase named threads of one user, in requests of at most MAX_THREAD_IDS ids.
     *
     * @param int $userid
     * @param string[] $threadids
     * @return int Number of threads the service cleared.
     */
    private function erase_named_threads(int $userid, array $threadids): int {
        $ids = array_values($threadids);
        $chunks = array_chunk($ids, self::MAX_THREAD_IDS);
        $erased = 0;
        foreach ($chunks as $chunk) {
            $erased += $this->erase_request((string)$userid, self::SCOPE_THREADS, $chunk);
        }
        return $erased;
    }

    /**
     * Send one erase request.
     *
     * @param string $userid
     * @param string $scope SCOPE_USER or SCOPE_THREADS.
     * @param string[] $threadids Named threads (scope threads only).
     * @return int Number of threads the service cleared.
     * @throws \moodle_exception When the service does not confirm the erasure.
     */
    private function erase_request(string $userid, string $scope, array $threadids): int {
        $response = $this->client->request('POST', self::ERASE_PATH, [
            'userid' => $userid,
            'service_id' => api_client_factory::COMPONENT,
            'scope' => $scope,
            'thread_ids' => $threadids,
        ]);
        if (!is_array($response) || ($response['status'] ?? null) !== 'erased') {
            throw new \moodle_exception('error_remote_erase', 'local_coursegen');
        }
        return (int)($response['threads'] ?? 0);
    }
}
