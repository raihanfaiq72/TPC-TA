# Alur harga harian

Dokumen ini menjawab dua pertanyaan: **bagaimana harga diperbarui setiap hari**, dan **di mana model pertumbuhan dipakai**. Keduanya sering tertukar karena sama-sama muncul di satu kartu "Rencana panen".

## Ringkas: dua model, tiga pekerjaan

| Pekerjaan | Dikerjakan oleh | Keluaran |
|---|---|---|
| Memperkirakan bobot berikutnya | Model pertumbuhan (rumus PHP) | SGR, hari ke target, biomassa |
| Memperkirakan harga di tanggal target | Model harga (rata-rata bergerak) | Harga + rentang 90% |
| Membandingkan dua pilihan | Lapisan keputusan (aritmetika) | Harga break-even, keputusan, alasan |

Tidak ada model yang "dimasukkan ke dalam web" sebagai berkas Python. Yang dipasang adalah **koefisiennya** dalam satu berkas JSON, dan rumusnya ditulis ulang dalam PHP. Tidak ada Python di server.

## 1. Bagaimana harga diperbarui

### Sumber

| Hal | Nilai |
|---|---|
| Sumber | Info Pangan Jakarta (Pemprov DKI) |
| Endpoint | `infopangan.jakarta.go.id/api2/v1/public/master-data/commodity/transaction/daily` |
| Komoditas | Ikan Lele (`commodityId=30`) |
| Level | Harga eceran pasar |
| Satuan | Rp/kg |

Sumber ini dipilih karena satu-satunya yang menyediakan seri harian panjang dan bisa diakses ulang. Panel Harga Bapanas dan PIHPS tidak memuat lele; SISIK Banten memuat tetapi memblokir akses otomatis.

### Tiga jalur pembaruan

| Jalur | Perintah | Kapan |
|---|---|---|
| Otomatis | `harga:perbarui` dijadwalkan 08:00 setiap hari | Produksi |
| Manual (tombol) | `POST /api/harga/perbarui` | Saat pengguna menekan "Perbarui harga" |
| Awal | `imporBerkas()` dari CSV | Sekali, saat tabel masih kosong |

Ketiganya memakai kode yang sama, jadi hasil manual dan otomatis tidak mungkin berbeda.

### Langkah yang terjadi saat refresh

```
1. Tentukan jendela ambil: 3 hari ke belakang dari data terakhir,
   minimal 14 hari. Tumpang tindih disengaja agar koreksi dari
   sumber ikut tertangkap.

2. GET ke API Info Pangan Jakarta.

3. Simpan dengan UPSERT ke tabel harga_pasars
   (kunci: tanggal + komoditas + level + wilayah).
   Baris yang sudah ada diperbarui, bukan diduplikasi.

4. Buang cache seri di HargaPasarService, supaya permintaan
   berikutnya membaca data baru.

5. Catat prakiraan 1..45 hari ke prakiraan_harga_logs.

6. Nilai prakiraan lama yang tanggal targetnya sudah lewat:
   isi harga_aktual_rp, galat, APE, dan apakah masuk rentang.
```

Langkah 5 dan 6 inilah yang membuat pertanyaan "apakah prakiraannya berhasil?" punya jawaban terukur, bukan sekadar klaim.

### Kenapa cukup sekali sehari

Harga pasar bergerak harian, bukan per detik. Sensor kualitas air memang perlu interval rapat karena air bisa berubah dalam jam; harga tidak. Menarik harga setiap menit hanya menambah beban tanpa menambah informasi.

Kalau data lebih tua dari **3 hari**, antarmuka menandainya "Data N hari lalu" dan tidak menyembunyikan fakta itu.

## 2. Bagaimana pengolahan setelah data masuk

Data baru langsung berpengaruh karena model harga hanya membutuhkan **N harga terakhir**, bukan pelatihan ulang.

```
harga_prakiraan = rata-rata 30 harga harian terakhir
batas_bawah     = harga_prakiraan × exp(kuantil 5%)
batas_atas      = harga_prakiraan × exp(kuantil 95%)
```

