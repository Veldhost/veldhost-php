<?php

declare(strict_types=1);

namespace Veldhost;

/** What a transport returns. */
final readonly class Response
{
    /** @param  array<string, string>  $headers  Names in lower case. */
    public function __construct(
        public int $status,
        public string $body = '',
        public array $headers = [],
    ) {}
}
