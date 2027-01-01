# Implementasi model di backend PHP

Model pertumbuhan, model harga, dan lapisan keputusan panen dalam bentuk **rumus PHP murni**. Tidak ada Python di server, tidak ada basis data tambahan, tidak ada ekstensi khusus.

> **Status: terpasang penuh.** Rumus, endpoint API, dan kartu "Rencana panen" di halaman detail kolam sudah memakai data nyata dari basis data. Lihat bagian [Status pemasangan](#status-pemasangan).

## Peta folder

| Folder | Isi | Disalin ke aplikasi? |
|---|---|---|
| **`01_Aplikasi/`** | `ModelPanen.php` + `parameter_model.json` | **Ya, hanya dua berkas ini** |
| `02_Referensi/` | Spesifikasi Python yang setara + demo pemakaian | Tidak |
| `03_Pengujian/` | Skrip ekspor parameter dan uji paritas | Tidak |

Aturan praktisnya: kalau ragu, lihat `01_Aplikasi/`. Isi folder itu sengaja dijaga seminimal mungkin supaya jelas apa yang masuk ke produksi.

**Penjelasan alur lengkap** ada di [`04_Alur_Harga_Harian.md`](04_Alur_Harga_Harian.md): dari mana harga diambil, bagaimana data baru diolah, kapan disebut prakiraan dan kapan skenario, serta di bagian mana model pertumbuhan dipakai.

## Mulai dari mana

- **Tim backend** → baca [`01_Aplikasi/README.md`](01_Aplikasi/README.md). Isinya langkah pasang Laravel, rumus lengkap, dan pemetaan ke tabel yang sudah ada.
- **Ingin melihat hasilnya dulu** → jalankan `cd 02_Referensi && php contoh_pakai.php`.
- **Ingin memastikan tidak ada yang berubah** → `03_Pengujian/README.md`.

## Ringkasan rumus

```
# 1. Bobot sampling berikutnya (regresi linear)
W = 26,940881
  + 0,110277 × bobot_sekarang_g
  + 0,262829 × umur_hari
  − 3,861779 × hari_sejak_sampling_sebelumnya
  + 2,981175 × pakan_per_ekor_g
  + 1,120423 × kematian_interval_persen

# 2. Hari menuju target
SGR            = ln(W / W_sekarang) / 7   # jadwal sampling berikutnya
hari_ke_target = ln(W_target / W_sekarang) / SGR

# 3. Harga (rata-rata bergerak 30 hari + rentang 90%)
harga = mean(30 harga terakhir)

# 4. Harga break-even
break_even = (nilai_sekarang + biaya_pakan) / biomass_target
margin_%   = (1 − break_even / harga_sekarang) × 100
```

Penjelasan tiap langkah, tabel kuantil, dan aturan keputusan ada di `01_Aplikasi/README.md`.

## Dua kalender yang berbeda

Pertumbuhan memakai **kalender sandbox** (dipercepat, 2026–2030). Harga memakai **tanggal nyata** (2024-01-01 s.d. 2026-12-03). Tanggal pertumbuhan tidak diubah; harga memakai tanggal nyata terakhir, dan tanggal target yang melewati data nyata ditandai `skenario_pola_musiman`. Antarmuka menyebut status ini apa adanya agar tidak terkesan semua angka adalah prediksi.

## Bukti kesetaraan

| Uji | Cakupan | Selisih |
|---|---|---|
| PHP vs referensi Python | 314 kasus | **0** |
| PHP vs model sklearn asli | 318 baris latih | **2,8 × 10⁻¹⁴ g** |
| Fitur dari basis data vs CSV latih | 350 baris × 5 fitur | **0** |
| Pest: `ModelPanenTest` + `PanenRecommendationTest` | 18 tes | **semua lolos** |
| `svelte-check` | seluruh komponen | **0 error, 0 warning** |

PHP mereproduksi model Python, bukan sekadar mirip. Rinciannya di `03_Pengujian/README.md`.

## Status pemasangan

Berkas berikut sudah dipasang di aplikasi Laravel (`TPC-TA/`), bukan lagi sekadar contoh:

| Berkas aplikasi | Asal |
|---|---|
| `app/Support/ModelPanen.php` | `01_Aplikasi/ModelPanen.php`, dengan `namespace App\Support;` |
| `storage/app/modelling/parameter_model.json` | `01_Aplikasi/parameter_model.json` |
| `app/Services/PanenRecommendationService.php` | baru — menyusun fitur dari basis data |
| `app/Services/HargaPasarService.php` | baru — membaca seri harga dari basis data (cadangan: CSV) |
| `app/Services/SumberHargaService.php` | baru — klien API Info Pangan Jakarta |
| `app/Services/PerbaruiHargaService.php` | baru — impor awal + pembaruan harian |
| `app/Services/PrakiraanHargaService.php` | baru — catat prakiraan dan nilai akurasinya |
| `app/Http/Controllers/Api/HargaController.php` | baru — status & refresh harga |
| `database/migrations/2026_12_05_000000_create_harga_pasars_table.php` | baru — tabel harga harian |
| `database/migrations/2026_12_05_000001_create_prakiraan_harga_logs_table.php` | baru — catatan prakiraan |
| `routes/console.php` | jadwal harian `harga:perbarui` |
| `app/Http/Controllers/Api/PanenController.php` | baru — endpoint `GET /api/kolam/{id}/panen` |
| `app/Console/Commands/RekomendasiPanen.php` | baru — perintah uji |
| `config/modelling.php` | baru — lokasi parameter dan berkas harga |
| `app/Providers/AppServiceProvider.php` | singletons untuk kedua service |
| `database/migrations/2026_12_04_000000_add_harga_to_rekomendasi_panens_table.php` | baru — kolom harga & keputusan |
| `resources/js/components/HarvestPlanMockup.svelte` | menerima prop `hasil`; jatuh ke data contoh bila kosong |
| `resources/js/pages/KolamDetail.svelte` | memuat `/api/kolam/{id}/panen` dan meneruskannya |
| `tests/Unit/ModelPanenTest.php` | 9 tes rumus |
| `tests/Feature/PanenRecommendationTest.php` | 9 tes penyusunan fitur + endpoint |

`storage/app/.gitignore` diberi pengecualian agar `parameter_model.json` ikut ter-commit. Berkas itu artefak model yang berversi, bukan data runtime.

### Endpoint

```
GET /api/kolam/{kolamId}/panen
GET /api/kolam/{kolamId}/panen?tanggal=2027-02-06   # evaluasi sampling historis
```

Mengembalikan hasil model lengkap ditambah data untuk tampilan: `riwayat_sampling`, `prakiraan_bobot`, `lingkungan`, `harga_terakhir`, dan `sumber_harga`. Hasil juga disimpan ke `rekomendasi_panens` pada tanggal sampling.

### Antarmuka

Komponen `HarvestPlanMockup.svelte` sekarang menerima prop `hasil`. Bila `KolamDetail` berhasil memuat endpoint di atas, kartu "Rencana panen" menampilkan angka model: status keputusan, harga terakhir beserta sumbernya, tabel panen sekarang vs menunggu target, harga break-even, dan kondisi air terakhir. Bila endpoint mengembalikan `tidak_tersedia` (misalnya belum ada sampling), komponen kembali menampilkan data contoh dengan label "Data contoh".

### Mencoba di aplikasi

```bash
php artisan panen:rekomendasi 46                        # satu kolam, detail lengkap
php artisan panen:rekomendasi 46 --tanggal=2027-02-06   # evaluasi sampling historis
php artisan panen:rekomendasi --semua --ringkas         # semua kolam, satu baris per kolam
php artisan harga:perbarui                              # ambil harga terbaru + nilai prakiraan
php artisan harga:status                                # kesegaran data + akurasi prakiraan
```

Atau langsung lewat HTTP:

```bash
curl -H "Accept: application/json" http://127.0.0.1:8000/api/kolam/46/panen
curl -H "Accept: application/json" http://127.0.0.1:8000/api/harga/status
curl -X POST -H "Accept: application/json" http://127.0.0.1:8000/api/harga/perbarui
```

### Harga harian

Harga disimpan di tabel `harga_pasars` dan diperbarui dari Info Pangan Jakarta. Penjadwalan harian ada di `routes/console.php` (08:00), dan tombol "Perbarui harga" di antarmuka menjalankan proses yang sama.

Setiap prakiraan yang dibuat dicatat di `prakiraan_harga_logs`, lalu dinilai otomatis setelah tanggal target lewat. Inilah dasar untuk menyatakan prakiraan "berhasil" secara terukur, bukan hanya dari skor backtest. Rincian alurnya di [`04_Alur_Harga_Harian.md`](04_Alur_Harga_Harian.md).

Contoh keluaran:

```
Kolam 46 — TUI-TFXA3H (siklus 1)
  Bobot sekarang : 106,8 g    Target : 133,5 g
  Prediksi berikutnya : 134,69 g     SGR : 3,319 %/hari
  Hari ke target : 6,7 hari (2027-02-19)

  Panen sekarang | 12,81 kg | Rp31.458 | Rp403.049
  Menunggu target| 16,02 kg | Rp30.370 | Rp486.528

  Harga break-even : Rp28.383/kg    Margin : 9,8 %
  KEPUTUSAN : MENUNGGU (skenario)
```

Karena data harga berhenti di 2026-12-03 sedangkan siklus sandbox berjalan sampai 2030, sebagian besar kolam memakai `skenario_pola_musiman`. Itu memang disengaja dan harus ditampilkan berbeda di antarmuka.

### Aturan penyusunan fitur dari basis data

Tiga hal ini sudah diverifikasi agar identik dengan data latih (350 baris, selisih 0):

1. **Umur hari pertama = 1**, bukan 0. `umur = selisih tanggal + 1`.
2. **Pakan pada interval** = jumlah `log_pakans` sejak sampling sebelumnya. Untuk sampling pertama, batas bawahnya awal siklus — bukan 7 hari sebelum sampling.
3. **Kematian dari tabel `ikans`** (`status = mati` dan `tanggal_mati` dalam interval), bukan dari `sampling_pertumbuhans.jumlah_mati` yang sering tidak diisi. Bila kolam tidak mencatat ikan individual, barulah kolom sampling dipakai.

Satu jebakan yang sudah ditangani: kolam bisa punya beberapa siklus berurutan. Memilih "siklus terbaru" akan salah untuk sampling lama — kolam 60 misalnya punya siklus 2 yang mulai setelah sampling terakhirnya. Service memilih siklus yang **mencakup tanggal sampling**.

## Dua kalender yang tidak boleh dicampur

Pertumbuhan berasal dari **sandbox sintetis** (kalender dipercepat, 2026–2030), sedangkan harga berasal dari **data pasar nyata** (2024-01-01 s.d. 2026-12-03). Tanggal pertumbuhan tidak pernah diubah; harga memakai tanggal nyata terakhir, dan tanggal target yang melewati data nyata ditandai `skenario_pola_musiman`. Antarmuka menyebutnya apa adanya — "harga pasar nyata s.d. 3 Des 2026", "skenario musiman 2024–2026" — bukan seolah-olah semuanya hasil prediksi.

## Satu jebakan yang sudah ditangani

Saat pelatihan, fitur `hari_ke_sampling_sebelumnya` untuk sampling pertama diisi `umur − 1`. Kalau aturan itu ikut dipakai di produksi, kolam umur 70 hari mengirim nilai 69 — padahal model hanya pernah melihat 7–15 — dan hasilnya **bobot negatif**. Kode sekarang mengisi 7 hari untuk nilai kosong dan menahan semua fitur ke rentang latih.

## Batas klaim

- Model dilatih pada data **sandbox sintetis**, bukan lapangan.
- MAE pertumbuhan 2,31 g; prediksi 7–15 hari ke depan.
- Harga acuan **eceran DKI Jakarta**, bukan harga produsen Banten.
- Biaya pakan **Rp13.000/kg adalah asumsi**.
- Target 120–140 g tidak tercapai dalam siklus sandbox, jadi `hari_ke_target` adalah ekstrapolasi.
- Siklus setelah Desember 2026 memakai **skenario pola musiman**, bukan prakiraan.
