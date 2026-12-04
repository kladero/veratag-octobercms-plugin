<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Frontend;

use Illuminate\Http\Request;
use Kladero\VeraTag\Database\DisclosureRepository;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\Serialization\JsonEncoder;
use Kladero\VeraTag\Domain\PageUrl;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Synchronization\Render\RendererScriptStore;
use stdClass;
use Site;

final readonly class DisclosurePayloadBuilder
{
    public function build(SiteIdentity $site, Request $request): ?array
    {
        $snapshot = (new DisclosureRepository())->findLatestForSite($site);
        if ($snapshot === null) {
            return null;
        }
        $state = (new GlobalSettingsRepository())->read($site);
        if (!$state->hasSynced) {
            return null;
        }
        $urls = (new PageMatcher())->candidateUrls($request, $site);
        if ($urls === []) {
            return null;
        }
        $pages = Decode::requireList($snapshot->pages ?? null, 'pages');
        $configurations = Decode::requireObject($snapshot->configurations ?? null, 'configurations');
        $placements = Decode::requireObject($snapshot->placements ?? null, 'placements');
        $templates = Decode::requireObject($snapshot->textTemplates ?? null, 'textTemplates');
        $activeSite = Site::getActiveSite();
        // A default site stores no locale of its own; hard_locale is October's effective language of the site.
        if ($activeSite === null || !is_string($activeSite->hard_locale)) {
            throw new VeraTagError('veratag_invalid_site_language', 500, 'October page language is unavailable.');
        }
        $siteLanguage = $activeSite->hard_locale;
        $selector = new DisclosureLanguageSelector();
        $candidates = $selector->candidates($state->preferredMode, $siteLanguage, $request->header('Accept-Language'));
        $comparable = array_map(PageUrl::comparable(...), $urls);
        $records = [];
        $scriptUrls = [];
        $scriptStore = new RendererScriptStore();

        foreach ($pages as $pageValue) {
            $page = Decode::requireObject($pageValue, 'page');
            $url = Decode::requireString($page->pageUrl ?? null, 'pageUrl');
            if (!in_array(PageUrl::comparable($url), $comparable, true)) {
                continue;
            }
            foreach (Decode::requireList($page->content ?? null, 'page.content') as $contentValue) {
                $content = Decode::requireObject($contentValue, 'content');
                // An item that is not selected, or not yet complete, drops only itself, never the rest of the page.
                if (
                    $content->shouldBeDisclosed !== true || !is_string($content->configurationRef ?? null)
                    || !is_string($content->disclosureType ?? null) || trim($content->disclosureType) === ''
                ) {
                    continue;
                }
                $configurationRef = $content->configurationRef;
                if (!isset($configurations->{$configurationRef})) {
                    continue;
                }
                $configuration = Decode::requireObject($configurations->{$configurationRef}, 'configuration');
                $byLanguage = $this->resolveLanguages($configuration, $templates);
                $selected = $selector->choose($byLanguage, $candidates, $state->fallbackLanguage);
                if ($selected === null) {
                    continue;
                }
                $slots = $byLanguage[$selected];
                $preparedPlacements = [];
                $recordScripts = [];
                foreach (Decode::requireList($configuration->placementRefs ?? null, 'placementRefs') as $referenceValue) {
                    $reference = Decode::requireString($referenceValue, 'placementRef');
                    if (!isset($placements->{$reference})) {
                        continue;
                    }
                    $placement = Decode::requireObject($placements->{$reference}, 'placement');
                    $prepared = $this->resolvePlacement($placement, $slots, $site, $scriptStore);
                    if ($prepared === null) {
                        continue;
                    }
                    $preparedPlacements[] = $prepared['placement'];
                    $recordScripts[$prepared['scriptUrl']] = true;
                }
                if ($preparedPlacements === []) {
                    continue;
                }
                $records[] = [
                    'contentIdentification' => [
                        'contentId' => Decode::requireString($content->contentId ?? null, 'contentId'),
                        'contentType' => Decode::requireString($content->contentType ?? null, 'contentType'),
                        'contentHtmlTag' => Decode::requireString($content->contentHtmlTag ?? null, 'contentHtmlTag'),
                    ],
                    'disclosure' => [
                        'type' => $content->disclosureType,
                        'disclosureInformation' => [
                            'disclosureAcronym' => $slots['disclosure_acronym'],
                            'disclosureLabel' => $slots['disclosure_label'],
                            'disclosureGeneralMessage' => $slots['disclosure_message'],
                            'disclosureLanguage' => $selected,
                        ],
                        'disclosurePlacements' => $preparedPlacements,
                    ],
                ];
                foreach ($recordScripts as $scriptUrl => $_used) {
                    $scriptUrls[$scriptUrl] = true;
                }
            }
        }

        if ($records === []) {
            return null;
        }
        return [
            'payload' => ['site' => $site->origin, 'page' => $urls[0], 'contentRecords' => $records],
            'scripts' => array_keys($scriptUrls),
        ];
    }

    private function resolveLanguages(stdClass $configuration, stdClass $templates): array
    {
        $sourceSlots = Decode::requireObject($configuration->slots ?? null, 'slots');
        $resolved = [];
        foreach (array_keys(get_object_vars($sourceSlots)) as $slot) {
            $languages = Decode::requireObject($sourceSlots->{$slot}, 'slot.' . $slot);
            foreach (get_object_vars($languages) as $tag => $raw) {
                $slotValue = Decode::requireObject($raw, 'slot value');
                if (isset($slotValue->custom)) {
                    $text = Decode::requireString($slotValue->custom, 'custom', true);
                    if (trim($text) === '') {
                        continue;
                    }
                } else {
                    $templateRef = Decode::requireString($slotValue->templateRef ?? null, 'templateRef');
                    if (!isset($templates->{$templateRef})) {
                        continue;
                    }
                    $template = Decode::requireObject($templates->{$templateRef}, 'template');
                    $texts = Decode::requireObject($template->texts ?? null, 'texts');
                    if (!isset($texts->{$tag}) || !is_string($texts->{$tag}) || trim($texts->{$tag}) === '') {
                        continue;
                    }
                    $text = $texts->{$tag};
                }
                $resolved[$tag][$slot] = trim($text);
            }
        }
        // A language is usable only with all required slots; another missing slot drops just the placements bound to it.
        return array_filter($resolved, static fn (array $slots): bool => isset(
            $slots['disclosure_acronym'],
            $slots['disclosure_label'],
            $slots['disclosure_message'],
        ));
    }

    private function resolvePlacement(
        stdClass $placement,
        array $slots,
        SiteIdentity $site,
        RendererScriptStore $store,
    ): ?array {
        $schema = Decode::requireObject($placement->schema ?? null, 'schema');
        $script = Decode::requireObject($placement->renderScript ?? null, 'renderScript');
        $fileName = Decode::requireString($script->fileName ?? null, 'fileName');
        $version = Decode::requireString($script->scriptReleaseVersion ?? null, 'scriptReleaseVersion');
        $scriptUrl = $store->publicUrl($site, $fileName, $version);
        if ($scriptUrl === null) {
            return null;
        }
        $rawParams = Decode::requireObject($placement->rawParams ?? null, 'rawParams');
        $bindings = Decode::requireObject($placement->slotBindings ?? null, 'slotBindings');
        // The source JSON is round-tripped without converting empty objects into arrays.
        $params = Decode::decodeBackendBody(JsonEncoder::encode($rawParams));
        foreach (get_object_vars($bindings) as $path => $slotValue) {
            $slot = Decode::requireString($slotValue, 'slot binding');
            if (!isset($slots[$slot]) || !$this->writeBinding($params, explode('.', $path), $slots[$slot])) {
                return null;
            }
        }
        return [
            'placement' => [
                'placementName' => Decode::requireString($placement->name ?? null, 'placement.name'),
                'placementConfigSchema' => [
                    'schemaName' => Decode::requireString($schema->schemaName ?? null, 'schemaName'),
                    'schemaVersion' => Decode::requireString($schema->schemaVersion ?? null, 'schemaVersion'),
                ],
                'params' => $params,
            ],
            'scriptUrl' => $scriptUrl,
        ];
    }

    private function writeBinding(stdClass|array &$node, array $segments, string $value): bool
    {
        $segment = array_shift($segments);
        if (!is_string($segment) || $segment === '' || preg_match('/^[a-zA-Z0-9_-]+$/D', $segment) !== 1) {
            return false;
        }
        if ($node instanceof stdClass) {
            if ($segments === []) {
                $node->{$segment} = $value;
                return true;
            }
            if (!property_exists($node, $segment)) {
                $node->{$segment} = new stdClass();
            }
            $child = $node->{$segment};
            if (!$child instanceof stdClass && !is_array($child)) {
                return false;
            }
            $result = $this->writeBinding($child, $segments, $value);
            if ($result) {
                $node->{$segment} = $child;
            }
            return $result;
        }
        if (!ctype_digit($segment) || !array_key_exists((int) $segment, $node)) {
            return false;
        }
        $index = (int) $segment;
        if ($segments === []) {
            $node[$index] = $value;
            return true;
        }
        $child = $node[$index];
        if (!$child instanceof stdClass && !is_array($child)) {
            return false;
        }
        $result = $this->writeBinding($child, $segments, $value);
        if ($result) {
            $node[$index] = $child;
        }
        return $result;
    }
}
