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
            ? $this->redirectForOperator()
            : view('pages.Login.login');
    }

    public function store(LoginRequest $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validated();
        $credentials['username'] = mb_strtolower(trim((string) $credentials['username']));

        if (! Auth::guard('operator')->attempt($credentials)) {
            return back()
                ->withErrors(['username' => 'Username atau password tidak sesuai.'])
                ->onlyInput('username');
        }

        $request->session()->regenerate();

        if ($request->ajax()) {
            return response()->json(['redirect' => $this->redirectForOperator()->getTargetUrl()]);
        }

        return Auth::guard('operator')->user()?->getAttribute('role') === 'simulation'
            ? redirect()->route('simulation.order')
            : redirect()->intended(route('dashboard'));
    }

    public function destroy(): RedirectResponse
    {
        Auth::guard('operator')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function redirectForOperator(): RedirectResponse
    {
        return Auth::guard('operator')->user()?->getAttribute('role') === 'simulation'
            ? redirect()->route('simulation.order')
            : redirect()->route('dashboard');
    }
}
