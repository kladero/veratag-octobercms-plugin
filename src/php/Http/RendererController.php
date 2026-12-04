<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Synchronization\Render\RendererScriptStore;

final readonly class RendererController
{
    public function serve(Request $request, string $siteKey, string $fileName): Response
    {
        $site = SiteIdentity::current();
        if (!hash_equals($site->key(), $siteKey)) {
            return response('Not found.', 404);
        }
        $version = $request->query('v');
        if (!is_string($version)) {
            return response('Not found.', 404);
        }
        $script = (new RendererScriptStore())->readVerified($site, $fileName, $version);
        if ($script === null) {
            return response('Not found.', 404);
        }
        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=2700',
        ]);
    }
}
