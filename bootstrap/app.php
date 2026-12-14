<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use App\Http\Middleware\RequireActiveAccount;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // SDP is an opaque protocol string. Keep its CRLF terminators and any
        // leading/trailing bytes intact through Laravel's global TrimStrings.
        $middleware->trimStrings(except: ['contenido.sdp']);
        $middleware->alias(['active.account' => RequireActiveAccount::class]);
        // The optional LAN HTTPS development proxy runs on this machine and
        // forwards requests to Laravel through loopback only.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Tu sesión expiró. Inicia sesión nuevamente.'], 401);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            $detail = trim($exception->getMessage());
            $message = match ($exception->getStatusCode()) {
                403 => $detail !== '' && ! in_array(strtolower($detail), ['forbidden', 'access denied'], true)
                    ? $detail : 'No tienes permiso para realizar esta acción.',
                404 => 'No se encontró el recurso solicitado.',
                419 => 'La sesión venció o el token de seguridad ya no coincide. Vuelve a enviar la operación desde la página actual.',
                429 => 'La plataforma recibió varias solicitudes seguidas. Espera un momento e inténtalo nuevamente.',
                default => null,
            };

            return $message
                ? response()->json(['message' => $message], $exception->getStatusCode(), $exception->getHeaders())
                : null;
        });

        $exceptions->render(function (QueryException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'No se pudo consultar la información en este momento. El error quedó registrado; inténtalo nuevamente.',
            ], 503);
        });
    })->create();
