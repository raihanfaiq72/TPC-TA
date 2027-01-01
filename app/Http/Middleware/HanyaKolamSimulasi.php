<?php

namespace App\Http\Middleware;

use App\Models\Kolam;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjaga data hasil unggahan CSV: simulasi akan menimpa atau menghapusnya.
 */
class HanyaKolamSimulasi
{
    public function handle(Request $request, Closure $next): Response
    {
        $kolam = Kolam::query()->find($request->route('kolamId') ?? $request->route('id'));

        if ($kolam?->hasilUnggahan()) {
            return response()->json([
                'message' => 'Kolam ini berisi data unggahan CSV, jadi tidak bisa disimulasikan. Buat kolam baru untuk mencoba simulasi.',
            ], 422);
        }

        return $next($request);
    }
}
