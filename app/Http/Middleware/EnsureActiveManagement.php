<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveManagement
{
    /** Memutus sesi pengelola yang data karyawannya sudah dinonaktifkan. */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isDeactivatedManagement()) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('error', 'Akun Anda tidak aktif. Silakan hubungi HR.');
    }
}
