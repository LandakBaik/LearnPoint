<?php

namespace App\Http\Middleware;

use App\Models\AcademicPeriod;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAcademicPeriodUnlocked
{
    /**
     * Memblokir operasi tulis (POST/PUT/PATCH/DELETE) jika periode akademik aktif sedang dikunci (Arsip Read-Only).
     * Operasi baca (GET/HEAD/OPTIONS) tetap diizinkan agar histori tetap dapat dilihat & diekspor.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        if (AcademicPeriod::isCurrentLocked()) {
            $active = AcademicPeriod::current();
            $message = "Periode akademik {$active->label} sedang dikunci (Arsip Read-Only). Perubahan data tidak diizinkan.";

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'code'    => 'PERIOD_LOCKED',
                    'message' => $message,
                ], 423);
            }

            return back()->with('error', $message);
        }

        return $next($request);
    }
}
