<?php

declare(strict_types=1);

namespace Veldhost;

/**
 * Client for the veldhost API. Paths come from
 * https://veldhost.eu/docs/api-reference, with their placeholders:
 * `get('/sites/{slug}/health', ['slug' => 'my-shop'])`.
 *
 * @phpstan-type PathParams array<string, string|int>
 * @phpstan-type Query array<string, string|int|float|bool|null>
 * @phpstan-type Body array<string, mixed>
 * @phpstan-type Deploy array{id: int, source: string, ref: ?string, commit: ?string, status: string, at: string, release: ?string, awaiting_approval: bool, can_roll_back_to: bool, message: ?string}
 * @phpstan-type DataRun array{id: int, status: string, columns: ?list<mixed>, rows: ?list<list<mixed>>, row_count: ?int, truncated: bool, affected_rows: ?int, error: ?string, ...}
 * @phpstan-type JobRun array{id: int, status: string, started_at: ?string, finished_at: ?string, rows_read: ?int, rows_written: ?int, failed_step: ?string, message: ?string, ...}
 */
final class Veldhost
{
    private const IN_PROGRESS = ['queued', 'running'];

    private readonly string $baseUrl;

    /** @var \Closure(string, string, array<string, string>, ?string): Response */
    private readonly \Closure $transport;