Kuantil 5% dan 95% berasal dari sebaran perubahan harga historis pada horizon yang sama, disimpan di `parameter_model.json`. Karena itu, begitu satu hari baru masuk, rata-rata bergeser dan prakiraan ikut berubah **tanpa melatih ulang apa pun**.

### Kapan dianggap "prakiraan" dan kapan "skenario"

| Jarak tanggal target dari data terakhir | Perlakuan | Label |
|---|---|---|
| Di dalam data | Rata-rata bergerak + rentang | Prakiraan |
| 1–45 hari setelah data terakhir | Rata-rata bergerak + rentang | Prakiraan |
| Lebih dari 45 hari | Pola musiman 2024–2026 | Skenario musiman |

Batas 45 hari dipakai karena di situlah kalibrasi kuantil berhenti. Melewati itu, tidak ada dasar untuk menyempitkan ketidakpastian, sehingga sistem memilih jujur: sebut sebagai skenario.

## 3. Di mana model pertumbuhan dipakai

Ini bagian yang paling sering ditanyakan. Model pertumbuhan **tidak** dipakai untuk memprediksi harga. Ia dipakai di tiga tempat, semuanya di dalam satu perhitungan `ModelPanen::rekomendasi()`.

### 3.1 Menentukan berapa lama lagi menuju target

```
W_berikutnya = 26,940881
             + 0,110277 × bobot_sekarang
             + 0,262829 × umur_hari
             − 3,861779 × jeda_sampling
             + 2,981175 × pakan_per_ekor
             + 1,120423 × kematian_persen

SGR            = ln(W_berikutnya / W_sekarang) / 7   # jarak timbang berikutnya
hari_ke_target = ln(W_target / W_sekarang) / SGR
```

Tanpa langkah ini, sistem tidak tahu **tanggal** apa yang harus dipakai untuk mencari harga. Jadi model pertumbuhan yang menghasilkan tanggal, model harga yang mengisi harganya.

### 3.2 Menentukan biomassa dan biaya pakan

```
biomassa_sekarang = bobot_sekarang × ikan_hidup / 1000
biomassa_target   = bobot_target × ikan_hidup / 1000
biaya_pakan       = pakan_per_hari × hari_ke_target × harga_pakan
```

`hari_ke_target` berasal dari model pertumbuhan, jadi biaya pakan **tidak mungkin** dihitung tanpa model itu.

### 3.3 Menentukan harga impas (break-even)

```
break_even = (biomassa_sekarang × harga_sekarang + biaya_pakan) / biomassa_target
```

Pembilang memuat hasil model pertumbuhan (biomassa, biaya pakan) dan model harga (harga sekarang). Penyebut juga dari model pertumbuhan. Jadi **harga impas adalah titik temu kedua model**.

## 4. Contoh satu permintaan HTTP

```
GET /api/kolam/46/panen
```

Urutan yang terjadi di server:

```
1. PanenController::show()
2. PanenRecommendationService::masukan()
   ├─ ambil sampling terakhir dari sampling_pertumbuhans
   ├─ pilih siklus yang mencakup tanggal sampling
   ├─ hitung umur (selisih tanggal + 1)
   ├─ jumlahkan pakan dari log_pakans sejak sampling sebelumnya
   ├─ hitung kematian dari tabel ikans
   └─ ambil harga terakhir + 30 harga terakhir dari harga_pasars
3. ModelPanen::rekomendasi()
   ├─ prediksiBobot()            ← model pertumbuhan
   ├─ estimasiHariKeTarget()     ← SGR
   ├─ prakiraanHarga()           ← model harga
   ├─ break-even, margin
   └─ keputusan + alasan
4. PanenController menambah riwayat sampling, prakiraan bobot,
   kondisi air, dan blok penjelasan
5. Simpan ke rekomendasi_panens
6. Kirim JSON
```

Tidak ada pelatihan model di jalur ini. Semua sudah berupa koefisien tetap, sehingga respons di bawah 150 ms pada data 77 kolam.

## 5. Perintah yang tersedia

```bash
php artisan harga:perbarui          # ambil harga baru + catat & nilai prakiraan
php artisan harga:perbarui --tanpa-prakiraan
php artisan harga:status            # kesegaran data + akurasi prakiraan
php artisan panen:rekomendasi 46    # jalankan model untuk satu kolam
php artisan panen:rekomendasi --semua --ringkas
```

