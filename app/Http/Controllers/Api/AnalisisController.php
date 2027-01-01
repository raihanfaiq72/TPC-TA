<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Ikan;
use App\Models\Kolam;
use App\Models\PembacaanSensor;
use App\Models\RekomendasiPanen;
use App\Services\AmbangAirService;
use App\Services\StatusPanenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class AnalisisController extends Controller
{
    public function __construct(
        private readonly AmbangAirService $ambang,
        private readonly StatusPanenService $status,
    ) {}

    public function evaluasiAlert(int $kolamId, string $waktu): int
    {
        $waktuCarbon = Carbon::parse($waktu);

        $pembacaan = PembacaanSensor::query()
            ->with('zona:id,nama')
            ->where('kolam_id', $kolamId)
            ->where('waktu_ukur', $waktuCarbon)
            ->where('kualitas_data', 'normal')
            ->whereNotNull('nilai')
            ->get();

        if ($pembacaan->isEmpty()) {
            return 0;
        }

        $pita = $this->ambang->pita();
        $batas = $waktuCarbon->copy()->subHours(6);
        $jumlahAlert = 0;

        foreach ($pembacaan as $baca) {
            $rule = $this->ambang->cocok($pita, $baca->parameter, $baca->zona?->nama, $baca->nilai);

            if ($rule === null || $rule->tingkat === 'aman') {
                continue;
            }

            $duplikat = Alert::query()
                ->where('kolam_id', $kolamId)
                ->where('parameter', $baca->parameter)
                ->where('tingkat', $rule->tingkat)
                ->where('status', 'baru')
                ->where('waktu', '>', $batas)
                ->when(
                    $baca->zona_id === null,
                    fn ($query) => $query->whereNull('zona_id'),
                    fn ($query) => $query->where('zona_id', $baca->zona_id),
                )
                ->exists();

            if ($duplikat) {
                continue;
            }

            Alert::query()->create([
                'kolam_id' => $kolamId,
                'zona_id' => $baca->zona_id,
                'aturan_id' => $rule->id,
                'parameter' => $baca->parameter,
                'nilai' => $baca->nilai,
                'tingkat' => $rule->tingkat,
                'waktu' => $baca->waktu_ukur,
                'status' => 'baru',
            ]);

            $jumlahAlert++;
        }

        return $jumlahAlert;
    }

    public function daftarAlert(int $id): JsonResponse
    {
        $alerts = Alert::query()
            ->with('zona:id,nama')
            ->where('kolam_id', $id)
            ->orderByDesc('waktu')
            ->limit(200)
            ->get()
            ->map(fn (Alert $alert): array => [
                'waktu' => $alert->waktu->toDateTimeString(),
                'zona' => $alert->zona?->nama,
                'parameter' => $alert->parameter,
                'nilai' => (float) $alert->nilai,
                'tingkat' => $alert->tingkat,
                'status' => $alert->status,
            ])
            ->values();

        return response()->json($alerts);
    }

    /**
     * Status saat ini, dilengkapi angka ekonomi dari evaluasi terakhir yang
     * tersimpan pada siklus berjalan selama statusnya tidak ditahan.
     */
    public function rekomendasiTerbaru(int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam instanceof Kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan.'], 404);
        }

        $status = $this->status->evaluasi($kolam);
        $ditahan = in_array($status['status'], [StatusPanenService::BELUM_LENGKAP, StatusPanenService::PERLU_EVALUASI], true);
        $tersimpan = $ditahan ? null : RekomendasiPanen::query()
            ->where('kolam_id', $id)
            ->where('siklus_id', $status['siklus_id'])
            ->orderByDesc('tanggal_evaluasi')
            ->orderByDesc('id')
            ->first();

        return response()->json($status + [
            'kolam_id' => $id,
            'estimasi_hari_ke_target' => $tersimpan?->estimasi_hari_ke_target,
            'tanggal_evaluasi' => $tersimpan?->tanggal_evaluasi,
            'keputusan' => $tersimpan?->keputusan,
            'kepastian' => $tersimpan?->kepastian,
            'harga_break_even_rp' => $tersimpan?->harga_break_even_rp,
        ]);
    }

    /**
     * VALIDASI SAJA: kebenaran dunia sandbox, jangan dipakai sistem keputusan.
     */
    public function ringkasanValidasi(int $id): JsonResponse
    {
        $r = IkanController::ringkas($id);
        $ada = $r['hidup'] > 0;

        $ringkasan = [
            'awal' => $r['total'],
            'hidup' => $r['hidup'],
            'sr_persen' => $r['total'] > 0 ? round($r['hidup'] / $r['total'] * 100, 2) : null,
            'bobot_rata_g' => $ada ? round($r['bobot_rata_g'], 2) : null,
            // Simpangan baku populasi: akar dari rata-rata kuadrat dikurangi kuadrat rata-rata.
            'bobot_sd_g' => $ada ? round(sqrt(max(0.0, $r['bobot_kuadrat_rata'] - $r['bobot_rata_g'] ** 2)), 2) : null,
            'panjang_rata_cm' => $ada ? round($r['panjang_rata_cm'], 2) : null,
            'biomassa_g' => $ada ? round($r['biomassa_g'], 1) : null,
        ];

        $sebab = Ikan::query()
            ->where('kolam_id', $id)
            ->where('status', 'mati')
            ->groupBy('penyebab_mati')
            ->orderByRaw('MIN(id)')
            ->selectRaw('penyebab_mati, COUNT(*) AS n')
            ->toBase()
            ->get()
            ->map(fn (object $baris): array => ['penyebab_mati' => $baris->penyebab_mati, 'n' => (int) $baris->n]);

        return response()->json([
            'ringkasan' => $ringkasan,
            'penyebab_mati' => $sebab,
        ]);
    }
}
