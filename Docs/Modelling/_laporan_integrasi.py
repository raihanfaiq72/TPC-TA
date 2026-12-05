"""Membangun laporan integrasi model pertumbuhan dan harga."""

from __future__ import annotations

from pathlib import Path

from _laporan_common import (
    butir,
    gambar,
    h1,
    h2,
    judul,
    kotak_catatan,
    new_document,
    p,
    rumus,
    simpan,
    tabel,
)

HERE = Path(__file__).resolve().parent
OUT = HERE / "04_Laporan" / "Integrasi" / "Laporan_Integrasi_Model_Pertumbuhan_dan_Harga.docx"
GAMBAR = HERE / "04_Laporan" / "Harga"


def build() -> None:
    doc = new_document()

    judul(
        doc,
        "Laporan Integrasi Model Pertumbuhan dan Model Harga",
        "Cara kedua model disatukan menjadi satu rekomendasi panen, beserta hasil pengujian dan pembahasannya",
    )

    # ------------------------------------------------------------------ 1
    h1(doc, "1  Ringkasan")
    p(
        doc,
        "Dua model dibangun terpisah: model pertumbuhan memperkirakan bobot, model harga memperkirakan nilai jual. "
        "Laporan ini menjelaskan bagaimana keduanya disatukan, mengapa tidak digabung menjadi satu model, "
        "dan apa yang bisa disimpulkan setelah keduanya berjalan bersama.",
    )
    p(
        doc,
        "Inti penggabungannya bukan menumpuk dua ramalan, melainkan **mengubah keduanya menjadi satu ambang**: "
        "harga break-even. Model pertumbuhan menjawab “berapa lama lagi dan berapa biaya pakannya”, model harga "
        "menjawab “berapa nilai jualnya nanti”, lalu keduanya dipertemukan pada satu angka yang bisa dibandingkan "
        "dengan harga hari ini.",
    )
    p(
        doc,
        "Hasil pengujian integrasi: seluruh fitur yang disusun dari basis data **identik** dengan data pelatihan "
        "(350 baris, lima fitur, selisih nol), implementasi PHP **identik** dengan model Python pada 314 kasus, "
        "dan dari 44 kolam yang dapat dievaluasi, **30 disarankan menunggu** dan **14 disarankan panen sekarang**. "
        "Margin break-even berkisar antara −5,9% dan 96,5%, dengan median 6,4%.",
    )
    kotak_catatan(
        doc,
        "Kesimpulan satu paragraf",
        [
            "Model pertumbuhan dan model harga tidak saling menggantikan, tetapi saling melengkapi pada sumbu yang "
            "berbeda: pertumbuhan menentukan **kapan** ikan layak dijual, harga menentukan **apakah menunggu masih "
            "layak dibayar**. Karena keduanya bertemu di satu angka (break-even), rekomendasi akhirnya bisa "
            "dijelaskan dalam satu kalimat dan diuji ulang secara terpisah.",
        ],
    )

    # ------------------------------------------------------------------ 2
    h1(doc, "2  Mengapa dua model, bukan satu model gabungan")
    p(
        doc,
        "Pilihan pertama yang dipertimbangkan adalah melatih satu model yang langsung memprediksi “nilai panen "
        "optimal”. Pilihan itu ditolak karena empat alasan.",
    )
    butir(
        doc,
        "**Sumber data berbeda sifat.** Pertumbuhan berasal dari sandbox sintetis dengan kalender dipercepat; "
        "harga berasal dari pasar nyata. Menggabungkannya dalam satu model akan menyamarkan perbedaan ini, "
        "padahal perbedaan itulah yang paling perlu dijelaskan ke pengguna.",
    )
    butir(
        doc,
        "**Jumlah data tidak sebanding.** Data pertumbuhan 318 baris, data harga 1.068 hari. Satu model gabungan "
        "harus memilih satu tingkat resolusi dan akan membuang sebagian besar informasi dari sumber lainnya.",
    )
    butir(
        doc,
        "**Kegagalan sulit dilacak.** Bila rekomendasi salah, dengan dua model kita bisa menunjuk apakah "
        "kesalahannya di perkiraan bobot atau di perkiraan harga. Dengan satu model gabungan, penyebabnya kabur.",
    )
    butir(
        doc,
        "**Keduanya bisa diperbaiki sendiri-sendiri.** Data harga bisa diperbarui setiap hari tanpa melatih ulang "
        "model pertumbuhan, dan sebaliknya.",
    )
    p(
        doc,
        "Konsekuensinya, dibutuhkan lapisan ketiga yang tidak memprediksi apa pun, tetapi **membandingkan**. "
        "Lapisan itu yang disebut lapisan keputusan.",
    )

    # ------------------------------------------------------------------ 3
    h1(doc, "3  Arsitektur tiga lapisan")
    tabel(
        doc,
        "Tabel 1. Tiga lapisan sistem dan pembagian tugasnya.",
        ["Lapisan", "Masukan", "Keluaran", "Sifat"],
        [
            [
                "Model pertumbuhan",
                "Bobot sekarang, umur, jeda sampling, pakan, kematian",
                "Bobot sampling berikutnya, laju tumbuh (SGR), perkiraan hari ke target",
                "Prediktif, dilatih dari data",
            ],
            [
                "Model harga",
                "Riwayat harga harian, tanggal target",
                "Perkiraan level harga dan rentang 90%",
                "Prediktif, berbasis aturan sederhana",
            ],
            [
                "Lapisan keputusan",
                "Keluaran dua model di atas, harga hari ini, biaya pakan",
                "Harga break-even, margin, keputusan dan alasannya",
                "Aritmetika, tanpa pelatihan",
            ],
        ],
        lebar=[3.4, 5.0, 4.6, 3.0],
    )
    p(
        doc,
        "Pemisahan ini penting untuk kejujuran penyajian. Ketika pengguna melihat “menunggu lebih untung”, "
        "sistem bisa menunjukkan bahwa angka itu berasal dari tiga hal yang bisa diperiksa: perkiraan bobot, "
        "perkiraan harga, dan biaya pakan. Tidak ada angka yang muncul tanpa asal-usul.",
    )

    # ------------------------------------------------------------------ 4
    h1(doc, "4  Titik sambung: dari bobot ke tanggal, lalu ke harga")
    p(
        doc,
        "Model pertumbuhan memprediksi **bobot satu sampling ke depan**, bukan tanggal panen. Model harga butuh "
        "**tanggal**. Karena itu dibutuhkan jembatan berupa laju pertumbuhan spesifik (SGR).",
    )
    rumus(doc, "SGR = ln(W_berikutnya / W_sekarang) ÷ jeda sampling")
    rumus(doc, "hari ke target = ln(W_target / W_sekarang) ÷ SGR")
    p(
        doc,
        "Jembatan ini dipilih karena tiga alasan. **Pertama**, SGR sudah menjadi ukuran baku dalam budidaya, "
        "sehingga hasilnya bisa dibandingkan dengan pengalaman pembudidaya. **Kedua**, SGR memanfaatkan prediksi "
        "model secara langsung, bukan asumsi pertumbuhan linear yang jelas salah untuk ikan. **Ketiga**, "
        "SGR bersifat multiplikatif, sehingga hasilnya tetap masuk akal pada rentang bobot yang lebar.",
    )
    p(
        doc,
        "Ada satu pengaman yang perlu disebut. Karena target 120–140 gram tidak pernah tercapai dalam sandbox, "
        "ekstrapolasi bisa menghasilkan angka sangat panjang. Karena itu hari ke target dibatasi **60 hari**, "
        "dan hasil yang terpotong ditandai. Tanpa batas ini, sistem bisa menyarankan menunggu berbulan-bulan "
        "berdasarkan pola yang belum pernah teramati.",
    )
    p(
        doc,
        "Bila model memperkirakan bobot **tidak bertambah** (misalnya karena tidak ada catatan pakan), sistem "
        "tidak memaksakan angka. Hasilnya ditandai `tidak_dapat_diestimasi` dengan pesan agar pengguna memeriksa "
        "pakan dan kondisi air. Perilaku ini lebih jujur daripada mengembalikan tanggal yang tidak berdasar.",
    )

    # ------------------------------------------------------------------ 5
    h1(doc, "5  Menyatukan dua kalender tanpa menyesatkan")
    p(
        doc,
        "Ini bagian yang paling mudah menimbulkan salah paham, sehingga aturannya dibuat eksplisit dan "
        "ditampilkan di antarmuka.",
    )
    tabel(
        doc,
        "Tabel 2. Perlakuan setiap kombinasi tanggal.",
        ["Kondisi", "Perlakuan", "Label yang ditampilkan"],
        [
            [
                "Tanggal target masih di dalam data harga",
                "Pakai rata-rata bergerak + rentang 90%",
                "“Prakiraan”",
            ],
            [
                "Tanggal target melewati 3 Desember 2026",
                "Pakai pola musiman 2024–2026 × level acuan",
                "“Skenario musiman”",
            ],
            [
                "Belum ada sampling",
                "Model tidak dijalankan",
                "“Belum ada data sampling”",
            ],
            [
                "Tidak ada catatan pakan",
                "Model jalan, tetapi diberi peringatan",
                "“Prediksi dapat terlalu rendah”",
            ],
        ],
        lebar=[5.2, 5.4, 5.4],
    )
    p(
        doc,
        "Pada antarmuka, status ini muncul di tiga tempat: judul kartu (“harga pasar nyata s.d. 3 Des 2026”), "
        "kolom asumsi harga pada tabel (“Skenario musiman” atau “Prakiraan”), dan catatan di bawah tabel yang "
        "menjelaskan alasannya. Tujuannya sederhana: pengguna baru tidak boleh menyimpulkan bahwa semua angka "
        "adalah hasil prediksi.",
    )

    # ------------------------------------------------------------------ 6
    h1(doc, "6  Dari basis data ke keputusan")
    p(
        doc,
        "Integrasi tidak berhenti pada rumus. Sistem harus mengambil data dari basis data dengan aturan yang "
        "**sama persis** seperti saat model dilatih. Bila aturan ini meleset sedikit saja, model akan menerima "
        "masukan yang tidak dikenalnya dan hasilnya menyimpang tanpa terlihat.",
    )
    tabel(
        doc,
        "Tabel 3. Pemetaan masukan model ke tabel yang sudah ada.",
        ["Masukan model", "Sumber data"],
        [
            ["bobot sekarang", "sampling_pertumbuhans.bobot_rata_g"],
            ["target bobot", "siklus_kolams.target_bobot_g"],
            ["jumlah ikan ditebar", "siklus_kolams.jumlah_tebar"],
            ["jumlah ikan mati (kumulatif)", "ikans (status mati) atau siklus_kolams.jumlah_mati"],
            ["jumlah ikan mati (interval)", "ikans.tanggal_mati dalam rentang interval"],
            ["pakan interval", "agregat log_pakans antara dua sampling"],
            ["umur hari", "selisih tanggal sampling dan siklus_kolams.tanggal_mulai, ditambah 1"],
            ["jeda sampling", "selisih tanggal dua sampling berurutan"],
            ["harga sekarang", "tabel/berkas harga, baris terakhir"],
            ["riwayat harga", "30 harga harian terakhir"],
        ],
        lebar=[5.6, 10.4],
    )
    h2(doc, "6.1  Tiga aturan yang harus persis")
    p(
        doc,
        "Tiga aturan ini ditemukan sebagai sumber kesalahan saat integrasi, dan sudah diperbaiki serta diuji.",
    )
    butir(
        doc,
        "**Umur hari pertama adalah 1, bukan 0.** Data pelatihan memakai konvensi ini, sehingga rumusnya menjadi "
        "selisih tanggal ditambah satu. Tanpa koreksi ini, seluruh perhitungan umur bergeser satu hari.",
    )
    butir(
        doc,
        "**Pakan dihitung sejak sampling sebelumnya.** Untuk sampling pertama, batas bawahnya adalah awal siklus, "
        "bukan tujuh hari sebelum sampling. Aturan ini diverifikasi pada data nyata: pakan 6–12 Desember 2026 "
        "sebesar 159,86 gram cocok persis dengan nilai pada berkas pelatihan.",
    )
    butir(
        doc,
        "**Kematian diambil dari tabel ikan, bukan dari kolom sampling.** Kolom `sampling_pertumbuhans.jumlah_mati` "
        "ternyata tidak pernah terisi pada basis data, sedangkan data pelatihan diturunkan dari tabel `ikans`. "
        "Memakai kolom yang salah membuat jumlah kematian selalu nol.",
    )
    p(
        doc,
        "Selain itu ada satu jebakan struktural: **satu kolam bisa memiliki beberapa siklus berurutan**. Memilih "
        "“siklus terbaru” akan salah untuk sampling lama. Pada data ditemukan kolam yang siklus keduanya dimulai "
        "setelah sampling terakhirnya; tanpa pemilihan berdasarkan tanggal, umur ikan terbaca 1 hari dan targetnya "
        "salah. Sistem sekarang memilih siklus yang **mencakup tanggal sampling**.",
    )

    # ------------------------------------------------------------------ 7
    h1(doc, "7  Hasil pengujian integrasi")
    h2(doc, "7.1  Kesetaraan fitur dengan data pelatihan")
    p(
        doc,
        "Pengujian paling penting: apakah fitur yang disusun dari basis data sama dengan fitur yang dipakai "
        "melatih model? Bila berbeda, seluruh angka evaluasi sebelumnya tidak berlaku.",
    )
    tabel(
        doc,
        "Tabel 4. Perbandingan fitur dari basis data dengan berkas pelatihan (350 baris).",
        ["Fitur", "Selisih maksimum", "Cocok"],
        [
            ["bobot sekarang", "0,000000", "350 / 350"],
            ["umur hari", "0,000000", "350 / 350"],
            ["jeda sampling", "0,000000", "318 / 318"],
            ["pakan interval", "0,000000", "350 / 350"],
            ["kematian interval", "0,000000", "350 / 350"],
        ],
        lebar=[5.0, 5.0, 4.0],
    )
    p(
        doc,
        "Seluruh fitur identik. Ini membuktikan bahwa lapisan integrasi tidak mengubah data, hanya memindahkannya.",
    )

    h2(doc, "7.2  Kesetaraan implementasi")
    p(
        doc,
        "Model dijalankan di backend dengan rumus PHP, tanpa Python. Agar bisa dipercaya, implementasi itu diuji "
        "terhadap model aslinya.",
    )
    tabel(
        doc,
        "Tabel 5. Hasil pengujian kesetaraan implementasi.",
        ["Uji", "Cakupan", "Selisih"],
        [
            ["PHP vs referensi Python", "314 kasus (pertumbuhan, estimasi, harga, keputusan)", "0"],
            ["PHP vs model scikit-learn asli", "318 baris latih", "8,5 × 10⁻¹⁴ gram"],
            ["PHP vs tabel hasil notebook", "biomassa dan nilai panen 8 siklus", "0,0004 kg dan Rp0,01"],
        ],
        lebar=[5.4, 7.4, 3.2],
    )
    p(
        doc,
        "Selisih sebesar 10⁻¹⁴ gram berada di bawah presisi bilangan pecahan, sehingga dapat dianggap identik. "
        "Dengan demikian hasil di server sama dengan hasil di notebook, dan tidak ada “versi kedua” dari model.",
    )

    h2(doc, "7.3  Contoh keluaran dua kolam")
    tabel(
        doc,
        "Tabel 6. Dua contoh keputusan yang berbeda pada data yang sama.",
        ["Ukuran", "Kolam A", "Kolam B"],
        [
            ["Bobot sekarang", "106,8 g", "116,1 g"],
            ["Target", "133,5 g", "120,0 g"],
            ["Perkiraan hari ke target", "6,7 hari", "1,3 hari"],
            ["Harga pasar", "Rp31.458/kg", "Rp31.458/kg"],
            ["Harga break-even", "Rp28.357/kg", "Rp31.137/kg"],
            ["Margin break-even", "9,9%", "1,0%"],
            ["Keputusan", "Menunggu", "Panen sekarang"],
        ],
        lebar=[5.6, 5.2, 5.2],
    )
    p(
        doc,
        "Kedua kolam memakai harga yang sama, tetapi keputusannya berbeda. Kolam A masih punya ruang pertumbuhan "
        "cukup besar sehingga harga boleh turun 9,9% sebelum menunggu merugikan. Kolam B sudah hampir menyentuh "
        "target, sehingga tambahan bobotnya tipis dan harga nyaris menyentuh titik impas. Contoh ini menunjukkan "
        "bahwa keputusan tidak ditentukan harga saja, melainkan oleh **perbandingan** antara sisa pertumbuhan dan "
        "risiko harga.",
    )

    h2(doc, "7.4  Sebaran keputusan pada seluruh kolam")
    tabel(
        doc,
        "Tabel 7. Sebaran keputusan pada 44 kolam yang dapat dievaluasi.",
        ["Ukuran", "Nilai"],
        [
            ["Kolam dapat dievaluasi", "44"],
            ["Disarankan menunggu", "30"],
            ["Disarankan panen sekarang", "14"],
            ["Margin break-even median", "6,4%"],
            ["Margin terendah", "−5,9%"],
            ["Margin tertinggi", "96,5%"],
        ],
        lebar=[8.0, 5.0],
    )
    p(
        doc,
        "Sebaran ini masuk akal. Kolam yang baru berumur beberapa hari memiliki margin sangat besar (hingga 96,5%), "
        "karena bobot masih akan berlipat. Kolam yang mendekati target memiliki margin kecil atau negatif. "
        "Dengan kata lain, sistem menyarankan hal yang berbeda pada fase yang berbeda, bukan satu jawaban seragam.",
    )

    # ------------------------------------------------------------------ 8
    h1(doc, "8  Pembahasan: apakah variabel lingkungan menjadi berguna?")
    p(
        doc,
        "Pertanyaan ini muncul karena model pertumbuhan menunjukkan bahwa suhu, DO, pH, dan amonia **tidak** "
        "memperbaiki prediksi bobot. Bila demikian, apakah pemasangan sensor dan pemeriksaan berkala sia-sia?",
    )
    p(
        doc,
        "Jawabannya tidak, dan alasannya menjadi jelas setelah kedua model disatukan. Ada tiga peran lingkungan "
        "yang tidak tertangkap oleh uji regresi, tetapi muncul di lapisan keputusan.",
    )
    h2(doc, "8.1  Lingkungan menentukan lama menunggu")
    p(
        doc,
        "Air yang buruk memperlambat pertumbuhan. Dalam sistem, perlambatan itu tidak muncul sebagai “bobot lebih "
        "rendah”, melainkan sebagai **waktu tunggu yang lebih panjang** dan **biaya pakan yang lebih besar**. "
        "Keduanya langsung menaikkan harga break-even, sehingga keputusan bisa berbalik menjadi “panen sekarang” "
        "meskipun harga tidak berubah.",
    )
    rumus(doc, "break-even naik  ⟺  waktu tunggu lebih panjang atau biaya pakan lebih besar")
    h2(doc, "8.2  Lingkungan berperan sebagai penjaga batas")
    p(
        doc,
        "Beberapa kondisi tidak boleh ditawar oleh perhitungan ekonomi. Bila DO turun di bawah ambang aman, "
        "menunda panen bukan lagi soal untung-rugi, melainkan risiko kematian. Peran ini dijalankan sebagai aturan "
        "ambang, bukan sebagai koefisien regresi, dan memang tidak bisa diukur dengan data yang seluruhnya berada "
        "di zona aman.",
    )
    h2(doc, "8.3  Lingkungan menjelaskan mengapa prediksi bisa meleset")
    p(
        doc,
        "Galat model pertumbuhan membesar pada bobot besar, tepat pada fase keputusan. Sebagian keragaman itu "
        "berasal dari kondisi air yang tidak masuk model. Dengan memantau air, pengguna mendapat penjelasan "
        "mengapa prediksi bisa menyimpang, dan tahu kapan harus lebih berhati-hati.",
    )
    p(
        doc,
        "Kesimpulannya: sensor lingkungan tidak sia-sia, tetapi manfaatnya **bukan** menaikkan akurasi ramalan "
        "bobot. Manfaatnya adalah memperpendek atau memperpanjang waktu tunggu, menjaga batas keselamatan, dan "
        "menjelaskan sumber ketidakpastian. Menempatkan klaim pada posisi ini membuat sistem lebih jujur dan "
        "lebih sulit dibantah.",
    )

    # ------------------------------------------------------------------ 9
    h1(doc, "9  Batas klaim setelah integrasi")
    p(
        doc,
        "Menggabungkan dua model tidak menghilangkan keterbatasan masing-masing; dalam beberapa hal, keterbatasan "
        "itu bahkan bertambah karena kesalahan bisa berlipat.",
    )
    butir(
        doc,
        "**Kesalahan bertumpuk.** Bila perkiraan bobot meleset 5 gram dan harga meleset 2%, kesalahan itu masuk "
        "bersamaan ke harga break-even. Karena itu sistem menyajikan margin, bukan hanya keputusan.",
    )
    butir(
        doc,
        "**Target belum pernah tercapai.** Hari ke target adalah ekstrapolasi dari pola yang belum pernah mencapai "
        "target, sehingga angka tanggal harus dibaca sebagai perkiraan kasar.",
    )
    butir(
        doc,
        "**Harga acuan bukan harga pembudidaya.** Seluruh nilai rupiah di sistem memakai harga eceran DKI Jakarta, "
        "sehingga angkanya lebih tinggi daripada yang akan diterima pengguna.",
    )
    butir(
        doc,
        "**Sebagian besar tanggal memakai skenario.** Keputusan pada tanggal sesudah Desember 2026 adalah ilustrasi "
        "pola, bukan rekomendasi berbasis harga nyata.",
    )
    butir(
        doc,
        "**Data sintetis.** Pertumbuhan berasal dari simulasi; integrasi ini membuktikan sistem berjalan benar, "
        "bukan bahwa rekomendasinya akurat di lapangan.",
    )

    # ------------------------------------------------------------------ 10
    h1(doc, "10  Rekomendasi lanjutan")
    tabel(
        doc,
        "Tabel 8. Rekomendasi lanjutan menurut prioritas.",
        ["Prioritas", "Langkah", "Alasan"],
        [
            [
                "Tinggi",
                "Ganti harga acuan ke harga produsen/pengepul lokal",
                "Harga eceran melebih-lebihkan nilai panen 20–30%",
            ],
            [
                "Tinggi",
                "Verifikasi biaya pakan riil",
                "Break-even sangat sensitif terhadap angka ini",
            ],
            [
                "Sedang",
                "Jalankan skenario lingkungan buruk di sandbox",
                "Satu-satunya cara menguji apakah air benar-benar berpengaruh",
            ],
            [
                "Sedang",
                "Tambah kolam dan periode data",
                "Validasi saat ini hanya menahan siklus, belum menahan kolam",
            ],
            [
                "Rendah",
                "Perbarui data harga otomatis harian",
                "Menjaga agar status “harga terakhir” tidak menua",
            ],
        ],
        lebar=[2.4, 6.4, 7.2],
    )

    # ------------------------------------------------------------------ 11
    h1(doc, "11  Berkas pendukung")
    tabel(
        doc,
        "Tabel 9. Berkas yang menyertai laporan integrasi.",
        ["Berkas", "Isi"],
        [
            ["05_Implementasi/01_Aplikasi/ModelPanen.php", "Rumus kedua model dan lapisan keputusan dalam PHP"],
            ["05_Implementasi/01_Aplikasi/parameter_model.json", "Seluruh koefisien dan tabel pendukung"],
            ["05_Implementasi/02_Referensi/referensi_python.py", "Spesifikasi setara dalam Python"],
            ["05_Implementasi/03_Pengujian/uji_paritas.php", "Uji 314 kasus"],
            ["05_Implementasi/03_Pengujian/verifikasi_sklearn.php", "Uji terhadap model asli"],
            ["app/Services/PanenRecommendationService.php", "Penyusun fitur dari basis data"],
            ["app/Http/Controllers/Api/PanenController.php", "Endpoint rekomendasi"],
            ["resources/js/components/HarvestPlanMockup.svelte", "Tampilan kartu rencana panen"],
            ["tests/Feature/PanenRecommendationTest.php", "Uji integrasi basis data"],
        ],
        lebar=[8.5, 7.0],
    )

    simpan(doc, OUT)


if __name__ == "__main__":
    build()
