<?php

use App\Http\Middleware\BrowserPolicy;
use App\Http\Middleware\SetLanguage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->remove(HandleCors::class);
        $middleware->prepend(BrowserPolicy::class);
        $middleware->web(append: [SetLanguage::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->dontFlash(['input', 'key', 'code', 'phrase', 'contact', 'message']);
        $exceptions->report(function (Throwable $exception) {
            if ($exception instanceof QueryException || request()->is('api/*')) {
                // SQL bindings, query text and private API exceptions can include a pay package.
                Log::error('Request failed', ['exception' => $exception::class, 'line' => $exception->getLine(), 'file' => basename($exception->getFile())]);

                return false;
            }
        });
        $exceptions->respond(function (Response $response) {
            if (request()->is('api/*') && $response->getStatusCode() >= 500) {
                $response = response()->json(['code' => 'server_error'], $response->getStatusCode());
            }

            return BrowserPolicy::protect(request(), $response);
        });
    })->create();
