<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Domain\Serialization;

use JsonException;
use Kladero\VeraTag\Domain\Errors\VeraTagError;

final readonly class JsonEncoder
{
    public static function encode(array|object $payload): string
    {
        try {
            return json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES,
                128,
            );
        } catch (JsonException $exception) {
            throw new VeraTagError('veratag_json_encoding_failed', 500, 'Could not serialize disclosure data.', $exception);
        }
    }
}
