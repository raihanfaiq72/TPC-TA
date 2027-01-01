<?php

namespace App\Services;

use App\Http\Controllers\Api\KolamController;
use App\Models\Ikan;
use App\Models\Kolam;
use App\Models\LogPakan;
use App\Models\RekomendasiPanen;
use App\Models\SamplingPertumbuhan;
use App\Models\SiklusKolam;
use Illuminate\Support\Facades\DB;

class KolamCycleService
{
    /**
     * Menyimpan rencana siklus dari form Tambah kolam tanpa mereset ikan.
     *
     * @param  array<int, array{jumlah_tebar: int, target_bobot_g: float|int, target_biomassa_kg?: float|int|null}>  $cycles
     */
    public function createConfigured(Kolam $kolam, array $cycles): void
    {
        if ($cycles === []) {
            $cycles = [[
                'jumlah_tebar' => max(1, (int) $kolam->jumlah_ikan_awal),
                'target_bobot_g' => max(0.01, (float) $kolam->bobot_target_panen_g),
            ]];
        }

        $mulai = $kolam->waktuVirtual();
        $first = null;

        foreach (array_values($cycles) as $index => $cycle) {
            $row = SiklusKolam::query()->create([
                'kolam_id' => $kolam->id,
                'urutan' => $index + 1,
                'jumlah_tebar' => max(1, (int) $cycle['jumlah_tebar']),
                'target_bobot_g' => max(0.01, (float) $cycle['target_bobot_g']),
                'target_biomassa_kg' => $cycle['target_biomassa_kg'] ?? null,
                'status' => $index === 0 ? 'aktif' : 'pending',
                'tanggal_mulai' => $index === 0 ? $mulai : null,
            ]);

            $first ??= $row;
        }

        if ($first instanceof SiklusKolam) {
            $kolam->update([
                'jumlah_ikan_awal' => $first->jumlah_tebar,
                'bobot_target_panen_g' => $first->target_bobot_g,
            ]);
        }
    }

    /**
     * Menyelaraskan rencana siklus dari form Edit kolam.
     *
     * @param  array<int, array{jumlah_tebar: int, target_bobot_g: float|int, target_biomassa_kg?: float|int|null}>  $cycles
     */
    public function syncConfigured(Kolam $kolam, array $cycles): void
    {
        $existing = SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->whereIn('status', ['aktif', 'pending'])
            ->orderBy('urutan')
            ->get();

        $mulai = $kolam->waktuVirtual();
        $active = $existing->firstWhere('status', 'aktif');

        foreach (array_values($cycles) as $index => $cycle) {
            $row = $existing->get($index);

            if ($row instanceof SiklusKolam) {
                $row->update([
                    'jumlah_tebar' => max(1, (int) $cycle['jumlah_tebar']),
                    'target_bobot_g' => max(0.01, (float) $cycle['target_bobot_g']),
                ] + array_intersect_key($cycle, ['target_biomassa_kg' => true]));

                if ($row->status === 'aktif') {
                    $active = $row;
                }
            } else {
                SiklusKolam::query()->create([
                    'kolam_id' => $kolam->id,
                    'urutan' => ((int) SiklusKolam::query()->where('kolam_id', $kolam->id)->max('urutan')) + 1,
                    'jumlah_tebar' => max(1, (int) $cycle['jumlah_tebar']),
                    'target_bobot_g' => max(0.01, (float) $cycle['target_bobot_g']),
                    'target_biomassa_kg' => $cycle['target_biomassa_kg'] ?? null,
                    'status' => 'pending',
                ]);
            }
        }

        $existing->slice(count($cycles))->each(fn (SiklusKolam $row) => $row->delete());

        if (! $active instanceof SiklusKolam) {
            $active = SiklusKolam::query()
                ->where('kolam_id', $kolam->id)
                ->whereIn('status', ['aktif', 'pending'])
                ->orderBy('urutan')
                ->first();

            if ($active instanceof SiklusKolam) {
                $active->update([
                    'status' => 'aktif',
                    'tanggal_mulai' => $mulai,
                ]);
            }
        }

        if ($active instanceof SiklusKolam) {
            $kolam->update([
                'jumlah_ikan_awal' => $active->jumlah_tebar,
                'bobot_target_panen_g' => $active->target_bobot_g,
            ]);
        }
    }

