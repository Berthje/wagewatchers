<?php

use App\Http\Middleware\BrowserPolicy;
use App\Http\Middleware\SetLanguage;
use App\Support\Language;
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
            $request = request();
            $status = $response->getStatusCode();
            if ($request->is('api/*') && $status >= 500) {
                $response = response()->json(['code' => 'server_error'], $status);
            } elseif ($status >= 400 && ! $request->is('api/*') && ! $request->expectsJson()
                && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
                $locale = $request->segment(1);
                if (! in_array($locale, Language::SUPPORTED, true)) {
                    [$preferred, $excluded] = Language::candidates((string) $request->header('Accept-Language'));
                    $locale = $preferred ?? Language::fallback($request, $excluded);
                }
                app()->setLocale($locale);
                $response->setContent(view('gateway', compact('locale', 'status'))->render());
            }

            return BrowserPolicy::protect($request, $response);
        });
    })->create();
