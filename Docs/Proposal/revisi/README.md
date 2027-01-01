# Audit Proposal SmartAqua Lele — Koreksi Gambar & Teks

Folder ini berisi hasil audit `Proposal_Final_SmartAqua.docx.pdf` (44 halaman PDF) terhadap
kode aplikasi yang benar-benar terimplementasi di repositori `TPC-TA`. Semua gambar baru
dibangkitkan secara deterministik dari kode (bukan gambar AI), sehingga teks, nama tabel,
nama endpoint, dan relasi dapat dipertanggungjawabkan.

## 1. Isi folder

| Berkas | Keterangan |
|---|---|
| `generate_diagrams.py` | Skrip Python pembangkit 5 diagram (SVG), lalu dirender ke PNG 2× dengan `rsvg-convert`. Jalankan ulang: `python3 Docs/Proposal/revisi/generate_diagrams.py` |
| `capture_ui.py` | Skrip Playwright pengambil tangkapan layar dari instance bersih (kolam C07). Jalankan: `python3 Docs/Proposal/revisi/capture_ui.py` (butuh server di `localhost:8012`) |
| `gambar_revisi/*.svg` | Sumber vektor diagram (bisa diedit / dimasukkan langsung ke Word sebagai gambar vektor). |
| `gambar_revisi/*.png` | Versi raster resolusi tinggi (3400–4400 px) untuk disisipkan ke dokumen. |
| `screenshots/*.png` | Tangkapan layar UI terbaru dari DB bersih (1 kolam C07, 4 sesi sampling, rekomendasi panen aktif). |

## 2. Metode audit

1. Ekstraksi teks & gambar PDF ke `Docs/Proposal/current/`.
2. Penelusuran kode: `routes/web.php`, `routes/api.php`, seluruh `app/Http/Controllers/Api/*`,
   `app/Services/*`, `app/Support/ModelPanen.php`, `database/migrations/*`, seeder,
   `resources/js/pages/*`, `resources/js/components/HarvestPlanMockup.svelte`.
3. Membangun DB bersih (`migrate:fresh --seed`, SQLite) sesuai `SandboxSeeder` (kolam C07),
   menjalankan aplikasi, dan mengambil tangkapan layar aktual.
4. Menjalankan uji backend: `php artisan test --compact` → **127 tes, 124 lulus, 3 dilewati**.

---

## 3. Peta gambar: lama → baru

