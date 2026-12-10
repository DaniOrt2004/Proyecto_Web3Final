<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use App\Http\Middleware\RequireActiveAccount;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['active.account' => RequireActiveAccount::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Tu sesión expiró. Inicia sesión nuevamente.'], 401);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->expectsJson() || $exception->getMessage() !== '') {
                return null;
            }

            $message = match ($exception->getStatusCode()) {
                403 => 'No tienes permiso para realizar esta acción.',
                404 => 'No se encontró el recurso solicitado.',
                419 => 'La sesión expiró. Recarga la página e inténtalo nuevamente.',
                429 => 'Demasiadas solicitudes. Espera un momento e inténtalo nuevamente.',
                default => null,
            };

            return $message ? response()->json(['message' => $message], $exception->getStatusCode()) : null;
        });
    })->create();
