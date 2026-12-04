<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Domain\Errors;

final class VeraTagError extends \RuntimeException
{
    public function __construct(
        private readonly string $errorCode,
        private readonly int $status,
        string $publicMessage,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 0, $previous);
    }

    public function code(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->status;
    }

    public function publicMessage(): string
    {
        return $this->getMessage();
    }
}
