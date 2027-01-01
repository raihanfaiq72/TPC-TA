<?php

use App\Services\PanenRecommendationService;
use App\Support\ModelPanen;
use Illuminate\Support\Facades\Artisan;

function modelUji(): ModelPanen
{
    return app(ModelPanen::class);
}

test('prediksi tidak bergantung pada ukuran kolam untuk ransum per ekor yang sama', function () {
    $prediksi = array_map(fn (int $ekor): float => modelUji()->prediksiBobot([
        'bobot_rata_rata_sampel_g' => 80.0, 'umur_hari' => 68, 'hari_ke_sampling_sebelumnya' => 7,
    ] + ModelPanen::fiturPopulasi(28.0 * $ekor, 0, $ekor)), [50, 112, 1300]);

    expect($prediksi[0])->toEqualWithDelta($prediksi[1], 1e-9)
        ->and($prediksi[2])->toEqualWithDelta($prediksi[1], 1e-9)
        ->and($prediksi[1])->toBeGreaterThan(80.0);
});

test('jeda sampling 14 hari tidak menggandakan estimasi hari', function () {
    $fitur = ['bobot_rata_rata_sampel_g' => 60.0, 'umur_hari' => 60] + ModelPanen::fiturPopulasi(2500, 0, 112);
    $hasil = modelUji()->estimasiHariKeTarget(60.0, 100.0, $fitur + ['hari_ke_sampling_sebelumnya' => 14]);
    $berikutnya = modelUji()->prediksiBobot($fitur + ['hari_ke_sampling_sebelumnya' => 14]);

    expect($hasil['sgr_harian'])->toEqualWithDelta(log($berikutnya / 60.0) / 7, 1e-12);
});

test('biaya pakan per hari tetap memakai jeda sebenarnya', function () {
    $dasar = [
        'tanggal_evaluasi' => '2026-11-20', 'bobot_sekarang_g' => 80.0, 'target_bobot_g' => 100.0,
        'umur_hari' => 68, 'hari_ke_sampling_sebelumnya' => 14, 'pakan_interval_g' => 3900.0,
        'jumlah_ikan_mati_interval_ekor' => 0, 'jumlah_ikan_ditebar' => 112,
        'harga_sekarang_rp' => 31000.0, 'harga_harian_terakhir' => array_fill(0, 30, 31000.0),
    ];
    $tujuh = modelUji()->rekomendasi($dasar + ['interval_hari' => 7]);
    $empatBelas = modelUji()->rekomendasi($dasar + ['interval_hari' => 14]);

    expect($empatBelas['hari_ke_target'])->toBe($tujuh['hari_ke_target'])
        ->and($empatBelas['biaya_pakan_rp'])->toEqualWithDelta($tujuh['biaya_pakan_rp'] / 2, 0.02);
});

test('kasus uji kesetaraan Python tetap sama di aplikasi', function () {
    $kasus = json_decode(file_get_contents(base_path('Docs/Modelling/05_Implementasi/03_Pengujian/kasus_uji.json')), true);
    $jumlah = 0;

    foreach ($kasus['rekomendasi'] as $k) {
        $hasil = modelUji()->rekomendasi($k['masukan']);
        foreach ($k['harapan'] as $nama => $nilai) {
            is_numeric($nilai)
                ? expect((float) $hasil[$nama])->toEqualWithDelta((float) $nilai, 1e-2)
                : expect($hasil[$nama])->toEqual($nilai);
        }
        $jumlah++;
    }

    expect($jumlah)->toBeGreaterThan(50);
})->skip(fn () => ! is_file(base_path('Docs/Modelling/05_Implementasi/03_Pengujian/kasus_uji.json')));

test('salinan model dan parameter di dokumentasi sama dengan yang dipakai aplikasi', function () {
    $dok = base_path('Docs/Modelling/05_Implementasi/01_Aplikasi');

    // Salinan dokumentasi sengaja tanpa namespace supaya bisa dijalankan sendiri.
    $tanpaNamespace = str_replace("namespace App\\Support;\n\n", '', file_get_contents(app_path('Support/ModelPanen.php')));

    expect(file_get_contents("{$dok}/ModelPanen.php"))->toBe($tanpaNamespace)
        ->and(sha1_file("{$dok}/parameter_model.json"))->toBe(sha1_file(storage_path('app/modelling/parameter_model.json')));
});

test('estimasi hari ditahan bila timbang kurang dari 4 kali tetapi status tetap ada', function () {
    $tiga = kolamUji(array_slice(empatTimbang(80), 1), ['pakan_harian_g' => 400]);
    $empat = kolamUji(empatTimbang(80), ['pakan_harian_g' => 400]);
    $hasil = app(PanenRecommendationService::class)->untukKolam($tiga);

    expect($hasil['status'])->toBe('ditahan')
        ->and($hasil)->not->toHaveKey('hari_ke_target')
        ->and($hasil['alasan'])->toContain('4 kali')->toContain('3 kali')
        ->and($hasil['status_panen']['status'])->toBe('belum siap')
        ->and(app(PanenRecommendationService::class)->untukKolam($empat)['hari_ke_target'])->toBeGreaterThan(0);
});

test('fitur di luar rentang latih diperingatkan di API dan CLI', function () {
    // 2 kg per hari untuk 100 ekor = 140 g per ekor per minggu, di atas 35,5 g.
    $kolam = kolamUji(empatTimbang(80), ['pakan_harian_g' => 2000]);
    $json = $this->getJson("/api/kolam/{$kolam->id}/panen")->assertOk()->json();
    Artisan::call('panen:rekomendasi', ['kolam' => $kolam->id]);

    expect($json['fitur_di_luar_rentang'])->toContain('pakan_per_ekor_g')
        ->and(implode(' ', $json['peringatan']))->toContain('di luar jangkauan data latih')->toContain('Pakan per ekor')
        ->and(Artisan::output())->toContain('di luar jangkauan data latih');
});
