<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Frontend;

use Closure;
use Illuminate\Http\Request;
use Kladero\VeraTag\Domain\Errors\VeraTagError;
use Kladero\VeraTag\Domain\Serialization\JsonEncoder;
use Kladero\VeraTag\Domain\SiteIdentity;
use Symfony\Component\HttpFoundation\Response;

final readonly class HtmlDisclosureInjectionMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (!$response instanceof Response) {
            throw new \LogicException('October returned an unsupported HTTP response type.');
        }
        if (
            $request->isMethod('GET') && $response->getStatusCode() === 200 &&
            str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html')
        ) {
            try {
                $resolved = (new DisclosurePayloadBuilder())->build(SiteIdentity::current(), $request);
                if ($resolved === null) {
                    return $response;
                }
                $html = $response->getContent();
                if (!is_string($html) || stripos($html, '</head>') === false || stripos($html, '</body>') === false) {
                    throw new VeraTagError('veratag_invalid_html_document', 500, 'The page cannot safely carry disclosures.');
                }
                if (str_contains($html, 'id="disclosure-data"')) {
                    return $response;
                }
                $json = JsonEncoder::encode($resolved['payload']);
                $head = '<script type="application/json" id="disclosure-data">' . $json . '</script>';
                $scripts = '';
                foreach ($resolved['scripts'] as $url) {
                    $scripts .= '<script defer src="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>';
                }
                $atHead = strripos($html, '</head>');
                if ($atHead === false) {
                    throw new VeraTagError('veratag_missing_html_head', 500, 'Page head could not be identified.');
                }
                $html = substr_replace($html, $head . '</head>', $atHead, strlen('</head>'));
                $atBody = strripos($html, '</body>');
                if ($atBody === false) {
                    throw new VeraTagError('veratag_missing_html_body', 500, 'Page body could not be identified.');
                }
                $response->setContent(substr_replace($html, $scripts . '</body>', $atBody, strlen('</body>')));
                $response->headers->remove('Content-Length');
            } catch (VeraTagError $error) {
                \Log::warning('vera[tag] frontend disclosure omitted', ['code' => $error->code()]);
            }
        }
        return $response;
    }
}
