<?php

use App\Models\Kolam;
use App\Services\PanenRecommendationService;
use Database\Seeders\JenisPakanSeeder;

/**
 * Memastikan lapisan basis data menyusun fitur dengan aturan yang sama seperti
 * saat model dilatih: umur hari pertama = 1, pakan dijumlah sejak sampling
 * sebelumnya, dan kematian diambil dari tabel ikans.
 */
function buatKolamDenganRiwayat(array $sampling, array $pakanHarian, array $opsi = []): Kolam
{
    $kolamId = DB::table('kolams')->insertGetId([
        'kode' => $opsi['kode'] ?? 'UJI-01',
        'nama' => 'Kolam uji PANEN',
        'jenis' => 'terpal',
        'panjang_m' => 3,
        'lebar_m' => 2,
        'tinggi_air_m' => 1,
        'jumlah_ikan_awal' => 120,
        'bobot_awal_rata_g' => 1.2,
        'panjang_awal_rata_cm' => 3.5,
        'koef_a' => 0.0152,
        'bobot_target_panen_g' => 100,
        'waktu_mulai_sandbox' => '2026-10-01 06:00:00',
        'waktu_sandbox_sekarang' => '2026-11-01 06:00:00',
    ]);

    $siklusId = DB::table('siklus_kolams')->insertGetId([
        'kolam_id' => $kolamId,
        'urutan' => 1,
        'jumlah_tebar' => 120,
        'target_bobot_g' => 130,
        'status' => 'aktif',
        'tanggal_mulai' => '2026-10-01 06:00:00',
        'jumlah_mati' => 0,
    ]);

    foreach ($sampling as [$tanggal, $rataG, $jumlahMati]) {
        DB::table('sampling_pertumbuhans')->insert([
            'kolam_id' => $kolamId,
            'siklus_id' => $siklusId,
            'tanggal' => $tanggal,
            'jumlah_sampel' => 20,
            'bobot_total_sampel_g' => $rataG * 20,
            'panjang_rata_cm' => 12.0,
            'jumlah_mati' => $jumlahMati,
        ]);
    }

    $jenisPakanId = DB::table('jenis_pakans')->value('id');
    foreach ($pakanHarian as [$tanggal, $gram]) {
        DB::table('log_pakans')->insert([
            'kolam_id' => $kolamId,
            'siklus_id' => $siklusId,
            'jenis_pakan_id' => $jenisPakanId,
            'waktu' => $tanggal.' 07:00:00',
            'jumlah_g' => $gram,
            'pemicu' => 'jadwal',
        ]);
    }

    return Kolam::query()->findOrFail($kolamId);
}

// Syarat minimal 4 kali timbang diuji di ModelPertumbuhanTest. Berkas ini menguji
// penyusunan fitur, jadi syarat itu dilonggarkan lewat config supaya datanya tetap ringkas.
beforeEach(fn () => config(['sandbox.rekomendasi.minimal_sampling_estimasi' => 1]));

beforeEach(function () {
    $this->seed(JenisPakanSeeder::class);
});

test('fitur disusun mengikuti konvensi data latih', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0], ['2026-10-22', 75.0, 0]],
        pakanHarian: [['2026-10-17', 900.0], ['2026-10-20', 600.0]],
    );

    $masukan = app(PanenRecommendationService::class)->masukan($kolam);

    expect($masukan['nilai']['umur_hari'])->toBe(22.0)
        ->and($masukan['nilai']['hari_ke_sampling_sebelumnya'])->toBe(7.0)
        ->and($masukan['nilai']['pakan_interval_g'])->toBe(1500.0)
        ->and($masukan['nilai']['bobot_sekarang_g'])->toBe(75.0)
        ->and($masukan['nilai']['target_bobot_g'])->toBe(130.0);
});

test('sampling pertama memakai awal siklus sebagai batas bawah pakan', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0]],
        pakanHarian: [['2026-10-05', 400.0], ['2026-10-12', 600.0], ['2026-10-20', 999.0]],
    );

    $masukan = app(PanenRecommendationService::class)->masukan($kolam);

    // Hanya pakan 2026-10-01 s/d 2026-10-15 yang dihitung.
    expect($masukan['nilai']['pakan_interval_g'])->toBe(1000.0)
        ->and($masukan['nilai']['umur_hari'])->toBe(15.0)
        ->and($masukan['nilai']['hari_ke_sampling_sebelumnya'])->toBeNull();
});

