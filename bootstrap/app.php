<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
         // Render terminates HTTPS at its proxy, so trust it to get correct https URLs
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        // WebRTC signaling data (SDP offers/answers and ICE candidates) must reach the
        // other browser byte-for-byte. Laravel normally trims every input string, which
        // removes the final "\r\n" of the SDP, and Chrome then rejects the last line
        // ("Failed to parse SessionDescription ... Invalid SDP line").
        $isCallSignal = fn (Request $request) => $request->is('ajax/calls/*/signal');

        $middleware->trimStrings(except: [$isCallSignal]);
        $middleware->convertEmptyStringsToNull(except: [$isCallSignal]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();