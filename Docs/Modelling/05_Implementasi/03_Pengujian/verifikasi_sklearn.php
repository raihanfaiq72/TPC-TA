<?php

declare(strict_types=1);

/**
 * Verifikasi silang: ModelPanen.php harus mereproduksi prediksi sklearn asli
 * pada 318 baris latih. Jalankan setelah verifikasi_sklearn.py.
 *
 * Jalankan: php verifikasi_sklearn.php
 */

require __DIR__ . '/../01_Aplikasi/ModelPanen.php';

$model = ModelPanen::dariBerkas(__DIR__ . '/../01_Aplikasi/parameter_model.json');
$kasus = json_decode(file_get_contents(__DIR__ . '/kasus_sklearn.json'), true, 512, JSON_THROW_ON_ERROR);

$selisihMaks = 0.0;
$jumlah = 0;
$gagal = 0;
$terburuk = null;

foreach ($kasus['baris'] as $baris) {
    $jumlah++;
    $nyata = $model->prediksiBobot($baris['fitur']);
    $selisih = abs($nyata - $baris['harapan_g']);
    if ($selisih > $selisihMaks) {
        $selisihMaks = $selisih;
        $terburuk = [$baris['id'], $baris['harapan_g'], $nyata];
    }
    if ($selisih > 1.0e-6) {
        $gagal++;
    }
}

echo "=== Verifikasi PHP terhadap model sklearn asli ===\n";
echo "Jumlah baris : {$jumlah}\n";
echo "Gagal        : {$gagal}\n";
echo 'Selisih maks : ' . $selisihMaks . " g\n";

if ($terburuk !== null) {
    printf("Baris terburuk: %s (sklearn %.6f g, PHP %.6f g)\n", $terburuk[0], $terburuk[1], $terburuk[2]);
}

if ($gagal > 0) {
    exit(1);
}

echo "\nPHP mereproduksi prediksi sklearn pada seluruh baris latih.\n";
exit(0);
