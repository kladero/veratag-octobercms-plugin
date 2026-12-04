<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Settings;

use Illuminate\Support\Facades\Crypt;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Models\PluginSettings;
use stdClass;

final readonly class GlobalSettingsRepository
{
    public function read(SiteIdentity $site): SettingsState
    {
        $native = PluginSettings::instance()->get('siteStates');
        if ($native === null) {
            return new SettingsState();
        }
        if (!is_string($native)) {
            throw new VeraTagError('veratag_invalid_settings', 500, 'Saved settings have the wrong type.');
        }
        $decoded = Decode::decodeBackendBody($native);
        $key = $site->key();
        if (!property_exists($decoded, $key)) {
            return new SettingsState();
        }
        $record = Decode::requireObject($decoded->{$key}, 'siteState');
        return new SettingsState(
            Decode::requireString($record->apiKeyEncrypted ?? null, 'apiKeyEncrypted', true),
            Decode::requireString($record->pushSecretEncrypted ?? null, 'pushSecretEncrypted', true),
            Decode::requireBool($record->pushConfigured ?? null, 'pushConfigured'),
            Decode::requireBool($record->pushEnabled ?? null, 'pushEnabled'),
            Decode::requireString($record->channelDisplayName ?? null, 'channelDisplayName', true),
            Decode::requireBool($record->hasSynced ?? null, 'hasSynced'),
            Decode::requireString($record->preferredMode ?? null, 'preferredMode', true),
            Decode::requireString($record->fallbackLanguage ?? null, 'fallbackLanguage', true),
            Decode::requireString($record->verificationToken ?? null, 'verificationToken', true),
            Decode::nullableString($record->nextPullAt ?? null, 'nextPullAt'),
            Decode::nullableString($record->nextRendererAt ?? null, 'nextRendererAt'),
            Decode::nullableString($record->lastPullAt ?? null, 'lastPullAt'),
            Decode::nullableString($record->pullStatusJson ?? null, 'pullStatusJson'),
            Decode::requireBool($record->connectedBefore ?? null, 'connectedBefore'),
            Decode::requireBool($record->useMockData ?? null, 'useMockData'),
            Decode::nullableString($record->lastPushAt ?? null, 'lastPushAt'),
        );
    }

    public function write(SiteIdentity $site, SettingsState $state): void
    {
        $settings = PluginSettings::instance();
        $raw = $settings->get('siteStates');
        if ($raw !== null && !is_string($raw)) {
            throw new VeraTagError('veratag_invalid_settings', 500, 'Saved settings have the wrong type.');
        }
        $decoded = $raw === null ? new stdClass() : Decode::decodeBackendBody($raw);
        $decoded->{$site->key()} = $state->toStorage();
        $settings->set('siteStates', \Kladero\VeraTag\Domain\Serialization\JsonEncoder::encode($decoded));
        $settings->save();
    }

    public function clear(SiteIdentity $site): void
    {
        $settings = PluginSettings::instance();
        $raw = $settings->get('siteStates');
        if ($raw === null) {
            return;
        }
        if (!is_string($raw)) {
            throw new VeraTagError('veratag_invalid_settings', 500, 'Saved settings have the wrong type.');
        }
        $decoded = Decode::decodeBackendBody($raw);
        unset($decoded->{$site->key()});
        $settings->set('siteStates', \Kladero\VeraTag\Domain\Serialization\JsonEncoder::encode($decoded));
        $settings->save();
    }

    public function encrypt(string $plain): string
    {
        if (trim($plain) === '') {
            throw new VeraTagError('veratag_empty_secret', 422, 'An API key is required.');
        }
        return Crypt::encryptString($plain);
    }

    public function decrypt(string $cipher): string
    {
        if ($cipher === '') {
            throw new VeraTagError('veratag_missing_secret', 409, 'An API key has not been configured.');
        }
        return Crypt::decryptString($cipher);
    }
}
