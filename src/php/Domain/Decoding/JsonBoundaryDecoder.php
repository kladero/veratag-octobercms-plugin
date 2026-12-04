<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Domain\Decoding;

use JsonException;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use stdClass;

final readonly class JsonBoundaryDecoder
{
    public static function decodeRequestBody(string $json): stdClass
    {
        return self::parse($json, 'request', 400);
    }

    public static function decodeBackendBody(string $json): stdClass
    {
        return self::parse($json, 'backend', 502);
    }

    private static function parse(string $json, string $source, int $status): stdClass
    {
        try {
            // This is the untyped JSON boundary; strict object decoding preserves empty JSON objects.
            $result = json_decode($json, false, 128, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new VeraTagError('veratag_invalid_' . $source . '_json', $status, 'Invalid JSON document.', $exception);
        }
        return self::requireObject($result, $source);
    }

    // This named decoder receives raw, untyped JSON values and returns a guaranteed object.
    public static function requireObject(mixed $value, string $field): stdClass
    {
        if (!$value instanceof stdClass) {
            throw new VeraTagError('veratag_invalid_data', 422, "Expected an object for {$field}.");
        }
        return $value;
    }

    // This named decoder receives raw, untyped JSON values and validates a required string.
    public static function requireString(mixed $value, string $field, bool $allowEmpty = false): string
    {
        if (!is_string($value) || (!$allowEmpty && trim($value) === '')) {
            throw new VeraTagError('veratag_invalid_data', 422, "Expected a string for {$field}.");
        }
        return $value;
    }

    // This named decoder receives raw, untyped JSON values and validates a boolean.
    public static function requireBool(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            throw new VeraTagError('veratag_invalid_data', 422, "Expected a boolean for {$field}.");
        }
        return $value;
    }

    // This named decoder receives raw, untyped JSON values and validates a list.
    public static function requireList(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new VeraTagError('veratag_invalid_data', 422, "Expected a list for {$field}.");
        }
        return $value;
    }

    // This named decoder receives raw, untyped JSON values and validates an integer bound.
    public static function requireInteger(mixed $value, string $field, int $min, int $max): int
    {
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new VeraTagError('veratag_invalid_data', 422, "Invalid integer for {$field}.");
        }
        return $value;
    }

    // This named decoder receives raw, untyped JSON values and validates an enum member.
    public static function requireEnum(mixed $value, string $field, array $allowed): string
    {
        $result = self::requireString($value, $field);
        if (!in_array($result, $allowed, true)) {
            throw new VeraTagError('veratag_invalid_data', 422, "Invalid value for {$field}.");
        }
        return $result;
    }

    // This named decoder receives raw, untyped JSON values and validates optional text.
    public static function nullableString(mixed $value, string $field): ?string
    {
        return $value === null ? null : self::requireString($value, $field, true);
    }
}
