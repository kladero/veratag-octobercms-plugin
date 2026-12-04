<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Push;

use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Settings\SettingsState;

final readonly class PushBearerGuard
{
    public function authorize(SettingsState $state, string $authorization): void
    {
        if (!$state->pushEnabled) {
            throw new VeraTagError('veratag_push_api_disabled', 403, 'Push API receiving is disabled.');
        }
        $expected = (new GlobalSettingsRepository())->decrypt($state->pushSecretEncrypted);
        if (
            !str_starts_with($authorization, 'Bearer ') ||
            !hash_equals($expected, substr($authorization, strlen('Bearer ')))
        ) {
            throw new VeraTagError('veratag_push_api_unauthorized', 401, 'Invalid push API credential.');
        }
    }
}
