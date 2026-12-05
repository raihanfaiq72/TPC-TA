<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Berkas parameter model
    |--------------------------------------------------------------------------
    |
    | Satu berkas JSON berisi koefisien model pertumbuhan, kuantil harga,
    | dan indeks musiman. Dihasilkan oleh
    | Docs/Modelling/05_Implementasi/03_Pengujian/ekspor_parameter.py.
    |
    */

    'parameter_path' => env(
        'MODELLING_PARAMETER_PATH',
        storage_path('app/modelling/parameter_model.json'),
    ),

    /*
    |--------------------------------------------------------------------------
    | Sumber harga pasar
    |--------------------------------------------------------------------------
    |
    | Untuk sementara harga dibaca dari CSV hasil pemodelan. Bila nanti ada
    | tabel harga di basis data, cukup buat service pengganti dan ubah
    | pengikatan HargaPasarService di AppServiceProvider.
    |
    */

    'harga' => [
        'berkas' => env(
            'MODELLING_HARGA_BERKAS',
            base_path('Docs/Modelling/01_Data/bersih/harga_lele_jakarta_harian_cleaned.csv'),
        ),
        'jendela_hari' => 30,
        'segar_maks_hari' => env('MODELLING_HARGA_SEGAR_HARI', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sumber harga daring
    |--------------------------------------------------------------------------
    |
    | API publik Info Pangan Jakarta. Dipakai oleh `php artisan harga:perbarui`
    | untuk mengambil harga baru. Bila sumber berubah, cukup ubah di sini.
    |
    */

    'sumber_harga' => [
        'url' => env(
            'MODELLING_SUMBER_URL',
            'https://infopangan.jakarta.go.id/api2/v1/public/master-data/commodity/transaction/daily',
        ),
        'commodity_id' => (int) env('MODELLING_SUMBER_COMMODITY_ID', 30),
        'jendela_ambil_hari' => (int) env('MODELLING_SUMBER_JENDELA', 14),
        'timeout_detik' => (int) env('MODELLING_SUMBER_TIMEOUT', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pencatatan prakiraan
    |--------------------------------------------------------------------------
    |
    | Setiap prakiraan dicatat agar bisa dinilai setelah tanggal target lewat.
    | Jumlah minimum penilaian menentukan kapan angka akurasi layak dilaporkan.
    |
    */

    'prakiraan' => [
        'horizon_maks' => 45,
        'minimum_penilaian' => (int) env('MODELLING_MIN_PENILAIAN', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Asumsi biaya
    |--------------------------------------------------------------------------
    |
    | Harga pakan tidak tersedia di sandbox, jadi dipakai asumsi. Ganti bila
    | ada angka riil dari lapangan.
    |
    */

    'harga_pakan_rp_per_kg' => env('MODELLING_HARGA_PAKAN_RP', 13000),

    /*
    |--------------------------------------------------------------------------
    | Keterangan harga untuk ditampilkan di antarmuka
    |--------------------------------------------------------------------------
    */

    'harga_meta' => [
        'komoditas' => env('MODELLING_HARGA_KOMODITAS', 'Ikan Lele'),
        'level_harga' => env('MODELLING_HARGA_LEVEL', 'eceran pasar'),
        'wilayah' => env('MODELLING_HARGA_WILAYAH', 'DKI Jakarta'),
        'sumber' => env('MODELLING_HARGA_SUMBER', 'Info Pangan Jakarta'),
    ],

];
