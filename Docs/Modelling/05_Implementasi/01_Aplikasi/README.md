# 01 — Kode untuk aplikasi

**Hanya dua berkas di folder ini yang perlu disalin ke aplikasi Laravel.** Sisanya di `02_Referensi/` dan `03_Pengujian/` adalah alat bantu pengembangan dan tidak ikut ke produksi.

| Berkas | Tujuan di Laravel |
|---|---|
| `ModelPanen.php` | `app/Support/ModelPanen.php` |
| `parameter_model.json` | `storage/app/modelling/parameter_model.json` |

## Langkah pasang

1. Salin `ModelPanen.php`, lalu ubah deklarasi namespace di baris ke-3:

```php
namespace App\Support;
```

2. Salin `parameter_model.json` ke `storage/app/modelling/`.

3. Daftarkan sebagai singleton agar JSON hanya dibaca sekali per request, di `app/Providers/AppServiceProvider.php`:

```php
use App\Support\ModelPanen;

public function register(): void
{
    $this->app->singleton(ModelPanen::class, fn () => ModelPanen::dariBerkas(
        storage_path('app/modelling/parameter_model.json')
    ));
}
```

4. Panggil dari controller atau service:

```php
use App\Support\ModelPanen;

public function __construct(private ModelPanen $model) {}

$hasil = $this->model->rekomendasi([
    'tanggal_evaluasi' => $sampling->tanggal->toDateString(),
    'bobot_sekarang_g' => $sampling->bobot_rata_g,
    'target_bobot_g' => $siklus->target_bobot_g,
    'umur_hari' => $sampling->tanggal->diffInDays($siklus->tanggal_mulai),
    'hari_ke_sampling_sebelumnya' => $sampling->tanggal->diffInDays($samplingSebelumnya->tanggal),
    'pakan_interval_g' => $totalPakanSejakSamplingSebelumnya,
    'jumlah_ikan_mati_interval_ekor' => $sampling->jumlah_mati,
    'jumlah_ikan_ditebar' => $siklus->jumlah_tebar,
    'jumlah_ikan_mati_kumulatif' => $siklus->jumlah_mati,
    'harga_sekarang_rp' => $hargaTerakhir,
    'harga_harian_terakhir' => $harga30HariTerakhir,
]);
```

## Rumus yang dijalankan

### Model pertumbuhan

Model aslinya `SimpleImputer → StandardScaler → LinearRegression`. Setelah koefisien distandardisasi dikembalikan ke skala asli, semuanya menjadi satu persamaan:

```
W_berikutnya = 26,940881
             + 0,110277 × bobot_sekarang_g
             + 0,262829 × umur_hari
             − 3,861779 × hari_sejak_sampling_sebelumnya
             + 2,981175 × pakan_per_ekor_g
             + 1,120423 × kematian_interval_persen
```

Nilai kosong diisi median latih `[23,24, 39,5, 7,0, 7,668, 0,0]`. Fitur ditahan ke rentang pelatihan:

| Fitur | Min | Maks |
|---|---|---|
| bobot_rata_rata_sampel_g | 2,531 | 115,038 |
| umur_hari | 8 | 78 |
| hari_ke_sampling_sebelumnya | 7 | 15 |
| pakan_per_ekor_g | 0,736 | 35,548 |
| kematian_interval_persen | 0 | 1,980 |

`pakan_per_ekor_g = pakan_interval_g / ikan_hidup`, sehingga prediksi tidak berubah menurut jumlah ikan. Dua fitur terakhir dihitung `ModelPanen` dari masukan per kolam.

Validasi GroupKFold 5 lipatan (kelompok `siklus_id`, 318 baris, 32 siklus): **MAE 1,98 g, RMSE 3,47 g, R² 0,9906**. Fitur lama (pakan total per kolam) dengan cara uji yang sama: MAE 2,32 g, RMSE 3,78 g, R² 0,9889. Hanya 2 baris memuat kematian, jadi koefisien kematian berbukti lemah.

Bila ada nilai di luar rentang, keluaran memuat `fitur_di_luar_rentang`. Antarmuka menampilkan peringatan "di luar jangkauan data latih" bila daftar itu tidak kosong.

### Hari menuju target

Model memprediksi bobot satu sampling ke depan, bukan tanggal panen. Jembatannya laju pertumbuhan spesifik:

```
SGR            = ln(W_berikutnya / W_sekarang) / 7
hari_ke_target = ln(W_target / W_sekarang) / SGR
```

Pembaginya 7 hari karena model memprediksi sampling *berikutnya*, bukan jeda sebelumnya. `hari_ke_target` dibatasi 60 hari. Estimasi ditahan bila sampling pada siklus itu kurang dari 4. Bila model memperkirakan bobot tidak bertambah, hasilnya `tidak_dapat_diestimasi`.

