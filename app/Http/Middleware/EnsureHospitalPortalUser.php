<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hanya akun yang terikat pada rumah sakit aktif dan memiliki izin portal
 * yang boleh membuka portal RS. Semua query portal dibatasi hospital_id.
 */
class EnsureHospitalPortalUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->isHospitalUser() && $user->can('hospital-portal.view'), 403, 'Halaman ini khusus akun portal rumah sakit.');
        abort_unless($user->hospital?->is_active, 403, 'Fasilitas kesehatan untuk akun ini sedang nonaktif. Hubungi UDD.');

        return $next($request);
    }
}
