<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Http;

use Illuminate\Http\Response;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;

final readonly class VerificationController
{
    public function serve(string $token): Response
    {
        $state = (new GlobalSettingsRepository())->read(SiteIdentity::current());
        if ($state->verificationToken === '' || !hash_equals($state->verificationToken, $token)) {
            return response('Not found.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        return response($token, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function configure(SiteIdentity $site, string $token): array
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,200}$/D', $token)) {
            throw new VeraTagError('veratag_invalid_verification_token', 400, 'Invalid verification token.');
        }
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        if ($state->verificationToken !== '' && !hash_equals($state->verificationToken, $token)) {
            throw new VeraTagError('veratag_existing_verification_token', 409, 'Remove the existing verification response before configuring another.');
        }
        $state->verificationToken = $token;
        $repository->write($site, $state);
        return $this->state($site);
    }

    public function remove(SiteIdentity $site): array
    {
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        $state->verificationToken = '';
        $repository->write($site, $state);
        return $this->state($site);
    }

    public function state(SiteIdentity $site): array
    {
        $token = (new GlobalSettingsRepository())->read($site)->verificationToken;
        return ['verificationFile' => [
            'exists' => $token !== '', 'token' => $token,
            'url' => $token !== '' ? $site->routeOrigin() . '/.well-known/veratag-verify-' . $token . '.txt' : '',
        ]];
    }
}
