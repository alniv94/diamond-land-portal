<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OwnerSession;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\RequirePrivacyAcceptance;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth:owner', 'password.changed', 'privacy']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [OwnerSession::class, HandleInertiaRequests::class]);
        $middleware->alias(['password.changed' => RequirePasswordChange::class, 'privacy' => RequirePrivacyAcceptance::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();
            if (! $request->expectsJson() && in_array($status, [403, 404, 419, 429, 500, 503], true) && ! app()->runningUnitTests()) {
                return Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
