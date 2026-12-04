<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Frontend;

use Illuminate\Http\Request;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;

final readonly class PageMatcher
{
    public function candidateUrls(Request $request, SiteIdentity $site): array
    {
        $requestOrigin = $request->getSchemeAndHttpHost();
        if (!hash_equals($site->routeOrigin(), $requestOrigin)) {
            return [];
        }
        $path = $request->getPathInfo();
        if (!is_string($path) || !str_starts_with($path, '/')) {
            throw new VeraTagError('veratag_invalid_page_path', 400, 'Invalid frontend URL.');
        }
        $sitePath = parse_url($site->origin, PHP_URL_PATH);
        if ($sitePath !== null && $sitePath !== '' && $sitePath !== '/') {
            $prefix = '/' . trim($sitePath, '/');
            if ($path !== $prefix && !str_starts_with($path, $prefix . '/')) {
                return [];
            }
        }
        $url = $requestOrigin . $path;
        $withoutSlash = rtrim($url, '/');
        return array_values(array_unique([$url, $withoutSlash, $withoutSlash . '/']));
    }
}
