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

namespace local_coursegen\privacy;

use core_privacy\local\request\writer;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\local\tenancy;

/**
 * Exports what the Datacurso course service keeps of a user (Mindfree, LCG-PRIV-001).
 *
 * The request goes to the course service of the user's own tenant (Workplace). The service
 * answers with the user's generation requests, their token usage and the messages of their
 * threads. When the service cannot be reached or does not answer with an export, the export says
 * so instead of failing: the rest of the user's data is still exported, and the service deletes
 * its copy when the retention expires.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class remote_data_exporter {
    /** @var string[] Lists of the service export that hold the user's data. */
    private const DATA_LISTS = ['requests', 'token_usage', 'threads'];

    /**
     * Export under the user context what the service keeps of the user.
     *
     * @param int $userid
     * @param \context_user $context The user context.
     * @return void
     */
    public static function export(int $userid, \context_user $context): void {
        $pluginname = get_string('privacy:metadata:local_coursegen', 'local_coursegen');
        $servicename = get_string('privacy:remote_service', 'local_coursegen');
        $subcontext = [$pluginname, $servicename];
        $writer = writer::with_context($context);
        try {
            $tenantid = tenancy::get_tenant_id($userid);
            $service = new remote_data_service(null, $tenantid);
            $data = $service->export_user($userid);
        } catch (\Throwable $e) {
            debugging('Could not export the data kept by the course service: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $status = get_string('privacy:remote_unavailable', 'local_coursegen');
            $writer->export_data($subcontext, (object)['status' => $status]);
            return;
        }
        if (self::has_data($data)) {
            $writer->export_data($subcontext, (object)$data);
        }
    }

    /**
     * Whether any list of the service export holds an entry.
     *
     * @param array $data The service export.
     * @return bool
     */
    private static function has_data(array $data): bool {
        foreach (self::DATA_LISTS as $list) {
            if (!empty($data[$list])) {
                return true;
            }
        }
        return false;
    }
}
