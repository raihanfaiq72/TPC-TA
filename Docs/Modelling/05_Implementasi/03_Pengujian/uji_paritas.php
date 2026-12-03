<?php

declare(strict_types=1);

/**
 * Uji paritas: menjalankan ModelPanen.php pada kasus_uji.json dan membandingkan
 * hasilnya dengan jawaban acuan dari referensi_python.py.
 *
 * Jalankan: php uji_paritas.php
 * Kode keluar 0 berarti semua kasus cocok.
 */

require __DIR__ . '/../01_Aplikasi/ModelPanen.php';

const TOLERANSI = 1.0e-6;

$model = ModelPanen::dariBerkas(__DIR__ . '/../01_Aplikasi/parameter_model.json');
$kasus = json_decode(file_get_contents(__DIR__ . '/kasus_uji.json'), true, 512, JSON_THROW_ON_ERROR);

$jumlahKasus = 0;
$jumlahGagal = 0;
$selisihMaks = 0.0;
$pesanGagal = [];

/**
 * Bandingkan dua nilai secara rekursif. Angka dibandingkan dengan toleransi,
 * nilai null dan string harus sama persis.
 */
function bandingkan(mixed $harapan, mixed $nyata, string $jalur, float &$selisihMaks, array &$gagal): void
{
    if ($harapan === null || $nyata === null) {
        if ($harapan !== $nyata) {
            $gagal[] = "{$jalur}: harapan " . var_export($harapan, true)
                . ', nyata ' . var_export($nyata, true);
        }

        return;
    }

    if (is_bool($harapan) || is_string($harapan)) {
        if ($harapan !== $nyata) {
            $gagal[] = "{$jalur}: harapan " . var_export($harapan, true)
                . ', nyata ' . var_export($nyata, true);
        }

        return;
    }

    if (is_array($harapan)) {
        foreach ($harapan as $kunci => $nilai) {
            if (!array_key_exists($kunci, $nyata)) {
                $gagal[] = "{$jalur}.{$kunci}: kunci tidak ada pada hasil";
                continue;
            }
            bandingkan($nilai, $nyata[$kunci], "{$jalur}.{$kunci}", $selisihMaks, $gagal);
        }

        return;
    }

    $selisih = abs((float) $harapan - (float) $nyata);
    $selisihMaks = max($selisihMaks, $selisih);
    if ($selisih > TOLERANSI) {
        $gagal[] = "{$jalur}: harapan {$harapan}, nyata {$nyata} (selisih {$selisih})";
    }
}

// ------------------------------------------------------------- pertumbuhan
foreach ($kasus['pertumbuhan'] as $k) {
    $jumlahKasus++;
    $gagal = [];
    $nyata = ['bobot_berikutnya_g' => round($model->prediksiBobot($k['masukan']), 6)];
    bandingkan($k['harapan'], $nyata, $k['id'], $selisihMaks, $gagal);
    if ($gagal !== []) {
        $jumlahGagal++;
        $pesanGagal[] = implode("\n  ", array_merge([$k['id']], $gagal));
    }
}

// ---------------------------------------------------------------- estimasi
foreach ($kasus['estimasi'] as $k) {
    $jumlahKasus++;
    $gagal = [];
    $m = $k['masukan'];
    $hasil = $model->estimasiHariKeTarget(
        (float) $m['bobot_sekarang_g'],
        (float) $m['target_bobot_g'],
        $m['fitur'],
        $m['interval_hari'] === null ? null : (float) $m['interval_hari']
    );
    $nyata = $hasil === null ? null : [
        'hari_ke_target' => round($hasil['hari_ke_target'], 6),
        'sgr_harian' => $hasil['sgr_harian'] === null ? null : round($hasil['sgr_harian'], 9),
        'bobot_berikutnya_g' => round($hasil['bobot_berikutnya_g'], 6),
        'sgr_dari' => $hasil['sgr_dari'],
    ];
    bandingkan($k['harapan'], $nyata, $k['id'], $selisihMaks, $gagal);
    if ($gagal !== []) {
        $jumlahGagal++;
        $pesanGagal[] = implode("\n  ", array_merge([$k['id']], $gagal));
    }
}

// ------------------------------------------------------------------- harga
foreach ($kasus['harga'] as $k) {
    $jumlahKasus++;
    $gagal = [];
    $m = $k['masukan'];
    $hasil = $model->prakiraanHarga($m['harga_harian_terakhir'], $m['tanggal_acuan'],
        (int) $m['horizon_hari']);
    $nyata = [
        'tanggal' => $hasil['tanggal'],
        'harga_rp' => round($hasil['harga_rp'], 6),
        'sumber' => $hasil['sumber'],
        'batas_bawah_rp' => $hasil['batas_bawah_rp'] === null
            ? null : round($hasil['batas_bawah_rp'], 6),
        'batas_atas_rp' => $hasil['batas_atas_rp'] === null
            ? null : round($hasil['batas_atas_rp'], 6),
    ];
    bandingkan($k['harapan'], $nyata, $k['id'], $selisihMaks, $gagal);
    if ($gagal !== []) {
        $jumlahGagal++;
        $pesanGagal[] = implode("\n  ", array_merge([$k['id']], $gagal));
    }
}

// -------------------------------------------------------------- rekomendasi
foreach ($kasus['rekomendasi'] as $k) {
    $jumlahKasus++;
    $gagal = [];
    $nyata = $model->rekomendasi($k['masukan']);
    bandingkan($k['harapan'], $nyata, $k['id'], $selisihMaks, $gagal);
    if ($gagal !== []) {
        $jumlahGagal++;
        $pesanGagal[] = implode("\n  ", array_merge([$k['id']], $gagal));
    }
}

echo "=== Uji paritas PHP vs referensi Python ===\n";
echo 'Jumlah kasus   : ' . $jumlahKasus . "\n";
echo 'Gagal          : ' . $jumlahGagal . "\n";
echo 'Selisih maks   : ' . $selisihMaks . "\n";
echo 'Toleransi      : ' . TOLERANSI . "\n";

if ($jumlahGagal > 0) {
    echo "\nContoh kegagalan (maks 10):\n";
    foreach (array_slice($pesanGagal, 0, 10) as $pesan) {
        echo "  - {$pesan}\n";
    }
    exit(1);
}

echo "\nSemua kasus cocok. Implementasi PHP setara dengan model Python.\n";
exit(0);
