<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Database;

use DateTimeImmutable;
use Db;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\Serialization\JsonEncoder;
use Kladero\VeraTag\Domain\PageUrl;
use Kladero\VeraTag\Domain\SiteIdentity;
use stdClass;
use Throwable;

final readonly class DisclosureRepository
{
    private const RESOURCES = ['configurations', 'placements', 'text_templates'];
    private const SITE_TABLES = [
        'content_item_issues', 'content_overview', 'content_items', 'pages',
        'configurations', 'placements', 'text_templates', 'render_scripts',
        'render_script_fetch_statuses', 'push_received_log', 'batches',
    ];

    public function findLatestForSite(SiteIdentity $site): ?stdClass
    {
        $row = Db::table('kladero_veratag_batches')->where('site_key', $site->key())
            ->orderByDesc('id')->first();
        if ($row === null) {
            return null;
        }
        if (!is_string($row->snapshot_json)) {
            throw new VeraTagError('veratag_invalid_snapshot', 500, 'Stored snapshot data is invalid.');
        }
        return Decode::decodeBackendBody($row->snapshot_json);
    }

    public function replaceSnapshot(SiteIdentity $site, stdClass $snapshot): int
    {
        $details = Decode::requireObject($snapshot->channelDetails ?? null, 'channelDetails');
        Decode::requireString($details->displayName ?? null, 'channelDetails.displayName');
        $pages = Decode::requireList($snapshot->pages ?? null, 'pages');
        foreach (self::RESOURCES as $name) {
            Decode::requireObject($snapshot->{$name === 'text_templates' ? 'textTemplates' : $name} ?? null, $name);
        }
        try {
            return Db::transaction(function () use ($site, $snapshot, $pages): int {
                $this->clearData($site);
                $batch = Db::table('kladero_veratag_batches')->insertGetId([
                    'site_key' => $site->key(),
                    'retrieved_at' => gmdate('Y-m-d H:i:s'),
                    'snapshot_json' => JsonEncoder::encode($snapshot),
                ]);
                if (!is_int($batch)) {
                    throw new VeraTagError('veratag_invalid_batch_id', 500, 'A batch identifier was not returned.');
                }
                foreach (self::RESOURCES as $resource) {
                    $property = $resource === 'text_templates' ? 'textTemplates' : $resource;
                    $entries = Decode::requireObject($snapshot->{$property}, $property);
                    foreach (get_object_vars($entries) as $ref => $value) {
                        Decode::requireObject($value, $property . '.' . $ref);
                        Db::table('kladero_veratag_' . $resource)->insert([
                            'site_key' => $site->key(), 'reference' => $ref,
                            'payload_json' => JsonEncoder::encode($value),
                        ]);
                    }
                }
                foreach ($pages as $pageIndex => $pageValue) {
                    $page = Decode::requireObject($pageValue, 'pages[]');
                    $pageUrl = Decode::requireString($page->pageUrl ?? null, 'pageUrl');
                    if (!PageUrl::isValid($pageUrl)) {
                        throw new VeraTagError('veratag_invalid_page_url', 422, 'Snapshot contains an invalid page URL.');
                    }
                    $pageId = Db::table('kladero_veratag_pages')->insertGetId([
                        'site_key' => $site->key(), 'batch_id' => $batch,
                        'page_url' => $pageUrl, 'payload_json' => JsonEncoder::encode($page),
                    ]);
                    if (!is_int($pageId)) {
                        throw new VeraTagError('veratag_invalid_page_id', 500, 'A page identifier was not returned.');
                    }
                    foreach (Decode::requireList($page->content ?? null, 'page.content') as $content) {
                        $item = Decode::requireObject($content, 'page.content[]');
                        $id = Decode::requireString($item->contentId ?? null, 'contentId');
                        $contentType = Decode::requireString($item->contentType ?? null, 'contentType');
                        $disclosureType = Decode::nullableString($item->disclosureType ?? null, 'disclosureType');
                        $isDisclosed = $item->shouldBeDisclosed ?? null;
                        if ($isDisclosed !== null) {
                            Decode::requireBool($isDisclosed, 'shouldBeDisclosed');
                        }
                        $rowId = Db::table('kladero_veratag_content_items')->insertGetId([
                            'site_key' => $site->key(), 'page_id' => $pageId, 'content_id' => $id,
                            'content_type' => $contentType, 'disclosure_type' => $disclosureType,
                            'is_disclosed' => $isDisclosed, 'payload_json' => JsonEncoder::encode($item),
                        ]);
                        if (!is_int($rowId)) {
                            throw new VeraTagError('veratag_invalid_content_id', 500, 'A content identifier was not returned.');
                        }
                        foreach (Decode::requireList($item->issues ?? null, 'content.issues') as $issue) {
                            $issue = Decode::requireObject($issue, 'issue');
                            Db::table('kladero_veratag_content_item_issues')->insert([
                                'site_key' => $site->key(), 'content_item_id' => $rowId,
                                'impact' => Decode::requireString($issue->impact ?? null, 'impact'),
                                'payload_json' => JsonEncoder::encode($issue),
                            ]);
                        }
                        Db::table('kladero_veratag_content_overview')->insert([
                            'site_key' => $site->key(), 'content_item_id' => $rowId,
                            'page_url' => $pageUrl, 'content_type' => $contentType,
                            'disclosure_type' => $disclosureType, 'is_disclosed' => $isDisclosed,
                            'payload_json' => JsonEncoder::encode($item),
                        ]);
                    }
                }
                return $batch;
            });
        } catch (Throwable $exception) {
            throw new VeraTagError('veratag_snapshot_persistence_failed', 500, 'Could not save the disclosure snapshot.', $exception);
        }
    }

    private function clearData(SiteIdentity $site): void
    {
        foreach (['content_item_issues', 'content_overview', 'content_items', 'pages', ...self::RESOURCES, 'batches'] as $resource) {
            Db::table('kladero_veratag_' . $resource)->where('site_key', $site->key())->delete();
        }
    }

    public function clearSite(SiteIdentity $site): void
    {
        Db::transaction(function () use ($site): void {
            foreach (self::SITE_TABLES as $resource) {
                Db::table('kladero_veratag_' . $resource)->where('site_key', $site->key())->delete();
            }
        });
    }

    public function countForSite(SiteIdentity $site): int
    {
        return Db::table('kladero_veratag_content_items')->where('site_key', $site->key())->count();
    }

    public function pageUrls(SiteIdentity $site): array
    {
        $rows = Db::table('kladero_veratag_content_overview')->where('site_key', $site->key())
            ->select('page_url')->get()->all();
        $counts = [];
        foreach ($rows as $row) {
            $url = Decode::requireString($row->page_url, 'page_url');
            $counts[$url] = ($counts[$url] ?? 0) + 1;
        }
        ksort($counts);
        $result = [];
        foreach ($counts as $url => $count) {
            $result[] = ['pageUrl' => $url, 'contentCount' => $count];
        }
        return $result;
    }

    public function contentOverview(SiteIdentity $site, array $query): array
    {
        $pageNumber = self::boundedQuery($query['pageNumber'] ?? '1', 1, 100000);
        $pageSize = self::boundedQuery($query['pageSize'] ?? '15', 1, 100);
        $builder = Db::table('kladero_veratag_content_overview')->where('site_key', $site->key());
        $search = $query['searchText'] ?? '';
        if (!is_string($search)) {
            throw new VeraTagError('veratag_invalid_filter', 400, 'Invalid search text.');
        }
        if ($search !== '') {
            $builder->where('payload_json', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
        }
        foreach (['contentType' => 'content_type', 'disclosureType' => 'disclosure_type', 'pageUrl' => 'page_url'] as $input => $column) {
            $values = $query[$input] ?? [];
            if (!is_array($values)) {
                $values = [$values];
            }
            foreach ($values as $value) {
                Decode::requireString($value, $input);
            }
            if ($values !== []) {
                $builder->whereIn($column, $values);
            }
        }
        $impacts = $query['issueImpact'] ?? [];
        if (!is_array($impacts)) {
            $impacts = [$impacts];
        }
        foreach ($impacts as $impact) {
            Decode::requireString($impact, 'issueImpact');
        }
        if ($impacts !== []) {
            $matchingContentIds = Db::table('kladero_veratag_content_item_issues')
                ->where('site_key', $site->key())->whereIn('impact', $impacts)
                ->select('content_item_id');
            $builder->whereIn('content_item_id', $matchingContentIds);
        }
        $disclosed = $query['isDisclosed'] ?? null;
        if ($disclosed !== null) {
            $disclosed = Decode::requireEnum($disclosed, 'isDisclosed', ['true', 'false']);
            $builder->where('is_disclosed', $disclosed === 'true');
        }
        $total = $builder->count();
        $sort = $query['sortBy'] ?? 'ADDED_ORDER';
        $column = match ($sort) {
            'ADDED_ORDER' => 'id', 'CONTENT_TYPE' => 'content_type',
            'DISCLOSURE_TYPE' => 'disclosure_type', 'PAGE_URL' => 'page_url',
            default => throw new VeraTagError('veratag_invalid_sort', 400, 'Unsupported content sort.'),
        };
        $direction = Decode::requireEnum($query['sortDir'] ?? 'desc', 'sortDir', ['asc', 'desc']);
        $rows = $builder->orderBy($column, $direction)->orderBy('id', $direction)
            ->offset(($pageNumber - 1) * $pageSize)->limit($pageSize)->get();
        $entries = [];
        foreach ($rows as $row) {
            $item = Decode::decodeBackendBody(Decode::requireString($row->payload_json, 'payload_json'));
            $configurationRef = Decode::nullableString($item->configurationRef ?? null, 'configurationRef');
            $entries[] = [
                'id' => Decode::requireString($item->contentId ?? null, 'contentId'),
                'pageUrl' => Decode::requireString($row->page_url, 'page_url'),
                'contentType' => Decode::requireString($item->contentType ?? null, 'contentType'),
                'contentHtmlTag' => Decode::requireString($item->contentHtmlTag ?? null, 'contentHtmlTag', true),
                'contentDisplay' => $item->contentDisplay ?? null,
                'disclosureType' => $item->disclosureType ?? null,
                'configurationRef' => $configurationRef,
                'configurationName' => $this->configurationName($site, $configurationRef),
                'isDisclosed' => $item->shouldBeDisclosed ?? null,
                'issues' => Decode::requireList($item->issues ?? null, 'issues'),
            ];
        }
        $pages = (int) ceil($total / $pageSize);
        return [
            'content' => $entries, 'totalPages' => $pages, 'totalElements' => $total,
            'pageNumber' => $pageNumber - 1, 'pageSize' => $pageSize,
            'first' => $pageNumber === 1, 'last' => $pageNumber >= $pages,
            'numberOfElements' => count($entries), 'empty' => $entries === [],
        ];
    }

    private function configurationName(SiteIdentity $site, ?string $ref): ?string
    {
        if ($ref === null) {
            return null;
        }
        $row = Db::table('kladero_veratag_configurations')->where('site_key', $site->key())
            ->where('reference', $ref)->first();
        if ($row === null) {
            return null;
        }
        $entry = Decode::decodeBackendBody(Decode::requireString($row->payload_json, 'configuration'));
        return Decode::requireString($entry->name ?? null, 'configuration.name');
    }

    private static function boundedQuery(string|int $value, int $min, int $max): int
    {
        $encoded = (string) $value;
        if (!preg_match('/^[0-9]{1,6}$/D', $encoded)) {
            throw new VeraTagError('veratag_invalid_pagination', 400, 'Invalid pagination value.');
        }
        $number = (int) $encoded;
        if ($number < $min || $number > $max) {
            throw new VeraTagError('veratag_invalid_pagination', 400, 'Pagination value is outside allowed bounds.');
        }
        return $number;
    }
}
