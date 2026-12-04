<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Domain;

/** The one definition of an acceptable synchronized page address and of how two addresses are compared. */
final class PageUrl
{
    /**
     * An absolute HTTP(S) address. Non-ASCII paths such as /über-uns are ordinary page addresses and accepted;
     * PHP's URL filter would reject them.
     */
    public static function isValid(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts) && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && preg_match('/[\x00-\x20\x7f]/', $url) !== 1;
    }

    /** Addresses are compared decoded, so a stored "über" matches a requested "%C3%BCber". */
    public static function comparable(string $url): string
    {
        return rawurldecode($url);
    }
}
