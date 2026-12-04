<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Domain;

use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Site;

final readonly class SiteIdentity
{
    public function __construct(public int $id, public string $origin)
    {
        if ($id <= 0 || !filter_var($origin, FILTER_VALIDATE_URL)) {
            throw new VeraTagError('veratag_invalid_site', 500, 'October site context is invalid.');
        }
    }

    public static function current(): self
    {
        $site = Site::getSiteFromContext();
        if ($site === null || !is_int($site->id) || !is_string($site->base_url)) {
            throw new VeraTagError('veratag_site_unavailable', 500, 'October site context is unavailable.');
        }
        return new self($site->id, rtrim($site->base_url, '/'));
    }

    public function routeOrigin(): string
    {
        $scheme = parse_url($this->origin, PHP_URL_SCHEME);
        $host = parse_url($this->origin, PHP_URL_HOST);
        $port = parse_url($this->origin, PHP_URL_PORT);
        if (!is_string($scheme) || !is_string($host) || $scheme === '' || $host === '') {
            throw new VeraTagError('veratag_invalid_site_origin', 500, 'October site origin is invalid.');
        }
        return $scheme . '://' . $host . ($port === null ? '' : ':' . $port);
    }

    public function key(): string
    {
        return hash('sha256', $this->id . '|' . $this->origin);
    }
}
