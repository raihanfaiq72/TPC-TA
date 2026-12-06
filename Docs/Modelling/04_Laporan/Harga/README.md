# Gambar dan laporan harga

| Berkas | Isi |
|---|---|
| `Laporan_Model_Harga_dan_Keputusan_Panen.docx` | Laporan lengkap model harga dan keputusan |
| `Laporan_Model_Harga_dan_Keputusan_Panen.pdf` | Versi baca cepat |
| `harga_01_seri_dan_musiman.png` | Seri harga harian + rata-rata 30 hari, dan pola musiman bulanan |
| `harga_02_galat_forecast.png` | MAPE tiap kandidat model menurut horizon |
| `harga_03_kalender_sandbox.png` | Harga pada kalender sandbox, observasi vs skenario |
| `harga_04_sensitivitas_harga.png` | Kapan menunggu berhenti menguntungkan |

Laporan berisi 11 bab: ringkasan, latar belakang, data harga dan audit, mengapa harga sulit diramalkan, backtest enam kandidat, rentang ketidakpastian, penyatuan dengan kalender sandbox, harga break-even beserta contoh hitungan lengkap, evaluasi keputusan pada data nyata, batas interpretasi, dan daftar berkas.

Catatan penyajian: gambar 04 adalah yang paling kuat untuk presentasi. Titik potongnya di sekitar −6%, artinya pada data 2026 menunggu baru merugikan bila harga turun lebih dari 6% selama satu interval tunggu.

Skrip pembangun dokumen tersedia di `_Build_Lokal/` pada workspace pembuat.

