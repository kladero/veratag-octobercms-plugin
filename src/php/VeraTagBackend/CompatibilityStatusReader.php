<?php

declare(strict_types=1);

namespace Kladero\VeraTag\VeraTagBackend;

use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;

final readonly class CompatibilityStatusReader
{
    public function read(SiteIdentity $site): array
    {
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        if ($state->apiKeyEncrypted === '') {
            return ['status' => 'ok', 'message' => null];
        }
        $response = (new VeraTagHttpClient())->sendRaw(new VeraTagRequest(
            'GET',
            (new HttpEndpointSet())->pushConfigure(),
            $repository->decrypt($state->apiKeyEncrypted),
        ));
        // The compatibility gate identifies its failures by a structured status,
        // not by an HTTP code that might instead represent missing permissions.
        if ($response->status >= 200 && $response->status < 300) {
            return ['status' => 'ok', 'message' => null];
        }
        if ($response->contentType === '' || !str_contains(strtolower($response->contentType), 'json')) {
            return ['status' => 'ok', 'message' => null];
        }
        $document = Decode::decodeBackendBody($response->body);
        $status = $document->status ?? null;
        return match ($status) {
            'CMS_PLUGIN_UPDATE_REQUIRED' => [
                'status' => 'update_required',
                'message' => Decode::nullableString($document->message ?? null, 'message')
                    ?? 'This plugin version is no longer supported. Please update.',
            ],
            'CMS_PLUGIN_DISABLED' => [
                'status' => 'disabled',
                'message' => Decode::nullableString($document->message ?? null, 'message')
                    ?? 'This integration is currently disabled on the vera[tag] platform.',
            ],
            default => ['status' => 'ok', 'message' => null],
        };
    }
}
