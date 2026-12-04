<?php

declare(strict_types=1);

namespace Kladero\VeraTag\VeraTagBackend;

use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;

final readonly class BackendErrorDescriber
{
    public function describe(VeraTagResponse $response): string
    {
        $message = 'Remote request failed with HTTP ' . $response->status . '.';
        if ($response->contentType !== '' && str_contains(strtolower($response->contentType), 'json')) {
            $document = Decode::decodeBackendBody($response->body);
            if (isset($document->message)) {
                $message = Decode::requireString($document->message, 'message');
            }
        }
        return $message;
    }
}
