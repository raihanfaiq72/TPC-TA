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
W_berikutnya = 14,5061
             + 0,504893 × bobot_sekarang_g
             + 0,257441 × umur_hari
             − 2,130701 × hari_sejak_sampling_sebelumnya
             + 0,0155533 × pakan_interval_g
             + 3,987009 × jumlah_ikan_mati_interval_ekor
```

Nilai kosong diisi median latih `[23,24, 39,5, 7,0, 806,485, 0,0]`. Fitur ditahan ke rentang pelatihan:

| Fitur | Min | Maks |
|---|---|---|
| bobot_rata_rata_sampel_g | 2,531 | 115,038 |
| umur_hari | 8 | 78 |
| hari_ke_sampling_sebelumnya | 7 | 15 |
| pakan_interval_g | 74,31 | 3.945,82 |
| jumlah_ikan_mati_interval_ekor | 0 | 2 |

Bila ada nilai di luar rentang, keluaran memuat `fitur_di_luar_rentang`. Tampilkan peringatan "hasil ekstrapolasi" bila daftar itu tidak kosong.

### Hari menuju target

Model memprediksi bobot satu sampling ke depan, bukan tanggal panen. Jembatannya laju pertumbuhan spesifik:

```
SGR            = ln(W_berikutnya / W_sekarang) / hari_sejak_sampling_sebelumnya
hari_ke_target = ln(W_target / W_sekarang) / SGR
```

`hari_ke_target` dibatasi 60 hari. Bila model memperkirakan bobot tidak bertambah, hasilnya `tidak_dapat_diestimasi`.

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
| `jumlah_ikan_mati_interval_ekor` | `sampling_pertumbuhans.jumlah_mati` |
| `pakan_interval_g` | agregat `log_pakans` antara dua sampling |
| `umur_hari` | selisih tanggal sampling dan `siklus_kolams.tanggal_mulai` |
| `hari_ke_sampling_sebelumnya` | selisih tanggal dua sampling berurutan |
| `harga_sekarang_rp` | tabel harga pasar, baris terakhir |
| `harga_harian_terakhir` | 30 baris terakhir tabel harga pasar |

Keluaran `estimasi_hari_ke_target`, `status`, dan `alasan` cocok langsung dengan kolom `rekomendasi_panens`. Kolom harga dan break-even belum ada di skema; menambahkannya keputusan tim backend.

**Catatan penting:** `pakan_interval_g` harus agregat pakan **sejak sampling sebelumnya**, bukan pakan harian. Ini koefisien terbesar (0,0156 per gram); salah satuan langsung merusak prediksi.

## Batas klaim

- Model dilatih pada data **sandbox sintetis**, bukan lapangan.
- MAE model pertumbuhan 2,31 g pada validasi bersiklus; prediksi 7–15 hari ke depan.
- Harga acuan **harga eceran DKI Jakarta**, bukan harga produsen Banten. Untuk wilayah lain pakai `perubahan_relatif`, bukan harga absolut.
- Biaya pakan **Rp13.000/kg adalah asumsi**, bukan data.
- Target 120–140 g tidak tercapai dalam siklus sandbox, sehingga `hari_ke_target` adalah ekstrapolasi.
- Siklus setelah Desember 2026 memakai **skenario pola musiman**.