### Model harga

```
harga_prakiraan = rata-rata 30 harga harian terakhir
batas_bawah     = harga_prakiraan × exp(kuantil_5%(horizon))
batas_atas      = harga_prakiraan × exp(kuantil_95%(horizon))
```

Bila tanggal target melewati `2026-12-03` (batas data nyata), dipakai `level_acuan_2026 × indeks_musiman[hari ke-N]` dan ditandai `sumber_harga_target = skenario_pola_musiman`. Itu skenario, bukan prakiraan — aplikasi wajib membedakannya.

### Harga break-even

```
nilai_sekarang = biomass_sekarang_kg × harga_sekarang
biaya_pakan    = (pakan_interval_g / hari_interval) × hari_ke_target / 1000 × 13.000
break_even     = (nilai_sekarang + biaya_pakan) / biomass_target_kg
margin_%       = (1 − break_even / harga_sekarang) × 100
```

### Aturan keputusan

| Kondisi | `keputusan` | `kepastian` |
|---|---|---|
| bobot sudah ≥ target | `panen_sekarang` | `pasti` |
| batas bawah prakiraan > break-even | `menunggu` | `pasti` |
| batas atas prakiraan < break-even | `panen_sekarang` | `pasti` |
| break-even di dalam rentang | `tidak_pasti` | `rentang` |
| di luar data harga | bandingkan titik | `skenario` |

## Pemetaan ke tabel yang sudah ada

| Masukan | Sumber |
|---|---|
| `bobot_sekarang_g` | `sampling_pertumbuhans.bobot_rata_g` |
| `target_bobot_g` | `siklus_kolams.target_bobot_g` |
| `jumlah_ikan_ditebar` | `siklus_kolams.jumlah_tebar` |
| `jumlah_ikan_mati_kumulatif` | `siklus_kolams.jumlah_mati` |
| `jumlah_ikan_mati_interval_ekor` | `ikans` (status mati + `tanggal_mati`); fallback `sampling_pertumbuhans.jumlah_mati` |
| `pakan_interval_g` | agregat `log_pakans` antara dua sampling |
| `umur_hari` | selisih tanggal sampling dan `siklus_kolams.tanggal_mulai` |
| `hari_ke_sampling_sebelumnya` | selisih tanggal dua sampling berurutan |
| `harga_sekarang_rp` | tabel harga pasar, baris terakhir |
| `harga_harian_terakhir` | 30 baris terakhir tabel harga pasar |

Keluaran `estimasi_hari_ke_target`, `status`, dan `alasan` cocok langsung dengan kolom `rekomendasi_panens`. Kolom harga dan break-even sudah ditambahkan lewat migration `2026_12_04_000000_add_harga_to_rekomendasi_panens_table`.

**Catatan penting:** `pakan_interval_g` harus agregat pakan **sejak sampling sebelumnya**, bukan pakan harian. Salah satuan langsung merusak prediksi.

## Dua kalender yang tidak boleh dicampur

Ini hal yang paling mudah disalahpahami saat melihat aplikasi:

| | Pertumbuhan | Harga |
|---|---|---|
| Sumber | **Sandbox sintetis** | **Data pasar nyata** |
| Rentang | 2026-09 s.d. 2030 | 2024-01-01 s.d. 2026-12-03 |
| Sifat | Kalender dipercepat, bukan tanggal nyata | Tanggal dan nilai sebenarnya |

Karena siklus sandbox berjalan sampai 2030 sedangkan harga nyata berhenti Desember 2026, keduanya **tidak bisa dipasangkan begitu saja**. Aturan yang dipakai:

1. **Tanggal pertumbuhan tidak pernah diubah.** Semua perhitungan umur, SGR, dan target memakai kalender sandbox apa adanya.
2. **Harga memakai tanggal nyata terakhir** yang tersedia (2026-12-03), dan UI menyebutnya "harga pasar nyata s.d. 3 Des 2026".
3. **Untuk tanggal target yang melewati data nyata**, angka harga ditandai `skenario_pola_musiman`: pola musiman 2024–2026 dikalikan level acuan. Bukan prakiraan, dan UI menyebutnya begitu.

Endpoint mengirim bagian `penjelasan` agar antarmuka tidak perlu menebak:

| Kunci | Isi |
|---|---|
| `waktu` | Tanggal evaluasi, penanda `kalender: sandbox`, dan catatan bahwa tanggal bukan tanggal nyata |
| `harga` | Nilai, tanggal nyata, umur data dalam hari, status `historis`/`terkini`, sumber, level, wilayah, dan arti harga eceran |
| `harga_target` | Status `prakiraan` atau `skenario`, batas rentang, dan penjelasan kenapa |
| `break_even` | Rumus, angka yang disubstitusi, cara baca, dan asumsi harga pakan |
| `keputusan` | Ringkasan satu kalimat dan arti tingkat kepastian |

