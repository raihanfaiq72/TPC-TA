<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kolam;
use App\Services\PanenRecommendationService;
use App\Services\StatusPanenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Endpoint rekomendasi panen berbasis model harga + pertumbuhan.
 *
 * Statusnya berasal dari StatusPanenService, sama seperti layar lain. Endpoint
 * ini menambahkan angka model: prakiraan harga, harga impas, dan alasannya.
 * Tidak ada yang disimpan saat endpoint ini dibuka.
 */
class PanenController extends Controller
{
    public function __construct(
        private readonly PanenRecommendationService $layanan,
        private readonly StatusPanenService $status,
    ) {}

    public function show(Request $request, int $kolamId): JsonResponse
    {
        $kolam = Kolam::query()->find($kolamId);

        if (! $kolam instanceof Kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan.'], 404);
        }

        $tanggal = $request->query('tanggal');
        $tanggal = is_string($tanggal) && $tanggal !== '' ? $tanggal : null;

        try {
            $hasil = $this->layanan->untukKolam($kolam, $tanggal);
        } catch (Throwable $e) {
            report($e);

            $pesan = str_contains($e->getMessage(), 'Data harga belum tersedia')
                ? 'Data harga pasar belum tersedia. Jalankan pembaruan harga, lalu muat ulang halaman.'
                : 'Model panen tidak dapat dijalankan: '.$e->getMessage();

            return response()->json([
                'status' => 'tidak_tersedia',
                'alasan' => $pesan,
                'status_panen' => $this->status->evaluasi($kolam),
            ]);
        }

        if ($hasil['status'] === 'tidak_tersedia') {
            return response()->json($hasil);
        }

        $hasil['riwayat_sampling'] = $this->riwayatSampling($kolamId, $hasil['siklus_id']);
        $hasil['prakiraan_bobot'] = $hasil['status'] === 'ok' ? $this->prakiraanBobot($hasil) : [];
        $hasil['lingkungan'] = array_column($hasil['status_panen']['air']['parameter'], 'nilai', 'parameter');
        $hasil['sumber_harga'] = [
            'komoditas' => $this->hargaMeta('komoditas', 'Ikan Lele'),
            'level_harga' => $this->hargaMeta('level_harga', 'eceran pasar'),
            'wilayah' => $this->hargaMeta('wilayah', 'DKI Jakarta'),
            'sumber' => $this->hargaMeta('sumber', 'Info Pangan Jakarta'),
        ];

        return response()->json($hasil);
    }

    /**
     * Riwayat sampling untuk grafik, terlama lebih dulu.
     *
     * @return list<array{tanggal: string, bobot_g: float}>
     */
    private function riwayatSampling(int $kolamId, ?int $siklusId, int $batas = 12): array
    {
        $baris = DB::table('sampling_pertumbuhans')
            ->where('kolam_id', $kolamId)
            ->where('siklus_id', $siklusId)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit($batas)
            ->get(['tanggal', 'bobot_rata_g'])
            ->reverse()
            ->values();

        return $baris->map(fn (object $row): array => [
            'tanggal' => Carbon::parse((string) $row->tanggal)->toDateString(),
            'bobot_g' => round((float) $row->bobot_rata_g, 3),
        ])->all();
    }

    /**
     * Titik prakiraan bobot memakai SGR model sampai tanggal target.
     *
     * @param  array<string, mixed>  $hasil
     * @return list<array{tanggal: string, bobot_g: float, jenis: string}>
     */
    private function prakiraanBobot(array $hasil): array
    {
        $bobot = (float) $hasil['bobot_sekarang_g'];
        $sgr = $hasil['sgr_harian'] ?? null;
        $tanggal = Carbon::parse((string) $hasil['tanggal_sampling']);

        if ($sgr === null || (float) $sgr <= 0) {
            return [];
        }

        $sgr = (float) $sgr;
        $hariTarget = (float) $hasil['hari_ke_target'];

        // Horizon pendek cukup satu titik agar tanggal tidak berulang di grafik.
        $titik = $hariTarget < 4 ? [1.0] : [0.33, 0.66, 1.0];
        $prakiraan = [];

        foreach ($titik as $fraksi) {
            $hari = max(1.0, round($hariTarget * $fraksi, 1));
            $prakiraan[] = [
                'tanggal' => $tanggal->copy()->addDays((int) round($hari))->toDateString(),
                'bobot_g' => round($bobot * exp($sgr * $hari), 2),
                'jenis' => $fraksi >= 1.0 ? 'target' : 'antara',
            ];
        }

        return $prakiraan;
    }

    private function hargaMeta(string $kunci, string $bawaan): string
    {
        return (string) config('modelling.harga_meta.'.$kunci, $bawaan);
    }
}
