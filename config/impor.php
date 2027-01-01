<?php

return [
    // Sama dengan batas unggah bawaan PHP (upload_max_filesize = 2M).
    'ukuran_maks_kb' => 2048,
    'baris_per_potong' => 500,
    // Jumlah galat dan konflik yang dirinci; sisanya hanya dihitung.
    'maks_daftar' => 100,

    /*
    | ASUMSI: CSV hanya memuat volume, sedangkan kolam butuh panjang, lebar, dan
    | tinggi air. Panjang dihitung dari volume / (lebar x tinggi).
    */
    'lebar_m' => 2.0,
    'tinggi_air_m' => 1.0,
];
