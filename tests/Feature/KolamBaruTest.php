<?php

use App\Models\Kolam;
use App\Services\HargaPasarService;
use App\Services\PanenRecommendationService;
use Illuminate\Support\Carbon;

/**
 * Skenario database baru: satu kolam, baru dijalankan.
 *
 * Memastikan sistem tidak menampilkan angka menyesatkan ketika data masih
 * minim, dan tetap memberi hasil wajar begitu data dasar tersedia.
 */
function kolamBaru(array $opsi = []): Kolam
{
    $kolamId = DB::table('kolams')->insertGetId([
        'kode' => $opsi['kode'] ?? 'BARU-01',
        'nama' => 'Kolam baru',
        'jenis' => 'terpal',
        'panjang_m' => 3,
        'lebar_m' => 2,
        'tinggi_air_m' => 1,
        'jumlah_ikan_awal' => 120,
        'bobot_awal_rata_g' => 1.2,
        'panjang_awal_rata_cm' => 3.5,
        'koef_a' => 0.028,
        'bobot_target_panen_g' => 130,
        'waktu_mulai_sandbox' => '2026-12-05 06:00:00',
        'waktu_sandbox_sekarang' => '2026-12-05 06:00:00',
    ]);

    DB::table('siklus_kolams')->insert([
        'kolam_id' => $kolamId,
        'urutan' => 1,
        'jumlah_tebar' => 120,
        'target_bobot_g' => 130,
        'status' => 'aktif',
        'tanggal_mulai' => '2026-12-05 06:00:00',
        'jumlah_mati' => 0,
    ]);

    return Kolam::query()->findOrFail($kolamId);
}

function catatPakan(int $kolamId, string $dari, string $sampai, float $gram): void
{
    $jenis = DB::table('jenis_pakans')->insertGetId([
        'merek' => 'Pelet uji',
        'bentuk' => 'apung',
        'protein_persen' => 30,
        'lemak_persen' => 5,
    ]);

    $tanggal = Carbon::parse($dari);
    $akhir = Carbon::parse($sampai);

    while ($tanggal->lessThanOrEqualTo($akhir)) {
        DB::table('log_pakans')->insert([
            'kolam_id' => $kolamId,
            'siklus_id' => DB::table('siklus_kolams')->where('kolam_id', $kolamId)->value('id'),
            'jenis_pakan_id' => $jenis,
            'waktu' => $tanggal->toDateString().' 07:00:00',
            'jumlah_g' => $gram,
            'pemicu' => 'jadwal',
        ]);
        $tanggal->addDay();
    }
}

// Syarat minimal 4 kali timbang diuji di ModelPertumbuhanTest. Berkas ini menguji
// data yang masih minim, jadi syarat itu dilonggarkan lewat config supaya datanya tetap ringkas.
beforeEach(fn () => config(['sandbox.rekomendasi.minimal_sampling_estimasi' => 1]));

test('kolam baru tanpa sampling tidak menampilkan angka apa pun', function () {
    $kolam = kolamBaru();

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam);

    expect($hasil['status'])->toBe('tidak_tersedia')
        ->and($hasil['alasan'])->toContain('sampling')
        ->and($hasil)->not->toHaveKey('harga_break_even_rp');
});

test('sampling pertama tanpa catatan pakan menahan rekomendasi ekonomi', function () {
    $kolam = kolamBaru();

    DB::table('sampling_pertumbuhans')->insert([
        'kolam_id' => $kolam->id,
        'siklus_id' => $kolam->siklusBerjalan()->id,
        'tanggal' => '2026-12-12',
        'jumlah_sampel' => 25,
        'bobot_total_sampel_g' => 62.5,
        'panjang_rata_cm' => 4.5,
        'jumlah_mati' => 0,
    ]);

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam);

    expect($hasil['status'])->toBe('tidak_dapat_diestimasi')
        ->and($hasil['alasan'])->toContain('pakan')
        ->and($hasil['peringatan'])->not->toBeEmpty();
});

test('dengan pakan tercatat, rekomendasi berjalan dan fase awal ditandai', function () {
    $kolam = kolamBaru();

    DB::table('sampling_pertumbuhans')->insert([
        'kolam_id' => $kolam->id,
        'siklus_id' => $kolam->siklusBerjalan()->id,
        'tanggal' => '2026-12-12',
        'jumlah_sampel' => 25,
        'bobot_total_sampel_g' => 62.5,
        'panjang_rata_cm' => 4.5,
        'jumlah_mati' => 0,
    ]);

    catatPakan($kolam->id, '2026-12-05', '2026-12-12', 25.0);

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam);

    expect($hasil['status'])->toBe('ok')
        ->and($hasil['fase'])->toBe('awal')
        ->and($hasil['catatan_fase'])->toContain('fase pertumbuhan cepat')
        ->and($hasil['harga_break_even_rp'])->toBeGreaterThan(0)
        ->and($hasil['penjelasan']['keputusan']['fase'])->toBe('awal');
});

test('tanpa tabel harga, sistem memakai CSV dan tetap berjalan', function () {
    $harga = new HargaPasarService(
        base_path('Docs/Modelling/01_Data/bersih/harga_lele_jakarta_harian_cleaned.csv'),
        30,
        3,
    );

    $ringkasan = $harga->ringkasan();

    expect($ringkasan['jumlah_hari'])->toBeGreaterThan(1000)
        ->and($ringkasan['harga_terakhir_rp'])->toBeGreaterThan(0)
        ->and($ringkasan['diperbarui_pada'])->toBeNull();  // belum pernah refresh
});

test('tanpa tabel harga dan tanpa CSV, muncul pesan yang bisa ditindaklanjuti', function () {
    $harga = new HargaPasarService(null, 30, 3);

    expect(fn () => $harga->ringkasan())
        ->toThrow(RuntimeException::class, 'harga:perbarui');
});

test('kolam baru dengan data lengkap menghasilkan keputusan yang konsisten', function () {
    $kolam = kolamBaru(['kode' => 'BARU-02']);

    foreach (['2026-12-12' => 62.5, '2026-12-19' => 190.0] as $tanggal => $total) {
        DB::table('sampling_pertumbuhans')->insert([
            'kolam_id' => $kolam->id,
            'siklus_id' => $kolam->siklusBerjalan()->id,
            'tanggal' => $tanggal,
            'jumlah_sampel' => 25,
            'bobot_total_sampel_g' => $total,
            'panjang_rata_cm' => 6.2,
            'jumlah_mati' => 0,
        ]);
    }

    catatPakan($kolam->id, '2026-12-05', '2026-12-19', 40.0);

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam);

    expect($hasil['status'])->toBe('ok')
        ->and($hasil['hari_ke_target'])->toBeGreaterThan(0)
        ->and($hasil['hari_ke_target'])->toBeLessThanOrEqual(60)
        ->and($hasil['harga_break_even_rp'])->toBeGreaterThan(0)
        ->and($hasil['margin_break_even_persen'])->toBeGreaterThan(0)
        ->and($hasil['keputusan'])->toBeIn(['menunggu', 'panen_sekarang', 'tidak_pasti'])
        ->and($hasil['biaya_pakan_rp'])->toBeGreaterThan(0);
});
