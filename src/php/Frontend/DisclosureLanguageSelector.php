<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Frontend;

use Kladero\VeraTag\Domain\Errors\VeraTagError;

final readonly class DisclosureLanguageSelector
{
    public function candidates(string $mode, string $siteLanguage, ?string $acceptLanguage): array
    {
        if ($mode === 'server_preferred') {
            return $siteLanguage === '' ? [] : [$siteLanguage];
        }
        if ($mode !== 'visitor_preferred') {
            throw new VeraTagError('veratag_invalid_language_mode', 500, 'Channel language preference is invalid.');
        }
        if ($acceptLanguage === null || $acceptLanguage === '') {
            return $siteLanguage === '' ? [] : [$siteLanguage];
        }
        if (strlen($acceptLanguage) > 4096) {
            throw new VeraTagError('veratag_invalid_accept_language', 400, 'Language header exceeds the supported size.');
        }
        $weighted = [];
        foreach (explode(',', $acceptLanguage) as $position => $rawRange) {
            $parts = array_map('trim', explode(';', trim($rawRange)));
            $tag = $parts[0] ?? '';
            if ($tag === '*') {
                continue;
            }
            if (preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $tag) !== 1) {
                throw new VeraTagError('veratag_invalid_accept_language', 400, 'Language header contains an invalid tag.');
            }
            $quality = 1.0;
            if (
                count($parts) > 2 || (count($parts) === 2 &&
                preg_match('/^q=(0(?:\.\d{1,3})?|1(?:\.0{1,3})?)$/D', $parts[1], $match) !== 1)
            ) {
                throw new VeraTagError('veratag_invalid_accept_language', 400, 'Language header contains an invalid quality.');
            }
            if (count($parts) === 2) {
                $quality = (float) $match[1];
            }
            if ($quality > 0) {
                $weighted[] = ['tag' => $tag, 'q' => $quality, 'position' => $position];
            }
        }
        usort($weighted, static function (array $left, array $right): int {
            $priority = $right['q'] <=> $left['q'];
            return $priority !== 0 ? $priority : $left['position'] <=> $right['position'];
        });
        return array_merge(array_column($weighted, 'tag'), $siteLanguage === '' ? [] : [$siteLanguage]);
    }

    public function choose(array $available, array $candidates, string $fallback): ?string
    {
        if (preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $fallback) !== 1) {
            throw new VeraTagError('veratag_invalid_language_fallback', 500, 'Channel fallback language is invalid.');
        }
        $normalized = [];
        foreach (array_keys($available) as $tag) {
            if (!is_string($tag) || preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $tag) !== 1) {
                throw new VeraTagError('veratag_invalid_available_language', 500, 'A disclosure language tag is invalid.');
            }
            $normalized[strtolower($tag)] = $tag;
        }
        $fallbackKey = strtolower($fallback);
        if (!isset($normalized[$fallbackKey])) {
            return null;
        }
        foreach ([$candidates, [$fallback]] as $group) {
            foreach ($group as $candidate) {
                if (
                    !is_string($candidate) ||
                    preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $candidate) !== 1
                ) {
                    throw new VeraTagError('veratag_invalid_language_candidate', 500, 'A preferred language is invalid.');
                }
                $candidateKey = strtolower($candidate);
                if (isset($normalized[$candidateKey])) {
                    return $normalized[$candidateKey];
                }
                $base = explode('-', $candidateKey, 2)[0];
                if (isset($normalized[$base])) {
                    return $normalized[$base];
                }
            }
        }
        return null;
    }
}
