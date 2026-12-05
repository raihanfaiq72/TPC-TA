<?php

use App\Support\ModelPanen;

/**
 * Angka acuan di bawah dihitung dengan referensi_python.py, lalu diverifikasi
 * silang dengan model scikit-learn asli. Bila salah satu nilai berubah, berarti
 * parameter_model.json atau rumus PHP berubah dan keduanya harus diperiksa ulang.
 */
beforeEach(function () {
    $this->model = ModelPanen::dariBerkas(
        dirname(__DIR__, 2).'/storage/app/modelling/parameter_model.json'
    );

    $this->hargaDatar = array_fill(0, 30, 31000.0);
});

test('memprediksi bobot sampling berikutnya sesuai model latih', function () {
    $bobot = $this->model->prediksiBobot([
        'bobot_rata_rata_sampel_g' => 84.723,
        'umur_hari' => 71,
        'hari_ke_sampling_sebelumnya' => 7,
        'pakan_interval_g' => 3253.25,
        'jumlah_ikan_mati_interval_ekor' => 0,
    ]);

    expect($bobot)->toEqualWithDelta(111.244209, 1e-6);
});

test('hari_ke_sampling_sebelumnya kosong memakai interval baku, bukan umur - 1', function () {
    $baku = $this->model->prediksiBobot([
        'bobot_rata_rata_sampel_g' => 20.0,
        'umur_hari' => 70,
        'pakan_interval_g' => 500.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
    ]);

    $tujuh = $this->model->prediksiBobot([
        'bobot_rata_rata_sampel_g' => 20.0,
        'umur_hari' => 70,
        'hari_ke_sampling_sebelumnya' => 7,
        'pakan_interval_g' => 500.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
    ]);

    expect($baku)->toEqualWithDelta($tujuh, 1e-9)
        ->and($baku)->toBeGreaterThan(0);
});

test('fitur di luar rentang latih dipotong dan dilaporkan', function () {
    $dalamRentang = $this->model->prediksiBobot([
        'bobot_rata_rata_sampel_g' => 50.0,
        'umur_hari' => 40,
        'hari_ke_sampling_sebelumnya' => 15,
        'pakan_interval_g' => 1000.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
    ]);

    $diLuar = [
        'bobot_rata_rata_sampel_g' => 50.0,
        'umur_hari' => 40,
        'hari_ke_sampling_sebelumnya' => 69,
        'pakan_interval_g' => 1000.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
    ];

    expect($this->model->prediksiBobot($diLuar))->toEqualWithDelta($dalamRentang, 1e-9)
        ->and($this->model->fiturDiLuarRentang($diLuar))->toBe(['hari_ke_sampling_sebelumnya']);
});

test('bobot di atas rentang latih tidak menghasilkan prediksi liar', function () {
    // 128 g melewati batas atas latih 115,038 g, jadi dipotong ke 115,038 g.
    $bobot = $this->model->prediksiBobot([
        'bobot_rata_rata_sampel_g' => 128.0,
        'umur_hari' => 70,
        'hari_ke_sampling_sebelumnya' => 7,
        'pakan_interval_g' => 3400.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
    ]);

    expect($bobot)->toBeGreaterThan(115.0)
        ->and($bobot)->toBeLessThan(130.0);
});

test('prakiraan harga memakai rata-rata bergerak dan rentang 90 persen', function () {
    // Tanggal target berada 10 hari setelah data terakhir: lebar rentang h=10.
    $hasil = $this->model->prakiraanHarga($this->hargaDatar, '2026-12-03', 10);

    expect($hasil['sumber'])->toBe('prakiraan')
        ->and($hasil['tanggal'])->toBe('2026-12-13')
        ->and($hasil['harga_rp'])->toEqualWithDelta(31000.0, 1e-6)
        ->and($hasil['jarak_dari_data_hari'])->toBe(10)
        ->and($hasil['batas_bawah_rp'])->toEqualWithDelta(29954.147978, 1e-5)
        ->and($hasil['batas_atas_rp'])->toEqualWithDelta(32076.852982, 1e-5);
});

