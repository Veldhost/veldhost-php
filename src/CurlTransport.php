<?php

declare(strict_types=1);

namespace Veldhost;

/** @internal One curl handle, so requests in a row share a connection. */
final class CurlTransport
{
    private readonly \CurlHandle $curl;

    public function __construct(private readonly int $timeout)
    {
        $this->curl = curl_init();
    }

    /** @param  array<string, string>  $headers */
    public function __invoke(string $method, string $url, #[\SensitiveParameter] array $headers, ?string $body): Response
    {
        $received = [];
        curl_reset($this->curl);
        // @phpstan-ignore argument.type (the method and URL are never empty)
        curl_setopt_array($this->curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_URL => $url,
            CURLOPT_HTTPHEADER => array_map(static fn (string $name, string $value): string => "$name: $value", array_keys($headers), $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $curl, string $line) use (&$received): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower($name)] = trim($value);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, $body);
        }

        $answer = curl_exec($this->curl);
        if (! is_string($answer)) {
            throw new ConnectionException('veldhost: '.curl_error($this->curl), curl_errno($this->curl));
        }

        return new Response(curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE), $answer, $received);
    }
}
