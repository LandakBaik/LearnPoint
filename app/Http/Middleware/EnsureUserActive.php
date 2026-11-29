<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserActive
{
    /**
     * Memastikan user yang sedang terautentikasi (web maupun API Sanctum) tidak berstatus nonaktif.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::user();

        if (!$user) {
            return $next($request);
        }

        $user->loadMissing(['guru', 'siswa']);

        if ($blockMessage = $user->getAccessBlockMessage()) {
            // Bersihkan token perangkat push notification jika akun diblokir/lulus/pindah/nonaktif
            if (\Illuminate\Support\Facades\Schema::hasTable('user_device_tokens')) {
                $user->deviceTokens()->delete();
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
                if ($token && method_exists($token, 'delete')) {
                    $token->delete();
                }

                return response()->json([
                    'success' => false,
                    'message' => $blockMessage,
                ], 403);
            }

            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('login')->withErrors([
                'login' => $blockMessage,
            ]);
        }

        return $next($request);
    }
}
