<?php

declare(strict_types=1);

namespace Kladero\VeraTag\VeraTagBackend;

final readonly class VeraTagResponse
{
    public function __construct(public int $status, public string $body, public string $contentType)
    {
    }
}
