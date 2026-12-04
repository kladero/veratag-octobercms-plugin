<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Bootstrap;

use BackendAuth;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\Serialization\JsonEncoder;
use Kladero\VeraTag\VeraTagBackend\HttpEndpointSet;
use Url;

final readonly class HostAdapter
{
    public function bootstrap(string $page): string
    {
        if (!in_array($page, ['general', 'disclosures', 'synchronization', 'settings'], true)) {
            throw new VeraTagError('veratag_invalid_admin_page', 404, 'Unknown admin page.');
        }
        $user = BackendAuth::getUser();
        if ($user === null || !$user->hasAccess('kladero.veratag.manage')) {
            throw new VeraTagError('veratag_forbidden', 403, 'Administrator permission required.');
        }
        $assets = self::directoryUrl('plugins/kladero/veratag/assets');
        $icons = $assets . 'icons/';
        $language = app()->getLocale();
        if (!is_string($language) || !preg_match('/^[a-z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/D', $language)) {
            throw new VeraTagError('veratag_invalid_host_locale', 500, 'October administrator language is invalid.');
        }
        return JsonEncoder::encode([
            'currentPage' => $page,
            'cmsDisplayName' => 'October CMS', 'cmsKind' => 'plugin',
            'restApiBaseUrl' => Url::to('veratag/v1/admin') . '/',
            'authHeaders' => ['X-CSRF-TOKEN' => csrf_token()],
            'assetBaseUrl' => $assets,
            'iconsBaseUrl' => $icons,
            'statusIcons' => ['success' => $icons . 'l/circle-check-big.svg', 'failure' => $icons . 'l/circle-x.svg'],
            'formIcons' => ['selectChevron' => $icons . 'l/chevron-right.svg', 'server' => $icons . 'l/server.svg', 'userRound' => $icons . 'l/user-round.svg'],
            'channelDashboardUrl' => (new HttpEndpointSet())->dashboardBase(),
            'settingsPageUrl' => \Backend::url('kladero/veratag/admin/settings'),
            'currentUserDisplayName' => is_string($user->full_name) ? $user->full_name : '',
            'userLanguage' => $language,
            'wordmarkUrl' => $assets . 'logos/veratag/vera-tag-wordmark.svg',
        ]);
    }

    /** October's URL generator drops a trailing slash, which every address built from a directory URL depends on. */
    private static function directoryUrl(string $path): string
    {
        return rtrim(Url::asset($path), '/') . '/';
    }
}
