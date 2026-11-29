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
use local_coursegen\local\api_client_factory;
use local_coursegen\local\streaming\stream_type;
use stored_file;
use stdClass;

/**
 * Service wrapper for the Datacurso AI course API.
 *
 * @package    local_coursegen
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_course_api_service {
    /** @var ai_course_api Datacurso course API client. */
    private ai_course_api $client;

    /**
     * Constructor.
     *
     * @param ai_course_api|null $client Optional pre-built API client. When null (production
     *     default) the client is created from the plugin configuration. Tests can pass a mock.
     */
    public function __construct(?ai_course_api $client = null) {
        if ($client !== null) {
            $this->client = $client;
            return;
        }

        $baseurl = get_config('local_coursegen', 'datacurso_service_url') ?: null;
        $baseurleu = get_config('local_coursegen', 'datacurso_service_url_eu') ?: null;

        // Built through the factory so PHPUnit tests can inject a test double.
        $this->client = api_client_factory::ai_course_api($baseurl, $baseurleu);
    }

    /**
     * Start the AI course planning process by sending a JSON payload to the init endpoint.
     *
     * @param array $payload Payload to send to the API (config, instructions, course data, etc.).
     * @return array Decoded response from the API.
     */
    public function start_course_planning(array $payload): array {
        $result = $this->client->request('POST', '/course/init', $payload);

        if (!is_array($result) || empty($result['thread_id'])) {
            throw new \moodle_exception('error_starting_course_planning', 'local_coursegen');
        }

        return $result;
    }

    /**
     * Get the URL the browser reads the stream of an activity generation job from.
     *
     * It is the relay of this plugin, never the service URL.
     *
     * @param string $jobid External job/thread identifier.
     * @return string Relay URL.
     */
    public function get_mod_streaming_url_for_job(string $jobid): string {
        return streaming_url_builder::relay(stream_type::ACTIVITY, $jobid);
    }

    /**
     * Get the URL the browser reads the stream of a course planning session from.
     *
     * It is the relay of this plugin, never the service URL.
     *
     * @param string $sessionid External planning thread identifier.
     * @return string Relay URL.
     */
    public function get_course_streaming_url(string $sessionid): string {
        return streaming_url_builder::relay(stream_type::COURSE, $sessionid);
    }

    /**
     * Get the service URL of a stream, which only the server side relay opens.
     *
     * @param string $streamtype Stream type, one of the stream_type constants.
     * @param string $threadid External thread identifier.
     * @return string Service stream URL.
     * @throws \coding_exception When the stream type is unknown.
     */
    public function get_upstream_stream_url(string $streamtype, string $threadid): string {
        $baseurl = $this->client->get_base_url();
        if ($streamtype === stream_type::COURSE) {
            return streaming_url_builder::course_stream($baseurl, $threadid);
        }
        if ($streamtype === stream_type::ACTIVITY) {
            return streaming_url_builder::mod_stream($baseurl, $threadid);
        }
        if ($streamtype === stream_type::TEMPLATE) {
            return streaming_url_builder::course_template_stream($baseurl, $threadid);
        }

        throw new \coding_exception('Unknown stream type: ' . $streamtype);
    }

    /**
     * Get the License-Key header every call to the service carries, built by the provider client.
     *
     * @return string Header line, for example "License-Key: abc123".
     * @throws \moodle_exception When no license key is configured.
     */
    public function get_license_header(): string {
        // Newer provider clients build the header in one place. An older provider has no such method, and then
        // every stream of the relay died before it began: the header is built here the same way.
        if (method_exists($this->client, 'get_license_header')) {
            return $this->client->get_license_header();
        }
        $key = (string) get_config('aiprovider_datacurso', 'licensekey');
        if ($key === '') {
            throw new \moodle_exception('invalidlicensekey', 'aiprovider_datacurso');
        }
        return 'License-Key: ' . $key;
    }

    /**
     * Start the AI activity generation process by sending a JSON payload to the activity init endpoint.
     *
     * @param array $payload Payload to send to the API (instructions, config, etc.).
     * @return array Decoded response from the API.
     */
    public function start_activity(array $payload): array {
        $result = $this->client->request('POST', '/activity/init', $payload);

        if (!is_array($result) || empty($result['thread_id'])) {
            throw new \moodle_exception('error_generating_resource', 'local_coursegen');
        }

        return $result;
    }

    /**
     * Upload the syllabus file for an existing planning session.
     *
     * @param string $sessionid External planning session identifier (thread_id).
     * @param stored_file $file Syllabus file to upload.
     * @return array Decoded response from the API.
     */
    public function upload_syllabus(string $sessionid, stored_file $file): array {
        $extra = [
            'thread_id' => $sessionid,
        ];

        return $this->client->upload_file(
            '/course/sillabus/upload',
            $file,
            $extra
        );
    }

    /**
     * Upload a file associated with an existing AI activity generation thread.
     *
     * This is used to send additional resources (e.g. syllabus, statements) for
     * the current activity "thread" so the external AI service can use them as
     * context.
     *
     * @param string $threadid External activity generation identifier (thread_id).
     * @param stored_file $file File to upload.
     * @return array Decoded response from the API.
     */
    public function upload_activity_file(string $threadid, stored_file $file): array {
        $extra = [
            'thread_id' => $threadid,
        ];

        return $this->client->upload_file(
            '/activity/file/upload',
            $file,
            $extra
        );
    }

    /**
     * Send human feedback for an existing AI course planning session.
     *
     * @param string $sessionid External planning session identifier.
     * @param array $pendingaction The ActionIntent to run (action, target_ids,
     *     parent_section_id, position, instruction).
     * @return array Decoded response from the API.
     */
    public function send_planning_feedback(
        string $sessionid,
        array $pendingaction
    ): array {
        $payload = [
            'thread_id' => $sessionid,
            'pending_action' => $pendingaction,
        ];

        return $this->client->request('POST', '/course/feedback', $payload);
    }

    /**
     * Send human feedback for an existing AI activity generation job.
     *
     * @param string $threadid External activity generation identifier.
     * @param string $approvalstatus Approval status (accept|adjust).
     * @param string $instruction Optional feedback text.
     * @return array Decoded response from the API.
     */
    public function send_activity_feedback(string $threadid, string $approvalstatus, string $instruction = ''): array {
        $payload = [
            'thread_id' => $threadid,
            'approval_status' => $approvalstatus,
            'instruction' => $instruction,
        ];

        $endpoint = '/activity/feedback';

        return $this->client->request('POST', $endpoint, $payload);
    }

    /**
     * Send the answers to the questions an activity generation asked before planning.
     *
     * @param string $threadid External activity generation identifier.
     * @param bool $skipped Whether the person went on without answering.
     * @param array $answers List of ['question_id' => string, 'value' => mixed].
     * @return array Decoded response from the API: thread_id, answered, skipped, settled, settings.
     */
    public function answer_activity_questions(string $threadid, bool $skipped, array $answers): array {
        $payload = [
            'thread_id' => $threadid,
            'skipped' => $skipped,
            'answers' => $answers,
        ];

        return $this->client->request('POST', '/activity/answers', $payload);
    }

    /**
     * Send the answers to the questions a free course generation asked before planning.
     *
     * @param string $sessionid External planning session identifier (thread_id).
     * @param bool $skipped Whether the person went on without answering.
     * @param array $answers List of ['question_id' => string, 'value' => mixed].
     * @return array Decoded response from the API: thread_id, answered, skipped, settled, settings.
     */
    public function answer_course_questions(string $sessionid, bool $skipped, array $answers): array {
        $payload = [
            'thread_id' => $sessionid,
            'skipped' => $skipped,
            'answers' => $answers,
        ];

        return $this->client->request('POST', '/course/answers', $payload);
    }

    /**
     * Retrieve the final course result for a planning session.
     *
     * @param string $sessionid External planning session identifier.
     * @return array Decoded response from the API.
     */
    public function get_course_result(string $sessionid): array {
        $endpoint = '/course/result/' . urlencode($sessionid);
        return $this->client->request('GET', $endpoint);
    }

    /**
     * Retrieve resumable state snapshot for a planning session.
     *
     * @param string $sessionid External planning session identifier.
     * @return array Decoded response from the API.
     */
    public function get_course_state(string $sessionid): array {
        $endpoint = '/course/state/' . urlencode($sessionid);
        return $this->client->request('GET', $endpoint);
    }

    /**
     * Retrieve the activity result for a module generation thread.
     *
     * @param string $threadid External activity generation identifier (currentThreadId).
     * @return array Decoded response from the API.
     */
    public function get_activity_result(string $threadid): array {
        $endpoint = '/activity/result/' . urlencode($threadid);
        return $this->client->request('GET', $endpoint);
    }
}