    /**
     * Memastikan ada siklus aktif tanpa mereset ikan yang sedang berjalan.
     */
    public function ensureActive(Kolam $kolam): ?SiklusKolam
    {
        $active = SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->where('status', 'aktif')
            ->orderByDesc('urutan')
            ->first();

        if ($active instanceof SiklusKolam) {
            return $active;
        }

        $pending = SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->where('status', 'pending')
            ->orderBy('urutan')
            ->first();

        if ($pending instanceof SiklusKolam) {
            $pending->update([
                'status' => 'aktif',
                'tanggal_mulai' => $kolam->waktuVirtual(),
            ]);
            $this->resetForCycle($kolam, $pending);

            return $pending->fresh();
        }

        return SiklusKolam::query()->create([
            'kolam_id' => $kolam->id,
            'urutan' => ((int) SiklusKolam::query()->where('kolam_id', $kolam->id)->max('urutan')) + 1,
            'jumlah_tebar' => max(1, (int) $kolam->jumlah_ikan_awal),
            'target_bobot_g' => max(0.01, (float) $kolam->bobot_target_panen_g),
            'status' => 'aktif',
            // Ikan yang sedang berjalan ditebar saat kolam dimulai, bukan sekarang.
            'tanggal_mulai' => $kolam->waktu_mulai_sandbox ?? $kolam->waktuVirtual(),
        ]);
    }

    /**
     * Membuat rencana siklus dan langsung memulai siklus pertama.
     *
     * @param  array<int, array{jumlah_tebar: int, target_bobot_g: float|int, target_biomassa_kg?: float|int|null}>  $cycles
     */
    public function startPlan(Kolam $kolam, array $cycles): ?SiklusKolam
    {
        if ($cycles === []) {
            return null;
        }

        // Rencana pending diganti. Siklus aktif yang sudah punya catatan ditutup
        // sebagai riwayat, bukan dihapus.
        foreach (SiklusKolam::query()->where('kolam_id', $kolam->id)->whereIn('status', ['pending', 'aktif'])->get() as $lama) {
            $this->punyaCatatan($lama) ? $this->tutup($kolam, $lama) : $lama->delete();
        }

        $urutanAwal = (int) SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->max('urutan') + 1;
        $mulai = $kolam->waktuVirtual();

        $first = null;

        foreach (array_values($cycles) as $index => $cycle) {
            $row = SiklusKolam::query()->create([
                'kolam_id' => $kolam->id,
                'urutan' => $urutanAwal + $index,
                'jumlah_tebar' => max(1, (int) $cycle['jumlah_tebar']),
                'target_bobot_g' => max(0.01, (float) $cycle['target_bobot_g']),
                'target_biomassa_kg' => $cycle['target_biomassa_kg'] ?? null,
                'status' => $index === 0 ? 'aktif' : 'pending',
                'tanggal_mulai' => $index === 0 ? $mulai : null,
            ]);

            $first ??= $row;
        }

        if (! $first instanceof SiklusKolam) {
            return null;
        }

        $this->resetForCycle($kolam, $first);

        return $first->fresh();
    }

    /**
     * Menutup siklus aktif dan menyiapkan siklus berikutnya.
     *
     * @return array{selesai: bool, siklus: SiklusKolam|null}
     */
    public function advance(Kolam $kolam): array
    {
        $aktif = SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->where('status', 'aktif')
            ->orderByDesc('urutan')
            ->first();

        if ($aktif instanceof SiklusKolam) {
            $this->tutup($kolam, $aktif);
        }

        $berikutnya = SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->where('status', 'pending')
            ->orderBy('urutan')
            ->first();

        if (! $berikutnya instanceof SiklusKolam) {
            $kolam->update([
                'status' => 'selesai',
                'auto_pilot_aktif' => false,
            ]);

            return ['selesai' => true, 'siklus' => null];
        }

        $berikutnya->update([
            'status' => 'aktif',
            'tanggal_mulai' => $kolam->waktuVirtual(),
        ]);

        $this->resetForCycle($kolam, $berikutnya);

        return ['selesai' => false, 'siklus' => $berikutnya->fresh()];
    }

