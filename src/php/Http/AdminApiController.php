<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kladero\VeraTag\Bootstrap\HostSetupService;
use Kladero\VeraTag\Database\DisclosureRepository;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Synchronization\Pull\PullCoordinator;
use Kladero\VeraTag\Synchronization\Push\PushConfigurationService;
use Kladero\VeraTag\Synchronization\Push\PushHistoryRepository;
use Kladero\VeraTag\Synchronization\Render\RenderScriptReconciler;
use Kladero\VeraTag\Synchronization\Reset\ChannelResetService;
use Kladero\VeraTag\VeraTagBackend\CompatibilityStatusReader;
use Kladero\VeraTag\VeraTagBackend\HttpEndpointSet;
use Kladero\VeraTag\VeraTagBackend\VeraTagHttpClient;
use Kladero\VeraTag\VeraTagBackend\VeraTagRequest;
use stdClass;

final readonly class AdminApiController
{
    public function dispatch(Request $request, string $path): JsonResponse
    {
        try {
            (new AdminGuard())->authorize($request);
            $site = SiteIdentity::current();
            $method = $request->getMethod();
            $body = in_array($method, ['POST', 'PUT', 'PATCH'], true)
                ? Decode::decodeRequestBody($request->getContent()) : new stdClass();
            $data = match ($method . ' ' . $path) {
                'GET settings' => $this->settings($site),
                'POST settings' => $this->updateSettings($site, $body),
                'GET host-setup' => (new HostSetupService())->status($site),
                'POST host-setup' => (new HostSetupService())->prepare($site),
                'GET verification-file' => (new VerificationController())->state($site),
                'POST verification-file' => (new VerificationController())->configure(
                    $site,
                    Decode::requireString($body->verificationFileToken ?? null, 'verificationFileToken')
                ),
                'DELETE verification-file' => (new VerificationController())->remove($site),
                'GET pull-synchronization/status' => (new PullCoordinator())->status($site),
                'POST pull-synchronization/run' => (new PullCoordinator())->pullNow($site),
                'GET raw-disclosures' => $this->rawDisclosures($site),
                'GET content-overview' => (new DisclosureRepository())->contentOverview($site, $request->query()),
                'GET content-overview/page-urls' => ['pageUrls' => (new DisclosureRepository())->pageUrls($site)],
                'GET render-script-sync/status' => (new RenderScriptReconciler())->status($site),
                'POST render-script-sync/pull' => (new RenderScriptReconciler())->reconcile($site),
                'GET push-api' => (new PushConfigurationService())->status($site),
                'PUT push-api' => (new PushConfigurationService())->configure($site),
                'PATCH push-api/enabled' => (new PushConfigurationService())->enable(
                    $site,
                    Decode::requireBool($body->enabled ?? null, 'enabled')
                ),
                'DELETE push-api' => (new PushConfigurationService())->remove($site),
                'GET push-api/recent' => (new PushHistoryRepository())->page(
                    $site,
                    self::pageParameter($request->query('pageNumber', '1')),
                    self::pageParameter($request->query('pageSize', '50'))
                ),
                'PUT visitor-disclosure-language-settings' => $this->updateLanguage($site, $body),
                'POST unregister-from-channel' => (new ChannelResetService())->disconnect($site),
                default => throw new VeraTagError('veratag_admin_route_not_found', 404, 'Unknown administrator endpoint.'),
            };
            return response()->json($data);
        } catch (VeraTagError $error) {
            return (new ErrorResponseWriter())->json($error);
        }
    }

    private static function pageParameter(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^[0-9]{1,6}$/D', $value)) {
            throw new VeraTagError('veratag_invalid_pagination', 400, 'Invalid page parameter.');
        }
        return Decode::requireInteger((int) $value, 'page', 1, 100000);
    }

    private function settings(SiteIdentity $site): array
    {
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        $dashboard = (new HttpEndpointSet())->dashboardBase();
        $snapshot = (new DisclosureRepository())->findLatestForSite($site);
        $paths = $snapshot !== null ? Decode::requireObject(
            Decode::requireObject($snapshot->channelDetails ?? null, 'channelDetails')->paths ?? null,
            'paths',
        ) : new stdClass();
        $dashboardPath = $paths->channelDashboardPath ?? '';
        if (!is_string($dashboardPath) || str_contains($dashboardPath, '://') || str_starts_with($dashboardPath, '//')) {
            throw new VeraTagError('veratag_invalid_dashboard_path', 500, 'Saved dashboard path is invalid.');
        }
        $pull = (new PullCoordinator())->status($site);
        $result = [
            'apiKey' => $state->apiKeyEncrypted !== '' ? $repository->decrypt($state->apiKeyEncrypted) : '',
            'channelDashboardUrl' => rtrim($dashboard, '/') . '/' . ltrim($dashboardPath, '/'),
            'channelDisplayName' => $state->channelDisplayName,
            'channelVisitorDisclosureLanguageSettings' => [
                'preferredMode' => $state->preferredMode,
                'fallbackLanguageBcp47' => $state->fallbackLanguage,
                'hasBeenSynced' => $state->hasSynced,
            ],
            'compatibility' => (new CompatibilityStatusReader())->read($site),
            'hasConnectedSuccessfullyAtLeastOnce' => $state->connectedBefore,
            'hostSetup' => (new HostSetupService())->status($site),
            'lastPullSynchronizationStatus' => $pull['lastPullSynchronizationStatus'],
            'veratagDashboardBaseUrl' => $dashboard,
        ];
        return $result;
    }

    private function updateSettings(SiteIdentity $site, stdClass $body): array
    {
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        $pull = false;
        if (isset($body->apiKey)) {
            $new = Decode::requireString($body->apiKey, 'apiKey', true);
            $old = $state->apiKeyEncrypted === '' ? '' : $repository->decrypt($state->apiKeyEncrypted);
            if (!hash_equals($old, $new)) {
                $state->apiKeyEncrypted = $new === '' ? '' : $repository->encrypt($new);
                $state->pullStatusJson = null;
                $state->nextPullAt = null;
                $pull = $new !== '';
            }
        }
        $repository->write($site, $state);
        if ($pull) {
            (new PullCoordinator())->pullNow($site);
        }
        return $this->settings($site);
    }

    private function rawDisclosures(SiteIdentity $site): stdClass
    {
        $snapshot = (new DisclosureRepository())->findLatestForSite($site);
        if ($snapshot !== null) {
            return $snapshot;
        }
        return Decode::decodeBackendBody('{"channelDetails":{"displayName":null,"paths":{"channelDashboardPath":"","channelDisclosureConfigurationsPath":"","channelDisclosureTextTemplatesPath":"","channelDisclosurePlacementsPath":"","channelContentManagementPath":"","channelSettingsPath":""},"pushApiStatus":null},"configurations":{},"placements":{},"textTemplates":{},"pages":[]}');
    }

    private function updateLanguage(SiteIdentity $site, stdClass $body): array
    {
        $mode = Decode::requireEnum($body->preferredMode ?? null, 'preferredMode', ['visitor_preferred', 'server_preferred']);
        $language = Decode::requireString($body->fallbackLanguageBcp47 ?? null, 'fallbackLanguageBcp47');
        if (!preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $language)) {
            throw new VeraTagError('veratag_invalid_language', 400, 'Invalid fallback language.');
        }
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        if (!$state->hasSynced) {
            throw new VeraTagError('veratag_not_synced', 409, 'A successful pull is required before changing language.');
        }
        $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
            'PUT',
            (new HttpEndpointSet())->visitorLanguages(),
            $repository->decrypt($state->apiKeyEncrypted),
            ['preferredMode' => $mode, 'fallbackLanguageBcp47' => $language],
        ));
        $result = Decode::decodeBackendBody($response->body);
        $state->preferredMode = Decode::requireEnum($result->preferredMode ?? null, 'preferredMode', ['visitor_preferred', 'server_preferred']);
        $state->fallbackLanguage = Decode::requireString($result->fallbackLanguageBcp47 ?? null, 'fallbackLanguageBcp47');
        $repository->write($site, $state);
        return [
            'preferredMode' => $state->preferredMode, 'fallbackLanguageBcp47' => $state->fallbackLanguage,
            'hasBeenSynced' => $state->hasSynced,
        ];
    }
}
