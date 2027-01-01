<?php

use App\Models\Kolam;
use App\Models\LogPakan;
use App\Models\SamplingPertumbuhan;
use App\Models\SiklusKolam;
use App\Services\KolamCycleService;
use App\Services\PanenRecommendationService;
use App\Services\StatusPanenService;

function kolamDuaSiklus(): Kolam
{
    $kolam = kolamUji(empatTimbang(110), ['pakan_harian_g' => 400]);
    app(KolamCycleService::class)->syncConfigured($kolam, [
        ['jumlah_tebar' => 100, 'target_bobot_g' => 100],
        ['jumlah_tebar' => 80, 'target_bobot_g' => 120],
    ]);

    return $kolam->refresh();
}

test('pindah siklus menyimpan riwayat lama dan memulai yang baru dalam keadaan kosong', function () {
    $kolam = kolamDuaSiklus();
    $pakan = LogPakan::query()->count();

    $this->postJson("/api/kolam/{$kolam->id}/siklus/next")->assertOk();
    $kolam->refresh();

    expect(SamplingPertumbuhan::query()->count())->toBe(4)
        ->and(LogPakan::query()->count())->toBe($pakan)
        ->and(app(StatusPanenService::class)->evaluasi($kolam))
        ->status->toBe('data belum lengkap')->target_g->toBe(120.0)->jumlah_sampling->toBe(0)
        ->and($kolam->waktu_mulai_sandbox->toDateString())->toBe('2026-10-22')
        ->and($kolam->waktu_sandbox_sekarang->toDateString())->toBe('2026-10-22')
        ->and($this->getJson("/api/kolam/{$kolam->id}/sampling")->json())->toBe([])
        ->and($this->getJson("/api/kolam/{$kolam->id}/rekomendasi")->json('status'))->toBe('data belum lengkap');
});

test('sampling pertama siklus baru tidak dibandingkan dengan siklus sebelumnya', function () {
    $kolam = kolamDuaSiklus();
    $this->postJson("/api/kolam/{$kolam->id}/siklus/next")->assertOk();
    $kolam->refresh()->update(['waktu_sandbox_sekarang' => '2026-10-29 12:00:00', 'waktu_sandbox_sinkron' => null]);
    pakanHarian($kolam, '2026-10-22', '2026-10-29', 20);

    // 110 g ke 3 g: tanpa pemisahan siklus ini akan dianggap turun tajam.
    $this->postJson("/api/kolam/{$kolam->id}/sampling", [
        'tanggal' => '2026-10-29', 'jumlah_sampel' => 10, 'bobot_total_sampel_g' => 30, 'panjang_rata_cm' => 5,
    ])->assertOk();

    $nilai = app(PanenRecommendationService::class)->masukan($kolam)['nilai'];

    expect($nilai['hari_ke_sampling_sebelumnya'])->toBeNull()
        ->and($nilai['umur_hari'])->toEqual(8)
        ->and($nilai['pakan_interval_g'])->toBe(160.0)
        ->and($nilai['jumlah_ikan_ditebar'])->toBe(80);
});

test('tanggal sampling unik per siklus', function () {
    $kolam = kolamUji(empatTimbang(80));
    $baris = (array) DB::table('sampling_pertumbuhans')->latest('id')->first();
    unset($baris['id'], $baris['bobot_rata_g']);

    expect(fn () => DB::table('sampling_pertumbuhans')->insert($baris))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});

test('migrasi mengisi siklus_id untuk data lama tanpa menghapus baris', function () {
    $kolam = kolamUji();
    $lama = SiklusKolam::query()->where('kolam_id', $kolam->id)->firstOrFail();
    $lama->update(['status' => 'selesai', 'tanggal_selesai' => '2026-10-01 00:00:00']);
    $baru = SiklusKolam::query()->create([
        'kolam_id' => $kolam->id, 'urutan' => 2, 'jumlah_tebar' => 50, 'target_bobot_g' => 90,
        'status' => 'aktif', 'tanggal_mulai' => '2026-10-01 06:00:00',
    ]);
    $tanpaSiklus = kolamUji();
    DB::table('siklus_kolams')->where('kolam_id', $tanpaSiklus->id)->delete();

    $sampling = fn (int $id, string $tanggal): int => DB::table('sampling_pertumbuhans')->insertGetId([
        'kolam_id' => $id, 'tanggal' => $tanggal, 'jumlah_sampel' => 5, 'bobot_total_sampel_g' => 50, 'panjang_rata_cm' => 9,
    ]);
    $a = $sampling($kolam->id, '2026-09-20');
    $b = $sampling($kolam->id, '2026-10-10');
    $b2 = $sampling($kolam->id, '2026-10-10');
    $c = $sampling($tanpaSiklus->id, '2026-09-20');

    $migrasi = require database_path('migrations/2026_12_20_000000_add_siklus_id_to_riwayat_tables.php');
    $migrasi->isiDataLama();

    $siklus = fn (int $id) => DB::table('sampling_pertumbuhans')->where('id', $id)->value('siklus_id');

    expect($siklus($a))->toBe($lama->id)
        ->and($siklus($b2))->toBe($baru->id)
        ->and($siklus($b))->toBeNull()
        ->and($siklus($c))->toBe(SiklusKolam::query()->where('kolam_id', $tanpaSiklus->id)->value('id'))
        ->and(DB::table('sampling_pertumbuhans')->count())->toBe(4);
});

test('mengubah target kolam menyelaraskan siklus aktif', function () {
    $kolam = kolamUji(empatTimbang(110));

    $this->putJson("/api/kolam/{$kolam->id}", ['bobot_target_panen_g' => 150])->assertOk();

    expect((float) SiklusKolam::query()->where('kolam_id', $kolam->id)->value('target_bobot_g'))->toBe(150.0)
        ->and($this->getJson("/api/kolam/{$kolam->id}/rekomendasi")->json('status'))->toBe('belum siap');
});

test('rencana baru menutup siklus yang sudah punya data, bukan menghapusnya', function () {
    $kolam = kolamUji(empatTimbang(80));
    $lama = SiklusKolam::query()->where('kolam_id', $kolam->id)->value('id');

    app(KolamCycleService::class)->startPlan($kolam, [['jumlah_tebar' => 60, 'target_bobot_g' => 90]]);

    expect(SiklusKolam::query()->find($lama)->status)->toBe('selesai')
        ->and(SamplingPertumbuhan::query()->where('siklus_id', $lama)->count())->toBe(4);
});

test('mulai ulang siklus berjalan tidak menyentuh riwayat siklus lain', function () {
    $kolam = kolamDuaSiklus();
    $this->postJson("/api/kolam/{$kolam->id}/siklus/next")->assertOk();
    $aktif = SiklusKolam::query()->where('kolam_id', $kolam->id)->where('status', 'aktif')->value('id');
    DB::table('sampling_pertumbuhans')->insert([
        'kolam_id' => $kolam->id, 'siklus_id' => $aktif, 'tanggal' => '2026-10-29',
        'jumlah_sampel' => 5, 'bobot_total_sampel_g' => 20, 'panjang_rata_cm' => 6,
    ]);

    $this->postJson("/api/kolam/{$kolam->id}/reset")->assertOk();

    expect(SamplingPertumbuhan::query()->where('siklus_id', $aktif)->count())->toBe(0)
        ->and(SamplingPertumbuhan::query()->count())->toBe(4);
});
