<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tolak akses panel bagi user yang tidak lagi berhak.
 *
 * `canAccessPanel()` hanya diperiksa saat LOGIN. Kalau setelan marketing
 * dimatikan setelah ada user marketing yang sudah punya sesi, orang itu tetap
 * bisa memakai panel sampai sesinya habis. Middleware ini menutup celah itu
 * dengan memeriksa ulang di setiap request.
 */
class PastikanBolehMasukPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user !== null && method_exists($user, 'bolehMasukPanel') && ! $user->bolehMasukPanel()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->to('/app/login')
                ->with('status', 'Akun Anda tidak memiliki akses ke panel.');
        }

        return $next($request);
    }
}
