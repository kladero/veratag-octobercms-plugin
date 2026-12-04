<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Render;

use DateTimeImmutable;
use Db;
use Kladero\VeraTag\Database\DisclosureRepository;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\VeraTagBackend\HttpEndpointSet;
use Kladero\VeraTag\VeraTagBackend\VeraTagHttpClient;
use Kladero\VeraTag\VeraTagBackend\VeraTagRequest;

final readonly class RenderScriptReconciler
{
    public function requirements(SiteIdentity $site): array
    {
        $snapshot = (new DisclosureRepository())->findLatestForSite($site);
        if ($snapshot === null) {
            return [];
        }
        $placements = Decode::requireObject($snapshot->placements ?? null, 'placements');
        $required = [];
        foreach (get_object_vars($placements) as $entry) {
            $placement = Decode::requireObject($entry, 'placement');
            $renderer = Decode::requireObject($placement->renderScript ?? null, 'renderScript');
            $name = Decode::requireString($renderer->fileName ?? null, 'fileName');
            $version = Decode::requireString($renderer->scriptReleaseVersion ?? null, 'scriptReleaseVersion');
            if (array_key_exists($name, $required) && $required[$name] !== $version) {
                throw new VeraTagError('veratag_renderer_version_conflict', 502, 'The snapshot requests conflicting renderer versions.');
            }
            $required[$name] = $version;
        }
        ksort($required);
        return $required;
    }

    public function reconcile(SiteIdentity $site): array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        if ($state->apiKeyEncrypted === '') {
            return ['ok' => true, 'message' => 'No channel is connected.', 'statuses' => []];
        }
        $credential = $settings->decrypt($state->apiKeyEncrypted);
        $store = new RendererScriptStore();
        $required = $this->requirements($site);
        $state->nextRendererAt = gmdate('c', time() + 2700);
        $settings->write($site, $state);
        $failures = 0;
        foreach ($required as $name => $version) {
            Db::table('kladero_veratag_render_scripts')->updateOrInsert(
                ['site_key' => $site->key(), 'file_name' => $name],
                ['required_version' => $version],
            );
            try {
                if ($store->readVerified($site, $name, $version) !== null) {
                    $this->record($site, $name, true, null);
                    continue;
                }
                $response = (new VeraTagHttpClient())->send(new VeraTagRequest(
                    'GET',
                    (new HttpEndpointSet())->renderScript($version),
                    $credential,
                    null,
                    true,
                ));
                $store->writeVerified($site, $name, $version, $response->body);
                $this->record($site, $name, true, null);
            } catch (VeraTagError $error) {
                // One failed download is recorded and does not suppress valid siblings.
                $this->record($site, $name, false, $error->publicMessage());
                $failures++;
            }
        }
        $obsolete = Db::table('kladero_veratag_render_scripts')->where('site_key', $site->key());
        if ($required !== []) {
            $obsolete->whereNotIn('file_name', array_keys($required));
        }
        $obsolete->delete();
        $staleStatuses = Db::table('kladero_veratag_render_script_fetch_statuses')->where('site_key', $site->key());
        if ($required !== []) {
            $staleStatuses->whereNotIn('file_name', array_keys($required));
        }
        $staleStatuses->delete();
        $result = $this->status($site);
        return [...$result, 'ok' => $failures === 0,
            'message' => $failures === 0 ? 'Renderer synchronization completed.' :
                'Renderer synchronization recorded ' . $failures . ' failed download(s).'];
    }

    private function record(SiteIdentity $site, string $name, bool $ok, ?string $error): void
    {
        Db::table('kladero_veratag_render_script_fetch_statuses')->updateOrInsert(
            ['site_key' => $site->key(), 'file_name' => $name],
            ['last_fetch_ok' => $ok, 'last_fetch_error_message' => $error,
             'last_fetch_at' => gmdate('Y-m-d H:i:s')],
        );
    }

    public function status(SiteIdentity $site): array
    {
        $required = $this->requirements($site);
        $statuses = [];
        foreach ($required as $name => $version) {
            $row = Db::table('kladero_veratag_render_scripts')->where('site_key', $site->key())
                ->where('file_name', $name)->first();
            $fetch = Db::table('kladero_veratag_render_script_fetch_statuses')->where('site_key', $site->key())
                ->where('file_name', $name)->first();
            $statuses[] = [
                'fileName' => $name, 'requiredVersion' => $version,
                'cachedVersion' => $row !== null && is_string($row->cached_version) ? $row->cached_version : null,
                'lastFetchOk' => $fetch !== null && in_array($fetch->last_fetch_ok, [1, true, '1'], true),
                'lastFetchErrorMessage' => $fetch !== null && is_string($fetch->last_fetch_error_message) ? $fetch->last_fetch_error_message : null,
                'lastFetchAt' => $fetch !== null && is_string($fetch->last_fetch_at) ? $fetch->last_fetch_at : null,
            ];
        }
        return ['ok' => true, 'message' => 'Renderer synchronization state loaded.', 'statuses' => $statuses];
    }

    public function runIfDue(SiteIdentity $site, DateTimeImmutable $now): ?array
    {
        $settings = new GlobalSettingsRepository();
        $state = $settings->read($site);
        if (
            $state->apiKeyEncrypted === '' ||
            ($state->nextRendererAt !== null && new DateTimeImmutable($state->nextRendererAt) > $now)
        ) {
            return null;
        }
        return $this->reconcile($site);
    }
}
