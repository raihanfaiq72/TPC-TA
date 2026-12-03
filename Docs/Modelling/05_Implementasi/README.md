# Implementasi model di backend PHP

Model pertumbuhan, model harga, dan lapisan keputusan panen dalam bentuk **rumus PHP murni**. Tidak ada Python di server, tidak ada basis data, tidak ada ekstensi khusus.

## Peta folder

| Folder | Isi | Disalin ke aplikasi? |
|---|---|---|
| **`01_Aplikasi/`** | `ModelPanen.php` + `parameter_model.json` | **Ya, hanya dua berkas ini** |
| `02_Referensi/` | Spesifikasi Python yang setara + demo pemakaian | Tidak |
| `03_Pengujian/` | Skrip ekspor parameter dan uji paritas | Tidak |

Aturan praktisnya: kalau ragu, lihat `01_Aplikasi/`. Isi folder itu sengaja dijaga seminimal mungkin supaya jelas apa yang masuk ke produksi.

## Mulai dari mana

- **Tim backend** → baca [`01_Aplikasi/README.md`](01_Aplikasi/README.md). Isinya langkah pasang Laravel, rumus lengkap, dan pemetaan ke tabel yang sudah ada.
- **Ingin melihat hasilnya dulu** → jalankan `cd 02_Referensi && php contoh_pakai.php`.
- **Ingin memastikan tidak ada yang berubah** → `03_Pengujian/README.md`.

## Ringkasan rumus

```
# 1. Bobot sampling berikutnya (regresi linear)
W = 14,5061
  + 0,504893 × bobot_sekarang_g
  + 0,257441 × umur_hari
  − 2,130701 × hari_sejak_sampling_sebelumnya
  + 0,0155533 × pakan_interval_g
  + 3,987009 × jumlah_ikan_mati_interval_ekor

# 2. Hari menuju target
SGR            = ln(W / W_sekarang) / hari_sejak_sampling
hari_ke_target = ln(W_target / W_sekarang) / SGR

# 3. Harga (rata-rata bergerak 30 hari + rentang 90%)
harga = mean(30 harga terakhir)

# 4. Harga break-even
break_even = (nilai_sekarang + biaya_pakan) / biomass_target
margin_%   = (1 − break_even / harga_sekarang) × 100
```

Penjelasan tiap langkah, tabel kuantil, dan aturan keputusan ada di `01_Aplikasi/README.md`.

## Bukti kesetaraan

| Uji | Cakupan | Selisih |
|---|---|---|
| PHP vs referensi Python | 314 kasus | **0** |
| PHP vs model sklearn asli | 318 baris latih | **8,5 × 10⁻¹⁴ g** |

PHP mereproduksi model Python, bukan sekadar mirip. Rinciannya di `03_Pengujian/README.md`.

## Satu jebakan yang sudah ditangani

Saat pelatihan, fitur `hari_ke_sampling_sebelumnya` untuk sampling pertama diisi `umur − 1`. Kalau aturan itu ikut dipakai di produksi, kolam umur 70 hari mengirim nilai 69 — padahal model hanya pernah melihat 7–15 — dan hasilnya **bobot negatif**. Kode sekarang mengisi 7 hari untuk nilai kosong dan menahan semua fitur ke rentang latih.

## Batas klaim

- Model dilatih pada data **sandbox sintetis**, bukan lapangan.
- MAE pertumbuhan 2,31 g; prediksi 7–15 hari ke depan.
- Harga acuan **eceran DKI Jakarta**, bukan harga produsen Banten.
- Biaya pakan **Rp13.000/kg adalah asumsi**.
- Target 120–140 g tidak tercapai dalam siklus sandbox, jadi `hari_ke_target` adalah ekstrapolasi.
- Siklus setelah Desember 2026 memakai **skenario pola musiman**, bukan prakiraan.
