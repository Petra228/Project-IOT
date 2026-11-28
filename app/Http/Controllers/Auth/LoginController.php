<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(Request $request): View
    {
        return view('auth.login', [
            'redirectTo' => $this->safeRedirectPath($request->query('redirect_to')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'redirect_to' => ['nullable', 'string', 'max:512'],
        ]);

        $throttleKey = Str::lower($validated['email']).'|'.$request->ip();
        $fromModal = $request->boolean('from_modal');

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withInput($request->only('email', 'remember', 'redirect_to'))
                ->withErrors(['email' => "Too many login attempts. Try again in {$seconds} seconds."])
                ->with('open_login', $fromModal);
        }

        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('email', 'remember', 'redirect_to'))
                ->withErrors(['email' => __('auth.failed')])
                ->with('open_login', $fromModal);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        $safeRedirect = $this->safeRedirectPath($validated['redirect_to'] ?? null);

        if ($safeRedirect !== null) {
            return redirect($safeRedirect);
        }

        return redirect()->intended(route('dashboard'));
    }

    private function safeRedirectPath(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        if (str_contains($path, "\n") || str_contains($path, "\r") || str_contains($path, '\\')) {
            return null;
        }

        return $path;
    }
}
