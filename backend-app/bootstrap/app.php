<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ResolveFarm;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Exceptions\ServiceUnavailableException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        // API pure : jamais de redirection vers une page de login, toujours un 401 JSON.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['farm' => ResolveFarm::class, 'role' => EnsureRole::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(fn (NotFoundHttpException $e, $request) => $request->is('api/*')
            ? response()->json(['message' => 'Ressource introuvable.'], 404) : null);
        $exceptions->render(fn (ServiceUnavailableException $e, $request) => response()->json(['message' => $e->getMessage(), 'reason' => $e->reason], 503));
    })
    ->create();
