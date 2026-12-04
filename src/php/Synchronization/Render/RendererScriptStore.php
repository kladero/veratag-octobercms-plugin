<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Render;

use Db;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;

final readonly class RendererScriptStore
{
    public function writeVerified(SiteIdentity $site, string $fileName, string $version, string $script): void
    {
        self::validateIdentity($fileName, $version);
        if ($script === '' || strlen($script) > 1048576 || str_contains($script, '<?')) {
            throw new VeraTagError('veratag_invalid_renderer', 502, 'The renderer response is invalid or exceeds 1 MiB.');
        }
        $directory = $this->directory($site);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new VeraTagError('veratag_renderer_directory_unavailable', 500, 'Renderer storage cannot be created.');
        }
        $temp = tempnam($directory, 'sync-');
        if ($temp === false) {
            throw new VeraTagError('veratag_renderer_temporary_file_failed', 500, 'Renderer staging file cannot be created.');
        }
        try {
            if (file_put_contents($temp, $script, LOCK_EX) !== strlen($script)) {
                throw new VeraTagError('veratag_renderer_write_failed', 500, 'Renderer staging file could not be written.');
            }
            chmod($temp, 0600);
            $destination = $this->versionPath($site, $fileName, $version);
            if (!rename($temp, $destination)) {
                throw new VeraTagError('veratag_renderer_publish_failed', 500, 'Renderer file could not be published.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
        Db::table('kladero_veratag_render_scripts')->updateOrInsert(
            ['site_key' => $site->key(), 'file_name' => $fileName],
            ['required_version' => $version, 'cached_version' => $version,
             'sha256' => hash('sha256', $script), 'byte_size' => strlen($script)],
        );
    }

    public function readVerified(SiteIdentity $site, string $fileName, string $version): ?string
    {
        self::validateIdentity($fileName, $version);
        $row = Db::table('kladero_veratag_render_scripts')->where('site_key', $site->key())
            ->where('file_name', $fileName)->where('cached_version', $version)
            ->where('required_version', $version)->first();
        if ($row === null) {
            return null;
        }
        $path = $this->versionPath($site, $fileName, $version);
        if (!is_file($path)) {
            return null;
        }
        $script = file_get_contents($path);
        if (
            !is_string($script) || $script === '' || strlen($script) > 1048576 ||
            !is_string($row->sha256) || !hash_equals($row->sha256, hash('sha256', $script))
        ) {
            throw new VeraTagError('veratag_renderer_checksum_failed', 500, 'Cached renderer integrity verification failed.');
        }
        return $script;
    }

    public function publicUrl(SiteIdentity $site, string $fileName, string $version): ?string
    {
        if ($this->readVerified($site, $fileName, $version) === null) {
            return null;
        }
        return \Url::to('veratag/v1/renderer/' . $site->key() . '/' . $fileName) . '?v=' . rawurlencode($version);
    }

    public function deleteSiteCache(SiteIdentity $site): void
    {
        $directory = $this->directory($site);
        if (is_dir($directory)) {
            foreach (new \DirectoryIterator($directory) as $entry) {
                if ($entry->isFile() && !$entry->isLink()) {
                    unlink($entry->getPathname());
                }
            }
            rmdir($directory);
        }
        Db::table('kladero_veratag_render_scripts')->where('site_key', $site->key())->delete();
        Db::table('kladero_veratag_render_script_fetch_statuses')->where('site_key', $site->key())->delete();
    }

    private function directory(SiteIdentity $site): string
    {
        return storage_path('app/veratag-render/' . $site->key());
    }

    private function versionPath(SiteIdentity $site, string $fileName, string $version): string
    {
        return $this->directory($site) . '/' . hash('sha256', $fileName . "\0" . $version) . '.js';
    }

    private static function validateIdentity(string $fileName, string $version): void
    {
        if (
            !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,120}\\.js$/D', $fileName) ||
            str_contains($fileName, '..') ||
            !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,99}$/D', $version) || str_contains($version, '..')
        ) {
            throw new VeraTagError('veratag_invalid_renderer_identity', 400, 'Invalid renderer filename or version.');
        }
    }
}
