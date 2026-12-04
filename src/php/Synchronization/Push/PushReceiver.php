<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Synchronization\Push;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Db;
use Kladero\VeraTag\Domain\Decoding\JsonBoundaryDecoder as Decode;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\SiteIdentity;
use Kladero\VeraTag\Http\ErrorResponseWriter;
use Kladero\VeraTag\Settings\GlobalSettingsRepository;
use Kladero\VeraTag\Synchronization\Render\RenderScriptReconciler;

final readonly class PushReceiver
{
    public function receiveHttp(Request $request): JsonResponse
    {
        try {
            $site = SiteIdentity::current();
            $state = (new GlobalSettingsRepository())->read($site);
            (new PushBearerGuard())->authorize($state, (string) $request->header('Authorization', ''));
            $body = Decode::decodeRequestBody($request->getContent());
            if (!isset($body->instruction) || !is_string($body->instruction) || !isset($body->data) || !is_object($body->data)) {
                throw new VeraTagError('veratag_push_api_invalid_payload', 400, 'Push payload must contain string instruction and object data.');
            }
            $instruction = trim(Decode::requireString($body->instruction, 'instruction', true));
            if ($instruction === '') {
                throw new VeraTagError('veratag_push_api_invalid_instruction', 400, 'Push instruction is required.');
            }
            $reference = $body->data->contentId ?? $body->data->configurationRef ??
                $body->data->placementRef ?? $body->data->textTemplateRef ??
                $body->data->channelPublicId ?? null;
            if (
                $reference === null && $instruction === 'WEB_CONTENT_UPSERT' &&
                isset($body->data->content) && is_object($body->data->content)
            ) {
                $reference = $body->data->content->contentId ?? null;
            }
            if ($reference !== null) {
                $reference = Decode::requireString($reference, 'reference');
            }
            try {
                // Channel deletion clears local state and is deliberately outside a transaction.
                $ref = $instruction === 'CHANNEL_DELETE'
                    ? (new PushDispatcher())->apply($site, $instruction, $body->data)
                    : Db::transaction(static fn (): ?string =>
                        (new PushDispatcher())->apply($site, $instruction, $body->data));
                if ($instruction !== 'CHANNEL_DELETE') {
                    // Downloads have their own per-file status; a failed file does not roll back a valid push.
                    (new RenderScriptReconciler())->reconcile($site);
                }
                $this->recordReceipt($site, $instruction, $ref, true, null);
                return response()->json(['ok' => true, 'instruction' => $instruction, 'ref' => $ref]);
            } catch (VeraTagError $error) {
                $this->recordReceipt($site, $instruction, $reference, false, $error->publicMessage());
                return response()->json([
                    'ok' => false, 'instruction' => $instruction, 'ref' => $reference,
                    'message' => $error->publicMessage(),
                ], $error->httpStatus());
            }
        } catch (VeraTagError $error) {
            return (new ErrorResponseWriter())->json($error);
        }
    }

    private function recordReceipt(
        SiteIdentity $site,
        string $instruction,
        ?string $reference,
        bool $success,
        ?string $errorMessage,
    ): void {
        (new PushHistoryRepository())->record($site, $instruction, $reference, $success, $errorMessage);
        $repository = new GlobalSettingsRepository();
        $state = $repository->read($site);
        $state->lastPushAt = gmdate('c');
        $repository->write($site, $state);
    }
}
