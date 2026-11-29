# Landasan awal pemodelan harga lele

## Status

Folder ini menyiapkan jalur model harga sebagai komponen terpisah dari model pertumbuhan di `../Modelling_Pertumbuhan_Lele_v5.ipynb`. Harga tidak digabung ke model pertumbuhan. Nantinya, modul rekomendasi dapat menggabungkan bobot/biomassa hasil model pertumbuhan dengan harga yang sesuai untuk membandingkan estimasi penerimaan kotor pada waktu panen berbeda.

**Data yang tersedia di sini adalah seri bulanan, bukan data harian.** File `harga_produsen_lele_sulsel_2019_2022.csv` berisi 48 observasi rata-rata harga produsen lele Sulawesi Selatan 2019–2022, Rp/kg. Nilai ditranskripsikan dari Tabel 100 publikasi BPS Sulawesi Selatan 2022. Tanggal `YYYY-MM-01` menandai periode bulan, bukan tanggal transaksi/pengamatan harian.

Sumber tabel: [BPS Sulawesi Selatan, Statistik Harga Produsen Pertanian Sulawesi Selatan 2022 (Tabel 100)](https://web-api.bps.go.id/download.php?f=bGMpfyqx4X6JhwD76OP7P2tKb3VmdGNMcnFMaCtZSFczZkh4OGpQVXZ1WC9TSStGSVJ6L1VWRXpuK2czVEtzZURUQnAyQXVCdnB5T2lhdXBSVkdDUVluTURiSzFmN2EydEpudzFBR2orQytCS2tZY3VQOElVTEU4Q1FjSnNMYTRzRFZkYmE4N1RWQzEyRmI1Z09xeDZCRWlqbGtRNkxSSENpanNFWjg0UTA0WUc3K1lqcDdJZnR4YnR5SUNVWVVjaWxKeWZ6V21Ra0dHVDNDYWlKMjNBUEhTbjc1UjU4RFZ3clhIdlVRWGtrWkdFOEhPY1dvMXhwVnZyZWYreEZUbXJMZy9tQXI0b0U4K2V3aWZReURVTlN4T2Q4MGtxU3ErdThnTXgvUGNLaUp3T0d4Z3VQMkNYQ1ArRGQwPQ%3D%3D). BPS menjelaskan publikasi harga produsen 2024 disusun dari survei rutin dan merinci seri komoditas per bulan: [BPS Sulawesi Selatan, publikasi 2024](https://sulsel.bps.go.id/id/publication/2025/07/18/29e1ba0612abccafbb1a43d1/agricultural-producer-price-statistics-of-sulawesi-selatan-province-2024.html).

## Apa yang bisa dan belum bisa dimodelkan

- Seri BPS ini cocok untuk eksplorasi tren harga produsen bulanan dan pembanding historis.
- Seri ini **tidak cukup untuk memprediksi perubahan harga 1–7 hari**. Menginterpolasi nilai bulanan menjadi harga harian akan membuat data harian sintetis dan memberi kesan presisi yang tidak didukung sumber.
- KKP menyatakan Dashboard Harga Domestik menampilkan rata-rata harga harian komoditas ikan di tingkat produsen, grosir, dan eceran di 38 provinsi ([FAQ Bursa Ikan KKP](https://bursaikan.kkp.go.id/faq)). Namun katalog statistik KKP untuk Pasar & Distribusi Domestik saat ini tidak menampilkan tabel unduhan ([katalog statistik KKP](https://bursaikan.kkp.go.id/statistik-perikanan?subjek=pasar-distribusi&tab=tabel)). Karena itu, sebelum melatih model harian, perlu dipastikan apakah dashboard/API KKP menyediakan riwayat harian yang dapat diekspor, termasuk tanggal, provinsi/kabupaten, komoditas, tingkat pasar, dan satuan.
- Data KKP di tingkat grosir/eceran tidak boleh dicampur dengan harga produsen BPS tanpa label dan aturan penyelarasan yang jelas. Harga yang dipakai harus mencerminkan saluran penjualan pembudidaya.

## Rancangan dataset harian yang disarankan

Satu baris mewakili satu pengamatan harga pada satu lokasi, satu komoditas, satu tingkat pasar, dan satu tanggal. Kolom minimum:

| Kolom | Arti |
|---|---|
| `date` | Tanggal observasi asli |
| `location` | Provinsi dan, bila tersedia, kabupaten/pasar |
| `commodity` | Lele |
| `market_level` | Produsen (utama untuk penerimaan pembudidaya), grosir, atau eceran; jangan dicampur |
| `price_rp_per_kg` | Harga rupiah per kilogram, nilai numerik |
| `source` | Instansi/endpoint/pasar asal |
| `recorded_at` | Waktu pengambilan data bila tersedia |
| `grade_or_size` | Ukuran/mutu bila tersedia; pertahankan sebagai atribut untuk menghindari perbandingan produk berbeda |
| `sample_count` | Jumlah pelapor/transaksi bila tersedia, untuk membaca reliabilitas rata-rata |

Simpan data mentah hasil ekspor apa adanya. Buat tabel bersih terpisah dengan harga numerik, format tanggal seragam, deduplikasi yang terdokumentasi, dan nilai kosong tetap kosong (bukan nol). Simpan level pasar dan lokasi sebagai bagian kunci observasi.

## Rencana pemodelan setelah data harian tersedia

1. Mulai dari baseline harga terakhir (persistence) dan baseline musiman sederhana bila pola kalender didukung data. Bandingkan model yang lebih kompleks hanya jika ada riwayat cukup.
2. Uji horizon yang benar-benar dipakai sistem, misalnya 1, 3, 5, dan 7 hari, dengan pemisahan kronologis / rolling-origin; jangan acak baris train-test.
3. Laporkan MAE/RMSE per horizon dan lokasi, serta bandingkan dengan baseline. Jangan pakai akurasi satu langkah untuk mengklaim kinerja seluruh jendela panen.
4. Modul rekomendasi membandingkan skenario `panen sekarang` dan `tunggu h hari` memakai estimasi bobot/biomassa pada hari tersebut dikalikan prediksi harga yang sesuai. Sebut hasilnya **estimasi penerimaan kotor**, bukan laba, kecuali biaya pakan, benih, tenaga, operasional, dan biaya panen ikut dihitung.
5. Tampilkan sumber, tanggal pembaruan, lokasi, tingkat pasar, horizon, serta penanda “rekomendasi sementara” bila model harga belum tervalidasi pada data lokal.

## Langkah berikut yang paling berguna

Coba ambil ekspor/riwayat harian dari Dashboard Harga Domestik KKP untuk lele pada lokasi pemasaran yang sama dengan kolam. Jika akses historis KKP terbatas, mulai pencatatan harian harga transaksi aktual dari pembudidaya/pembeli setempat sambil memakai BPS hanya sebagai konteks tren bulanan. Setelah file harian diterima, simpan salinan mentah terpisah, petakan kolom sumber, lalu bersihkan sebelum pelatihan.
