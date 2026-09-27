<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tutup fitur yang tidak cocok untuk akun kolektif (1 akun dipakai banyak orang):
 * pembayaran/upgrade, daftar program umum, pindah kelas, ubah profil & password.
 * Data akun kolektif dikelola admin.
 */
class BlockCollectiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isCollective()) {
            return redirect()->route('dashboard')
                ->with('error', 'Fitur ini tidak tersedia untuk akun kolektif. Hubungi admin Puwinter untuk perubahan data akun.');
        }

        return $next($request);
    }
}