| Gambar lama | Halaman PDF | Masalah pada gambar lama | Pengganti | Keterangan isi pengganti |
|---|---|---|---|---|
| Gambar 1. Arsitektur sistem SmartAqua Lele | 8 | Kotak-kotak generik; tidak menyebut komponen nyata (controller API, service domain, `ModelPanen` PHP, sandbox engine, tabel domain, CLI/scheduler, Info Pangan). | `gambar_revisi/01_arsitektur_sistem` | Klien Svelte 5/Inertia → Laravel 13 (route web + `/api/*`), 12 controller API, 6 service domain, `ModelPanen` PHP murni + `parameter_model.json`, sandbox engine, 20 tabel domain + `users`, storage publik, API Info Pangan Jakarta, scheduler/CLI/TUI. |
| Gambar 2.1. Diagram use case SmartAqua | 9 | Use case tidak sinkron dengan endpoint & halaman yang ada (mis. tidak ada monitoring alert per zona, ekspor dataset, auto-pilot, kelola siklus). | `gambar_revisi/02_use_case_diagram` | 13 use case (UC-01…UC-13) diturunkan dari `routes/api.php` + halaman Inertia; aktor: Pengelola Budidaya, Scheduler/Worker (sistem), API Info Pangan (sistem). |
| Gambar 2.2. Diagram alur penggunaan SmartAqua | 10 | Alur tidak memuat percabangan data-belum-tersedia dan penahanan keputusan saat catatan pakan kosong; ada jalur yang tidak ada di kode. | `gambar_revisi/03_alur_penggunaan` | Alur: autentikasi → beranda → detail kolam → simulasi/auto-pilot → sampling → cek ketersediaan data → cek catatan pakan (umur > 3 hari) → `ModelPanen` + `HargaPasarService` → keputusan panen → kolam selesai / lanjut pemeliharaan. |
| Gambar 4.1. Entity Relationship Diagram (ERD) | 21 | Entitas tidak lengkap (tidak memuat `zona_kolams`, `pembacaan_sensors`, `keadaan_zonas`, `aturan_ambangs`, `harga_pasars`, `prakiraan_harga_logs`, dsb.); kardinalitas tidak sesuai migrasi. | `gambar_revisi/04_erd_smartaqua` | ERD dari 20 tabel domain + `users`, kolom persis seperti migrasi, badge PK/FK/U/G/L, kaki gagak, dan legenda referensi logis (kolom `*_id` tanpa constraint FK). |
| Gambar 4.2. Diagram Aktivitas Simulasi Budidaya | 22 | Urutan aktivitas tidak sesuai `SimulasiController::tick` (urutan nyata: lingkungan → pakan → sensor → alert → gerak ikan → proses harian → rekomendasi → cek target). | `gambar_revisi/05_activity_simulasi` | Swimlane tunggal dengan frasa loop per tick, keputusan ganti hari, exit condition, dan blok pasca-tick (`/siklus/next`). |
| Gambar 4.3. Halaman beranda | 23 | — | `screenshots/4.3_dashboard.png` | Dashboard dari DB bersih (1 kolam aktif, C07). |
| Gambar 4.4. Halaman daftar kolam | 23 | — | `screenshots/4.4_daftar_kolam.png` | Hanya kolam C07 (sesuai skenario). |
| Gambar 4.5. Halaman pengaturan | 24 | Teks menyatakan parameter tersimpan & dipakai sistem; kenyataannya hanya `localStorage`. | `screenshots/4.5_pengaturan.png` | Perlu koreksi teks (lihat §4.3). |
| Gambar 4.6. Detail kolam & kontrol simulasi | 25 | — | `screenshots/4.6_hero_simulasi.png` | Hero + sandbox operasional (10 menit/tick, 1×–10×, auto-pilot). |
| Gambar 4.7. Topologi kolam & sensor | 26 | — | `screenshots/4.7_topologi_sensor.png` | 2 zona, 10 perangkat, 11 ikan hidup. |
| Gambar 4.8. Grafik riwayat kualitas air | 27 | — | `screenshots/4.8_riwayat_kualitas_air.png` | Grafik deret waktu multi-parameter. |
| Gambar 4.9. Riwayat siklus & grafik timbang | 28 | — | `screenshots/4.9_siklus_grafik_timbang.png` | 4 sesi timbang, 88,4 g dari target 100 g. |
| Gambar 4.10. Rekomendasi kesiapan panen | 29 | — | `screenshots/4.10_rekomendasi_rencana_panen.png` | Status "Tunggu ke target", grafik sampling + prakiraan. |
| Gambar 4.11. Informasi harga jual & persiapan panen | 30 | Teks menyebut "masih berupa mockup" — kenyataannya sudah terhubung ke data nyata. | `screenshots/4.11_harga_lingkungan.png` | Harga Info Pangan Jakarta Rp31.247/kg, break-even Rp28.443/kg, daftar persiapan. |

Contoh caption pengganti (bahasa laporan):

- **Gambar 1.** *Arsitektur implementasi SmartAqua Lele: klien Svelte 5/Inertia, aplikasi Laravel 13 dengan controller API dan layanan domain, ModelPanen berbasis PHP + parameter JSON, simulator sandbox, basis data relasional, proses latar (scheduler/CLI/TUI), dan integrasi API Info Pangan Jakarta.*
- **Gambar 2.1.** *Diagram use case implementasi SmartAqua Lele (13 use case) beserta aktor Pengelola Budidaya dan layanan sistem.*
- **Gambar 2.2.** *Diagram alur penggunaan aplikasi, termasuk percabangan ketika data sampling/harga belum tersedia atau catatan pakan belum cukup.*
- **Gambar 4.1.** *Entity Relationship Diagram skema basis data SmartAqua: 20 tabel domain dengan kunci primer, kunci asing, batasan unik, dan relasi logis (tanpa constraint) yang dijaga tingkat aplikasi.*
- **Gambar 4.2.** *Diagram aktivitas satu tick simulasi (`SimulasiController::tick`) dengan proses harian dan evaluasi rekomendasi panen.*

---

## 4. Koreksi teks yang perlu dilakukan

### 4.1 §4.7 (PDF hlm. 29) — "masih berupa mockup"

Kalimat lama:

> Antarmuka informasi harga dan persiapan panen pada gambar ini masih berupa mockup dan
> belum sepenuhnya terintegrasi dengan tampilan aplikasi. … mockup tersebut tidak
> diperlakukan sebagai bukti bahwa seluruh alur ekonomi telah tersedia pada
> antarmuka operasional.

Kenyataan kode: `resources/js/components/HarvestPlanMockup.svelte` (nama berkas lama,
isinya sudah final) memanggil `GET /api/kolam/{id}/panen`. Endpoint ini dijalankan oleh
`PanenController` → `PanenRecommendationService` → `ModelPanen` (PHP) + `HargaPasarService`.
Badge pada kartu menunjukkan **"Data model"** (data nyata) — bukan "Data contoh" — selama
endpoint mengembalikan `status: ok`. Harga diambil dari `harga_pasars` (hasil Info Pangan
Jakarta). Nilai yang tampil pada tangkapan layar baru (Rp31.247/kg, break-even
Rp28.443/kg, bobot 88,4 g) berasal dari basis data, bukan angka statis.

