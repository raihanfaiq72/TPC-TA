# Model harga dan keputusan waktu panen

Folder ini melengkapi pemodelan pertumbuhan dengan modul harga pasar dan lapisan keputusan panen. Tujuannya menjawab pertanyaan: kalau harga sedang tinggi, lebih baik panen sekarang daripada menunggu bobot mencapai target?

## Isi folder

- `_fetch_harga_lele.py` — pengunduh seri harian harga ikan lele dari API publik Info Pangan Jakarta. Hasilnya masuk ke `../../01_Data/mentah/`.
- `Modelling_Harga_Lele_Sandbox.ipynb` — notebook utama: audit, EDA, backtest model harga, pemetaan ke kalender sandbox, harga break-even, sensitivitas, dan pengujian aturan keputusan.
- `_explore*.py`, `_build_notebook.py` — skrip bantu saat pengembangan. `_build_notebook.py` yang membangun ulang notebook; dua `_explore` hanya catatan eksplorasi awal dan boleh diabaikan.

## Alur

1. Jalankan `python _fetch_harga_lele.py` (butuh koneksi internet) → menghasilkan `harga_lele_jakarta_harian_raw.csv`.
2. Jalankan notebook dari atas ke bawah. Notebook menulis data bersih ke `../../01_Data/bersih/` dan seluruh hasil ke `../../03_Hasil/Harga/`.
3. Gambar untuk laporan ditulis ke `../../04_Laporan/Harga/`.

## Ringkasan temuan

| Hal | Hasil |
|---|---|
| Rentang data harga | 2024-01-01 s.d. 2026-12-03, 1.068 hari |
| Sumber | Info Pangan Jakarta, harga eceran pasar DKI Jakarta |
| Pola musiman | Lemah, amplitudo sekitar 3% dari level acuan |
| Model terpilih | Rata-rata bergerak 30 hari |
| Galat (MAPE) | 1,35% (1 hari) sampai 1,70% (30 hari) |
| Harga terakhir | Rp31.458/kg pada 2026-12-03 |
| Margin break-even | median 17,4%, terendah −7,3% |

Model linear dengan fitur kalender **kalah** dari rata-rata bergerak. Ini temuan yang dilaporkan apa adanya: harga lele harian tidak punya pola yang layak ditambang, sehingga prakiraan harus disertai rentang dan keputusan harus berbasis ambang, bukan angka tunggal.

## Tiga hal yang perlu diketahui sebelum memakai hasilnya

1. **Harga acuan adalah harga eceran DKI Jakarta**, bukan harga produsen Banten. Untuk dipakai di aplikasi, gunakan `perubahan_relatif` dari `kontrak_harga_untuk_aplikasi.json`, lalu kalikan dengan harga lokal terakhir.
2. **Siklus 2027–2030 memakai skenario**, bukan harga nyata. Kolom `sumber_harga` menandai `observasi` atau `skenario_pola_musiman`.
3. **Target bobot 120–140 g tidak tercapai** dalam siklus sandbox (bobot akhir rata-rata 87% target). Skenario "menunggu target" adalah ekstrapolasi SGR dan ditandai `jenis_perkiraan`.
