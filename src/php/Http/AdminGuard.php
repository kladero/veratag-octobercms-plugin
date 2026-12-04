<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Http;

use BackendAuth;
use Illuminate\Http\Request;
use Kladero\VeraTag\Domain\Errors\VeraTagError;

final readonly class AdminGuard
{
    public function authorize(Request $request): void
    {
        $user = BackendAuth::getUser();
        if ($user === null || !$user->hasAccess('kladero.veratag.manage')) {
            throw new VeraTagError('veratag_admin_forbidden', 403, 'Administrator permission is required.');
        }
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            $received = $request->header('X-CSRF-TOKEN');
            if (!is_string($received) || $received === '' || !hash_equals(csrf_token(), $received)) {
                throw new VeraTagError('veratag_admin_csrf_failed', 419, 'The administrator security token is invalid.');
            }
        }
    }
}
