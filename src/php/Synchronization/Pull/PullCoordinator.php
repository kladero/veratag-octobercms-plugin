<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Pull;

use DateTimeImmutable;
use Db;
use Kladero\VeraTag\Database\DisclosureRepository;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\Serialization\JsonEncoder;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Synchronization\Render\RenderScriptReconciler;
use Kladero\VeraTag\VeraTagBackend\HttpEndpointSet;
use Kladero\VeraTag\VeraTagBackend\VeraTagHttpClient;
use Kladero\VeraTag\VeraTagBackend\VeraTagRequest;

final readonly class PullCoordinator
{
    public function pullNow(SiteIdentity $site): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        try {
            $key = $settings->decrypt($state->apiKeyEncrypted);
            $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
                'GET',
                (new HttpEndpointSet())->pullSnapshot(),
                $key,
            ));
            $snapshot = Decode::decodeBackendBody($response->body);
            $details = Decode::requireObject($snapshot->channelDetails ?? null, 'channelDetails');
            $display = Decode::requireString($details->displayName ?? null, 'displayName');
            $batch = (new DisclosureRepository())->replaceSnapshot($site, $snapshot);
        } catch (VeraTagError $error) {
            $state->nextPullAt = gmdate('c', time() + 2700);
            $state->pullStatusJson = JsonEncoder::encode([
                'httpResponseCode' => 0, 'httpStatusText' => 'Unavailable',
                'message' => $error->publicMessage(), 'ok' => false,
                'receivedDisclosureEntryCount' => null,
                'statusSource' => $error->code() === 'veratag_backend_http_error'
                    ? 'remote-http-protocol' : 'local-plugin',
                'updated_at' => gmdate('c'),
            ]);
            $settings->write($site, $state);
            throw $error;
        }
        $state->channelDisplayName = $display;
        $state->hasSynced = true;
        $state->connectedBefore = true;
        $state->lastPullAt = gmdate('c');
        $state->nextPullAt = gmdate('c', time() + 2700);
        $mode = $details->visitorPreferredDisclosureLanguageMode ?? '';
        $fallback = $details->visitorFallbackDisclosureLanguageBcp47 ?? '';
        $state->preferredMode = Decode::requireEnum($mode, 'preferredMode', ['visitor_preferred', 'server_preferred']);
        $state->fallbackLanguage = Decode::requireString($fallback, 'fallbackLanguageBcp47');
        $count = (new DisclosureRepository())->countForSite($site);
        $state->pullStatusJson = JsonEncoder::encode([
            'httpResponseCode' => $response->status, 'httpStatusText' => 'OK',
            'message' => 'Disclosure synchronization completed.', 'ok' => true,
            'receivedDisclosureEntryCount' => $count, 'statusSource' => 'remote-backend-response',
            'updated_at' => $state->lastPullAt,
        ]);
        $settings->write($site, $state);
        (new RenderScriptReconciler())->reconcile($site);
        return [
            'ok' => true, 'message' => 'Disclosure synchronization completed.',
            'batchId' => $batch, ...$this->status($site),
        ];
    }

    public function status(SiteIdentity $site): array
    {
        $state = (new GlobalSettingsRepository())->read($site);
        $count = (new DisclosureRepository())->countForSite($site);
        $last = $state->pullStatusJson === null
            ? [
                'httpResponseCode' => 0, 'httpStatusText' => '', 'message' => '',
                'ok' => false, 'receivedDisclosureEntryCount' => null,
                'statusSource' => 'local-plugin', 'updated_at' => '',
            ]
            : Decode::decodeBackendBody($state->pullStatusJson);
        return [
            'entryCount' => $count, 'lastPullSynchronizationStatus' => $last,
            'nextPullSynchronizationAt' => $state->nextPullAt,
            'storedContentCount' => $count, 'storedContentSynchronizedAt' => $state->lastPullAt,
        ];
    }

    public function runIfDue(SiteIdentity $site, DateTimeImmutable $now): ?array
    {
        $due = Db::transaction(function () use ($site, $now): bool {
            $settings = new GlobalSettingsRepository();
            $state = $settings->read($site);
            if (
                $state->apiKeyEncrypted === '' ||
                ($state->nextPullAt !== null && new DateTimeImmutable($state->nextPullAt) > $now)
            ) {
                return false;
            }
            $state->nextPullAt = $now->modify('+2700 seconds')->format(DATE_ATOM);
            $settings->write($site, $state);
            return true;
        });
        return $due ? $this->pullNow($site) : null;
    }
}