Kalimat pengganti yang disarankan:

> Antarmuka informasi harga dan persiapan panen pada Gambar 4.11 sudah terhubung langsung
> dengan basis data. Harga terbaru, harga target, harga break-even, margin, dan daftar
> persiapan dihitung dari keluaran PanenRecommendationService (ModelPanen dan
> HargaPasarService). Angka pada antarmuka berstatus "Data model", sehingga setiap
> perubahan sampling atau pembaruan harga langsung tercermin di halaman ini. Batasan yang
> tetap berlaku adalah sumber harga eceran Jakarta, biaya yang dibatasi pada pakan
> tercatat, serta nilai yang belum memperhitungkan biaya distribusi dan transportasi.

Sesuaikan juga **Tabel 4.1** (kolom "Sebagian tampilan ekonomi masih mockup") dan
**Tabel 5.x** yang mengulang frasa "mockup" — ganti menjadi "tampilan ekonomi sudah
terhubung ke data model; batasan pada cakupan biaya dan sumber harga".

### 4.2 §4.2 (PDF hlm. 20) — klaim "terintegrasi dengan layanan backend melalui API"

Kalimat menyatakan halaman *pengaturan* ikut terintegrasi dengan backend. Pada kode,
hanya `dashboard`, `kolam`, `kolam/{id}` yang memakai API; `pengaturan` tidak.
Saran: hapus kata "pengaturan" dari kalimat tersebut menjadi
"…halaman dashboard, daftar kolam, dan detail kolam yang terintegrasi dengan layanan
backend melalui API."

### 4.3 §4.3.3 Halaman Pengaturan (PDF hlm. 24)

Kalimat lama menyiratkan target bobot dan batas DO/pH yang diisi pengelola **dipakai**
untuk menghitung persentase capaian dan memantau kualitas air.

Kenyataan kode (`resources/js/pages/Pengaturan.svelte`):
- Nilai disimpan hanya ke `localStorage` (kunci `aqua-pengaturan`), tidak ke server.
- Tidak menulis `kolams.bobot_target_panen_g` maupun `aturan_ambangs`.
- Target bobot & ambang alert yang benar-benar dipakai sistem berasal dari seed
  (`SandboxSeeder`) / kolom DB, dan alert dihitung di `AnalisisController::evaluasiAlert`.

Kalimat pengganti yang disarankan:

> Halaman pengaturan menyediakan preferensi tampilan dan target budidaya bagi pengelola,
> meliputi target bobot panen, batas DO dan pH yang ditampilkan, serta opsi pengingat.
> Pada versi implementasi ini preferensi tersebut disimpan di peramban pengguna (local
> storage) dan belum dituliskan ke basis data; target bobot dan ambang peringatan yang
> dipakai mesin analitik berasal dari konfigurasi kolam pada basis data. Penyimpanan
> preferensi ke sisi server menjadi pengembangan lanjutan yang direncanakan.

Jika dosen meminta fitur ini benar-benar fungsional, perlu perubahan kode terpisah
(endpoint preferensi + kolom/aturan pada DB). Itu **di luar** cakupan koreksi dokumen.

### 4.4 §4.2.2 Diagram Aktivitas (PDF hlm. 21) — deskripsi tidak sesuai urutan kode

Teks lama menyebut sistem memperbarui ketinggian air dan mengevaluasi target pada setiap
interval. Pada kode:
- Ketinggian air hanya parameter perangkat `level`, bukan komponen lingkungan yang
  diperbarui tiap tick.
- Target dicek ulang **hanya saat tanggal virtual berganti** (setelah `prosesHarian`).
- Rekomendasi panen (`AnalisisController::rekomendasiPanen`) juga dijalankan sekali per
  hari, bukan setiap tick.
- Penutupan siklus (`/api/kolam/{id}/siklus/next`) dilakukan oleh auto-pilot/worker **di
  luar** tick.

Saran teks:

> Pada setiap tick (10 menit waktu virtual) sistem menjalankan urutan: pembaruan kondisi
> lingkungan, pemberian pakan sesuai jadwal, pembacaan sensor virtual, evaluasi ambang
> peringatan, dan pergerakan ikan. Ketika tanggal virtual berganti, sistem menghitung
> pertumbuhan harian (SGR) dan memperbarui rekomendasi kesiapan panen. Bila rata-rata
> bobot ikan hidup mencapai target, status kolam diubah menjadi selesai dan
> auto-pilot/worker dapat menutup siklus serta memulai siklus berikutnya.

