<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Reset;

use Kladero\VeraTag\Database\DisclosureRepository;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Synchronization\Render\RendererScriptStore;
use Kladero\VeraTag\VeraTagBackend\HttpEndpointSet;
use Kladero\VeraTag\VeraTagBackend\VeraTagHttpClient;
use Kladero\VeraTag\VeraTagBackend\VeraTagRequest;

final readonly class ChannelResetService
{
    public function disconnect(SiteIdentity $site): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        $warning = null;
        if ($state->apiKeyEncrypted !== '' && $state->pushConfigured) {
            try {
                (new VeraTagHttpClient())->send(new VeraTagRequest(
                    'DELETE',
                    (new HttpEndpointSet())->pushConfigure(),
                    $settings->decrypt($state->apiKeyEncrypted),
                ));
            } catch (VeraTagError $exception) {
                $warning = $exception->publicMessage();
            }
        }
        $this->resetLocal($site);
        return ['ok' => true, 'backendRemovalWarning' => $warning];
    }

    public function resetLocal(SiteIdentity $site): void
    {
        (new DisclosureRepository())->clearSite($site);
        (new RendererScriptStore())->deleteSiteCache($site);
        (new GlobalSettingsRepository())->clear($site);
    }
}
