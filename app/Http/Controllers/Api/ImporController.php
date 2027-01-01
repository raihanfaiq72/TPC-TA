<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImporCsvService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class ImporController extends Controller
{
    public function store(Request $request, ImporCsvService $impor): JsonResponse
    {
        $maks = (int) config('impor.ukuran_maks_kb');
        $data = $request->validate([
            'berkas' => ['required', 'file', 'extensions:csv', "max:{$maks}"],
            'simpan' => ['sometimes', 'boolean'],
        ], [
            'berkas.required' => 'Pilih berkas CSV lebih dulu.',
            'berkas.file' => 'Pilih berkas CSV lebih dulu.',
            'berkas.uploaded' => 'Berkas gagal diunggah. Ukurannya mungkin melebihi batas server.',
            'berkas.extensions' => 'Berkas harus berformat .csv.',
            'berkas.max' => 'Ukuran berkas paling besar '.intdiv($maks, 1024).' MB.',
        ]);

        // Dua unggahan bersamaan bisa sama-sama menganggap sebuah baris belum ada.
        $kunci = Cache::lock('impor-csv', 300);

        if (! $kunci->get()) {
            return response()->json(['message' => 'Masih ada berkas lain yang sedang diproses. Coba lagi sebentar lagi.'], 409);
        }

        try {
            return response()->json($impor->jalankan($data['berkas']->getRealPath(), (bool) ($data['simpan'] ?? false)));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            $kunci->release();
        }
    }
}
