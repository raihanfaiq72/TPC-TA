# Modelling

Folder ini menyimpan data, notebook, hasil eksperimen, referensi, dan bahan laporan. Nama folder berawalan angka agar urut sesuai alur kerja.

## Peta folder

- `00_Referensi/` — panduan proyek dan bahan rujukan.
- `01_Data/mentah/` — dataset v5 raw pembanding dan harga pasar mentah.
- `01_Data/bersih/` — dataset sandbox yang sudah dibersihkan, dipakai pada eksperimen pertumbuhan dan harga.
- `02_Notebook/Pertumbuhan/` — notebook eksplorasi/pemodelan pertumbuhan sandbox dan v5.
- `02_Notebook/Harga/` — pengunduh harga pasar dan notebook pemodelan harga + keputusan panen.
- `03_Hasil/Pertumbuhan/` — tabel evaluasi, prediksi, model tersimpan, metadata, dan koefisien.
- `03_Hasil/Harga/` — backtest harga, prakiraan, harga break-even, sensitivitas, dan kontrak untuk aplikasi.
- `04_Laporan/Bab_3_Data_Analitik/` — laporan Bab 3 serta gambar EDA yang dipakai di dalamnya.
- `04_Laporan/Harga/` — gambar untuk bab harga dan waktu panen.
- `05_Implementasi/` — model pertumbuhan + harga + keputusan panen sebagai rumus PHP murni, lengkap dengan parameter JSON dan uji paritas.

## Alur kerja

1. Data sumber berada di `01_Data/` dan file README-nya menjelaskan isi serta pembedaan raw/bersih.
2. Notebook pertumbuhan ada di `02_Notebook/Pertumbuhan/`. Notebook sandbox membaca data bersih; notebook v5 membaca data raw v5.
3. Notebook harga ada di `02_Notebook/Harga/`. Jalankan `_fetch_harga_lele.py` lebih dulu, lalu notebook-nya.
4. Saat notebook dijalankan, hasil eksperimen tersimpan di `03_Hasil/Pertumbuhan/` dan `03_Hasil/Harga/`.
5. Ringkasan audit/EDA dan laporan berada di `04_Laporan/Bab_3_Data_Analitik/` dan `04_Laporan/Harga/`.
6. Untuk backend, jalankan `05_Implementasi/03_Pengujian/ekspor_parameter.py` lalu salin `05_Implementasi/01_Aplikasi/ModelPanen.php` dan `parameter_model.json`.

Data sandbox berasal dari simulasi dan hasilnya belum merupakan validasi lapangan. Dataset v5 raw adalah pembanding sintetis. Harga pasar berasal dari data publik nyata, tetapi berhenti di Desember 2026; siklus sandbox sesudahnya memakai skenario pola musiman.
