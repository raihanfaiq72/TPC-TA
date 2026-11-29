# Data untuk pemodelan

## `mentah/`

Dataset v5 raw pembanding: `growth_management_lele_v5_raw.csv` dan `environment_lele_v5_raw.csv`. Notebook v5 menggunakan kedua file tersebut.

## `bersih/`

Dataset sandbox yang dibersihkan: `growth_management_lele_sandbox_v5_cleaned.csv` dan `environment_lele_sandbox_v5_cleaned.csv`. Notebook pemodelan pertumbuhan sandbox menggunakan kedua file tersebut.

Pembersihan environment mempertahankan suhu, DO, pH, dan amonia, pada pukul 08.00 dan 17.00 dengan posisi ATAS/BAWAH lengkap. Growth memuat SD dari bobot individu dan kematian turunan dari catatan status/tanggal kematian. Pemetaan siklus dan tanggal dinormalisasi untuk analisis; sumbernya tetap sandbox.
