<?php

declare(strict_types=1);

namespace Veldhost\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Veldhost\ApiException;
use Veldhost\ConnectionException;
use Veldhost\Response;
use Veldhost\TimeoutException;
use Veldhost\Veldhost;
use Veldhost\VeldhostException;

final class VeldhostTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** A client that answers from a list and records every request. */
    private function client(array $answers, int $maxRetries = 2): Veldhost
    {
        $this->calls = [];

        return new Veldhost('mpc_test', maxRetries: $maxRetries, transport: function (string $method, string $url, array $headers, ?string $body) use (&$answers): Response {
            $this->calls[] = compact('method', 'url', 'headers', 'body');
            $next = array_shift($answers) ?? self::fail("unexpected request $method $url");

            return $next instanceof Response ? $next : throw $next;
        });
    }

    private static function json(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, json_encode($body), ['content-type' => 'application/json', ...$headers]);
    }

    private static function failure(int $status, string $type, array $headers = []): Response
    {
        return self::json($status, ['error' => ['type' => $type, 'message' => 'No', 'request_id' => 'req-1']], $headers);
    }

    private static function deploys(array ...$deploys): Response
    {
        return self::json(200, ['deploys' => $deploys, 'meta' => ['has_more' => false, 'next_cursor' => null]]);
    }

    private static function runAnswer(string $status, array $fields = []): Response
    {
        return self::json(200, ['run' => ['id' => 4, 'status' => $status, ...$fields]]);
    }

    public function test_builds_the_url_query_and_headers(): void
    {
        $this->client([self::deploys()])->get('/sites/{slug}/deploys', ['slug' => 'a/b'], ['limit' => 5, 'cursor' => null]);
        self::assertSame('https://manage.veldhost.eu/api/v1/sites/a%2Fb/deploys?limit=5', $this->calls[0]['url']);
        self::assertSame('Bearer mpc_test', $this->calls[0]['headers']['Authorization']);
        self::assertArrayNotHasKey('Idempotency-Key', $this->calls[0]['headers']);
        self::assertNull($this->calls[0]['body']);
    }

    public function test_an_empty_body_is_a_json_object(): void
    {
        $this->client([self::json(202, ['status' => 'deploy_queued'])])->post('/sites/{slug}/deploy', ['slug' => 'shop'], []);
        self::assertSame('{}', $this->calls[0]['body']);
    }

    public function test_rejects_a_missing_token(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Veldhost('');
    }

    public function test_rejects_a_missing_path_parameter_before_any_request(): void
    {
        $client = $this->client([]);
        try {
            $client->get('/sites/{slug}/health', ['slug' => '']);
            self::fail('accepted');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->calls);
        }
    }

    public function test_the_token_stays_out_of_dumps(): void
    {
        self::assertStringNotContainsString('mpc_test', print_r($this->client([]), true));
    }

    public function test_returns_text_endpoints_as_a_string(): void
    {
        $client = $this->client([new Response(200, '$ORIGIN example.com.', ['content-type' => 'text/plain'])]);
        self::assertSame('$ORIGIN example.com.', $client->get('/dns/{zone}/export', ['zone' => 'example.com']));
    }

    public function test_paginate_follows_the_cursor_and_keeps_the_query(): void
    {
        $client = $this->client([
            self::json(200, ['sites' => [['slug' => 'a']], 'meta' => ['has_more' => true, 'next_cursor' => 'c2']]),
            self::json(200, ['sites' => [['slug' => 'b']], 'meta' => ['has_more' => false, 'next_cursor' => null]]),
        ]);
        // Keys must not repeat across pages, or this would lose items.
        self::assertSame([['slug' => 'a'], ['slug' => 'b']], iterator_to_array($client->paginate('/sites', query: ['limit' => 1])));
        self::assertStringEndsWith('limit=1&cursor=c2', $this->calls[1]['url']);
    }

    public function test_an_api_error_carries_type_details_and_request_id(): void
    {
        $answer = self::json(422, ['error' => ['type' => 'validation_error', 'message' => 'Bad', 'request_id' => 'req-1', 'details' => ['ref' => ['Bad ref']]]]);
        try {
            $this->client([$answer])->post('/sites/{slug}/deploy', ['slug' => 'shop']);
            self::fail('accepted');
        } catch (ApiException $e) {
            self::assertSame([422, 'validation_error', 'req-1', ['ref' => ['Bad ref']], 'Bad'], [$e->status, $e->type, $e->requestId, $e->details, $e->getMessage()]);
        }
    }

    public function test_a_non_json_error_is_still_an_api_exception(): void
    {
        try {
            $this->client([new Response(500, '<html>')])->get('/sites');
            self::fail('accepted');
        } catch (ApiException $e) {
            self::assertSame([500, 'unknown', 'HTTP 500', '<html>'], [$e->status, $e->type, $e->getMessage(), $e->body]);
        }
    }

    public function test_an_idempotent_write_is_retried_with_the_same_key(): void
    {
        $client = $this->client([new ConnectionException('reset'), self::failure(503, 'unavailable'), self::json(202, ['status' => 'backup_queued'])]);
        self::assertSame(['status' => 'backup_queued'], $client->post('/sites/{slug}/backups', ['slug' => 'shop']));
        $keys = array_map(static fn (array $call): string => $call['headers']['Idempotency-Key'], $this->calls);
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));
    }

    public static function lostAnswers(): array
    {
        return [[new ConnectionException('reset')], [self::failure(503, 'unavailable')]];
    }

    #[DataProvider('lostAnswers')]
    public function test_a_write_without_a_key_is_never_repeated(Response|\Exception $answer): void
    {
        $client = $this->client([$answer]);
        try {
            $client->post('/data/warehouse/databases', body: ['name' => 'x']);
            self::fail('accepted');
        } catch (VeldhostException) {
            self::assertCount(1, $this->calls);
        }
    }

    public function test_a_rate_limit_waits_for_retry_after_then_gives_up(): void
    {
        $limited = self::failure(429, 'rate_limited', ['retry-after' => '1']);
        $client = $this->client([$limited, $limited], maxRetries: 1);
        $started = microtime(true);
        try {
            $client->get('/sites');
            self::fail('accepted');
        } catch (ApiException $e) {
            self::assertSame('rate_limited', $e->type);
            self::assertGreaterThanOrEqual(0.99, microtime(true) - $started);
            self::assertCount(2, $this->calls);
        }
    }

    public function test_deploy_and_wait_returns_its_own_deploy(): void
    {
        [$old, $running, $failed, $newer] = [['id' => 7, 'status' => 'success'], ['id' => 8, 'status' => 'running'], ['id' => 8, 'status' => 'failed'], ['id' => 9, 'status' => 'running']];
        $client = $this->client([
            self::deploys($old),
            self::json(202, ['status' => 'deploy_queued']),
            self::deploys($old),
            self::deploys($running, $old),
            self::deploys($newer, $failed, $old),
        ]);
        self::assertSame($failed, $client->deployAndWait('shop', 'main', interval: 0.001));
        self::assertSame('{"ref":"main"}', $this->calls[1]['body']);
    }

    public function test_the_first_deploy_of_a_site(): void
    {
        $client = $this->client([self::deploys(), self::json(202, ['status' => 'deploy_queued']), self::deploys(['id' => 1, 'status' => 'success'])]);
        self::assertSame(1, $client->deployAndWait('shop')['id']);
    }

    public function test_deploy_and_wait_joins_a_running_deploy(): void
    {
        $client = $this->client([self::deploys(['id' => 8, 'status' => 'running']), self::json(202, ['status' => 'already_queued']), self::deploys(['id' => 8, 'status' => 'success'])]);
        self::assertSame(8, $client->deployAndWait('shop')['id']);
    }

    public function test_deploy_and_wait_refuses_to_report_another_ref(): void
    {
        $this->expectExceptionMessage('v2 was not deployed');
        $this->client([self::deploys(), self::json(202, ['status' => 'already_queued'])])->deployAndWait('shop', 'v2');
    }

    public function test_a_wait_times_out(): void
    {
        $this->expectException(TimeoutException::class);
        $this->client([self::runAnswer('running')])->waitForRun(4, timeout: 0);
    }

    public function test_query_polls_a_slow_run(): void
    {
        $client = $this->client([self::runAnswer('running'), self::runAnswer('succeeded', ['rows' => [[1]]])]);
        self::assertSame([[1]], $client->query(12, 'SELECT 1', interval: 0.001)['rows']);
        self::assertSame('{"database_id":12,"sql":"SELECT 1"}', $this->calls[0]['body']);
    }

    public function test_query_throws_when_the_statement_fails(): void
    {
        $this->expectExceptionMessage('no such table');
        $this->client([self::runAnswer('failed', ['error' => 'no such table'])])->query(12, 'SELECT x');
    }
}
