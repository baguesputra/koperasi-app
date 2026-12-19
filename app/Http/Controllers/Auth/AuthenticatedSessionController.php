<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Security\SessionSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'status' => session('status'),
            'pinError' => session('pin_error'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        if (config('auth.mode') === 'sso') {
            return redirect()->route('sso.redirect');
        }

        $request->authenticate();

        if (auth()->user()?->status === 'nonaktif') {
            Auth::logout();

            throw ValidationException::withMessages([
                'no_karyawan' => __('Akun Anda dinonaktifkan. Silakan hubungi pengurus koperasi.'),
            ]);
        }

        $request->session()->regenerate();
        app(SessionSecurityService::class)->ikatKonteks($request, $request->user());

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    // public function destroy(Request $request): RedirectResponse
    // {
    //     Auth::guard('web')->logout();

    //     $request->session()->invalidate();

    //     $request->session()->regenerateToken();

    //     return redirect('/login');
    // }

    public function destroy(Request $request): SymfonyResponse
    {
        if (Auth::user()?->sso_id) {
            return app(SsoController::class)->logout();
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (config('auth.mode') === 'sso') {
            return Inertia::location(config('services.gate.base_url', 'https://gate.appdutamall.com').'/dashboard');
        }

        return redirect()->route('login');
    }
}
