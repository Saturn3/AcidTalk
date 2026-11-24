<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        // La SPA Blade usa i cookie di sessione anche sulle rotte /api (Sanctum stateful)
        $middleware->statefulApi();
        // Il server MCP si autentica solo con token Bearer: niente CSRF anche quando il client
        // invia un'intestazione Origin del dominio stesso (ispettori MCP, client nel browser).
        $middleware->validateCsrfTokens(except: ['api/mcp']);
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'presence' => \App\Http\Middleware\TrackPresence::class,
        ]);
        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        // I client MCP si aspettano WWW-Authenticate sul 401 per capire che serve un token Bearer
        $exceptions->render(fn (\Illuminate\Auth\AuthenticationException $e, $request) => $request->is('api/mcp')
            ? response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Token mancante o non valido: usa Authorization: Bearer <token personale>']], 401)
                ->header('WWW-Authenticate', 'Bearer realm="AcidTalk"')
            : null);
    })->create();
