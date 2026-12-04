<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Push;

use Kladero\VeraTag\Database\DisclosureRepository;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\PageUrl;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Synchronization\Reset\ChannelResetService;
use stdClass;

final readonly class PushDispatcher
{
    private const INSTRUCTIONS = [
        'WEB_CONTENT_UPSERT', 'WEB_CONTENT_DELETE', 'WEB_CONFIGURATION_UPSERT',
        'WEB_CONFIGURATION_DELETE', 'WEB_PLACEMENT_UPSERT', 'WEB_PLACEMENT_DELETE',
        'WEB_TEXT_TEMPLATE_UPSERT', 'WEB_TEXT_TEMPLATE_DELETE', 'CHANNEL_UPSERT', 'CHANNEL_DELETE',
    ];

    public function apply(SiteIdentity $site, string $instruction, stdClass $data): ?string
    {
        if (!in_array($instruction, self::INSTRUCTIONS, true)) {
            throw new VeraTagError('veratag_push_api_unknown_instruction', 400, 'Unsupported push instruction.');
        }
        if ($instruction === 'CHANNEL_DELETE') {
            (new ChannelResetService())->resetLocal($site);
            return null;
        }
        $repository = new DisclosureRepository();
        $snapshot = $repository->findLatestForSite($site);
        if ($instruction === 'CHANNEL_UPSERT') {
            $display = isset($data->displayName)
                ? Decode::requireString($data->displayName, 'displayName', true) : '';
            $settings = new GlobalSettingsRepository();
            $state = $settings->read($site);
            $state->channelDisplayName = trim($display);
            $modePresent = property_exists($data, 'visitorPreferredDisclosureLanguageMode');
            $fallbackPresent = property_exists($data, 'visitorFallbackDisclosureLanguageBcp47');
            if ($modePresent !== $fallbackPresent) {
                throw new VeraTagError('veratag_push_api_invalid_data', 400, 'Channel language settings require both mode and fallback.');
            }
            if ($modePresent) {
                $mode = Decode::requireString($data->visitorPreferredDisclosureLanguageMode, 'preferredMode', true);
                $fallback = Decode::requireString($data->visitorFallbackDisclosureLanguageBcp47, 'fallbackLanguage', true);
                if ($mode !== '' && $fallback !== '') {
                    $state->preferredMode = Decode::requireEnum($mode, 'preferredMode', ['visitor_preferred', 'server_preferred']);
                    $state->fallbackLanguage = $fallback;
                }
            }
            $settings->write($site, $state);
            if ($snapshot !== null) {
                $details = Decode::requireObject($snapshot->channelDetails ?? null, 'channelDetails');
                $details->displayName = $state->channelDisplayName;
                if ($modePresent && $state->preferredMode !== '' && $state->fallbackLanguage !== '') {
                    $details->visitorPreferredDisclosureLanguageMode = $state->preferredMode;
                    $details->visitorFallbackDisclosureLanguageBcp47 = $state->fallbackLanguage;
                }
                $this->save($site, $snapshot);
            }
            return null;
        }
        if ($snapshot === null) {
            throw new VeraTagError('veratag_push_api_no_snapshot', 409, 'Synchronize the channel before updating records.');
        }
        if (str_starts_with($instruction, 'WEB_CONTENT_')) {
            $pageUrl = Decode::requireString($data->pageUrl ?? null, 'pageUrl');
            if (!PageUrl::isValid($pageUrl)) {
                throw new VeraTagError('veratag_push_api_invalid_page', 400, 'Push page URL is invalid.');
            }
            $pages = Decode::requireList($snapshot->pages ?? null, 'pages');
            $target = null;
            foreach ($pages as $item) {
                $page = Decode::requireObject($item, 'page');
                if ($page->pageUrl === $pageUrl) {
                    $target = $page;
                }
            }
            if ($instruction === 'WEB_CONTENT_UPSERT') {
                $content = Decode::requireObject($data->content ?? null, 'content');
                $ref = Decode::requireString($content->contentId ?? null, 'contentId');
                if ($target === null) {
                    $target = new stdClass();
                    $target->pageUrl = $pageUrl;
                    $target->content = [];
                    $pages[] = $target;
                }
                $entries = Decode::requireList($target->content ?? null, 'content entries');
                $entries = array_values(array_filter($entries, static fn (stdClass $entry): bool => $entry->contentId !== $ref));
                $entries[] = $content;
                $target->content = $entries;
            } else {
                $ref = Decode::requireString($data->contentId ?? null, 'contentId');
                if ($target !== null) {
                    $target->content = array_values(array_filter(
                        Decode::requireList($target->content ?? null, 'content entries'),
                        static fn (stdClass $entry): bool => $entry->contentId !== $ref,
                    ));
                }
            }
            $snapshot->pages = $pages;
            $this->upsertMaps($snapshot, $data);
            $this->save($site, $snapshot);
            return $ref;
        }
        $specification = match (true) {
            str_starts_with($instruction, 'WEB_CONFIGURATION_') => ['configurations', 'configuration', 'configurationRef'],
            str_starts_with($instruction, 'WEB_PLACEMENT_') => ['placements', 'placement', 'placementRef'],
            str_starts_with($instruction, 'WEB_TEXT_TEMPLATE_') => ['textTemplates', 'textTemplate', 'textTemplateRef'],
            default => throw new VeraTagError('veratag_push_api_unknown_instruction', 400, 'Unsupported push instruction.'),
        };
        [$collectionName, $itemName, $refName] = $specification;
        $ref = Decode::requireString($data->{$refName} ?? null, $refName);
        $collection = Decode::requireObject($snapshot->{$collectionName} ?? null, $collectionName);
        if (str_ends_with($instruction, '_UPSERT')) {
            $collection->{$ref} = Decode::requireObject($data->{$itemName} ?? null, $itemName);
        } else {
            unset($collection->{$ref});
        }
        $this->upsertMaps($snapshot, $data);
        $this->save($site, $snapshot);
        return $ref;
    }

    private function upsertMaps(stdClass $snapshot, stdClass $data): void
    {
        foreach (['configurations', 'placements', 'textTemplates'] as $name) {
            if (!isset($data->{$name})) {
                continue;
            }
            $source = Decode::requireObject($data->{$name}, $name);
            $target = Decode::requireObject($snapshot->{$name} ?? null, $name);
            foreach (get_object_vars($source) as $ref => $record) {
                $target->{$ref} = Decode::requireObject($record, $name . '.' . $ref);
            }
        }
    }

    private function save(SiteIdentity $site, stdClass $snapshot): void
    {
        (new DisclosureRepository())->replaceSnapshot($site, $snapshot);
    }
}
