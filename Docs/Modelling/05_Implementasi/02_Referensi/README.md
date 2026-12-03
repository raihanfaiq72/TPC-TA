# 02 — Referensi

Berkas di sini **tidak disalin ke aplikasi**. Fungsinya sebagai pembanding: kalau `01_Aplikasi/ModelPanen.php` diubah, dua berkas ini yang dipakai untuk memastikan hasilnya masih benar.

| Berkas | Peran |
|---|---|
| `referensi_python.py` | Spesifikasi yang dapat dieksekusi. Implementasi yang sama dalam Python murni (tanpa pandas/sklearn), mudah dibaca baris per baris dan dibandingkan dengan versi PHP. |
| `contoh_pakai.php` | Demo pemakaian `ModelPanen.php` di luar Laravel, lengkap dengan cetakan tabel siap tempel ke UI. |

## Kenapa ada dua implementasi

`ModelPanen.php` dan `referensi_python.py` sengaja ditulis terpisah, bukan satu menerjemahkan yang lain. Kalau keduanya menghasilkan angka identik pada ratusan kasus, kemungkinan besar logikanya benar — bukan sekadar "tidak error". Uji pembandingnya ada di `../03_Pengujian/`.

Aturan yang harus sama di kedua sisi:

- Pembulatan **half-up** (PHP `round()`), bukan banker's rounding bawaan Python.
- Format ribuan gaya Indonesia (titik) pada teks `alasan`.
- Tanggal dinormalisasi ke tengah malam sebelum dipakai.

## Menjalankan demo

```bash
cd 02_Referensi
php contoh_pakai.php
```

Keluarannya berupa rekomendasi lengkap untuk satu kolam: prediksi bobot sampling berikutnya, SGR, perkiraan hari ke target, tabel dua pilihan, harga break-even, dan keputusan beserta alasannya.

Demo membaca 30 harga terakhir dari `../../01_Data/bersih/harga_lele_jakarta_harian_cleaned.csv`. Di aplikasi, sumbernya tabel harga pasar.

## Batas

`referensi_python.py` butuh Python 3.10+ dan hanya untuk pengembangan. Aplikasi tidak memerlukannya sama sekali.
