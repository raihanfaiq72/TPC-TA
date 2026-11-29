# Bab 3 — Data dan Analitik: audit & EDA awal

Laporan: `Laporan_Pemodelan_Pertumbuhan_Lele.docx`. Gambar EDA di folder ini adalah gambar yang menyertai ringkasan laporan.

## Data yang dipakai

Dua CSV hasil pembersihan SQL sandbox mengikuti kolom v5. Growth memuat 350 baris, dua kolam (K04, K05), dengan 16 siklus teramati per kolam. Environment memuat 8520 baris, empat titik per tanggal: 08.00/17.00 pada posisi ATAS/BAWAH. File sumber ada di `../../01_Data/bersih/`.

Growth berisi umur dan hasil sampling bobot/panjang, SD, jumlah tebar, pakan, kematian, serta target bobot. Environment berisi suhu, DO, pH, amonia, waktu, dan posisi. Tanggal worker paralel telah dinormalisasi; data tetap berasal dari sandbox, bukan pengamatan lapangan independen.

## Audit singkat

- Kedua CSV tidak memiliki sel kosong. Environment hanya menyimpan tanggal dengan keempat kombinasi waktu-posisi lengkap; tanggal yang kurang dibuang, tidak diimputasi.
- Berkas memuat 16 siklus teramati per kolam.
- Ada 285 growth yang memiliki environment pada tanggal sama. Dengan mengambil catatan environment terakhir yang tidak melewati waktu sampling, 349/350 baris memiliki pasangan dalam selisih maksimal 1 hari dan 350/350 dalam 3 hari. Pemasangan harus memakai data yang tersedia sebelum sampling, untuk menghindari kebocoran informasi.
- Kematian tercatat pada dua interval, total tiga ikan; angka 0 di interval lain berarti tidak ada kematian yang tercatat. SD berasal dari log bobot ikan individual di kolam, bukan hanya ikan yang diambil sebagai subsampel.

## EDA awal

Bobot rata-rata sampel berkisar 2.53–143.23 g, umur 8–85 hari; target panen pada berkas berkisar 120–140 g. Grafik menunjukkan pola bobot meningkat seiring umur, tetapi jumlah titik per siklus terbatas dan data berasal dari sandbox, jadi pola ini belum membuktikan hubungan atau kinerja lapangan.

Rentang awal environment: suhu 26.639–31.315 °C, DO 6.634–8.336 mg/L, pH 6.884–7.382, amonia 0–0.283 mgN/L. Sebaran perlu ditinjau menurut siklus, posisi, dan waktu, karena agregasi langsung dapat menyembunyikan variasi.

![Bobot sampel menurut umur](eda_01_growth_by_age.png)

![Sebaran parameter lingkungan](eda_02_environment_distribution.png)

## Implikasi untuk modeling

Target awal: bobot rata-rata pada sampling berikutnya. Bentuk fitur lingkungan dari sesi yang sudah tersedia pada/sebelum sampling; jangan memakai sesi sore jika prediksi dibuat pagi. Ringkas ATAS/BAWAH dan sesi secara eksplisit. Bandingkan persistence (bobot terakhir) dengan regresi sederhana. Pisahkan data per siklus, bukan acak per baris. Dengan 32 siklus dan sekitar 11 baris growth per siklus, hasil sebaiknya dilabeli eksperimen awal pada data sandbox.

File evaluasi eksperimen lanjutan ada di `../../03_Hasil/Pertumbuhan/`.
