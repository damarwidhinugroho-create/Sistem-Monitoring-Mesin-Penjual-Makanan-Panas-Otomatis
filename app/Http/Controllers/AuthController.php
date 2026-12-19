<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        return Auth::guard('operator')->check()
            ? redirect()->route('dashboard')
            : view('pages.Login.login');
    }

    public function store(LoginRequest $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validated();

        if (! Auth::guard('operator')->attempt($credentials)) {
            return back()
                ->withErrors(['username' => 'Username atau password tidak sesuai.'])
                ->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('operator_last_activity', now()->timestamp);

        if ($request->ajax()) {
            return response()->json(['redirect' => route('dashboard')]);
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(): JsonResponse|RedirectResponse
    {
        Auth::guard('operator')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json(['redirect' => route('login')]);
        }

        return redirect()->route('login');
    }
}
