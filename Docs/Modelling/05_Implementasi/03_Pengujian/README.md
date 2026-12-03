# 03 — Pengujian dan ekspor parameter

Folder ini berisi skrip untuk **menghasilkan ulang parameter** dan **membuktikan** bahwa implementasi PHP setara dengan model Python. Tidak ada berkas di sini yang disalin ke aplikasi.

## Alur lengkap

```bash
cd 03_Pengujian

python ekspor_parameter.py     # baca artefak model -> 01_Aplikasi/parameter_model.json
python buat_kasus_uji.py       # buat kasus uji -> kasus_uji.json
php uji_paritas.php            # PHP vs referensi Python
php verifikasi_sklearn.php     # PHP vs model sklearn asli
```

`verifikasi_sklearn.py` hanya perlu dijalankan bila ingin menyegarkan `kasus_sklearn.json`:

```bash
python verifikasi_sklearn.py
php verifikasi_sklearn.php
```

## Peran tiap berkas

| Berkas | Peran |
|---|---|
| `ekspor_parameter.py` | Mengubah `model_pertumbuhan_growth_saja.joblib` + data harga menjadi `parameter_model.json`. Mengembalikan koefisien terstandardisasi ke skala asli dan menyimpan rentang latih. |
| `buat_kasus_uji.py` | Membuat 314 kasus acak (pertumbuhan, estimasi, harga, rekomendasi) beserta jawaban acuan dari `referensi_python.py`. |
| `uji_paritas.php` | Menjalankan `ModelPanen.php` pada `kasus_uji.json` dan membandingkan hasilnya. |
| `verifikasi_sklearn.py` | Melatih ulang pipeline notebook pada data latih, menyimpan 318 baris + prediksi sklearn ke `kasus_sklearn.json`. |
| `verifikasi_sklearn.php` | Membandingkan `ModelPanen.php` dengan prediksi sklearn tersebut. |
| `kasus_uji.json` | Berkas kasus + jawaban acuan. Dibuat otomatis, tidak diedit manual. |
| `kasus_sklearn.json` | 318 baris latih + prediksi sklearn. Dibuat otomatis. |

## Hasil pengujian saat ini

| Uji | Cakupan | Selisih |
|---|---|---|
| `uji_paritas.php` | 314 kasus (pertumbuhan, estimasi, harga, rekomendasi) | **0** |
| `verifikasi_sklearn.php` | 318 baris latih vs model sklearn asli | **8,5 × 10⁻¹⁴ g** |
| Cek manual vs `03_Hasil/Harga/skenario_menunggu_target.csv` | biomass dan nilai panen 8 siklus | 0,0004 kg dan Rp0,01 (pembulatan CSV) |

Keduanya keluar dengan kode 0 bila lolos, 1 bila gagal — aman dipakai di CI.

## Kapan harus dijalankan ulang

`ekspor_parameter.py` **wajib** dijalankan ulang bila:

- notebook pertumbuhan dilatih ulang dan `.joblib` berubah,
- data harga diperbarui (`_fetch_harga_lele.py`),
- `harga_pakan_rp_per_kg` atau batas hari diubah.

Setelah itu jalankan `buat_kasus_uji.py` dan `uji_paritas.php`. Bila gagal, jangan salin `parameter_model.json` ke aplikasi.

`ekspor_parameter.py` juga memverifikasi dirinya: rumus satu langkah harus sama dengan urutan dua langkah (imputasi → standardisasi → dot product). Bila tidak, skrip berhenti dengan `AssertionError`.

## Catatan versi

Model `.joblib` disimpan dengan scikit-learn 1.6.1. Bila mesin memakai versi lain, `joblib.load` bisa memunculkan `InconsistentVersionWarning` atau gagal saat `predict()`. Karena itu `ekspor_parameter.py` **tidak memanggil** `predict()`, melainkan membaca atribut `coef_`, `intercept_`, `mean_`, `scale_`, dan `statistics_` secara langsung, lalu menghitung sendiri. Cara ini tetap benar meski versi pustaka berbeda.
