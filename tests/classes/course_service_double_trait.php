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

namespace local_coursegen\tests;

use aiprovider_datacurso\httpclient\ai_course_api;
use local_coursegen\local\service\remote_data_service;

/**
 * Double of the Datacurso course service privacy routes, recording every request it receives.
 *
 * It answers as the service does: the erase route with {status: erased, requests, threads,
 * erased_thread_ids} and the export route with {status: exported, data}. A test can make it fail
 * or answer with another body.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait course_service_double_trait {
    /** @var array[] Requests received: method, path and payload. */
    protected array $requests = [];

    /** @var \Throwable|null Failure the double answers with, if any. */
    protected ?\Throwable $failure = null;

    /** @var array|null Body the double answers with instead of the service one, if any. */
    protected ?array $answer = null;

    /** @var array|null Body the double answers the erase route with instead of the service one, if any. */
    protected ?array $eraseanswer = null;

    /** @var array Data the export route answers with. */
    protected array $exportdata = ['requests' => [], 'token_usage' => [], 'threads' => []];

    /**
     * Build the double.
     *
     * @return ai_course_api
     */
    protected function course_service_double(): ai_course_api {
        $client = $this->getMockBuilder(ai_course_api::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['request'])
            ->getMock();
        $client->method('request')->willReturnCallback([$this, 'answer_request']);
        return $client;
    }

    /**
     * Record a request and answer it.
     *
     * @param string $method
     * @param string $path
     * @param array $payload
     * @return array
     */
    public function answer_request(string $method, string $path, array $payload = []): array {
        $this->requests[] = ['method' => $method, 'path' => $path, 'payload' => $payload];
        if ($this->failure !== null) {
            throw $this->failure;
        }
        if ($this->answer !== null) {
            return $this->answer;
        }
        if ($path === remote_data_service::EXPORT_PATH) {
            return ['status' => 'exported', 'data' => $this->exportdata];
        }
        if ($this->eraseanswer !== null) {
            return $this->eraseanswer;
        }
        $threadids = $payload['thread_ids'] ?? [];
        $erased = count($threadids);
        return [
            'status' => 'erased',
            'requests' => $erased,
            'threads' => $erased,
            'erased_thread_ids' => $threadids,
        ];
    }

    /**
     * Payloads of the requests received on a route.
     *
     * @param string $path
     * @return array[]
     */
    protected function payloads_to(string $path): array {
        $payloads = [];
        foreach ($this->requests as $request) {
            if ($request['path'] === $path) {
                $payloads[] = $request['payload'];
            }
        }
        return $payloads;
    }

    /**
     * An erase payload reduced to what a test compares, with the thread ids sorted.
     *
     * @param array $payload
     * @return array
     */
    protected function erase_scope(array $payload): array {
        $threadids = $payload['thread_ids'];
        sort($threadids);
        return ['userid' => $payload['userid'], 'scope' => $payload['scope'], 'thread_ids' => $threadids];
    }
}
