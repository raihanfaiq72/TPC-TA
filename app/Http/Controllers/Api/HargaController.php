<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HargaPasarService;
use App\Services\PerbaruiHargaService;
use App\Services\PrakiraanHargaService;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Status dan pembaruan data harga pasar.
 *
 * Dipakai tombol "Perbarui harga" pada kartu rencana panen. Endpoint ini
 * menjalankan proses yang sama dengan `php artisan harga:perbarui`, sehingga
 * hasil manual dan otomatis selalu konsisten.
 */
class HargaController extends Controller
{
    public function __construct(
        private readonly HargaPasarService $harga,
        private readonly PerbaruiHargaService $perbarui,
        private readonly PrakiraanHargaService $prakiraan,
    ) {}

    public function status(): JsonResponse
    {
        return response()->json([
            'harga' => $this->harga->ringkasan(),
            'akurasi' => $this->prakiraan->ringkasanAkurasi(),
        ]);
    }

    public function perbarui(): JsonResponse
    {
        try {
            $hasil = $this->perbarui->perbarui();
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'gagal',
                'pesan' => 'Gagal mengambil harga terbaru: '.$e->getMessage(),
                'harga' => $this->harga->ringkasan(),
            ], 502);
        }

        // Cache seri di service masih berisi data lama sampai dibuang.
        $this->harga->segarkanCache();

        $catat = $this->prakiraan->catatHarian();
        $nilai = $this->prakiraan->nilai();

        return response()->json([
            'status' => 'ok',
            'hasil' => $hasil,
            'prakiraan' => [
                'dicatat' => $catat['dicatat'],
                'dilewati' => $catat['dilewati'],
                'dinilai' => $nilai['dinilai'],
                'menunggu' => $nilai['menunggu'],
            ],
            'harga' => $this->harga->ringkasan(),
            'akurasi' => $this->prakiraan->ringkasanAkurasi(),
        ]);
    }
}
