<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Kladero\VeraTag\Http\AdminApiController;
use Kladero\VeraTag\Http\VerificationController;
use Kladero\VeraTag\Http\RendererController;
use Kladero\VeraTag\Synchronization\Push\PushReceiver;

Route::get('/.well-known/veratag-verify-{token}.txt', static function (string $token) {
    return (new VerificationController())->serve($token);
})->where('token', '[a-zA-Z0-9_-]{1,200}');

Route::post('/veratag/v1/push-api/receive', static function (Request $request) {
    return (new PushReceiver())->receiveHttp($request);
});

Route::match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], '/veratag/v1/admin/{path}', static function (Request $request, string $path) {
    return (new AdminApiController())->dispatch($request, $path);
})->where('path', '[a-zA-Z0-9_/?=&%.\\-]+')
    // The administrator API needs the session (backend login and CSRF token); the public routes stay stateless.
    ->middleware(Config::get('backend.middleware_group', 'web'));

Route::get('/veratag/v1/renderer/{siteKey}/{fileName}', static function (Request $request, string $siteKey, string $fileName) {
    return (new RendererController())->serve($request, $siteKey, $fileName);
})->where(['siteKey' => '[a-f0-9]{64}', 'fileName' => '[a-zA-Z0-9._-]+\.js']);