    /**
     * Memulai ulang atas permintaan pengguna.
     *
     * Siklus yang sudah selesai tidak diulang: hasilnya disimpan dan siklus baru
     * dimulai dengan rencana yang sama. Siklus yang masih berjalan kembali ke
     * hari tebar, sehingga catatannya sendiri ikut dikosongkan.
     */
    public function mulaiUlang(Kolam $kolam): void
    {
        $siklus = $kolam->siklusBerjalan();

        if ($siklus !== null && ($kolam->status === 'selesai' || $siklus->status === 'selesai')) {
            $this->startPlan($kolam, [[
                'jumlah_tebar' => $siklus->jumlah_tebar,
                'target_bobot_g' => $siklus->target_bobot_g,
                'target_biomassa_kg' => $siklus->target_biomassa_kg,
            ]]);
            $kolam->update(['auto_pilot_aktif' => false]);

            return;
        }

        DB::transaction(function () use ($kolam, $siklus): void {
            app(KolamController::class)->tebarUlang($kolam);

            foreach ([SamplingPertumbuhan::class, LogPakan::class, RekomendasiPanen::class] as $model) {
                $model::query()->where('kolam_id', $kolam->id)->where('siklus_id', $siklus?->id)->delete();
            }
            // Peringatan dari putaran yang dibatalkan akan menahan peringatan baru.
            $kolam->alerts()->where('waktu', '>=', $kolam->waktu_mulai_sandbox)->delete();
        });
    }

    private function punyaCatatan(SiklusKolam $siklus): bool
    {
        return SamplingPertumbuhan::query()->where('siklus_id', $siklus->id)->exists()
            || LogPakan::query()->where('siklus_id', $siklus->id)->exists();
    }

    private function tutup(Kolam $kolam, SiklusKolam $siklus): void
    {
        if ($siklus->status === 'pending') {
            $siklus->delete();

            return;
        }

        $ikan = Ikan::query()
            ->where('kolam_id', $kolam->id)
            ->selectRaw("AVG(CASE WHEN status = 'hidup' THEN bobot_g END) AS rata, SUM(CASE WHEN status = 'hidup' THEN bobot_g END) AS biomassa, SUM(CASE WHEN status = 'mati' THEN 1 ELSE 0 END) AS mati")
            ->toBase()
            ->first();

        $siklus->update([
            'status' => 'selesai',
            'tanggal_selesai' => $kolam->waktuVirtual(),
            'bobot_akhir_g' => round((float) ($ikan->rata ?? 0), 2),
            'biomassa_akhir_g' => round((float) ($ikan->biomassa ?? 0), 2),
            'jumlah_mati' => (int) ($ikan->mati ?? 0),
        ]);
    }

    /**
     * Menebar ikan untuk siklus baru. Sampling, log pakan, dan rekomendasi
     * siklus lama tetap tersimpan dan dibedakan lewat siklus_id.
     */
    private function resetForCycle(Kolam $kolam, SiklusKolam $siklus): void
    {
        $mulai = $siklus->tanggal_mulai ?? $kolam->waktuVirtual();

        $kolam->update([
            'jumlah_ikan_awal' => $siklus->jumlah_tebar,
            'bobot_target_panen_g' => $siklus->target_bobot_g,
            'waktu_mulai_sandbox' => $mulai,
        ]);

        app(KolamController::class)->tebarUlang($kolam);
        $kolam->update(['auto_pilot_aktif' => true]);
    }
}
