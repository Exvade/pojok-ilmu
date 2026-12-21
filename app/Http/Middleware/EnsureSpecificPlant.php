<?php

namespace App\Http\Middleware;

use App\Services\PlantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak penulisan data master saat superadmin berada pada mode "Semua plant"
 * di aplikasi multi-plant, agar data tidak masuk ke plant yang salah.
 */
class EnsureSpecificPlant
{
    public function handle(Request $request, Closure $next): Response
    {
        if (PlantContext::requiresSpecificPlant()) {
            return back()->with('error', 'Pilih satu plant pada pilihan plant di header sebelum membuat atau mengimpor data training.');
        }

        return $next($request);
    }
}