Contoh keluaran `harga:status`:

```
Data harga pasar
  Harga terakhir : Rp31.225/kg pada 2026-12-05
  Umur data      : 0 hari (batas segar 3 hari)
  Status         : segar
  Diambil pada   : 2026-12-05 06:31:03
  Jumlah hari    : 1070
```

## 6. Bagaimana "berhasil" diukur

Tiga tingkat, dan penting dibedakan saat presentasi.

| Tingkat | Apa yang diukur | Sifat |
|---|---|---|
| Backtest | MAPE 1,31–1,70% pada horizon 7–45 hari | Historis, dihitung di notebook |
| Cakupan rentang | 86,5–93,3% kejadian nyata masuk rentang 90% | Historis |
| **Prakiraan nyata** | MAPE dari prakiraan yang benar-benar dibuat, dinilai setelah tanggalnya lewat | **Berjalan, terkumpul tiap hari** |

Tingkat ketiga hanya mungkin karena ada `prakiraan_harga_logs`. Setiap hari, `harga:perbarui` mengisi `harga_aktual_rp` pada prakiraan yang tanggalnya sudah lewat, lalu menghitung galat dan APE.

Angka akurasi baru dilaporkan sebagai kesimpulan bila sudah ada **minimal 20 penilaian**. Sebelum itu, statusnya "belum cukup data", bukan angka yang tergesa-gesa.

## 7. Perilaku pada database baru

Skenario ini sudah diuji pada database kosong: migrasi dari nol, satu kolam, baru dijalankan.

| Kondisi | Perilaku sistem | Alasan |
|---|---|---|
| Belum ada sampling | Menampilkan "Belum ada sampling pertumbuhan", tanpa angka | Tanpa bobot, tidak ada dasar apa pun |
| Ada sampling, pakan belum dicatat | Menahan rekomendasi ekonomi, minta lengkapi pakan | Tanpa pakan, biaya menunggu dianggap nol sehingga break-even jatuh ke angka palsu |
| Ada sampling + pakan | Rekomendasi berjalan, fase awal ditandai | Margin di atas 50% berarti harga belum menentukan |
| Tabel harga kosong, CSV ada | Memakai CSV, label "Data awal" | Aplikasi tetap jalan sebelum refresh pertama |
| Tabel harga kosong, CSV tidak ada | Pesan "Jalankan pembaruan harga" | Tidak menampilkan angka tanpa sumber |
| Setelah tombol refresh | Harga naik/turun mengikuti data baru, label "Data terbaru" | Rata-rata bergeser, prakiraan dihitung ulang |

Contoh nyata dari uji di database kosong: sebelum refresh harga Rp31.458/kg dengan label "Data awal"; setelah tombol ditekan, dua hari baru masuk dan harga menjadi Rp31.225/kg dengan label "Data terbaru".

Satu hal yang perlu dipahami saat mendemokan kolam baru: pada umur beberapa hari, margin break-even bisa mencapai 89–96%. Itu **benar secara aritmetika**, tetapi bukan saran untuk memantau harga. Sistem menandainya sebagai "fase awal" dan menjelaskan bahwa keputusan panen baru ditentukan harga menjelang target. Tanpa penanda ini, pengguna bisa salah paham bahwa harga tidak pernah relevan.

## 8. Dua kalender: sandbox berjalan lebih cepat

Ini sumber kebingungan yang paling sering muncul, dan sebelumnya memang ada kebocoran data yang sudah diperbaiki.

### Masalahnya

Sandbox bisa dipercepat. Kolam yang dibuat hari ini (5 Desember 2026) bisa berada di 13 Februari 2027 dalam hitungan menit. Sementara itu, harga pasar nyata baru tersedia sampai 5 Desember 2026.

| | Tanggal | Sumber |
|---|---|---|
| Evaluasi pertumbuhan | 13 Feb 2027 | Kalender sandbox (dipercepat) |
| Harga nyata terakhir | 5 Des 2026 | Pasar |

Selisih 70 hari. Pertanyaannya: harga mana yang boleh dipakai?

### Aturan yang sekarang berlaku

