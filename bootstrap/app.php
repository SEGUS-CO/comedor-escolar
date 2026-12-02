<?php

use App\Http\Middleware\ResetDatabaseContext;
use App\Http\Middleware\SetCurrentSchool;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Order: clear the database context, (session, auth...), pick the school, then the language.
        $middleware->web(prepend: [ResetDatabaseContext::class], append: [SetCurrentSchool::class, SetLocale::class]);
        $middleware->validateCsrfTokens(except: ['webhooks/*']);   // signed by the gateway instead
        // Route model binding queries tables under RLS: the school context must be set BEFORE it.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetCurrentSchool::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
