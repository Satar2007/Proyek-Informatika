<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\SecurityHeaders;
use App\Support\SecurityEvent;
use App\Support\SecurityEventLogger;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(SecurityHeaders::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
        ]);

        // Endpoint webhook eksternal Midtrans tidak memiliki CSRF token.
        // Validasi keaslian dilakukan melalui signature_key Midtrans.
        $middleware->preventRequestForgery(except: [
            'midtrans/notification',
        ]);

        $middleware->redirectUsersTo(function (Request $request) {
            return match ($request->user()?->role) {
                'admin' => '/admin/dashboard',
                'owner' => '/owner/dashboard',
                default => '/kasir',
            };
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, \Throwable $exception, Request $request): Response {
            // Exception responses only: explicit payment/JSA responses have their own events.
            $event = match ($response->getStatusCode()) {
                403 => SecurityEvent::AccessDenied,
                419 => SecurityEvent::CsrfRejected,
                429 => SecurityEvent::RateLimited,
                default => null,
            };
            if ($event !== null) {
                SecurityEventLogger::recordAuthenticated($event, $request);
            }

            return SecurityHeaders::apply($request, $response);
        });
    })->create();