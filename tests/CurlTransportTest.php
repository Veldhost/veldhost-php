<?php

declare(strict_types=1);

namespace Veldhost\Tests;

use PHPUnit\Framework\TestCase;
use Veldhost\ApiException;
use Veldhost\ConnectionException;
use Veldhost\Veldhost;

/** The real curl transport against PHP's built-in web server. */
final class CurlTransportTest extends TestCase
{
    /** @var resource */
    private static $server;

    private static string $url;

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$url = "http://$address";
        self::$server = proc_open([PHP_BINARY, '-S', $address, __DIR__.'/server.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        for ($i = 0; $i < 100 && ! @stream_socket_client("tcp://$address"); $i++) {
            usleep(20_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
    }

    public function test_sends_the_request_and_reads_the_answer(): void
    {
        $veldhost = new Veldhost('mpc_test', self::$url);
        $write = $veldhost->put('/sites/{slug}/env/{key}', ['slug' => 'shop', 'key' => 'A'], ['value' => 'é']);
        self::assertSame(['PUT', '/sites/shop/env/A', 'Bearer mpc_test', '{"value":"é"}'], [$write['method'], $write['uri'], $write['authorization'], $write['body']]);
        self::assertNotNull($write['key']);
        // The handle is reused: nothing of the write may leak into the next read.
        $read = $veldhost->get('/sites', query: ['limit' => 1]);
        self::assertSame(['GET', '/sites?limit=1', '', null], [$read['method'], $read['uri'], $read['body'], $read['key']]);
    }

    public function test_an_error_answer_keeps_its_headers(): void
    {
        try {
            (new Veldhost('mpc_test', self::$url))->get('/missing');
            self::fail('accepted');
        } catch (ApiException $e) {
            self::assertSame([404, 'req-9'], [$e->status, $e->requestId]);
        }
    }

    public function test_no_answer_is_a_connection_exception(): void
    {
        $this->expectException(ConnectionException::class);
        (new Veldhost('mpc_test', 'http://127.0.0.1:1', maxRetries: 0))->get('/sites');
    }
}
