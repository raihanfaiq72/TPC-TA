# Dataset sandbox lele yang dipakai

Gunakan dua berkas bersih berikut untuk pemodelan:

- `growth_management_lele_sandbox_v5_cleaned.csv`
- `environment_lele_sandbox_v5_cleaned.csv`

`growth_management_lele_v5_raw.csv` dan `environment_lele_v5_raw.csv` adalah dataset v5 pembanding. `tpc (1).sql` adalah sumber dump sandbox dan dipertahankan untuk audit.

## Pembersihan environment

- Hanya suhu, DO, pH, dan amonia; pembacaan `level` dan status kualitas non-normal tidak dipakai.
- Data dipilih pada pukul 08:00 dan 17:00. Hanya tanggal lengkap yang disimpan: masing-masing memiliki empat baris, yaitu ATAS dan BAWAH pada kedua waktu tersebut. Tanggal dengan pembacaan kurang dari empat baris dibuang, bukan diisi dengan nilai buatan.
- Baris diurutkan berdasarkan kolam, siklus, waktu, lalu ATAS/BAWAH.

## Pembersihan growth

- SD bobot dihitung dari log bobot individual ikan pada tanggal sampling; ini adalah simpangan baku populasi ikan yang tercatat, bukan hanya individu yang ditimbang dalam sampel.
- Kematian diturunkan dari status dan tanggal kematian ikan per interval sampling. Nilai nol berarti tidak ada kematian yang tercatat pada interval itu.
- Umur mulai dari hari ke-1.

## Pemetaan tanggal dan siklus

Worker paralel Kolam Lele 4 dan 5 dipetakan ke K04 dan K05, lalu tanggalnya dinormalisasi agar pengamatan berurutan. Data tetap bersumber dari sandbox dan bukan pengukuran lapangan terverifikasi.
