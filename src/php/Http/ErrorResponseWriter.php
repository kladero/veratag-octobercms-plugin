<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Http;

use Illuminate\Http\JsonResponse;
use Kladero\VeraTag\Domain\Errors\VeraTagError;

final readonly class ErrorResponseWriter
{
    public function json(VeraTagError $error): JsonResponse
    {
        return response()->json([
            'code' => $error->code(), 'message' => $error->publicMessage(),
            'data' => ['status' => $error->httpStatus()],
        ], $error->httpStatus());
    }
}