test('lebar rentang menyempit bila target berada di dalam rentang data', function () {
    // Target 2026-11-30 sudah lewat dari data terakhir 2026-12-03.
    $hasil = $this->model->prakiraanHarga($this->hargaDatar, '2026-11-20', 10);

    expect($hasil['sumber'])->toBe('prakiraan')
        ->and($hasil['jarak_dari_data_hari'])->toBeLessThan(0)
        ->and($hasil['batas_atas_rp'] - $hasil['batas_bawah_rp'])->toBeLessThan(2000.0);
});

test('tanggal di luar data nyata memakai skenario musiman tanpa rentang', function () {
    $hasil = $this->model->prakiraanHarga($this->hargaDatar, '2027-03-10', 7);

    expect($hasil['sumber'])->toBe('skenario_pola_musiman')
        ->and($hasil['tanggal'])->toBe('2027-03-17')
        ->and($hasil['harga_rp'])->toEqualWithDelta(30601.881148, 1e-5)
        ->and($hasil['batas_bawah_rp'])->toBeNull()
        ->and($hasil['batas_atas_rp'])->toBeNull();
});

test('rekomendasi menghasilkan break-even dan keputusan yang konsisten', function () {
    $hasil = $this->model->rekomendasi([
        'tanggal_evaluasi' => '2026-11-20',
        'bobot_sekarang_g' => 95.0,
        'target_bobot_g' => 130.0,
        'umur_hari' => 70,
        'hari_ke_sampling_sebelumnya' => 7,
        'pakan_interval_g' => 3400.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
        'jumlah_ikan_ditebar' => 120,
        'jumlah_ikan_mati_kumulatif' => 2,
        'harga_sekarang_rp' => 31000.0,
        'harga_harian_terakhir' => $this->hargaDatar,
    ]);

    expect($hasil['status'])->toBe('ok')
        ->and($hasil['ikan_hidup_ekor'])->toBe(118.0)
        ->and($hasil['biomass_sekarang_kg'])->toEqualWithDelta(11.21, 1e-4)
        ->and($hasil['biomass_target_kg'])->toEqualWithDelta(15.34, 1e-4)
        ->and($hasil['hari_ke_target'])->toEqualWithDelta(9.95, 1e-2)
        ->and($hasil['harga_break_even_rp'])->toEqualWithDelta(26749.15, 1e-2)
        ->and($hasil['margin_break_even_persen'])->toEqualWithDelta(13.71, 1e-2)
        ->and($hasil['keputusan'])->toBe('menunggu')
        ->and($hasil['kepastian'])->toBe('pasti');
});

test('harga sekarang jauh di atas rerata membuat keputusan panen sekarang', function () {
    // Harga 34.000 sementara rerata 30 hari 31.000: justru saat harga tinggi
    // menunggu tidak lagi menguntungkan.
    $hasil = $this->model->rekomendasi([
        'tanggal_evaluasi' => '2026-11-20',
        'bobot_sekarang_g' => 110.0,
        'target_bobot_g' => 113.0,
        'umur_hari' => 70,
        'hari_ke_sampling_sebelumnya' => 7,
        'pakan_interval_g' => 3000.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
        'jumlah_ikan_ditebar' => 120,
        'jumlah_ikan_mati_kumulatif' => 0,
        'harga_sekarang_rp' => 34000.0,
        'harga_harian_terakhir' => $this->hargaDatar,
    ]);

    expect($hasil['keputusan'])->toBe('panen_sekarang')
        ->and($hasil['kepastian'])->toBe('pasti')
        ->and($hasil['harga_break_even_rp'])->toBeGreaterThan($hasil['harga_target_atas_rp']);
});

test('bobot yang tidak bertambah dilaporkan tidak dapat diestimasi', function () {
    $hasil = $this->model->rekomendasi([
        'tanggal_evaluasi' => '2026-11-20',
        'bobot_sekarang_g' => 100.0,
        'target_bobot_g' => 130.0,
        'umur_hari' => 78,
        'hari_ke_sampling_sebelumnya' => 7,
        'pakan_interval_g' => 0.0,
        'jumlah_ikan_mati_interval_ekor' => 0,
        'jumlah_ikan_ditebar' => 120,
        'jumlah_ikan_mati_kumulatif' => 0,
        'harga_sekarang_rp' => 31000.0,
        'harga_harian_terakhir' => $this->hargaDatar,
    ]);

    expect($hasil['status'])->toBe('tidak_dapat_diestimasi')
        ->and($hasil['alasan'])->toContain('tidak bertambah');
});
