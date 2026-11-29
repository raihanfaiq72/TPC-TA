# Modelling

Folder ini menyimpan data, notebook, hasil eksperimen, referensi, dan bahan laporan. Nama folder berawalan angka agar urut sesuai alur kerja.

## Peta folder

- `00_Referensi/` — panduan proyek dan bahan rujukan.
- `01_Data/mentah/` — dataset v5 raw pembanding.
- `01_Data/bersih/` — dataset sandbox yang sudah dibersihkan dan dipakai pada eksperimen pertumbuhan.
- `02_Notebook/Pertumbuhan/` — notebook eksplorasi/pemodelan pertumbuhan sandbox dan v5.
- `03_Hasil/Pertumbuhan/` — tabel evaluasi, prediksi, model tersimpan, metadata, dan koefisien.
- `04_Laporan/Bab_3_Data_Analitik/` — laporan Bab 3 serta gambar EDA yang dipakai di dalamnya.

## Alur kerja

1. Data sumber berada di `01_Data/` dan file README-nya menjelaskan isi serta pembedaan raw/bersih.
2. Notebook pertumbuhan ada di `02_Notebook/Pertumbuhan/`. Notebook sandbox membaca data bersih; notebook v5 membaca data raw v5.
3. Saat notebook dijalankan, hasil eksperimen pertumbuhan tersimpan di `03_Hasil/Pertumbuhan/`.
4. Ringkasan audit/EDA dan laporan berada di `04_Laporan/Bab_3_Data_Analitik/`.

Data sandbox berasal dari simulasi dan hasilnya belum merupakan validasi lapangan. Dataset v5 raw adalah pembanding sintetis.