    /**
     * @param  string  $token  A personal API token (`mpc_…`), or an Email API key (`vmk_…`) for `/mail-api`.
     * @param  int  $maxRetries  Extra attempts after a rate limit, a network failure or a 502/503/504.
     * @param  int  $timeout  Seconds one request may take.
     * @param  (\Closure(string, string, array<string, string>, ?string): Response)|null  $transport  Replaces curl, for tests:
     *         receives the method, URL, headers and body. Throw a ConnectionException for a network failure.
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
        string $baseUrl = 'https://manage.veldhost.eu/api/v1',
        private readonly int $maxRetries = 2,
        int $timeout = 60,
        ?\Closure $transport = null,
    ) {
        if ($token === '') {
            throw new \InvalidArgumentException('veldhost: a token is required');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? (new CurlTransport($timeout))(...);
    }

    /** @return array<string, string> Keeps the token out of dumps. */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl];
    }

    /**
     * @param  PathParams  $path
     * @param  Query  $query
     * @return mixed The decoded JSON, or a string from the few endpoints that answer a file or plain text.
     */
    public function get(string $endpoint, array $path = [], array $query = []): mixed
    {
        return $this->send('GET', $endpoint, $path, $query);
    }

    /**
     * @param  PathParams  $path
     * @param  Body|null  $body
     * @param  Query  $query
     */
    public function post(string $endpoint, array $path = [], ?array $body = null, array $query = [], ?string $idempotencyKey = null): mixed
    {
        return $this->send('POST', $endpoint, $path, $query, $body, $idempotencyKey);
    }

    /**
     * @param  PathParams  $path
     * @param  Body|null  $body
     * @param  Query  $query
     */
    public function put(string $endpoint, array $path = [], ?array $body = null, array $query = [], ?string $idempotencyKey = null): mixed
    {
        return $this->send('PUT', $endpoint, $path, $query, $body, $idempotencyKey);
    }

    /**
     * @param  PathParams  $path
     * @param  Body|null  $body
     * @param  Query  $query
     */
    public function patch(string $endpoint, array $path = [], ?array $body = null, array $query = [], ?string $idempotencyKey = null): mixed
    {
        return $this->send('PATCH', $endpoint, $path, $query, $body, $idempotencyKey);
    }

    /**
     * @param  PathParams  $path
     * @param  Body|null  $body
     * @param  Query  $query
     */
    public function delete(string $endpoint, array $path = [], ?array $body = null, array $query = [], ?string $idempotencyKey = null): mixed
    {
        return $this->send('DELETE', $endpoint, $path, $query, $body, $idempotencyKey);
    }

    /**
     * Every item of a list endpoint, fetching pages as you iterate.
     *
     * @param  PathParams  $path
     * @param  Query  $query
     * @return \Generator<int, array<string, mixed>, mixed, void>
     */
    public function paginate(string $endpoint, array $path = [], array $query = []): \Generator
    {
        do {
            /** @var array<string, mixed> $page */
            $page = $this->get($endpoint, $path, $query);
            /** @var array{has_more: bool, next_cursor: ?string} $meta */
            $meta = $page['meta'] ?? throw new \InvalidArgumentException("veldhost: $endpoint is not a paged endpoint");
            unset($page['meta']);
            /** @var list<array<string, mixed>> $items */
            $items = array_values(array_filter($page, is_array(...)))[0] ?? [];
            foreach ($items as $item) {
                yield $item;
            }
            $query['cursor'] = $meta['next_cursor'];
        } while ($meta['has_more']);
    }

    /**
     * Deploy a site from its git repository and wait for the outcome. Returns
     * the deploy whatever its result: check `status` for `success`, `failed`,
     * `discarded` or `awaiting_approval`.
     *
     * @param  int  $timeout  Seconds to wait before giving up.
     * @param  float  $interval  Seconds between checks.
     * @return Deploy
     */
    public function deployAndWait(string $slug, ?string $ref = null, int $timeout = 900, float $interval = 5): array
    {
        // The queue call names no deploy id: ours is the first new one after it.
        $before = $this->recentDeploys($slug);
        $newestBefore = max([0, ...array_column($before, 'id')]);
        /** @var array{status: string} $queued */
        $queued = $this->post('/sites/{slug}/deploy', ['slug' => $slug], $ref === null ? [] : ['ref' => $ref]);
        $running = null;
        if ($queued['status'] === 'already_queued') {
            if ($ref !== null) {
                throw new VeldhostException("veldhost: another deploy of $slug is already queued, so $ref was not deployed");
            }
            foreach ($before as $deploy) {
                if (self::inProgress($deploy)) {
                    $running = $deploy['id'];
                    break;
                }
            }
        }

        return $this->poll("deploy of $slug", $timeout, $interval, function () use ($slug, $running, $newestBefore): ?array {
            $ours = null;
            foreach ($this->recentDeploys($slug) as $deploy) {
                // Newest first, so the last match is the oldest new deploy.
                if ($running === null ? $deploy['id'] > $newestBefore : $deploy['id'] === $running) {
                    $ours = $deploy;
                }
            }

            return $ours === null || self::inProgress($ours) ? null : $ours;
        });
    }

    /**
     * Run one SQL statement and wait for its rows. A failed query throws.
     *
     * @param  int|null  $limit  Most rows to return.
     * @param  'ro'|'rw'|null  $mode
     * @param  int  $timeout  Seconds to wait before giving up.
     * @param  float  $interval  Seconds between checks.
     * @return DataRun
     */
    public function query(int $databaseId, string $sql, ?int $limit = null, ?string $mode = null, int $timeout = 900, float $interval = 1): array
    {
        $body = ['database_id' => $databaseId, 'sql' => $sql];
        if ($limit !== null) {
            $body['limit'] = $limit;
        }
        if ($mode !== null) {
            $body['mode'] = $mode;
        }
        /** @var array{run: DataRun} $answer */
        $answer = $this->post('/data/query', body: $body);
        $run = $answer['run'];
        if (self::inProgress($run)) {
            $id = $run['id'];
            $run = $this->poll("query $id", $timeout, $interval, function () use ($id): ?array {
                /** @var array{run: DataRun} $answer */
                $answer = $this->get('/data/runs/{id}', ['id' => $id]);

                return self::inProgress($answer['run']) ? null : $answer['run'];
            });
        }
        if ($run['status'] !== 'succeeded') {
            throw new VeldhostException("veldhost: query {$run['status']}: ".($run['error'] ?? 'no message'));
        }

        return $run;
    }

    /**
     * Wait for a job or pipeline run to settle, whatever its result.
     *
     * @param  int  $timeout  Seconds to wait before giving up.
     * @param  float  $interval  Seconds between checks.
     * @return JobRun
     */
    public function waitForRun(int $id, int $timeout = 900, float $interval = 5): array
    {
        return $this->poll("run $id", $timeout, $interval, function () use ($id): ?array {
            /** @var array{run: JobRun} $answer */
            $answer = $this->get('/jobs/runs/{id}', ['id' => $id]);

            return self::inProgress($answer['run']) ? null : $answer['run'];
        });
    }

    /** @return list<Deploy> */
    private function recentDeploys(string $slug): array
    {
        /** @var array{deploys: list<Deploy>} $page */
        $page = $this->get('/sites/{slug}/deploys', ['slug' => $slug], ['limit' => 20]);

        return $page['deploys'];
    }

    /** @param  array{status: string, ...}  $work */
    private static function inProgress(array $work): bool
    {
        return in_array($work['status'], self::IN_PROGRESS, true);
    }

    /**
     * @template T of array
     *
     * @param  \Closure(): (T|null)  $check
     * @return T
     */
    private function poll(string $what, int $timeout, float $interval, \Closure $check): array
    {
        $deadline = microtime(true) + $timeout;
        while (($result = $check()) === null) {
            if (microtime(true) + $interval > $deadline) {
                throw new TimeoutException("veldhost: $what did not finish within $timeout seconds");
            }
            self::sleep($interval);
        }

        return $result;
    }

    /**
     * @param  PathParams  $path
     * @param  Query  $query
     * @param  Body|null  $body
     */
    private function send(string $method, string $endpoint, array $path, array $query, ?array $body = null, ?string $idempotencyKey = null): mixed
    {
        $path = preg_replace_callback('/\{(\w+)\}/', static function (array $match) use ($path): string {
            $value = (string) ($path[$match[1]] ?? '');

            return $value !== '' ? rawurlencode($value) : throw new \InvalidArgumentException("veldhost: missing path parameter \"{$match[1]}\"");
        }, $endpoint);
        $url = $this->baseUrl.$path;
        $search = http_build_query($query, encoding_type: PHP_QUERY_RFC3986);
        if ($search !== '') {
            $url .= "?$search";
        }

        $headers = ['Accept' => 'application/json', 'Authorization' => "Bearer {$this->token}", 'User-Agent' => 'veldhost-php'];
        $idempotent = isset(Idempotent::OPERATIONS["$method $endpoint"]);
        if ($idempotent) {
            $headers['Idempotency-Key'] = $idempotencyKey ?? bin2hex(random_bytes(16));
        }
        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = $body === [] ? '{}' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        }
        // Without a key, repeating a write that may have landed could do it twice.
        $repeatable = $method === 'GET' || $idempotent;

        for ($attempt = 0; ; $attempt++) {
            $last = $attempt >= $this->maxRetries;
            $backoff = 0.5 * 2 ** $attempt * random_int(50, 100) / 100;
            try {
                $response = ($this->transport)($method, $url, $headers, $payload);
            } catch (ConnectionException $exception) {
                if ($last || ! $repeatable) {
                    throw $exception;
                }
                self::sleep($backoff);

                continue;
            }
            if ($response->status >= 200 && $response->status < 300) {
                return str_contains($response->headers['content-type'] ?? '', 'json')
                    ? json_decode($response->body, true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING)
                    : $response->body;
            }

            $error = ApiException::from($response);
            $transient = in_array($response->status, [502, 503, 504], true) || $error->type === 'idempotency_in_progress';
            if ($last || ! ($response->status === 429 || ($repeatable && $transient))) {
                throw $error;
            }
            $retryAfter = (int) ($response->headers['retry-after'] ?? 0);
            self::sleep($retryAfter > 0 ? $retryAfter : $backoff);
        }
    }

    private static function sleep(float $seconds): void
    {
        usleep((int) ($seconds * 1_000_000));
    }
}
