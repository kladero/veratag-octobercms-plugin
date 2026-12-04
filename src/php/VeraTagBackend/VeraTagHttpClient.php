<?php

declare(strict_types=1);

namespace Kladero\VeraTag\VeraTagBackend;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Kladero\VeraTag\Bootstrap\GeneratedBuildConfig;
use Kladero\VeraTag\Domain\Errors\VeraTagError;

final readonly class VeraTagHttpClient
{
    public function send(VeraTagRequest $request): VeraTagResponse
    {
        $result = $this->sendRaw($request);
        if ($result->status < 200 || $result->status >= 300) {
            $status = $result->status >= 400 && $result->status <= 599 ? $result->status : 502;
            throw new VeraTagError('veratag_backend_http_error', $status, (new BackendErrorDescriber())->describe($result));
        }
        return $result;
    }

    public function sendRaw(VeraTagRequest $request): VeraTagResponse
    {
        $base = GeneratedBuildConfig::BACKEND_BASE_URL;
        if (
            !str_starts_with($request->url, $base . '/cms-integrations/') ||
            parse_url($request->url, PHP_URL_SCHEME) !== 'https' ||
            parse_url($request->url, PHP_URL_HOST) !== parse_url($base, PHP_URL_HOST)
        ) {
            throw new VeraTagError('veratag_untrusted_endpoint', 500, 'Remote endpoint is not permitted.');
        }
        if (!in_array($request->method, ['GET', 'PUT', 'PATCH', 'POST', 'DELETE'], true)) {
            throw new VeraTagError('veratag_invalid_http_method', 500, 'Unsupported remote operation.');
        }
        if ($request->apiKey === '') {
            throw new VeraTagError('veratag_missing_pull_api_key', 409, 'An API key is required.');
        }
        try {
            $client = Http::withToken($request->apiKey)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-Cms-Plugin-Channel-Type' => 'channel:type:cms:octobercms',
                    'X-Cms-Plugin-Version' => GeneratedBuildConfig::PLUGIN_VERSION,
                ])
                ->withoutRedirecting()->connectTimeout(7)->timeout(20);
            if ($request->json !== null) {
                $client = $client->asJson();
            }
            $response = $client->send($request->method, $request->url, $request->json !== null ? ['json' => $request->json] : []);
        } catch (ConnectionException $exception) {
            throw new VeraTagError('veratag_backend_transport_error', 502, 'Unable to reach the vera[tag] service.', $exception);
        }
        $body = $response->body();
        if (strlen($body) > ($request->expectsScript ? 1048576 : 10485760)) {
            throw new VeraTagError('veratag_backend_response_too_large', 502, 'Remote response exceeds the allowed size.');
        }
        $result = new VeraTagResponse($response->status(), $body, $response->header('Content-Type', ''));
        if (
            $request->expectsScript && $result->status >= 200 && $result->status < 300 &&
            !str_contains(strtolower($result->contentType), 'javascript')
        ) {
            throw new VeraTagError('veratag_backend_invalid_renderer_type', 502, 'Renderer response has an unexpected media type.');
        }
        return $result;
    }

}
