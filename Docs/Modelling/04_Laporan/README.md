# 04_Laporan

Laporan ditulis dalam bentuk `.docx` (Times New Roman 12 pt, spasi 1,15, margin 2,54 cm, tabel kotak tanpa tema, gambar berwarna). Setiap laporan juga tersedia sebagai `.pdf` untuk dibaca cepat.

| Folder | Laporan | Isi |
|---|---|---|
| `Pertumbuhan/` | `Laporan_Model_Pertumbuhan_Lele.docx` | Model pertumbuhan: data, rancangan, hasil, galat, mengapa lingkungan tidak membantu |
| `Harga/` | `Laporan_Model_Harga_dan_Keputusan_Panen.docx` | Model harga: sumber data, backtest, rentang, harga break-even, evaluasi keputusan |
| `Integrasi/` | `Laporan_Integrasi_Model_Pertumbuhan_dan_Harga.docx` | Cara kedua model disatukan, hasil pengujian, dan pembahasan peran lingkungan |

Ketiganya bisa dibaca terpisah. Urutan yang disarankan untuk presentasi: pertumbuhan → harga → integrasi.

## Membangun ulang

Laporan dihasilkan oleh skrip di akar folder modelling:

```bash
python _laporan_pertumbuhan.py
python _laporan_harga.py
python _laporan_integrasi.py
powershell -ExecutionPolicy Bypass -File _ke_pdf.ps1
```

`_laporan_common.py` mengatur format agar ketiga dokumen konsisten. Angka di dalam laporan diambil dari `../03_Hasil/`, sehingga bila notebook dijalankan ulang, laporan harus dibangun ulang juga.

## Memeriksa konsistensi

```bash
python _audit_laporan.py      # penomoran bab, tabel, dan gambar
python _verifikasi_angka.py   # angka laporan vs berkas hasil
```

`_verifikasi_angka.py` membandingkan setiap angka penting di laporan dengan sumber datanya, sehingga tidak ada nilai yang salah kutip.