**1. Harga tidak pernah diambil dari masa depan relatif tanggal evaluasi.**
Bila sandbox baru di 11 Desember, harga yang dipakai adalah harga 11 Desember, bukan harga hari ini. Tanpa aturan ini, mengevaluasi ulang sampling lama akan memakai harga yang belum terjadi.

**2. Harga terakhir yang tersedia tetap dipakai sebagai acuan**, dan sistem **menyebut selisihnya**:

> *Kalender sandbox sudah di 13 Feb 2027, sedangkan harga pasar nyata baru tercatat sampai 5 Des 2026 (70 hari sebelumnya). Harga itu tetap dipakai sebagai acuan terakhir, tetapi nilai "panen sekarang" bersifat perkiraan.*

**3. Lebar rentang prakiraan mengikuti jarak ke data nyata, bukan jarak sandbox.**
Ini perbaikan penting. Sebelumnya, target 7 hari setelah sampling dianggap "7 hari ke depan" sehingga rentangnya sempit — padahal dari data harga nyata jaraknya 70 hari. Sekarang rentang memakai jarak sebenarnya:

```
jarak = tanggal_target − tanggal_data_harga_terakhir
```

- Jarak ≤ 45 hari → prakiraan dengan rentang sesuai jarak
- Jarak > 45 hari → skenario musiman, tanpa rentang

**4. Selisih waktu selalu ditampilkan**, sebagai badge ("Harga 70 hari sebelum sandbox") dan catatan di bawah tabel.

### Yang terjadi pada contoh 10 Januari 2027

| Tanggal sandbox | Jarak ke data | Harga dipakai | Harga target |
|---|---|---|---|
| 12 Des 2026 | 7 hari | Rp31.225 (historis) | prakiraan |
| 26 Des 2026 | 21 hari | Rp31.225 (historis) | skenario |
| 9 Jan 2027 | 35 hari | Rp31.225 (historis) | skenario |

Semakin jauh sandbox dari data nyata, semakin cepat sistem berpindah dari "prakiraan" ke "skenario". Itu disengaja: prakiraan 70 hari ke depan memang tidak bisa dipertanggungjawabkan dengan data tiga tahun.

### Apakah ini "aman"?

Aman dalam arti **tidak menyesatkan**, bukan dalam arti angkanya presisi. Tiga hal yang dijaga:

1. **Tidak ada kebocoran waktu.** Harga dari masa depan tidak pernah masuk perhitungan tanggal lampau.
2. **Ketidakpastian dilaporkan.** Jarak 70 hari membuat label berubah menjadi "skenario", bukan tetap disebut "prakiraan".
3. **Nilai panen sekarang ditandai perkiraan.** Pengguna tahu bahwa Rp31.225 itu harga terakhir, bukan harga yang berlaku di Februari 2027.

Yang **tidak** bisa dilakukan: memprediksi harga Februari 2027 dengan data sampai Desember 2026. Tidak ada model yang bisa. Karena itu sistem memilih menyebut batasnya daripada berpura-pura.

### Cara memperkecil selisih

Selisih mengecil setiap kali `harga:perbarui` berjalan, karena data harga bertambah mengikuti waktu nyata. Bila sandbox dipercepat 60×, selisih akan tetap ada dan tidak bisa dihindari — kecuali kecepatan sandbox diturunkan, atau tanggal sandbox dipetakan ulang ke rentang data harga.

Untuk presentasi, cara paling jujur: **tampilkan badge selisihnya** dan jelaskan bahwa itu konsekuensi dari sandbox yang berjalan lebih cepat, bukan kesalahan perhitungan.

## 9. Batas yang harus disebut- Harga acuan adalah **eceran DKI Jakarta**, bukan harga pengepul di Banten. Untuk wilayah lain, pakai perubahan relatif.
- Biaya pakan **Rp13.000/kg adalah asumsi**.
- Siklus sandbox berjalan sampai 2030; tanggal setelah 45 hari dari data terakhir memakai skenario musiman, bukan prakiraan.
- Model pertumbuhan dilatih pada data sandbox; galatnya 2,31 gram dan membesar pada bobot besar.
- Auto-pilot sandbox menambah data pertumbuhan saat halaman dibuka; itu perilaku aplikasi, bukan efek refresh harga.
