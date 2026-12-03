# Data untuk pemodelan

## `mentah/`

Dataset v5 raw pembanding: `growth_management_lele_v5_raw.csv` dan `environment_lele_v5_raw.csv`. Notebook v5 menggunakan kedua file tersebut.

Harga pasar mentah: `harga_lele_jakarta_harian_raw.csv` beserta `_metadata.json`. Diunduh oleh `../../02_Notebook/Harga/_fetch_harga_lele.py` dari API publik Info Pangan Jakarta (Pemprov DKI Jakarta), komoditas Ikan Lele, satuan Rp/kg, level harga eceran pasar.

## `bersih/`

Dataset sandbox yang dibersihkan: `growth_management_lele_sandbox_v5_cleaned.csv` dan `environment_lele_sandbox_v5_cleaned.csv`. Notebook pemodelan pertumbuhan sandbox menggunakan kedua file tersebut.

Harga pasar bersih: `harga_lele_jakarta_harian_cleaned.csv` — tanggal ganda diambil median, empat hari kosong diinterpolasi, dan dua lonjakan ekstrem (7 dan 9 Mei 2025) diganti median lokal. Dihasilkan oleh notebook harga.

Pembersihan environment mempertahankan suhu, DO, pH, dan amonia, pada pukul 08.00 dan 17.00 dengan posisi ATAS/BAWAH lengkap. Growth memuat SD dari bobot individu dan kematian turunan dari catatan status/tanggal kematian. Pemetaan siklus dan tanggal dinormalisasi untuk analisis; sumbernya tetap sandbox.
