<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AturanAmbang;
use App\Models\Kolam;
use App\Models\PembacaanSensor;
use App\Models\RekomendasiPanen;
use App\Services\PanenRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Endpoint rekomendasi panen berbasis model harga + pertumbuhan.
 *
 * Berbeda dari `AnalisisController::rekomendasiTerbaru` yang hanya membaca
 * baris terakhir, endpoint ini menjalankan model dan mengembalikan angka
 * lengkap: prakiraan harga, harga break-even, dan alasan keputusan.
 */
class PanenController extends Controller
{
    private const PARAMETER_AIR = ['suhu', 'ph', 'do', 'amonia'];

    public function __construct(private readonly PanenRecommendationService $layanan) {}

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
            ]);
        }

        if (($hasil['status'] ?? null) !== 'ok') {
            return response()->json($hasil);
        }

        $hasil['riwayat_sampling'] = $this->riwayatSampling($kolamId);
        $hasil['prakiraan_bobot'] = $this->prakiraanBobot($hasil);
        $hasil['lingkungan'] = $this->lingkungan($kolamId);
        $hasil['sumber_harga'] = [
            'komoditas' => $this->hargaMeta('komoditas', 'Ikan Lele'),
            'level_harga' => $this->hargaMeta('level_harga', 'eceran pasar'),
            'wilayah' => $this->hargaMeta('wilayah', 'DKI Jakarta'),
            'sumber' => $this->hargaMeta('sumber', 'Info Pangan Jakarta'),
        ];

        $this->simpan($kolamId, $hasil);

        return response()->json($hasil);
    }

    /**
     * Riwayat sampling untuk grafik, terlama lebih dulu.
     *
     * @return list<array{tanggal: string, bobot_g: float}>
     */
    private function riwayatSampling(int $kolamId, int $batas = 12): array
    {
        $baris = DB::table('sampling_pertumbuhans')
            ->where('kolam_id', $kolamId)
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

    /**
     * Nilai terakhir tiap parameter air yang masih dianggap normal.
     *
     * Query dipecah per zona supaya index (kolam_id, zona_id, parameter,
     * waktu_ukur) terpakai penuh. Satu query gabungan untuk semua parameter
     * memaksa pemindaian ratusan ribu baris.
     *
     * @return array<string, float|null>
     */
    private function lingkungan(int $kolamId): array
    {
        $zona = DB::table('zona_kolams')
            ->where('kolam_id', $kolamId)
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $zona[] = null;

        $hasil = array_fill_keys(self::PARAMETER_AIR, null);
        $waktu = array_fill_keys(self::PARAMETER_AIR, null);

        foreach ($zona as $zonaId) {
            foreach (self::PARAMETER_AIR as $parameter) {
                $baris = PembacaanSensor::query()
                    ->where('kolam_id', $kolamId)
                    ->where('parameter', $parameter)
                    ->where('kualitas_data', 'normal')
                    ->whereNotNull('nilai')
                    ->when(
                        $zonaId === null,
                        fn ($q) => $q->whereNull('zona_id'),
                        fn ($q) => $q->where('zona_id', $zonaId),
                    )
                    ->orderByDesc('waktu_ukur')
                    ->first(['nilai', 'waktu_ukur']);

                if ($baris === null) {
                    continue;
                }

                $sebelumnya = $waktu[$parameter];
                if ($sebelumnya !== null && $sebelumnya->greaterThan($baris->waktu_ukur)) {
                    continue;
                }

                $waktu[$parameter] = $baris->waktu_ukur;
                $hasil[$parameter] = round((float) $baris->nilai, 3);
            }
        }

        return $hasil;
    }

    private function hargaMeta(string $kunci, string $bawaan): string
    {
        return (string) config('modelling.harga_meta.'.$kunci, $bawaan);
    }

    /**
     * Menyimpan hasil ke rekomendasi_panens agar riwayat keputusan tersimpan.
     *
     * Kolom skor lama tetap diisi supaya baris valid terhadap skema. Bila baris
     * pada tanggal yang sama sudah ada, nilainya diperbarui.
     *
     * @param  array<string, mixed>  $hasil
     */
    private function simpan(int $kolamId, array $hasil): void
    {
        $bobot = (float) $hasil['bobot_sekarang_g'];
        $target = max(0.0001, (float) $hasil['bobot_target_g']);
        $rasio = min(1.0, $bobot / $target);
        $skorBobot = $rasio * 100;
        $skorAir = $this->skorAir($kolamId, (string) $hasil['tanggal_sampling']);
        $skor = 0.7 * $skorBobot + 0.3 * $skorAir;

        $status = $bobot >= $target
            ? 'siap panen'
            : ($rasio >= 0.7 ? 'hampir siap' : 'belum siap');

        $tanggalEvaluasi = Carbon::parse((string) $hasil['tanggal_sampling'])->startOfDay();

        RekomendasiPanen::query()->updateOrCreate(
            [
                'kolam_id' => $kolamId,
                'tanggal_evaluasi' => $tanggalEvaluasi,
            ],
            [
                'bobot_rata_g' => round($bobot, 3),
                'skor_bobot' => round($skorBobot, 2),
                'skor_air' => round($skorAir, 2),
                'skor_kesiapan' => round($skor, 2),
                'estimasi_hari_ke_target' => $hasil['hari_ke_target'],
                'status' => $status,
                'alasan' => $hasil['alasan'],
                'harga_sekarang_rp' => $hasil['harga_sekarang_rp'],
                'harga_target_rp' => $hasil['harga_target_rp'],
                'harga_break_even_rp' => $hasil['harga_break_even_rp'],
                'margin_break_even_persen' => $hasil['margin_break_even_persen'],
                'nilai_sekarang_rp' => $hasil['nilai_sekarang_rp'],
                'nilai_target_bersih_rp' => $hasil['nilai_target_bersih_rp'],
                'keputusan' => $hasil['keputusan'],
                'kepastian' => $hasil['kepastian'],
                'sumber_harga_target' => $hasil['sumber_harga_target'],
            ],
        );
    }

    /**
     * Persentase pembacaan air yang berada pada pita "aman" dalam 7 hari
     * sebelum tanggal sampling.
     *
     * Hitungan dilakukan di basis data (COUNT + SUM CASE), bukan dengan
     * menarik seluruh baris ke PHP. Menarik ribuan baris per kolam membuat
     * endpoint ini lambat pada tabel pembacaan_sensors.
     */
    private function skorAir(int $kolamId, string $tanggalSampling): float
    {
        $batas = Carbon::parse($tanggalSampling)->endOfDay();
        $mulai = $batas->copy()->subDays(7);

        $zona = DB::table('zona_kolams')
            ->where('kolam_id', $kolamId)
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $zona[] = null;

        $pita = AturanAmbang::query()
            ->whereIn('parameter', self::PARAMETER_AIR)
            ->where('tingkat', 'aman')
            ->get()
            ->keyBy('parameter');

        $total = 0;
        $aman = 0;

        foreach ($pita as $parameter => $aturan) {
            $query = DB::table('pembacaan_sensors')
                ->where('kolam_id', $kolamId)
                ->where('parameter', $parameter)
                ->where('kualitas_data', 'normal')
                ->whereNotNull('nilai')
                ->where('waktu_ukur', '>', $mulai)
                ->where('waktu_ukur', '<=', $batas)
                ->where(function ($q) use ($zona): void {
                    $q->whereIn('zona_id', array_values(array_filter($zona)))
                        ->orWhereNull('zona_id');
                });

            $jumlah = (clone $query)->count();
            if ($jumlah === 0) {
                continue;
            }

            $amanQuery = clone $query;
            if ($aturan->batas_min !== null) {
                $amanQuery->where('nilai', '>=', (float) $aturan->batas_min);
            }
            if ($aturan->batas_maks !== null) {
                $amanQuery->where('nilai', '<', (float) $aturan->batas_maks);
            }

            $total += $jumlah;
            $aman += $amanQuery->count();
        }

        return $total > 0 ? $aman / $total * 100 : 0.0;
    }
}
