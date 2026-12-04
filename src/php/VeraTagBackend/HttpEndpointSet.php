<?php

declare(strict_types=1);

namespace Kladero\VeraTag\VeraTagBackend;

use Kladero\VeraTag\Bootstrap\GeneratedBuildConfig;

final readonly class HttpEndpointSet
{
    public function backendBase(): string
    {
        return GeneratedBuildConfig::BACKEND_BASE_URL;
    }

    public function dashboardBase(): string
    {
        return GeneratedBuildConfig::DASHBOARD_BASE_URL;
    }

    public function pullSnapshot(): string
    {
        return $this->backendBase() . '/cms-integrations/pull-synchronization';
    }

    public function pushConfigure(): string
    {
        return $this->backendBase() . '/cms-integrations/push-api';
    }

    public function pushEnabled(): string
    {
        return $this->pushConfigure() . '/enabled';
    }

    public function renderScript(string $version): string
    {
        return $this->backendBase() . '/cms-integrations/render-script?version=' . rawurlencode($version);
    }

    public function visitorLanguages(): string
    {
        return $this->backendBase() . '/cms-integrations/visitor-disclosure-language-settings';
    }

    public function compatibility(): string
    {
        return $this->pushConfigure();
    }
}
