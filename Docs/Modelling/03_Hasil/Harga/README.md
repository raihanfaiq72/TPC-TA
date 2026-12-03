# Hasil pemodelan harga

Semua berkas dihasilkan oleh `../../02_Notebook/Harga/Modelling_Harga_Lele_Sandbox.ipynb`.

## Data dan audit

- `audit_harga.csv` — jumlah hari, hari yang diinterpolasi, dan lonjakan yang dibersihkan.
- `indeks_musiman_harian.csv` — indeks musiman per hari ke-N dalam setahun (dihaluskan 15 hari).
- `harga_kalender_sandbox.csv` — harga per tanggal sandbox beserta `sumber_harga` (`observasi` / `skenario_pola_musiman`).

## Model dan prakiraan

- `metrik_backtest_harga.csv` — MAE dan MAPE semua kandidat pada horizon 1/7/14/30/45 hari.
- `metrik_model_terpilih.csv` — ringkasan model final (rata-rata 30 hari).
- `cakupan_interval.csv` — persentase kejadian nyata yang masuk rentang 90%.
- `prakiraan_harga_45_hari.csv` — prakiraan titik beserta batas bawah/atas dan perubahan relatif.

## Keputusan panen

- `keputusan_panen.csv` — satu baris per sampling: nilai panen sekarang, nilai menunggu, biaya pakan, harga break-even, dan margin.
- `uji_keputusan_2026.csv` — 79 titik yang punya harga nyata, lengkap dengan prakiraan, keputusan aturan, dan regret.
- `ringkasan_uji_keputusan.csv` — akurasi aturan dan nilai total tiap strategi.
- `sensitivitas_harga.csv` — pada penurunan harga berapa keputusan berbalik.
- `skenario_menunggu_target.csv` — perkiraan tanggal target per siklus (ekstrapolasi SGR).

## Kontrak untuk aplikasi

- `kontrak_harga_untuk_aplikasi.json` — harga terakhir, prakiraan 45 hari, ambang keputusan, dan cara pakai.

## Angka kunci

- Harga terakhir: Rp31.458/kg (2026-12-03).
- MAPE model: 1,31–1,70% pada horizon 7–45 hari.
- Titik balik keputusan pada data 2026: sekitar **−6%** dari harga saat keputusan.
- Margin break-even median 17,4%; pada umur di atas 65 hari turun ke 7,4% dan bisa negatif.
