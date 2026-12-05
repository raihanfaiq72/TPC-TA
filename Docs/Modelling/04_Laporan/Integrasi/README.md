# Gambar dan laporan integrasi

| Berkas | Isi |
|---|---|
| `Laporan_Integrasi_Model_Pertumbuhan_dan_Harga.docx` | Laporan lengkap integrasi kedua model |
| `Laporan_Integrasi_Model_Pertumbuhan_dan_Harga.pdf` | Versi baca cepat |

Laporan ini tidak memakai gambar baru; seluruh gambar yang dirujuk berasal dari `../Pertumbuhan/` dan `../Harga/`. Isinya:

1. Ringkasan dan kesimpulan satu paragraf.
2. Alasan memakai dua model, bukan satu model gabungan.
3. Arsitektur tiga lapisan (pertumbuhan, harga, keputusan).
4. Titik sambung bobot → tanggal → harga (SGR), termasuk pengaman 60 hari.
5. Aturan penyatuan dua kalender.
6. Pemetaan basis data ke masukan model, beserta tiga aturan yang harus persis.
7. Hasil pengujian integrasi: kesetaraan fitur, kesetaraan implementasi, contoh dua kolam, sebaran keputusan.
8. Pembahasan peran variabel lingkungan setelah integrasi.
9. Batas klaim dan rekomendasi lanjutan.

Setelah notebook atau model diubah, bangun ulang lewat `python _laporan_integrasi.py` dari akar folder modelling.
