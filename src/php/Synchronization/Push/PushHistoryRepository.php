<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Push;

use Db;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\SiteIdentity;

final readonly class PushHistoryRepository
{
    public function record(SiteIdentity $site, string $instruction, ?string $ref, bool $ok, ?string $message): void
    {
        Db::table('kladero_veratag_push_received_log')->insert([
            'site_key' => $site->key(), 'received_at' => gmdate('Y-m-d H:i:s'),
            'instruction' => $instruction, 'reference' => $ref,
            'applied_successfully' => $ok, 'error_message' => $message,
        ]);
    }

    public function page(SiteIdentity $site, int $pageNumber, int $pageSize): array
    {
        $pageNumber = Decode::requireInteger($pageNumber, 'pageNumber', 1, 100000);
        $pageSize = Decode::requireInteger($pageSize, 'pageSize', 1, 100);
        $query = Db::table('kladero_veratag_push_received_log')->where('site_key', $site->key());
        $count = $query->count();
        $rows = $query->orderByDesc('received_at')->orderByDesc('id')
            ->offset(($pageNumber - 1) * $pageSize)->limit($pageSize)->get();
        $entries = [];
        foreach ($rows as $row) {
            $entries[] = [
                'id' => $row->id, 'receivedAt' => $row->received_at,
                'instruction' => $row->instruction, 'ref' => $row->reference,
                'appliedSuccessfully' => (bool) $row->applied_successfully,
                'errorMessage' => $row->error_message,
            ];
        }
        $pages = (int) ceil($count / $pageSize);
        return [
            'content' => $entries, 'totalPages' => $pages, 'totalElements' => $count,
            'pageNumber' => $pageNumber - 1, 'pageSize' => $pageSize,
            'first' => $pageNumber === 1, 'last' => $pageNumber >= $pages,
            'numberOfElements' => count($entries), 'empty' => $entries === [],
        ];
    }
}
