<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Settings;

final class SettingsState
{
    public function __construct(
        public string $apiKeyEncrypted = '',
        public string $pushSecretEncrypted = '',
        public bool $pushConfigured = false,
        public bool $pushEnabled = false,
        public string $channelDisplayName = '',
        public bool $hasSynced = false,
        public string $preferredMode = '',
        public string $fallbackLanguage = '',
        public string $verificationToken = '',
        public ?string $nextPullAt = null,
        public ?string $nextRendererAt = null,
        public ?string $lastPullAt = null,
        public ?string $pullStatusJson = null,
        public bool $connectedBefore = false,
        public bool $useMockData = false,
        public ?string $lastPushAt = null,
    ) {
    }

    public function toStorage(): array
    {
        return get_object_vars($this);
    }
}
