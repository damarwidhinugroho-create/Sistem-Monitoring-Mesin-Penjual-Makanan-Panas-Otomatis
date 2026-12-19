<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class OperatorSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('operator');

        if ($guard->check()) {
            $timeoutMinutes = max(1, (int) env('SESSION_INACTIVITY_TIMEOUT', 10));
            $lastActivity = $request->session()->get('operator_last_activity');
            $now = now()->timestamp;

            if ($lastActivity !== null && $now - (int) $lastActivity >= $timeoutMinutes * 60) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with(
                    'status',
                    'Anda telah logout otomatis karena tidak ada aktivitas selama 10 menit.'
                );
            }

            $request->session()->put('operator_last_activity', $now);
        }

        $response = $next($request);

        return $response
            ->header('Cache-Control', 'no-store, private');
    }
}
