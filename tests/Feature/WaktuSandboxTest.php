<?php

use App\Models\Kolam;
use App\Services\HargaPasarService;
use App\Services\PanenRecommendationService;
use App\Support\ModelPanen;
use Illuminate\Support\Carbon;

/**
 * Menguji hubungan antara waktu sandbox dan waktu harga nyata.
 *
 * Sandbox berjalan lebih cepat dan bisa sampai 2030, sedangkan harga nyata
 * hanya sampai hari ini. Aturan yang harus terjaga:
 *   - harga tidak pernah diambil dari masa depan relatif tanggal evaluasi;
 *   - lebar rentang mengikuti jarak ke data nyata, bukan jarak sandbox;
 *   - selisih waktu selalu dilaporkan, bukan disembunyikan.
 */
function isiHargaWaktu(array $baris): void
{
    foreach ($baris as $tanggal => $harga) {
        DB::table('harga_pasars')->insert([
            'tanggal' => $tanggal,
            'harga_rp' => $harga,
            'komoditas' => 'Ikan Lele',
            'level_harga' => 'eceran pasar',
            'wilayah' => 'DKI Jakarta',
            'satuan' => 'Rp/kg',
            'sumber' => 'Info Pangan Jakarta',
            'diambil_pada' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

function seriHarianWaktu(string $sampai, int $jumlah = 40, float $harga = 30000.0): array
{
    $akhir = Carbon::parse($sampai);
    $baris = [];
    for ($i = $jumlah - 1; $i >= 0; $i--) {
        $baris[$akhir->copy()->subDays($i)->toDateString()] = $harga;
    }

    return $baris;
}

function kolamSampelWaktu(array $sampel, string $mulai = '2026-11-20'): Kolam
{
    $kolamId = DB::table('kolams')->insertGetId([
        'kode' => 'WKT-'.substr(md5($mulai.microtime()), 0, 6),
        'nama' => 'Kolam uji waktu',
        'jenis' => 'terpal',
        'panjang_m' => 3,
        'lebar_m' => 2,
        'tinggi_air_m' => 1,
        'jumlah_ikan_awal' => 120,
        'bobot_awal_rata_g' => 1.2,
        'panjang_awal_rata_cm' => 3.5,
        'koef_a' => 0.028,
        'bobot_target_panen_g' => 130,
        'waktu_mulai_sandbox' => $mulai.' 06:00:00',
        'waktu_sandbox_sekarang' => $mulai.' 06:00:00',
    ]);

    $siklusId = DB::table('siklus_kolams')->insertGetId([
        'kolam_id' => $kolamId,
        'urutan' => 1,
        'jumlah_tebar' => 120,
        'target_bobot_g' => 130,
        'status' => 'aktif',
        'tanggal_mulai' => $mulai.' 06:00:00',
        'jumlah_mati' => 0,
    ]);

    $jenis = DB::table('jenis_pakans')->insertGetId([
        'merek' => 'Pelet uji',
        'bentuk' => 'apung',
        'protein_persen' => 30,
        'lemak_persen' => 5,
    ]);

    foreach ($sampel as $tanggal => $total) {
        DB::table('sampling_pertumbuhans')->insert([
            'kolam_id' => $kolamId,
            'siklus_id' => $siklusId,
            'tanggal' => $tanggal,
            'jumlah_sampel' => 25,
            'bobot_total_sampel_g' => $total,
            'panjang_rata_cm' => 10.0,
            'jumlah_mati' => 0,
        ]);

        for ($d = 0; $d < 7; $d++) {
            DB::table('log_pakans')->insert([
                'kolam_id' => $kolamId,
                'siklus_id' => $siklusId,
                'jenis_pakan_id' => $jenis,
                'waktu' => Carbon::parse($tanggal)->addDays($d)->toDateString().' 07:00:00',
                'jumlah_g' => 500,
                'pemicu' => 'jadwal',
            ]);
        }
    }

    return Kolam::query()->findOrFail($kolamId);
}

// Syarat minimal 4 kali timbang diuji di ModelPertumbuhanTest. Berkas ini menguji
// hubungan waktu dan harga, jadi syarat itu dilonggarkan lewat config supaya datanya tetap ringkas.
beforeEach(fn () => config(['sandbox.rekomendasi.minimal_sampling_estimasi' => 1]));

test('harga tidak pernah diambil setelah tanggal evaluasi', function () {
    // Harga naik tajam setelah tanggal 10 Des.
    isiHargaWaktu(seriHarianWaktu('2026-12-20', 60, 30000.0));
    DB::table('harga_pasars')->where('tanggal', '>', '2026-12-11')->update(['harga_rp' => 90000.0]);

    $kolam = kolamSampelWaktu(['2026-12-04' => 62.5, '2026-12-11' => 190.0], '2026-11-20');

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam, '2026-12-11');

    // Tanggal 11 Des memakai harga 11 Des (30.000), bukan 90.000 dari masa depan.
    expect($hasil['harga_sekarang_rp'])->toBe(30000.0)
        ->and($hasil['penjelasan']['harga']['tanggal'])->toBe('2026-12-11');
});

test('lebar rentang mengikuti jarak ke data, bukan jarak sandbox', function () {
    $model = app(ModelPanen::class);
    $seri = array_fill(0, 30, 30000.0);

    // Sandbox acuan 1 hari setelah data (jarak 1) vs 30 hari setelah data.
    $dekat = $model->prakiraanHarga($seri, '2026-12-05', 1, '2026-12-05');
    $jauh = $model->prakiraanHarga($seri, '2027-01-03', 1, '2026-12-05');

    $lebarDekat = $dekat['batas_atas_rp'] - $dekat['batas_bawah_rp'];
    $lebarJauh = $jauh['batas_atas_rp'] - $jauh['batas_bawah_rp'];

    expect($jauh['jarak_dari_data_hari'])->toBe(30)
        ->and($dekat['jarak_dari_data_hari'])->toBe(1)
        ->and($lebarJauh)->toBeGreaterThan($lebarDekat);
});

test('target lebih dari 45 hari setelah data memakai skenario', function () {
    $model = app(ModelPanen::class);
    $seri = array_fill(0, 30, 30000.0);

    $hasil = $model->prakiraanHarga($seri, '2027-01-04', 1, '2026-12-05');

    // 2027-01-05 berjarak 31 hari dari 2026-12-05: masih prakiraan.
    expect($hasil['sumber'])->toBe('prakiraan');

    $jauh = $model->prakiraanHarga($seri, '2027-03-01', 1, '2026-12-05');
    expect($jauh['sumber'])->toBe('skenario_pola_musiman')
        ->and($jauh['batas_bawah_rp'])->toBeNull();
});

test('sandbox yang sudah melewati harga ditandai historis dengan selisih hari', function () {
    isiHargaWaktu(seriHarianWaktu('2026-12-05', 60, 31000.0));

    $kolam = kolamSampelWaktu(['2026-12-18' => 62.5, '2026-12-25' => 190.0], '2026-12-05');

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam, '2026-12-25');

    expect($hasil['harga_status'])->toBe('historis')
        ->and($hasil['penjelasan']['harga']['selisih_hari'])->toBe(20)
        ->and($hasil['penjelasan']['harga']['catatan'])->toContain('harga pasar nyata baru tercatat sampai')
        ->and($hasil['harga_sekarang_rp'])->toBe(31000.0);
});

test('sampling lebih awal daripada seluruh data harga ditandai sebelum_data', function () {
    isiHargaWaktu(seriHarianWaktu('2026-12-05', 20, 31000.0));

    // Kolam mulai 1 Nov, data harga mulai 16 Nov.
    $kolam = kolamSampelWaktu(['2026-11-10' => 62.5], '2026-11-01');

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam, '2026-11-10');

    expect($hasil['harga_status'])->toBe('sebelum_data')
        ->and($hasil['penjelasan']['harga']['catatan'])->toContain('belum mencakup tanggal sandbox');
});

test('siklus dipilih menurut tanggal sampling, bukan siklus terbaru', function () {
    isiHargaWaktu(seriHarianWaktu('2026-12-05', 60, 31000.0));

    $kolam = kolamSampelWaktu(['2026-11-27' => 62.5, '2026-12-04' => 190.0], '2026-11-20');

    // Tambahkan siklus kedua yang mulai setelah sampling.
    DB::table('siklus_kolams')->where('kolam_id', $kolam->id)->update([
        'status' => 'selesai',
        'tanggal_selesai' => '2026-12-10 00:00:00',
    ]);
    DB::table('siklus_kolams')->insert([
        'kolam_id' => $kolam->id,
        'urutan' => 2,
        'jumlah_tebar' => 100,
        'target_bobot_g' => 999,
        'status' => 'aktif',
        'tanggal_mulai' => '2026-12-11 00:00:00',
        'jumlah_mati' => 0,
    ]);

    $hasil = app(PanenRecommendationService::class)->untukKolam($kolam, '2026-12-04');

    expect($hasil['siklus_urutan'])->toBe(1)
        ->and($hasil['bobot_target_g'])->toBe(130.0);
});

test('kolam dengan dua siklus memakai target siklus yang sesuai', function () {
    isiHargaWaktu(seriHarianWaktu('2026-12-05', 60, 31000.0));

    $kolam = kolamSampelWaktu(
        ['2026-11-27' => 62.5, '2026-12-04' => 190.0],
        '2026-11-20',
    );

    DB::table('siklus_kolams')->where('kolam_id', $kolam->id)->update([
        'status' => 'selesai',
        'tanggal_selesai' => '2026-12-08 00:00:00',
    ]);
    $siklusDua = DB::table('siklus_kolams')->insertGetId([
        'kolam_id' => $kolam->id,
        'urutan' => 2,
        'jumlah_tebar' => 100,
        'target_bobot_g' => 120,
        'status' => 'aktif',
        'tanggal_mulai' => '2026-12-09 00:00:00',
        'jumlah_mati' => 0,
    ]);

    // Sampling siklus 2.
    DB::table('sampling_pertumbuhans')->insert([
        'kolam_id' => $kolam->id,
        'siklus_id' => $siklusDua,
        'tanggal' => '2026-12-16',
        'jumlah_sampel' => 25,
        'bobot_total_sampel_g' => 62.5,
        'panjang_rata_cm' => 5.0,
        'jumlah_mati' => 0,
    ]);

    $siklus1 = app(PanenRecommendationService::class)->untukKolam($kolam, '2026-12-04');
    $siklus2 = app(PanenRecommendationService::class)->untukKolam($kolam, '2026-12-16');

    expect($siklus1['siklus_urutan'])->toBe(1)
        ->and($siklus1['bobot_target_g'])->toBe(130.0)
        ->and($siklus2['siklus_urutan'])->toBe(2)
        ->and($siklus2['bobot_target_g'])->toBe(120.0);
});
