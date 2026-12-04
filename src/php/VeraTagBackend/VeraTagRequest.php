<?php

declare(strict_types=1);

namespace Kladero\VeraTag\VeraTagBackend;

final readonly class VeraTagRequest
{
    public function __construct(
        public string $method,
        public string $url,
        public string $apiKey,
        public ?array $json = null,
        public bool $expectsScript = false,
    ) {
    }
}
