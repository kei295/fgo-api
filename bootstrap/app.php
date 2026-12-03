<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Railway（およびVercelのrewrite）の手前のプロキシでHTTPSが終端されるため、
        // X-Forwarded-* ヘッダーを信頼して https / 元のホストを正しく認識させる
        $middleware->trustProxies(at: '*');
        // 本APIにはweb用のlogin画面が存在しないため、未認証時にredirect()->route('login')へ
        // 飛ばそうとして例外になるのを防ぎ、常にJSONで401を返す
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
