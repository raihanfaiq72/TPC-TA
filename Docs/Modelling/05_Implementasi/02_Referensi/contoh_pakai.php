<?php

declare(strict_types=1);

/**
 * Contoh pemakaian ModelPanen di luar Laravel.
 *
 * Jalankan: php contoh_pakai.php
 *
 * Di Laravel, bagian "memuat parameter" dan "mengambil harga" diganti dengan
 * singleton di service provider dan query ke tabel harga. Bagian perhitungan
 * tetap sama.
 */

require __DIR__ . '/../01_Aplikasi/ModelPanen.php';

$model = ModelPanen::dariBerkas(__DIR__ . '/../01_Aplikasi/parameter_model.json');

// ---------------------------------------------------------------- data harga
// Di aplikasi, ini berasal dari tabel harga pasar (30 hari terakhir, terlama dulu).
$berkasHarga = __DIR__ . '/../../01_Data/bersih/harga_lele_jakarta_harian_cleaned.csv';
$hargaHarian = [];
if (is_readable($berkasHarga) && ($handle = fopen($berkasHarga, 'r')) !== false) {
    fgetcsv($handle, 0, ',', '"', '\\'); // lewati header
    while (($baris = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
        $hargaHarian[] = (float) $baris[1];
    }
    fclose($handle);
}
$hargaHarian = array_slice($hargaHarian, -30);
$hargaTerakhir = end($hargaHarian);

// -------------------------------------------------------------- data kolam
$masukan = [
    'tanggal_evaluasi' => '2026-11-20',
    'bobot_sekarang_g' => 95.0,          // dari sampling_pertumbuhans.bobot_rata_g
    'target_bobot_g' => 130.0,           // dari siklus_kolams.target_bobot_g
    'umur_hari' => 70,
    'hari_ke_sampling_sebelumnya' => 7,  // selisih tanggal sampling ini dan sebelumnya
    'pakan_interval_g' => 3400.0,        // total pakan sejak sampling sebelumnya
    'jumlah_ikan_mati_interval_ekor' => 0,
    'jumlah_ikan_ditebar' => 120,        // dari siklus_kolams.jumlah_tebar
    'jumlah_ikan_mati_kumulatif' => 2,   // dari siklus_kolams.jumlah_mati
    'harga_sekarang_rp' => $hargaTerakhir,
    'harga_harian_terakhir' => $hargaHarian,
];

$hasil = $model->rekomendasi($masukan);

// ------------------------------------------------------------------- cetak
function rp(float $nilai): string
{
    return 'Rp' . number_format($nilai, 0, ',', '.');
}

echo "=== Rekomendasi panen ===\n";
echo 'Tanggal evaluasi     : ' . $masukan['tanggal_evaluasi'] . "\n";
echo 'Bobot sekarang       : ' . number_format($masukan['bobot_sekarang_g'], 1, ',', '.') . " g\n";
echo 'Target bobot         : ' . number_format($masukan['target_bobot_g'], 1, ',', '.') . " g\n";
echo 'Ikan hidup           : ' . $hasil['ikan_hidup_ekor'] . " ekor\n";
echo 'Harga sekarang       : ' . rp($hasil['harga_sekarang_rp']) . "/kg\n";
echo "\n";

echo "--- Perkiraan pertumbuhan ---\n";
echo 'Prediksi bobot sampling berikutnya : '
    . number_format($hasil['bobot_berikutnya_g'], 2, ',', '.') . " g\n";
echo 'SGR harian                        : '
    . number_format($hasil['sgr_harian'] * 100, 3, ',', '.') . " %/hari\n";
echo 'Perkiraan hari ke target          : ' . $hasil['hari_ke_target'] . " hari\n";
echo 'Perkiraan tanggal target          : ' . $hasil['tanggal_target'] . "\n";
echo "\n";

echo "--- Perbandingan pilihan ---\n";
printf("%-22s %14s %16s %18s\n", 'Pilihan', 'Bobot (kg)', 'Asumsi harga', 'Nilai kotor');
printf("%-22s %14s %16s %18s\n", 'Panen sekarang',
    number_format($hasil['biomass_sekarang_kg'], 2, ',', '.'),
    rp($hasil['harga_sekarang_rp']),
    rp($hasil['nilai_sekarang_rp']));
printf("%-22s %14s %16s %18s\n", 'Menunggu target',
    number_format($hasil['biomass_target_kg'], 2, ',', '.'),
    rp($hasil['harga_target_rp']),
    rp($hasil['nilai_target_kotor_rp']));
echo "\n";

echo 'Sumber harga target : ' . $hasil['sumber_harga_target'] . "\n";
if ($hasil['harga_target_bawah_rp'] !== null) {
    echo 'Rentang 90%         : ' . rp($hasil['harga_target_bawah_rp'])
        . ' – ' . rp($hasil['harga_target_atas_rp']) . "/kg\n";
}
echo 'Biaya pakan menunggu: ' . rp($hasil['biaya_pakan_rp']) . "\n";
echo 'Nilai bersih menunggu: ' . rp($hasil['nilai_target_bersih_rp']) . "\n";
echo 'Harga break-even    : ' . rp($hasil['harga_break_even_rp']) . "/kg\n";
echo 'Margin break-even   : ' . $hasil['margin_break_even_persen'] . " %\n";
echo "\n";

echo 'KEPUTUSAN : ' . strtoupper($hasil['keputusan'])
    . ' (' . $hasil['kepastian'] . ")\n";
echo 'ALASAN    : ' . $hasil['alasan'] . "\n";
