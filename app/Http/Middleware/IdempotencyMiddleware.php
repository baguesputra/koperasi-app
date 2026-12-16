<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('idempotency.enabled')) {
            return $next($request);
        }

        $headerName = config('idempotency.header_name', 'Idempotency-Key');
        $key = $request->header($headerName) ?? $request->header('X-'.$headerName);

        if (! $key) {
            return $next($request);
        }

        if (! Str::isUuid($key)) {
            return response()->json([
                'message' => 'Invalid Idempotency-Key format (must be UUID)',
            ], 400);
        }

        $userId = auth()->id() ?? 0;
        $endpoint = $request->route()?->getName() ?? $request->path();

        if ($replay = $this->ambilReplay($key, $userId, $endpoint)) {
            return $replay;
        }

        $lock = Cache::lock("idempotency:{$userId}:{$key}", 30);

        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            return response()->json([
                'message' => 'Permintaan dengan Idempotency-Key yang sama sedang diproses.',
            ], 409);
        }

        try {
            if ($replay = $this->ambilReplay($key, $userId, $endpoint)) {
                return $replay;
            }

            $response = $next($request);

            $statusCode = $response->getStatusCode();
            $cachedStatusCodes = config('idempotency.cached_status_codes', [200, 201, 422]);
            $content = $response->getContent();

            if (
                in_array($statusCode, $cachedStatusCodes, true)
                && is_string($content)
                && $content !== ''
                && json_validate($content)
            ) {
                DB::table('idempotency_keys')->upsert(
                    [
                        'key' => $key,
                        'user_id' => $userId,
                        'response' => $content,
                        'status_code' => $statusCode,
                        'endpoint' => $endpoint,
                        'expires_at' => now()->addHours(config('idempotency.ttl', 24)),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    ['key', 'user_id'],
                    ['response', 'status_code', 'endpoint', 'expires_at', 'updated_at']
                );
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function ambilReplay(string $key, int $userId, string $endpoint): ?Response
    {
        $cached = DB::table('idempotency_keys')
            ->where('key', $key)
            ->where('user_id', $userId)
            ->first();

        if (! $cached || $cached->expires_at <= now()) {
            return null;
        }

        if ($cached->endpoint !== $endpoint) {
            return response()->json([
                'message' => 'Idempotency-Key sudah digunakan untuk endpoint lain.',
            ], 422);
        }

        return response($cached->response, $cached->status_code)
            ->header('Content-Type', 'application/json')
            ->header('X-Idempotency-Replay', 'true');
    }
}
