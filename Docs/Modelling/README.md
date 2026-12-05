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
- `04_Laporan/Pertumbuhan/` — laporan model pertumbuhan, gambar EDA, dan arsip laporan sebelumnya.
- `04_Laporan/Harga/` — laporan model harga + keputusan panen beserta empat gambar.
- `04_Laporan/Integrasi/` — laporan cara kedua model digabung dan pembahasannya.
- `05_Implementasi/` — model pertumbuhan + harga + keputusan panen sebagai rumus PHP murni, lengkap dengan parameter JSON dan uji paritas.

## Tiga laporan

Laporan ditulis menurut `Format laporan.md`: Times New Roman 12 pt, spasi 1,15, margin 2,54 cm, tabel kotak tanpa tema, gambar berwarna. Tersedia `.docx` dan `.pdf`.

| Laporan | Isi | Halaman |
|---|---|---|
| `04_Laporan/Pertumbuhan/Laporan_Model_Pertumbuhan_Lele.docx` | Model pertumbuhan: data, alasan tiap keputusan, hasil, galat, mengapa lingkungan tidak membantu | 10 |
| `04_Laporan/Harga/Laporan_Model_Harga_dan_Keputusan_Panen.docx` | Model harga: sumber data, backtest, rentang, harga break-even, evaluasi keputusan | 13 |
| `04_Laporan/Integrasi/Laporan_Integrasi_Model_Pertumbuhan_dan_Harga.docx` | Cara kedua model digabung, hasil pengujian, pembahasan peran lingkungan | 8 |

Ketiganya bisa dibaca terpisah. Urutan yang disarankan untuk presentasi: pertumbuhan, lalu harga, lalu integrasi.

## Alur kerja

1. Data sumber berada di `01_Data/` dan file README-nya menjelaskan isi serta pembedaan raw/bersih.
2. Notebook pertumbuhan ada di `02_Notebook/Pertumbuhan/`. Notebook sandbox membaca data bersih; notebook v5 membaca data raw v5.
3. Notebook harga ada di `02_Notebook/Harga/`. Jalankan `_fetch_harga_lele.py` lebih dulu, lalu notebook-nya.
4. Saat notebook dijalankan, hasil eksperimen tersimpan di `03_Hasil/Pertumbuhan/` dan `03_Hasil/Harga/`.
5. Laporan dibangun ulang dengan `python _laporan_pertumbuhan.py`, `_laporan_harga.py`, dan `_laporan_integrasi.py`.6. Untuk backend, jalankan `05_Implementasi/03_Pengujian/ekspor_parameter.py` lalu salin `05_Implementasi/01_Aplikasi/ModelPanen.php` dan `parameter_model.json`.

Data sandbox berasal dari simulasi dan hasilnya belum merupakan validasi lapangan. Dataset v5 raw adalah pembanding sintetis. Harga pasar berasal dari data publik nyata, tetapi berhenti di Desember 2026; siklus sandbox sesudahnya memakai skenario pola musiman.
