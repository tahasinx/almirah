<?php

use App\Http\Middleware\ApiAuth;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Prepare;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::middleware([ApiAuth::class])->group(base_path('routes/drive-api.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [Prepare::class, HandleInertiaRequests::class]);
        $middleware->authenticateSessions();
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
        $middleware->redirectUsersTo('/drive');

        // Uploads arrive as the plain body, which the limit for forms does not concern.
        $middleware->remove(ValidatePostSize::class);
        $api = fn (Request $request) => $request->is('drive/*', 'upload/*');
        TrimStrings::skipWhen($api);
        ConvertEmptyStringsToNull::skipWhen($api);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('drive/*', 'upload/*') || ($request->expectsJson() && ! $request->inertia()));

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if ($request->is('drive/*', 'upload/*')) {
                if (str_contains((string) $response->getContent(), '"errors"')) {
                    return $response;
                }
                $message = $e instanceof HttpExceptionInterface && $e->getMessage() !== '' ? $e->getMessage() : (Response::$statusTexts[$status] ?? 'Error');

                return response()->json(['error' => ['code' => $status, 'message' => $message, 'errors' => [['domain' => 'global', 'reason' => $status === 404 ? 'notFound' : 'backendError', 'message' => $message]]]], $status);
            }
            if ($status === 419) {
                return back()->with('notice', __('The page was open for too long. Please try again.'));
            }
            if (! $request->expectsJson() && ! $e instanceof ValidationException && (in_array($status, [403, 404, 429], true) || ($status >= 500 && ! app()->hasDebugModeEnabled()))) {
                return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
