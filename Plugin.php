<?php

declare(strict_types=1);

namespace Kladero\VeraTag;

use Cms\Classes\CmsController;
use Kladero\VeraTag\Bootstrap\SchedulerHeartbeat;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Frontend\HtmlDisclosureInjectionMiddleware;
use Kladero\VeraTag\Synchronization\Pull\PullCoordinator;
use Kladero\VeraTag\Synchronization\Render\RenderScriptReconciler;
use Site;
use System\Classes\PluginBase;

final class Plugin extends PluginBase
{
    public function pluginDetails(): array
    {
        return [
            'name' => 'vera[tag]',
            'description' => 'Content disclosures and synchronization for October CMS.',
            'author' => 'Kladero GmbH',
            'iconSvg' => 'plugins/kladero/veratag/assets/logos/veratag/vera-tag-mark.svg',
            'homepage' => 'https://vera-tag.com',
        ];
    }

    public function registerPermissions(): array
    {
        return ['kladero.veratag.manage' => ['tab' => 'vera[tag]', 'label' => 'Manage vera[tag]']];
    }

    public function registerNavigation(): array
    {
        $base = ['url' => \Backend::url('kladero/veratag/admin'), 'permissions' => ['kladero.veratag.manage']];
        return ['veratag' => [
            'label' => 'vera[tag]', 'url' => $base['url'],
            'iconSvg' => 'plugins/kladero/veratag/assets/logos/veratag/vera-tag-mark-white.svg',
            'permissions' => $base['permissions'], 'order' => 580,
            'sideMenu' => [
                'general' => ['label' => 'General', 'icon' => 'icon-home', 'url' => $base['url']],
                'disclosures' => ['label' => 'Content', 'icon' => 'icon-file-text', 'url' => \Backend::url('kladero/veratag/admin/disclosures')],
                'synchronization' => ['label' => 'Synchronization', 'icon' => 'icon-refresh', 'url' => \Backend::url('kladero/veratag/admin/synchronization')],
                'settings' => ['label' => 'Settings', 'icon' => 'icon-cog', 'url' => \Backend::url('kladero/veratag/admin/settings')],
            ],
        ]];
    }

    public function boot(): void
    {
        CmsController::extend(function (CmsController $controller): void {
            $controller->middleware(HtmlDisclosureInjectionMiddleware::class);
        });
    }

    public function registerSchedule($schedule): void
    {
        $schedule->call(function (): void {
            (new SchedulerHeartbeat())->record();
            foreach (Site::listEnabled() as $nativeSite) {
                if (!is_int($nativeSite->id) || !is_string($nativeSite->base_url)) {
                    throw new \LogicException('October site configuration is invalid.');
                }
                $site = new SiteIdentity($nativeSite->id, rtrim($nativeSite->base_url, '/'));
                (new PullCoordinator())->runIfDue($site, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
                (new RenderScriptReconciler())->runIfDue($site, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            }
        })->name('kladero.veratag.synchronization')->everyMinute()->withoutOverlapping();
    }
}
