<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Push;

use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\VeraTagBackend\HttpEndpointSet;
use Kladero\VeraTag\VeraTagBackend\VeraTagHttpClient;
use Kladero\VeraTag\VeraTagBackend\VeraTagRequest;
use Kladero\VeraTag\VeraTagBackend\VeraTagResponse;

final readonly class PushConfigurationService
{
    public function status(SiteIdentity $site): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        if ($state->apiKeyEncrypted === '') {
            return $this->withReceivingUrl($site, self::emptyStatus());
        }
        $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
            'GET',
            (new HttpEndpointSet())->pushConfigure(),
            $settings->decrypt($state->apiKeyEncrypted),
        ));
        return $this->withReceivingUrl($site, $this->statusFromResponse($response));
    }

    public function configure(SiteIdentity $site): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        $secret = bin2hex(random_bytes(32));
        $url = $this->receivingUrl($site);
        $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
            'PUT',
            (new HttpEndpointSet())->pushConfigure(),
            $settings->decrypt($state->apiKeyEncrypted),
            ['endpointUrl' => $url, 'secret' => $secret],
        ));
        $remote = $this->statusFromResponse($response);
        if (!$remote['configured']) {
            throw new VeraTagError('veratag_push_configuration_rejected', 502, 'The channel did not confirm push registration.');
        }
        $state->pushSecretEncrypted = $settings->encrypt($secret);
        $state->pushConfigured = $remote['configured'];
        $state->pushEnabled = $remote['enabled'];
        $settings->write($site, $state);
        return $this->withReceivingUrl($site, $remote);
    }

    public function enable(SiteIdentity $site, bool $enabled): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        if (!$state->pushConfigured || $state->pushSecretEncrypted === '') {
            throw new VeraTagError('veratag_push_not_configured', 409, 'Configure push receiving before enabling it.');
        }
        $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
            'PATCH',
            (new HttpEndpointSet())->pushEnabled(),
            $settings->decrypt($state->apiKeyEncrypted),
            ['enabled' => $enabled],
        ));
        $remote = $this->statusFromResponse($response);
        if (!$remote['configured'] || $remote['enabled'] !== $enabled) {
            throw new VeraTagError('veratag_push_enabled_unconfirmed', 502, 'The channel did not confirm the requested push status.');
        }
        $state->pushEnabled = $remote['enabled'];
        $settings->write($site, $state);
        return $this->withReceivingUrl($site, $remote);
    }

    public function remove(SiteIdentity $site): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        if ($state->apiKeyEncrypted === '') {
            return $this->withReceivingUrl($site, self::emptyStatus());
        }
        $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
            'DELETE',
            (new HttpEndpointSet())->pushConfigure(),
            $settings->decrypt($state->apiKeyEncrypted),
        ));
        $remote = trim($response->body) === '' ? self::emptyStatus() : $this->statusFromResponse($response);
        if ($remote['configured'] || $remote['enabled']) {
            throw new VeraTagError('veratag_push_removal_unconfirmed', 502, 'The channel did not confirm push removal.');
        }
        $state->pushConfigured = false;
        $state->pushEnabled = false;
        $state->pushSecretEncrypted = '';
        $settings->write($site, $state);
        return $this->withReceivingUrl($site, $remote);
    }

    private function receivingUrl(SiteIdentity $site): string
    {
        return $site->routeOrigin() . '/veratag/v1/push-api/receive';
    }

    private function withReceivingUrl(SiteIdentity $site, array $status): array
    {
        return [...$status, 'receivingUrl' => $this->receivingUrl($site)];
    }

    private function statusFromResponse(VeraTagResponse $response): array
    {
        $status = Decode::decodeBackendBody($response->body);
        return [
            'configured' => Decode::requireBool($status->configured ?? null, 'configured'),
            'enabled' => Decode::requireBool($status->enabled ?? null, 'enabled'),
            'endpointUrl' => Decode::nullableString($status->endpointUrl ?? null, 'endpointUrl'),
            'hasCredential' => Decode::requireBool($status->hasCredential ?? null, 'hasCredential'),
            'secretStub' => Decode::nullableString($status->secretStub ?? null, 'secretStub'),
            'lastPushAttemptAt' => Decode::nullableString($status->lastPushAttemptAt ?? null, 'lastPushAttemptAt'),
            'lastPushAttemptStatus' => Decode::nullableString($status->lastPushAttemptStatus ?? null, 'lastPushAttemptStatus'),
            'lastPushAttemptStatusMessage' => Decode::nullableString($status->lastPushAttemptStatusMessage ?? null, 'lastPushAttemptStatusMessage'),
            'lastSuccessfulPushAt' => Decode::nullableString($status->lastSuccessfulPushAt ?? null, 'lastSuccessfulPushAt'),
            'lastSuccessfulPushMessage' => Decode::nullableString($status->lastSuccessfulPushMessage ?? null, 'lastSuccessfulPushMessage'),
        ];
    }

    private static function emptyStatus(): array
    {
        return [
            'configured' => false, 'enabled' => false, 'endpointUrl' => null,
            'hasCredential' => false, 'secretStub' => null,
            'lastPushAttemptAt' => null, 'lastPushAttemptStatus' => null,
            'lastPushAttemptStatusMessage' => null, 'lastSuccessfulPushAt' => null,
            'lastSuccessfulPushMessage' => null,
        ];
    }
}
