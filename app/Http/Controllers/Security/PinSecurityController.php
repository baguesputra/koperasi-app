<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Services\Security\PinSecurityService;
use App\Services\Security\SessionSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PinSecurityController extends Controller
{
    public function __construct(
        private PinSecurityService $pinService,
        private SessionSecurityService $sessionSecurity,
    ) {}

    /**
     * Setup PIN baru atau perbarui PIN pengguna.
     * ponytail: old_pin wajib bila sudah punya PIN; reset hanya via admin/percobaan habis.
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();

        $rules = [
            'pin' => ['required', 'string', 'size:6', 'regex:/^[0-9]{6}$/', 'confirmed', 'not_regex:/(.)\\1{5}/'],
        ];

        // Wajib verifikasi PIN lama bila sudah punya PIN — tanpa celah overwrite via sesi terbajak.
        if ($user->hasPin()) {
            $rules['old_pin'] = ['required', 'string', 'size:6'];
        }

        $request->validate($rules, [
            'pin.required' => 'PIN wajib diisi.',
            'pin.size' => 'PIN harus tepat 6 digit angka.',
            'pin.regex' => 'PIN hanya boleh berisi angka.',
            'pin.confirmed' => 'Konfirmasi PIN tidak cocok.',
            'pin.not_regex' => 'PIN terlalu lemah (6 digit sama).',
            'old_pin.required' => 'PIN lama wajib diisi.',
            'old_pin.size' => 'PIN lama harus 6 digit angka.',
        ]);

        if ($user->hasPin()) {
            if (! $this->pinService->checkPin((string) $request->old_pin, (string) $user->pin)) {
                return response()->json([
                    'status' => 'failed',
                    'message' => 'PIN lama tidak sesuai.',
                    'errors' => ['old_pin' => ['PIN lama tidak sesuai.']],
                ], 422);
            }
        }

        $this->pinService->setupPin($user, $request->pin);
        $this->sessionSecurity->bukaKunciLayar($request);

        return response()->json([
            'status' => 'success',
            'message' => 'PIN keamanan berhasil disimpan.',
        ]);
    }

    /**
     * Sinkronisasi kunci layar (Screen Lock) ke sesi server.
     */
    public function lock(Request $request): JsonResponse
    {
        $locked = $this->sessionSecurity->kunciLayar($request, $request->user());

        return response()->json([
            'status' => 'locked',
            'locked' => $locked,
        ]);
    }

    /**
     * Verifikasi PIN untuk membuka Screen Lock.
     */
    public function verifyUnlock(Request $request): JsonResponse
    {
        $request->validate([
            'pin' => ['required', 'string', 'size:6', 'regex:/^[0-9]{6}$/'],
        ], [
            'pin.required' => 'Masukkan 6 digit PIN.',
            'pin.size' => 'PIN harus 6 digit angka.',
            'pin.regex' => 'PIN hanya boleh berisi angka.',
        ]);

        $user = $request->user();
        $result = $this->pinService->verify($user, $request->pin, $request);

        if ($result['valid']) {
            $this->sessionSecurity->bukaKunciLayar($request);

            return response()->json([
                'status' => 'success',
                'message' => 'Layar berhasil dibuka.',
            ]);
        }

        if ($result['locked_out']) {
            $sessionTerminated = (bool) ($result['session_terminated'] ?? false);

            if ($sessionTerminated && $request->hasSession()) {
                if (config('auth.mode') === 'sso') {
                    $request->session()->flash('error', $result['message']);
                    $request->session()->flash('title', 'Sesi Ditutup Demi Keamanan');
                } else {
                    $request->session()->flash('pin_error', $result['message']);
                }
            }

            return response()->json([
                'status' => 'locked_out',
                'message' => $result['message'],
                'session_terminated' => $sessionTerminated,
                'redirect' => $sessionTerminated ? $this->pinService->tujuanRedirectLockout() : null,
            ], 423);
        }

        return response()->json([
            'status' => 'failed',
            'message' => $result['message'],
            'remaining' => $result['remaining'],
        ], 422);
    }
}
