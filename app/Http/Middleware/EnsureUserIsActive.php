<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(401, 'Akun Anda sudah dinonaktifkan.');
            }

            return redirect()
                ->route('login')
                ->withErrors([
                    'nama_pengguna' => 'Akun Anda sudah dinonaktifkan.',
                ]);
        }

        return $next($request);
    }
}