test('kematian diambil dari tabel ikans dan dibatasi tanggal sampling', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0], ['2026-10-22', 75.0, 0]],
        pakanHarian: [],
    );

    foreach ([['2026-10-18', 'mati'], ['2026-10-20', 'mati'], ['2026-10-25', 'mati']] as $i => [$tanggal, $status]) {
        DB::table('ikans')->insert([
            'kolam_id' => $kolam->id,
            'kode' => "UJI-F{$i}",
            'faktor_genetik' => 1.0,
            'preferensi_zona' => 0.5,
            'bobot_awal_g' => 1.2,
            'panjang_awal_cm' => 3.5,
            'bobot_g' => 50.0,
            'panjang_cm' => 12.0,
            'zona_id' => 0,
            'status' => $status,
            'tanggal_mati' => $tanggal,
        ]);
    }

    $masukan = app(PanenRecommendationService::class)->masukan($kolam);

    // Dua mati sebelum 2026-10-22, satu setelahnya tidak dihitung.
    expect($masukan['nilai']['jumlah_ikan_mati_interval_ekor'])->toBe(2)
        ->and($masukan['nilai']['jumlah_ikan_mati_kumulatif'])->toBe(2);
});

test('siklus dipilih menurut tanggal sampling, bukan siklus terbaru', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0]],
        pakanHarian: [],
    );

    DB::table('siklus_kolams')->where('kolam_id', $kolam->id)->update([
        'status' => 'selesai',
        'tanggal_selesai' => '2026-10-31 00:00:00',
        'target_bobot_g' => 130,
    ]);
    DB::table('siklus_kolams')->insert([
        'kolam_id' => $kolam->id,
        'urutan' => 2,
        'jumlah_tebar' => 100,
        'target_bobot_g' => 999,
        'status' => 'aktif',
        'tanggal_mulai' => '2026-11-01 00:00:00',
        'jumlah_mati' => 0,
    ]);

    $masukan = app(PanenRecommendationService::class)->masukan($kolam, '2026-10-15');

    expect($masukan['meta']['siklus_urutan'])->toBe(1)
        ->and($masukan['nilai']['target_bobot_g'])->toBe(130.0)
        ->and($masukan['nilai']['umur_hari'])->toBe(15.0);
});

test('kolam tanpa sampling dilaporkan tidak tersedia, bukan error', function () {
    $kolam = buatKolamDenganRiwayat(sampling: [], pakanHarian: []);

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam);

    expect($hasil['status'])->toBe('tidak_tersedia')
        ->and($hasil['alasan'])->toContain('sampling');
});

test('rekomendasi lengkap konsisten dengan hasil model', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0], ['2026-10-22', 75.0, 0]],
        pakanHarian: [['2026-10-17', 1800.0], ['2026-10-20', 1200.0]],
    );

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam);

    expect($hasil['status'])->toBe('ok')
        ->and($hasil['biomass_sekarang_kg'])->toEqualWithDelta(75.0 * 120 / 1000, 1e-4)
        ->and($hasil['keputusan'])->toBeIn(['menunggu', 'panen_sekarang', 'tidak_pasti'])
        ->and($hasil['harga_break_even_rp'])->toBeGreaterThan(0)
        ->and($hasil['sumber_harga_target'])->toBeIn(['prakiraan', 'skenario_pola_musiman']);
});

test('endpoint panen mengembalikan hasil model lengkap', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0], ['2026-10-22', 75.0, 0]],
        pakanHarian: [['2026-10-17', 1800.0], ['2026-10-20', 1200.0]],
    );

    $response = $this->getJson("/api/kolam/{$kolam->id}/panen");

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonStructure([
            'status',
            'keputusan',
            'kepastian',
            'alasan',
            'hari_ke_target',
            'tanggal_target',
            'harga_sekarang_rp',
            'harga_target_rp',
            'harga_break_even_rp',
            'margin_break_even_persen',
            'nilai_sekarang_rp',
            'nilai_target_bersih_rp',
            'sumber_harga_target',
            'riwayat_sampling',
            'prakiraan_bobot',
            'lingkungan' => ['suhu', 'ph', 'do', 'amonia'],
            'harga_terakhir' => ['tanggal', 'harga_rp'],
        ]);

    expect($response->json('riwayat_sampling'))->toHaveCount(2)
        ->and($response->json('harga_sekarang_rp'))->toBeGreaterThan(0)
        ->and($response->json('harga_break_even_rp'))->toBeGreaterThan(0);
});

