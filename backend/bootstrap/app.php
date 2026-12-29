<?php

use App\Http\Middleware\RequestContext;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        api: __DIR__.'/../routes/api.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $error, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            if ($error instanceof ValidationException) {
                return ApiResponse::error('VALIDATION_FAILED', 'Please correct the indicated fields.', 422, $error->errors());
            }
            if ($error instanceof AuthenticationException) {
                return ApiResponse::error('UNAUTHENTICATED', 'Sign in is required.', 401);
            }
            if ($error instanceof AuthorizationException) {
                return ApiResponse::error('FORBIDDEN', 'Access is not permitted.', 403);
            }
            $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
            $code = match ($status) {
                404 => 'NOT_FOUND', 405 => 'METHOD_NOT_ALLOWED', 409 => 'CONFLICT', 419 => 'SESSION_EXPIRED', 429 => 'TOO_MANY_REQUESTS',
                default => 'REQUEST_FAILED',
            };

            $message = $error instanceof ConflictHttpException
                ? $error->getMessage() : 'The request could not be completed.';

            return ApiResponse::error($code, $message, $status);
        });
        $exceptions->report(function (Throwable $error) {
            // Avoid logging raw messages, SQL bindings, credentials or user input.
            Log::error('Request failed.', ['exception_type' => get_class($error)]);

            return false;
        });
    })->create();
