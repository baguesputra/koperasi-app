<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class PacuSinkronGate
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * Jalankan sinkron scheduler/queue setelah response dikirim ke browser agar tidak memblokir request user.
     */
    public function terminate(Request $request, Response $response): void
    {
        if (! config('services.gate.web_runner_enabled', true)) {
            return;
        }

        if (app()->runningInConsole() || app()->runningUnitTests()) {
            return;
        }

        if (! $request->isMethod('GET') || $request->expectsJson() || $request->header('X-Inertia') || PHP_SAPI === 'cli-server') {
            return;
        }

        if ($request->is('security/pin/*', 'confirm-password')) {
            return;
        }

        try {
            if (! Cache::add('gate_tick_at', now()->timestamp, 60)) {
                return;
            }

            Artisan::call('schedule:run');
            Artisan::call('queue:work', ['--once' => true, '--sleep' => 0, '--tries' => 1]);
        } catch (\Throwable) {
        }
    }
}