### 4.5 "Real-time" / "sinkron perangkat" (PDF hlm. 25)

Halaman detail menyediakan tombol "Sinkronkan perangkat" dan menampilkan
"Chart 5 detik, data sensor 15 detik". Itu **interval polling** ke endpoint API, bukan
streaming real-time. Pada laporan, sebaiknya ditulis "pembaruan berkala (polling) setiap
5–15 detik". Data sensor tetap berasal dari simulator.

### 4.6 Klaim verifikasi email / 2FA

`routes/web.php` memasang middleware `verified` pada seluruh rute aplikasi, **tetapi**
`app/Models/User.php` tidak mengimplementasikan `MustVerifyEmail` dan
`config/fortify.php` hanya mengaktifkan `Features::registration()` serta
`Features::resetPasswords()` (tanpa `emailVerification`, `twoFactorAuthentication`,
atau fitur keamanan lain). Akibatnya middleware `verified` selalu lolos untuk pengguna
terdaftar dan verifikasi email/2FA tidak berjalan. Sebaiknya laporan menyebut
"autentikasi berbasis sesi dengan Laravel Fortify (login, registrasi, reset kata sandi)",
tanpa mengklaim verifikasi email atau 2FA.

### 4.7 §5.6 "Empat sesi sampling … selama tiga hari" (PDF hlm. 40)

Kalimat tersebut mencampur dua hal yang berbeda. Pada `SandboxSeeder`, empat sesi
sampling bertanggal **15 Okt, 25 Okt, 1 Nov, dan 6 Nov**; sedangkan angka **33 rekaman
individu ikan dari 11 identitas selama tiga hari** berasal dari `ikan_log_harians`
(11 ikan × 3 hari virtual, 6–8 Nov 2026). Sebaiknya ditulis:

> Empat sesi sampling (15 Okt, 25 Okt, 1 Nov, 6 Nov) menunjukkan bobot rata-rata terakhir
> 88,4 g/ekor terhadap target 100 g/ekor. Selain itu, pada ekspor simulasi terdapat 33
> rekaman log harian individu ikan (11 ikan × 3 hari virtual, 6–8 November 2026) serta
> 9.090 pembacaan sensor pada ekspor tanggal 6 Desember 2026.

### 4.8 Tabel 5.13 (PDF hlm. 41) — satuan amonia "Perlu verifikasi satuan"

Skema (`keadaan_zonas.amonia_mg_l` dan `pembacaan_sensors` parameter `amonia`) memakai
satuan **mg/L** (nilai contoh 0,54–0,55). Ganti "Perlu verifikasi satuan" menjadi "mg/L".

### 4.9 Gambar 3.1–3.3 & 5.1–5.3 (EDA & hasil model)

Gambar-gambar ini berasal dari ekspor dataset K04/K05 dan tetap valid untuk keperluan
evaluasi model; **tidak perlu diganti**. Namun perlu catatan di teks bahwa dataset
tersebut berbeda dari skenario demo C07 (sudah disebut di PDF hlm. 40, dipertahankan).

---

## 5. Perubahan kode kecil yang menyertai audit

`app/Http/Controllers/Api/PanenController.php` — `riwayatSampling()` kini memformat
`sampling_pertumbuhans.tanggal` (kolom `date`, nilai mentah `2026-10-15 00:00:00`) ke
`Y-m-d` dengan `Carbon::parse(...)->toDateString()`. Tanpa perubahan ini, grafik pada
halaman Rencana Panen menampilkan tanggal `Invalid Date` dan titik hilang. Perubahan ini
bersifat tampilan (payload API), tidak mengubah perhitungan ModelPanen.

## 6. Reproduksi

```bash
# 1. Bangkitkan ulang diagram (butuh python3 + rsvg-convert)
python3 Docs/Proposal/revisi/generate_diagrams.py

# 2. DB bersih + server demo
DB_CONNECTION=sqlite DB_DATABASE=/tmp/smartaqua_clean.sqlite \
  php artisan migrate:fresh --seed --force
DB_CONNECTION=sqlite DB_DATABASE=/tmp/smartaqua_clean.sqlite \
  APP_URL=http://localhost:8012 \
  php -S 127.0.0.1:8012 \
  vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php

# 3. Tangkapan layar
python3 Docs/Proposal/revisi/capture_ui.py
```

> Catatan: semua berkas di `Docs/Proposal/` belum di-commit. PDF asli
> `Proposal_Final_SmartAqua.docx.pdf` tidak diubah oleh audit ini.
