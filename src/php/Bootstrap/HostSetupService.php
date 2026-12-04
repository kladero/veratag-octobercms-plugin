<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Bootstrap;

use Kladero\VeraTag\Domain\SiteIdentity;

final readonly class HostSetupService
{
    public function status(SiteIdentity $site): array
    {
        $scriptRoot = storage_path('app/veratag-render/' . $site->key());
        $checkItems = [
            ['id' => 'private-storage', 'label' => 'Renderer private storage', 'status' => is_dir($scriptRoot) && is_writable($scriptRoot) ? 'ok' : 'action_required', 'detail' => 'Provide a writable private storage/app/veratag-render directory.'],
            ['id' => 'schedule', 'label' => 'October system scheduler', 'status' => (new SchedulerHeartbeat())->isRecent() ? 'ok' : 'action_required', 'detail' => 'Done once the scheduler ran within the last five minutes. Run php artisan schedule:run every minute from system cron.'],
        ];
        return ['title' => 'October CMS plugin setup', 'checks' => array_map(static fn (array $row): array => ['id' => $row['id'], 'label' => $row['label'], 'state' => $row['status'], 'detail' => $row['detail']], $checkItems), 'actionLabel' => 'Recheck setup', 'actionRequired' => count(array_filter($checkItems, static fn (array $item): bool => $item['status'] !== 'ok')) > 0];
    }

    public function prepare(SiteIdentity $site): array
    {
        $root = storage_path('app/veratag-render/' . $site->key());
        if (!is_dir($root) && !mkdir($root, 0700, true) && !is_dir($root)) {
            throw new \Kladero\VeraTag\Domain\Errors\VeraTagError('veratag_storage_unavailable', 500, 'Could not create the private renderer directory.');
        }
        return $this->status($site);
    }
}