Contoh `break_even` yang dikirim:

```json
{
  "nilai_rp": 28357.21,
  "margin_persen": 9.86,
  "rumus": "(nilai panen sekarang + biaya pakan menunggu) ÷ bobot saat target",
  "contoh": {
    "nilai_sekarang_rp": 403048.7,
    "biaya_pakan_rp": 51233.74,
    "biomass_target_kg": 16.02,
    "hasil_rp": 28357.21
  },
  "cara_baca": "Kalau harga di tanggal target masih di atas Rp28.357/kg, menunggu lebih untung. ...",
  "catatan": "Biaya pakan dihitung dari pakan yang benar-benar tercatat selama menunggu, dengan asumsi harga pakan Rp13.000/kg."
}
```

Antarmuka menampilkan rincian ini di bagian **Lihat cara hitung** yang bisa dibuka pada kartu rencana panen.

## Endpoint dan antarmuka

| Bagian | Berkas | Peran |
|---|---|---|
| Route | `routes/api.php` | `GET /api/kolam/{kolamId}/panen` |
| Controller | `app/Http/Controllers/Api/PanenController.php` | Menjalankan model dan menambah data tampilan; tidak menyimpan apa pun |
| Service | `app/Services/PanenRecommendationService.php` | Menyusun fitur dari basis data |
| Harga | `app/Services/HargaPasarService.php` | Membaca seri harga harian |
| Status | `app/Services/StatusPanenService.php` | Satu sumber status panen untuk semua layar, API, dan CLI |
| Tampilan | `resources/js/components/RencanaPanen.svelte` | Kartu "Rencana panen", menerima prop `hasil` |
| Halaman | `resources/js/pages/KolamDetail.svelte` | Memuat endpoint dan meneruskan hasil |

Endpoint mengembalikan:

```json
{
  "status": "ok",
  "keputusan": "menunggu",
  "kepastian": "skenario",
  "hari_ke_target": 6.68,
  "tanggal_target": "2027-02-19",
  "harga_sekarang_rp": 31458,
  "harga_target_rp": 30370.03,
  "harga_break_even_rp": 28357.21,
  "margin_break_even_persen": 9.86,
  "nilai_sekarang_rp": 403048.7,
  "nilai_target_bersih_rp": 435294.19,
  "sumber_harga_target": "skenario_pola_musiman",
  "riwayat_sampling": [{ "tanggal": "2026-12-05", "bobot_g": 2.57 }],
  "prakiraan_bobot": [{ "tanggal": "2027-02-20", "bobot_g": 133.6, "jenis": "target" }],
  "lingkungan": { "suhu": 27.989, "ph": 7.175, "do": 7.622, "amonia": 0.064 },
  "harga_terakhir": { "tanggal": "2026-12-03", "harga_rp": 31458 },
  "penjelasan": {
    "waktu": { "kalender": "sandbox", "catatan": "Tanggal pertumbuhan mengikuti kalender sandbox, bukan tanggal nyata." },
    "harga": { "status": "historis", "arti": "Harga eceran yang dibayar pembeli, bukan harga pembudidaya." },
    "harga_target": { "status": "skenario", "arti": "Bukan prakiraan; memakai pola musiman 2024–2026." },
    "break_even": {
      "rumus": "(nilai panen sekarang + biaya pakan menunggu) ÷ bobot saat target",
      "contoh": { "nilai_sekarang_rp": 403048.7, "biaya_pakan_rp": 51233.74, "biomass_target_kg": 16.02, "hasil_rp": 28357.21 },
      "cara_baca": "Kalau harga di tanggal target masih di atas Rp28.357/kg, menunggu lebih untung."
    },
    "keputusan": { "ringkas": "Menunggu ke target masih menguntungkan.", "arti_kepastian": "Belum ada harga nyata untuk tanggal target." }
  }
}
```

Bila belum ada sampling, hasilnya `{"status": "tidak_tersedia", "alasan": "..."}` dan komponen menampilkan data contoh dengan label "Data contoh".

## Batas klaim

- Model dilatih pada data **sandbox sintetis**, bukan lapangan.
- MAE model pertumbuhan 2,31 g pada validasi bersiklus; prediksi 7–15 hari ke depan.
- Harga acuan **harga eceran DKI Jakarta**, bukan harga produsen Banten. Untuk wilayah lain pakai `perubahan_relatif`, bukan harga absolut.
- Biaya pakan **Rp13.000/kg adalah asumsi**, bukan data.
- Target 120–140 g tidak tercapai dalam siklus sandbox, sehingga `hari_ke_target` adalah ekstrapolasi.
- Siklus setelah Desember 2026 memakai **skenario pola musiman**.
