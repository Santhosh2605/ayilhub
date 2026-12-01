<?php

use App\Http\Middleware\RelativeRedirects;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * ArchHub runs behind a reverse proxy (nginx on the internal network,
         * or the preview proxy). Without trusting it, Laravel reads the
         * scheme from its own connection and generates http:// links on an
         * https:// page — browsers then block the stylesheet and every form
         * POST as mixed content.
         *
         * Narrow TRUSTED_PROXIES to the proxy's address in production; '*' is
         * only safe when the app is unreachable except through that proxy.
         */
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES', '*'),
        );

        // Belt and braces: not every proxy sends X-Forwarded-Proto, so keep
        // same-host redirects relative and let the browser supply the scheme.
        $middleware->web(append: [
            \App\Http\Middleware\RelativeRedirects::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Guests hitting a protected page are redirected to the login screen
        // by the exception layer, which sits outside the middleware stack —
        // so that redirect needs relativising here too.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            $request->session()?->put('url.intended', $request->fullUrl());

            return RelativeRedirects::relativise(
                redirect()->to(route('login', [], false)),
                $request,
            );
        });
    })->create();
