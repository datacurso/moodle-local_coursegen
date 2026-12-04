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

/**
 * The privacy requests follow the contract of the course service: route, scope, service id and answer.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\remote_data_service
 */
final class remote_data_service_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;

    /**
     * The service under test, talking to the double.
     *
     * @return remote_data_service
     */
    private function service(): remote_data_service {
        $client = $this->course_service_double();
        return new remote_data_service($client);
    }

    /**
     * Erasing a person without threads sends one request with the user scope.
     */
    public function test_erase_user_without_threads_sends_the_user_scope_only(): void {
        $service = $this->service();
        $erased = $service->erase_user(5, []);

        $this->assertSame(0, $erased);
        $this->assertCount(1, $this->requests);
        $this->assertSame('POST', $this->requests[0]['method']);
        $this->assertSame('/privacy/erase', $this->requests[0]['path']);
        $this->assertSame([
            'userid' => '5',
            'service_id' => 'local_coursegen',
            'scope' => 'user',
            'thread_ids' => [],
        ], $this->requests[0]['payload']);
    }

    /**
     * Erasing a person with threads also names those threads, under the same person.
     */
    public function test_erase_user_with_threads_also_names_them(): void {
        $service = $this->service();
        $erased = $service->erase_user(5, ['a', 'b']);

        $payloads = $this->payloads_to(remote_data_service::ERASE_PATH);
        $this->assertCount(2, $payloads);
        $userscope = $this->erase_scope($payloads[0]);
        $threadsscope = $this->erase_scope($payloads[1]);
        $this->assertSame(['userid' => '5', 'scope' => 'user', 'thread_ids' => []], $userscope);
        $this->assertSame(['userid' => '5', 'scope' => 'threads', 'thread_ids' => ['a', 'b']], $threadsscope);
        $this->assertSame(2, $erased);
    }

    /**
     * Named threads are erased with one request per owner, and the counts add up.
     */
    public function test_erase_threads_sends_one_request_per_owner(): void {
        $service = $this->service();
        $erased = $service->erase_threads([5 => ['a'], 7 => ['b', 'c']]);

        $payloads = $this->payloads_to(remote_data_service::ERASE_PATH);
        $this->assertCount(2, $payloads);
        $first = $this->erase_scope($payloads[0]);
        $second = $this->erase_scope($payloads[1]);
        $this->assertSame(['userid' => '5', 'scope' => 'threads', 'thread_ids' => ['a']], $first);
        $this->assertSame(['userid' => '7', 'scope' => 'threads', 'thread_ids' => ['b', 'c']], $second);
        $this->assertSame('local_coursegen', $payloads[1]['service_id']);
        $this->assertSame(3, $erased);
    }

    /**
     * No request goes out when there are no threads to name.
     */
    public function test_erase_threads_without_threads_sends_nothing(): void {
        $service = $this->service();

        $nothreads = $service->erase_threads([]);
        $emptyowner = $service->erase_threads([5 => []]);

        $this->assertSame(0, $nothreads);
        $this->assertSame(0, $emptyowner);
        $this->assertSame([], $this->requests);
    }

    /**
     * More ids than the service accepts in one request go in several requests.
     */
    public function test_erase_threads_splits_the_ids_the_service_accepts_per_request(): void {
        $ids = [];
        for ($i = 1; $i <= 2500; $i++) {
            $ids[] = 'thread-' . $i;
        }
        $service = $this->service();
        $erased = $service->erase_threads([5 => $ids]);

        $payloads = $this->payloads_to(remote_data_service::ERASE_PATH);
        $this->assertCount(3, $payloads);
        $this->assertCount(1000, $payloads[0]['thread_ids']);
        $this->assertCount(1000, $payloads[1]['thread_ids']);
        $this->assertCount(500, $payloads[2]['thread_ids']);
        $this->assertSame('thread-2500', $payloads[2]['thread_ids'][499]);
        $this->assertSame(2500, $erased);
    }

    /**
     * An answer that does not confirm the erasure is an error.
     *
     * @dataProvider unconfirmed_answers
     * @param array $answer Body the service answers with.
     */
    public function test_erase_without_confirmation_fails(array $answer): void {
        $this->answer = $answer;
        $service = $this->service();

        $message = get_string('error_remote_erase', 'local_coursegen');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage($message);
        $service->erase_user(5, []);
    }

    /**
     * Answers that do not confirm an erasure.
     *
     * @return array[]
     */
    public static function unconfirmed_answers(): array {
        return [
            'answer of the old contract' => [['deleted' => 2]],
            'empty answer' => [[]],
            'another status' => [['status' => 'exported', 'threads' => 1]],
        ];
    }

    /**
     * The export asks for everything of the person and returns the data the service keeps.
     */
    public function test_export_user_returns_the_service_data(): void {
        $this->exportdata = ['requests' => [['thread_id' => 'a']], 'token_usage' => [], 'threads' => []];
        $service = $this->service();
        $data = $service->export_user(5);

        $this->assertSame($this->exportdata, $data);
        $this->assertSame('/privacy/export', $this->requests[0]['path']);
        $this->assertSame(
            ['userid' => '5', 'service_id' => 'local_coursegen', 'scope' => 'user'],
            $this->requests[0]['payload']
        );
    }

    /**
     * An answer without an export is an error, not an empty export.
     *
     * @dataProvider answers_without_export
     * @param array $answer Body the service answers with.
     */
    public function test_export_without_data_fails(array $answer): void {
        $this->answer = $answer;
        $service = $this->service();

        $message = get_string('error_remote_export', 'local_coursegen');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage($message);
        $service->export_user(5);
    }

    /**
     * Answers that are not an export.
     *
     * @return array[]
     */
    public static function answers_without_export(): array {
        return [
            'answer of the old contract' => [['threads' => []]],
            'export without data' => [['status' => 'exported']],
            'data that is not a list' => [['status' => 'exported', 'data' => 'none']],
            'another status' => [['status' => 'erased', 'data' => []]],
        ];
    }

    /**
     * Only failures that repeat on every attempt count as contract errors.
     *
     * @dataProvider failures
     * @param string $errorcode
     * @param string $module
     * @param int|null $status HTTP status or cURL error number, if any.
     * @param bool $expected
     */
    public function test_is_contract_error(string $errorcode, string $module, ?int $status, bool $expected): void {
        $failure = new \moodle_exception($errorcode, $module, '', $status);

        $iscontracterror = remote_data_service::is_contract_error($failure);

        $this->assertSame($expected, $iscontracterror);
    }

    /**
     * Failures and whether each is a contract error.
     *
     * @return array[]
     */
    public static function failures(): array {
        return [
            'unknown route' => ['httperror', 'aiprovider_datacurso', 404, true],
            'rejected payload' => ['httperror', 'aiprovider_datacurso', 422, true],
            'bad request' => ['httperror', 'aiprovider_datacurso', 400, true],
            'method not allowed' => ['httperror', 'aiprovider_datacurso', 405, true],
            'unconfirmed erasure' => ['error_remote_erase', 'local_coursegen', null, true],
            'answer without export' => ['error_remote_export', 'local_coursegen', null, true],
            'service down' => ['httperror', 'aiprovider_datacurso', 503, false],
            'server error' => ['httperror', 'aiprovider_datacurso', 500, false],
            'too many requests' => ['httperror', 'aiprovider_datacurso', 429, false],
            'network error' => ['curlerror', 'aiprovider_datacurso', 7, false],
            'rate limit' => ['error_ratelimit_exceeded', 'aiprovider_datacurso', null, false],
            'other plugin error' => ['activityai_error_unknown', 'local_coursegen', null, false],
            'core error' => ['invalidrecord', 'error', 404, false],
        ];
    }
}
