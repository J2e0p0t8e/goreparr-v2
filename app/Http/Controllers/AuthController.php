<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->get('goreparr_authenticated') === true) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $expected = (string) config('goreparr.admin_access_password', '');

        if ($expected === '') {
            return back()->withErrors([
                'password' => 'Accès temporairement indisponible : mot de passe administrateur non configuré.',
            ]);
        }

        if (!hash_equals($expected, $validated['password'])) {
            return back()->withErrors([
                'password' => 'Mot de passe incorrect.',
            ])->onlyInput();
        }

        $request->session()->regenerate();
        $request->session()->put('goreparr_authenticated', true);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('goreparr_authenticated');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Session fermée.');
    }
}