test('endpoint panen menjelaskan asal tanggal, harga, dan break-even', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0], ['2026-10-22', 75.0, 0]],
        pakanHarian: [['2026-10-17', 1800.0], ['2026-10-20', 1200.0]],
    );

    $response = $this->getJson("/api/kolam/{$kolam->id}/panen")->assertOk();

    $response->assertJsonPath('penjelasan.waktu.kalender', 'sandbox')
        ->assertJsonStructure([
            'penjelasan' => [
                'waktu' => ['tanggal_evaluasi', 'kalender', 'catatan'],
                'harga' => ['nilai_rp', 'tanggal', 'umur_hari', 'status', 'sumber', 'level', 'wilayah', 'arti', 'catatan'],
                'harga_target' => ['nilai_rp', 'status', 'arti', 'catatan'],
                'break_even' => ['nilai_rp', 'margin_persen', 'rumus', 'contoh', 'arti', 'cara_baca', 'catatan'],
                'keputusan' => ['nilai', 'kepastian', 'ringkas', 'arti_kepastian'],
            ],
        ]);

    $penjelasan = $response->json('penjelasan');

    // Rumus break-even harus bisa direproduksi dari angka yang dikirim.
    $contoh = $penjelasan['break_even']['contoh'];
    $hitung = ($contoh['nilai_sekarang_rp'] + $contoh['biaya_pakan_rp']) / $contoh['biomass_target_kg'];

    expect($hitung)->toEqualWithDelta($penjelasan['break_even']['nilai_rp'], 0.01)
        ->and($penjelasan['harga']['status'])->toBeIn(['historis', 'terkini'])
        ->and($penjelasan['break_even']['cara_baca'])->toContain('menunggu lebih untung')
        ->and($penjelasan['harga']['arti'])->toContain('pembudidaya');
});

test('tanggal sandbox setelah data harga ditandai historis dan skenario', function () {
    // Sampling 2027-02-13 melewati data harga yang berhenti 2026-12-03.
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2027-02-06', 60.0, 0], ['2027-02-13', 72.0, 0]],
        pakanHarian: [['2027-02-09', 2000.0]],
    );

    $penjelasan = $this->getJson("/api/kolam/{$kolam->id}/panen")->assertOk()->json('penjelasan');

    expect($penjelasan['harga']['status'])->toBe('historis')
        ->and($penjelasan['harga']['umur_hari'])->toBeGreaterThan(0)
        ->and($penjelasan['harga']['catatan'])->toContain('harga pasar nyata baru tercatat sampai')
        ->and($penjelasan['harga_target']['status'])->toBe('skenario')
        ->and($penjelasan['harga_target']['arti'])->toContain('Bukan prakiraan');
});

test('rekomendasi yang disimpan saat timbang memuat angka ekonomi', function () {
    $kolam = buatKolamDenganRiwayat(
        sampling: [['2026-10-15', 50.0, 0], ['2026-10-22', 75.0, 0]],
        pakanHarian: [['2026-10-17', 1800.0], ['2026-10-20', 1200.0]],
    );

    // GET tidak lagi menyimpan; penyimpanan terjadi saat sampling dicatat.
    app(PanenRecommendationService::class)->simpan($kolam);

    $baris = DB::table('rekomendasi_panens')
        ->where('kolam_id', $kolam->id)
        ->orderByDesc('id')
        ->first();

    expect($baris)->not->toBeNull()
        ->and($baris->keputusan)->toBeIn(['menunggu', 'panen_sekarang', 'tidak_pasti'])
        ->and((float) $baris->harga_break_even_rp)->toBeGreaterThan(0)
        ->and($baris->status)->toBeIn(['belum siap', 'hampir siap', 'siap panen']);
});

test('endpoint panen mengembalikan 404 untuk kolam yang tidak ada', function () {
    $this->getJson('/api/kolam/999999/panen')
        ->assertNotFound()
        ->assertJsonPath('message', 'Kolam tidak ditemukan.');
});
