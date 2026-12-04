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
