<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ikan;
use App\Models\JadwalPakan;
use App\Models\JenisPakan;
use App\Models\KeadaanZona;
use App\Models\Kolam;
use App\Models\LogPakan;
use App\Models\ZonaKolam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PakanController extends Controller
{
    /**
     * Mengatur jam pakan yang dipakai Auto pilot dan simulasi tick.
     */
    public function aturJadwal(Request $request, int $kolamId): JsonResponse
    {
        $data = $request->validate([
            'jadwal' => ['required', 'array', 'min:1', 'max:6'],
            'jadwal.*' => ['required', 'date_format:H:i'],
        ]);

        $kolam = Kolam::query()->find($kolamId);

        if (! $kolam instanceof Kolam) {
            return response()->json([
                'message' => 'Kolam tidak ditemukan.',
            ], 404);
        }

        $jam = array_values(array_unique(array_map(
            fn (string $value): string => Carbon::parse($value)->format('H:i'),
            $data['jadwal'],
        )));
        sort($jam);

        if ($jam === []) {
            return response()->json([
                'message' => 'Minimal satu jam pakan harus diisi.',
            ], 422);
        }

        $pakan = JenisPakan::query()->orderBy('id')->first();

        if (! $pakan instanceof JenisPakan) {
            return response()->json([
                'message' => 'Jenis pakan belum tersedia.',
            ], 422);
        }

        $jadwal = JadwalPakan::query()
            ->where('kolam_id', $kolamId)
            ->orderBy('id')
            ->get();
        $total = count($jam);
        $porsiTersisa = 100.0;
        $porsi = [];

        foreach ($jam as $index => $value) {
            $bagian = $index === $total - 1
                ? round($porsiTersisa, 2)
                : round(100 / $total, 2);

            $porsi[] = $bagian;
            $porsiTersisa -= $bagian;
        }

        foreach ($jam as $index => $value) {
            $item = $jadwal->get($index);

            if ($item instanceof JadwalPakan) {
                $item->update([
                    'jam' => $value.':00',
                    'porsi_dosis_persen' => $porsi[$index],
                    'aktif' => true,
                ]);

                continue;
            }

            JadwalPakan::query()->create([
                'kolam_id' => $kolamId,
                'jenis_pakan_id' => $pakan->id,
                'jam' => $value.':00',
                'porsi_dosis_persen' => $porsi[$index],
                'aktif' => true,
            ]);
        }

        $jadwal->slice($total)->each(
            fn (JadwalPakan $item) => $item->update(['aktif' => false]),
        );

        return response()->json([
            'message' => 'Jadwal pakan berhasil diperbarui.',
            'jadwal_pakan' => JadwalPakan::query()
                ->where('kolam_id', $kolamId)
                ->where('aktif', true)
                ->orderBy('jam')
                ->get(['id', 'jam', 'porsi_dosis_persen']),
        ]);
    }

    /**
     * Jalankan jadwal pakan yang jatuh pada waktu tick.
     */
    public function jalankanJadwal(int $kolamId, string $waktu): void
    {
        $kolam = Kolam::query()->find($kolamId);

        if (! $kolam instanceof Kolam) {
            return;
        }

        $waktuTick = Carbon::parse($waktu);

        $tickMenit = max(1, (int) config('sandbox.tick_menit', 10));
        $menitTick = $waktuTick->hour * 60 + $waktuTick->minute;

        $jadwal = JadwalPakan::query()
            ->where('kolam_id', $kolamId)
            ->where('aktif', true)
            ->get();

        $jadwal = $jadwal
            ->filter(function (JadwalPakan $item) use ($menitTick, $tickMenit): bool {
                $jam = Carbon::parse((string) $item->jam);
                $menitJadwal = $jam->hour * 60 + $jam->minute;
                $selisih = ($menitTick - $menitJadwal + 1440) % 1440;

                return $selisih < $tickMenit;
            })
            ->values();

        // Jangan membaca seluruh populasi pada tick yang tidak ada jadwal pakan.
        if ($jadwal->isEmpty()) {
            return;
        }

        $biomassa = (float) Ikan::query()
            ->where('kolam_id', $kolamId)
            ->where('status', 'hidup')
            ->sum('bobot_g');

        if ($biomassa <= 0) {
            return;
        }

        $kapasitasLambung = (float) config('sandbox.ikan.kapasitas_lambung_bobot', 0.035);

        $zonaAtas = ZonaKolam::query()
            ->where('kolam_id', $kolamId)
            ->where('nama', 'atas')
            ->with('keadaanZona')
            ->first();

        if (! $zonaAtas instanceof ZonaKolam
            || ! $zonaAtas->keadaanZona instanceof KeadaanZona) {
            return;
        }

        $siklusId = $kolam->siklusBerjalan()?->id;

        foreach ($jadwal as $item) {
            $jumlah = $biomassa
                * ((float) $kolam->dosis_harian_persen / 100)
                * ((float) $item->porsi_dosis_persen / 100);

            if ($jumlah <= 0) {
                continue;
            }

            $jadwalWaktu = $waktuTick->copy()->setTimeFromTimeString((string) $item->jam);

            if ($jadwalWaktu->greaterThan($waktuTick)) {
                $jadwalWaktu->subDay();
            }

            $sudahDicatat = LogPakan::query()
                ->where('kolam_id', $kolamId)
                ->where('siklus_id', $siklusId)
                ->where('jadwal_id', $item->id)
                ->where('waktu', '>=', $jadwalWaktu)
                ->where('waktu', '<=', $waktuTick)
                ->exists();

            if ($sudahDicatat) {
                continue;
            }

            $dimakan = $kapasitasLambung > 0
                ? $this->beriMakan($kolamId, $jumlah / $biomassa, $kapasitasLambung)
                : 0.0;

            $sisa = max(0.0, $jumlah - $dimakan);
            $zonaAtas->keadaanZona->increment('sisa_pakan_g', round($sisa, 3));

            LogPakan::query()->create([
                'kolam_id' => $kolamId,
                'siklus_id' => $siklusId,
                'jadwal_id' => $item->id,
                'jenis_pakan_id' => $item->jenis_pakan_id,
                'waktu' => $waktuTick,
                'jumlah_g' => round($jumlah, 2),
                'pemicu' => 'jadwal',
            ]);
        }
    }

    /**
     * Membagi pakan ke semua ikan hidup menurut bobotnya dalam satu UPDATE.
     *
     * Per gram bobot, tiap ikan mendapat $ransum dan menampung paling banyak
     * $kapasitas dikurangi isi lambungnya. Angka ditulis sebagai literal
     * berpangkat (e0) supaya MariaDB menghitung dengan presisi ganda.
     *
     * @return float gram pakan yang termakan
     */
    private function beriMakan(int $kolamId, float $ransum, float $kapasitas): float
    {
        $r = sprintf('%.17e', $ransum);
        $k = sprintf('%.17e', $kapasitas);
        $muat = "({$k} * (1 - isi_lambung_persen / 1e2))";
        $masuk = "(CASE WHEN {$muat} <= 0 THEN 0 WHEN {$muat} < {$r} THEN {$muat} ELSE {$r} END)";
        $ikan = Ikan::query()->where('kolam_id', $kolamId)->where('status', 'hidup')->where('bobot_g', '>', 0);

        $dimakan = (float) (clone $ikan)->sum(DB::raw("bobot_g * {$masuk}"));

        // MariaDB memakai nilai kolom yang baru saja diubah, jadi kolom yang
        // bergantung pada isi lambung harus diperbarui lebih dulu.
        $ikan->update([
            'hari_pakan_g' => DB::raw("hari_pakan_g + bobot_g * {$masuk}"),
            'isi_lambung_persen' => DB::raw(
                "CASE WHEN isi_lambung_persen + {$masuk} / {$k} * 1e2 > 100 THEN 100 ELSE isi_lambung_persen + {$masuk} / {$k} * 1e2 END",
            ),
        ]);

        return $dimakan;
    }
}
