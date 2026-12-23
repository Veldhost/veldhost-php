<?php

declare(strict_types=1);

namespace Veldhost;

/** The API answered with an error. */
final class ApiException extends VeldhostException
{
    /**
     * @param  string  $type  Stable, machine-readable class, e.g. `not_found`.
     * @param  string|null  $requestId  Quote this to support.
     * @param  array<string, list<string>>  $details  Field errors on a 422.
     * @param  mixed  $body  The whole answer, for fields such as `continue_url`.
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $type,
        public readonly ?string $requestId,
        public readonly array $details,
        public readonly mixed $body,
    ) {
        parent::__construct($message, $status);
    }

    /** @internal */
    public static function from(Response $response): self
    {
        // A proxy in between may answer HTML; keep it as text.
        $body = json_decode($response->body, true) ?? $response->body;
        /** @var array{type?: string, message?: string, request_id?: string, details?: array<string, list<string>>} $error */
        $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];

        return new self(
            $error['message'] ?? "HTTP {$response->status}",
            $response->status,
            $error['type'] ?? 'unknown',
            $error['request_id'] ?? $response->headers['x-request-id'] ?? null,
            $error['details'] ?? [],
            $body,
        );
    }
}
