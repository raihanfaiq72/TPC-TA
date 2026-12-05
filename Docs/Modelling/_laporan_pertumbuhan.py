"""Membangun laporan model pertumbuhan."""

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
OUT = HERE / "04_Laporan" / "Pertumbuhan" / "Laporan_Model_Pertumbuhan_Lele.docx"
GAMBAR = HERE / "04_Laporan" / "Pertumbuhan"


def build() -> None:
    doc = new_document()

    judul(
        doc,
        "Laporan Pemodelan Pertumbuhan Ikan Lele",
        "Prediksi bobot sampling berikutnya pada data sandbox, beserta alasan setiap keputusan dan batas penggunaannya",
    )

    # ------------------------------------------------------------------ 1
    h1(doc, "1  Ringkasan")
    p(
        doc,
        "Laporan ini menjelaskan model yang memperkirakan **bobot rata-rata ikan pada sampling berikutnya**. "
        "Model dilatih pada 318 pasangan data dari dua kolam sandbox, dengan 32 siklus budidaya. "
        "Hasil evaluasi utama: rata-rata kesalahan absolut (MAE) **2,311 gram**, RMSE 3,693 gram, "
        "dan R² 0,9893 pada siklus yang tidak dipakai melatih model.",
    )
    p(
        doc,
        "Tiga temuan yang perlu dipahami sebelum membaca sisanya. Pertama, model dengan **fitur pertumbuhan saja** "
        "mengalahkan model yang menambahkan suhu, DO, pH, dan amonia. Kedua, penambahan variabel lingkungan "
        "tidak memperbaiki hasil pada empat dari lima fold, sehingga variabel itu tidak dipakai di model akhir. "
        "Ketiga, galat model **membesar seiring bobot ikan**: 0,5 gram pada ikan kecil, tetapi 4,9 gram pada "
        "ikan yang mendekati panen. Konsekuensinya, model ini layak untuk memperkirakan arah pertumbuhan, "
        "tetapi belum layak dipakai sebagai satu-satunya dasar keputusan panen.",
    )
    kotak_catatan(
        doc,
        "Batas klaim yang harus disebut setiap kali hasil ini dipresentasikan",
        [
            "Data berasal dari **simulasi sandbox**, bukan pengamatan lapangan. Kinerja pada kolam nyata belum diukur.",
            "Dataset berisi **16 siklus per kolam** (32 total), bukan 18 seperti rencana awal.",
            "Model memprediksi **satu sampling ke depan** dengan jeda 7–15 hari, bukan bobot harian.",
            "Galat membesar pada bobot besar, tepat di fase yang paling menentukan keputusan panen.",
        ],
    )

    # ------------------------------------------------------------------ 2
    h1(doc, "2  Masalah yang diselesaikan")
    p(
        doc,
        "Pembudidaya perlu tahu kapan ikan mendekati ukuran jual. Penimbangan hanya dilakukan berkala, "
        "sehingga di antara dua penimbangan tidak ada informasi tentang bobot. Tanpa perkiraan, keputusan panen "
        "harus menunggu penimbangan berikutnya, padahal harga pasar bergerak setiap hari.",
    )
    p(
        doc,
        "Karena itu pertanyaan yang dijawab model ini dirumuskan secara sempit dan terukur: "
        "**berapa bobot rata-rata pada penimbangan berikutnya, bila diketahui kondisi penimbangan hari ini?** "
        "Rumusan ini dipilih karena tiga alasan.",
    )
    butir(
        doc,
        "**Sesuai data yang tersedia.** Sandbox mencatat sampling mingguan, bukan bobot harian per ekor. "
        "Menargetkan bobot harian akan memaksa kita mengarang data di antara sampling.",
    )
    butir(
        doc,
        "**Sesuai keputusan yang didukung.** Keputusan panen diambil setelah penimbangan, bukan setiap jam. "
        "Perkiraan satu langkah ke depan sudah cukup untuk menjawab “apakah perlu menunggu satu putaran lagi?”.",
    )
    butir(
        doc,
        "**Dapat diuji dengan jujur.** Setiap siklus punya urutan sampling yang jelas, sehingga kita bisa menahan "
        "seluruh siklus sebagai data uji tanpa mencemari data latih.",
    )
    p(
        doc,
        "Model ini **tidak** menjawab pertanyaan seperti “berapa bobot ikan besok pagi” atau “apakah ikan akan mati "
        "minggu depan”. Pertanyaan seperti itu memerlukan data harian dan model yang berbeda.",
    )

    # ------------------------------------------------------------------ 3
    h1(doc, "3  Data dan pemeriksaan mutu")
    h2(doc, "3.1  Sumber dan cakupan")
    p(
        doc,
        "Data berasal dari berkas `growth_management_lele_sandbox_v5_cleaned.csv`, hasil pembersihan basis data "
        "sandbox. Berkas memuat **350 baris** dari kolam K04 dan K05, masing-masing **16 siklus**. "
        "Satu baris mewakili satu penimbangan: tanggal, umur ikan, jumlah sampel, bobot rata-rata, simpangan baku, "
        "pakan yang diberikan sejak penimbangan sebelumnya, jumlah ikan mati, dan target bobot panen.",
    )
    tabel(
        doc,
        "Tabel 1. Variabel yang dipakai model pertumbuhan.",
        ["Variabel", "Satuan", "Peran", "Rentang pada data"],
        [
            ["bobot_rata_rata_sampel_g", "gram", "Fitur", "2,53 – 143,23"],
            ["umur_hari", "hari", "Fitur", "8 – 85"],
            ["hari_ke_sampling_sebelumnya", "hari", "Fitur", "7 – 15"],
            ["pakan_interval_g", "gram", "Fitur", "74,3 – 4.934,7"],
            ["jumlah_ikan_mati_interval_ekor", "ekor", "Fitur", "0 – 2"],
            ["target_bobot_berikutnya_g", "gram", "Target", "4,7 – 143,2"],
            ["target_bobot_g", "gram", "Patokan panen", "120 – 140"],
        ],
        lebar=[5.4, 2.2, 3.0, 4.4],
    )

    h2(doc, "3.2  Hasil audit")
    p(
        doc,
        "Pemeriksaan awal menemukan tidak ada nilai kosong dan tidak ada kunci pengamatan ganda pada berkas growth. "
        "Beberapa hal lain perlu dicatat karena memengaruhi cara membaca hasil.",
    )
    butir(
        doc,
        "**Jeda penimbangan tidak seragam.** Sebanyak 312 dari 318 interval berjarak tepat 7 hari; sisanya 10, 11, "
        "dan 15 hari. Karena itu jeda dijadikan fitur, bukan diasumsikan konstan.",
    )
    butir(
        doc,
        "**Kematian sangat sedikit**, hanya tiga ekor sepanjang 32 siklus. Kolom kematian tetap dipakai karena "
        "berpengaruh langsung pada biomassa, tetapi kontribusinya kecil pada data ini.",
    )
    butir(
        doc,
        "**Target panen 120–140 gram tidak pernah tercapai.** Bobot akhir siklus rata-rata hanya 86,9% dari target. "
        "Ini penting: model tidak pernah melihat contoh ikan yang benar-benar mencapai target, sehingga "
        "perkiraan tanggal panen di bagian hilir harus diperlakukan sebagai ekstrapolasi.",
    )
    p(
        doc,
        "Setelah baris terakhir setiap siklus dikeluarkan (karena tidak punya penimbangan berikutnya sebagai target), "
        "tersisa **318 baris berlabel** dari 350 baris. Jumlah ini yang dipakai untuk melatih dan menguji.",
    )

    # ------------------------------------------------------------------ 4
    h1(doc, "4  Keputusan pemodelan dan alasannya")
    p(
        doc,
        "Bagian ini menjelaskan mengapa setiap pilihan diambil, bukan hanya apa yang dipilih. "
        "Alasannya disertakan agar hasil bisa dinilai secara kritis, bukan diterima begitu saja.",
    )

    h2(doc, "4.1  Mengapa target berupa bobot, bukan selisih bobot")
    p(
        doc,
        "Target dirumuskan sebagai bobot absolut pada sampling berikutnya. Alternatifnya adalah memprediksi "
        "selisih bobot (pertambahan), lalu menambahkannya ke bobot sekarang. Pendekatan selisih ditolak karena "
        "pertambahan bobot bergantung sangat kuat pada bobot awal: ikan 5 gram bisa naik 100% dalam sepekan, "
        "ikan 100 gram hanya naik beberapa persen. Memodelkan selisih akan menyembunyikan ketergantungan itu, "
        "sedangkan memodelkan bobot absolut menangkapnya secara langsung.",
    )

    h2(doc, "4.2  Mengapa hanya lima fitur, dan mengapa lingkungan diuji terpisah")
    p(
        doc,
        "Fitur yang dipakai adalah bobot sekarang, umur, jeda sejak sampling sebelumnya, pakan pada interval itu, "
        "dan jumlah ikan mati. Kelimanya dipilih karena tersedia **pada saat keputusan dibuat**, bukan setelahnya. "
        "Ini syarat mutlak: fitur yang baru diketahui setelah penimbangan berikutnya akan membuat model tampak "
        "hebat saat diuji tetapi tidak bisa dipakai di lapangan.",
    )
    p(
        doc,
        "Variabel lingkungan (suhu, DO, pH, amonia) **tidak langsung dimasukkan**, melainkan diuji sebagai "
        "skenario terpisah. Alasannya, menambahkan variabel hanya boleh dilakukan bila terbukti memperbaiki hasil. "
        "Tanpa pembanding terpisah, kita tidak akan pernah tahu apakah lingkungan benar-benar berguna atau hanya "
        "menambah derau.",
    )

    h2(doc, "4.3  Mengapa tidak ada fitur tanggal atau musim")
    p(
        doc,
        "Tanggal kalender tidak dipakai karena data sandbox memakai waktu yang dipercepat. Siklus berjalan dari "
        "2026 sampai 2030 dengan kecepatan berbeda dari waktu nyata, sehingga “bulan” pada data tidak mewakili "
        "musim sesungguhnya. Memasukkan tanggal akan membuat model belajar pola yang tidak ada di dunia nyata.",
    )

    # ------------------------------------------------------------------ 5
    h1(doc, "5  Rancangan evaluasi")
    p(
        doc,
        "Cara menguji model sama pentingnya dengan modelnya. Tiga keputusan di bagian ini menentukan apakah angka "
        "yang dilaporkan bisa dipercaya.",
    )

    h2(doc, "5.1  Pemisahan berdasarkan siklus, bukan baris")
    p(
        doc,
        "Data dipecah dengan **GroupKFold**, di mana seluruh baris dari satu siklus masuk ke fold yang sama. "
        "Pemisahan acak per baris ditolak karena akan menimbulkan kebocoran: baris ke-3 dan ke-4 dalam satu siklus "
        "sangat mirip, sehingga model bisa “menghafal” siklus uji lewat baris tetangganya. Dengan pemisahan "
        "per siklus, skor yang dilaporkan menggambarkan kemampuan model pada siklus yang benar-benar baru.",
    )

    h2(doc, "5.2  Baseline persistence sebagai pembanding wajib")
    p(
        doc,
        "Persistence berarti memperkirakan bobot berikutnya sama dengan bobot sekarang. Baseline ini sederhana "
        "tetapi sulit dikalahkan pada data yang berurutan. Tanpa pembanding ini, MAE 2 gram terdengar baik, "
        "padahal bisa jadi tidak lebih baik daripada tidak melakukan apa pun.",
    )
    rumus(doc, "Prediksi persistence:  W(t+1) = W(t)")

    h2(doc, "5.3  Nested validation untuk memilih regularisasi")
    p(
        doc,
        "Pemilihan kekuatan regularisasi (alpha pada Ridge) dilakukan **di dalam** data latih setiap fold, "
        "bukan pada data uji. Prosedur ini disebut nested validation. Tujuannya mencegah optimisme: bila alpha "
        "dipilih dengan melihat data uji, skor akhir akan terlalu bagus dan tidak bisa direproduksi pada data baru.",
    )

    h2(doc, "5.4  Metrik dan alasan pemilihannya")
    p(
        doc,
        "MAE dipakai sebagai metrik utama karena satuannya gram, sehingga bisa langsung dibandingkan dengan "
        "keputusan praktis: “meleset 2 gram” jauh lebih mudah ditafsirkan daripada “R² 0,989”. RMSE disertakan "
        "karena menghukum kesalahan besar lebih berat, dan R² disertakan sebagai gambaran proporsi keragaman "
        "yang bisa dijelaskan model.",
    )
    rumus(doc, "MAE = rata-rata |aktual − prediksi|      RMSE = √(rata-rata (aktual − prediksi)²)")

    # ------------------------------------------------------------------ 6
    h1(doc, "6  Hasil")
    h2(doc, "6.1  Perbandingan awal empat pilihan fitur")
    p(
        doc,
        "Empat pilihan diuji dengan Ridge alpha 1 dan lima fold bersiklus. Hasilnya menyaring kandidat sebelum "
        "evaluasi utama.",
    )
    tabel(
        doc,
        "Tabel 2. Perbandingan awal dengan Ridge alpha 1 dan GroupKFold lima fold.",
        ["Pilihan fitur", "MAE (g)", "RMSE (g)", "R²"],
        [
            ["Growth saja", "2,316", "3,667", "0,9895"],
            ["Growth + environment", "2,379", "3,751", "0,9890"],
            ["Persistence (bobot terakhir)", "11,271", "13,792", "0,8514"],
            ["Environment saja", "15,747", "20,340", "0,6768"],
        ],
        lebar=[6.0, 3.0, 3.0, 3.0],
    )
    p(
        doc,
        "Tiga hal menonjol. **Pertama**, Growth saja yang terbaik. **Kedua**, environment saja sangat buruk "
        "(MAE 15,7 g), lebih buruk daripada persistence; artinya kondisi air saja tidak cukup untuk memperkirakan "
        "bobot, karena bobot sangat ditentukan oleh bobot sebelumnya. **Ketiga**, menambahkan environment ke growth "
        "justru memperburuk skor (2,316 menjadi 2,379).",
    )

    h2(doc, "6.2  Evaluasi utama dengan nested validation")
    p(
        doc,
        "Evaluasi utama memilih alpha di dalam setiap fold, sehingga skor berikut adalah estimasi performa pada "
        "siklus yang tidak pernah dilihat model.",
    )
    tabel(
        doc,
        "Tabel 3. Hasil nested validation lima outer fold. Persistence dihitung pada observasi uji yang sama.",
        ["Pilihan fitur", "MAE (g)", "RMSE (g)", "R²"],
        [
            ["Growth saja", "2,311", "3,693", "0,9893"],
            ["Growth + environment", "2,369", "3,782", "0,9888"],
            ["Persistence", "11,271", "13,792", "0,8514"],
        ],
        lebar=[6.0, 3.0, 3.0, 3.0],
    )
    p(
        doc,
        "Model growth mengalahkan persistence dengan selisih besar: MAE turun dari 11,271 menjadi 2,311 gram, "
        "sekitar **79% lebih kecil**. Ini menunjukkan model benar-benar belajar pola pertumbuhan, bukan sekadar "
        "mengulang bobot terakhir.",
    )

    h2(doc, "6.3  Uji konsistensi antar-fold")
    p(
        doc,
        "Rata-rata bisa menyesatkan bila kemenangan hanya terjadi di satu fold. Karena itu selisih MAE dihitung "
        "per fold; nilai positif berarti penambahan environment lebih buruk.",
    )
    tabel(
        doc,
        "Tabel 4. Selisih MAE per fold. Positif berarti Growth + environment lebih buruk.",
        ["Fold", "MAE Growth (g)", "MAE Growth + env (g)", "Selisih (g)", "Lebih baik"],
        [
            ["1", "2,016", "2,068", "+0,053", "Growth saja"],
            ["2", "2,133", "2,176", "+0,044", "Growth saja"],
            ["3", "2,890", "2,935", "+0,045", "Growth saja"],
            ["4", "2,190", "2,343", "+0,153", "Growth saja"],
            ["5", "2,283", "2,282", "−0,001", "Seri"],
        ],
        lebar=[2.0, 3.6, 4.4, 3.0, 3.4],
    )
    p(
        doc,
        "Growth saja lebih baik di empat fold. Pada fold kelima selisihnya hanya 0,001 gram, yang berada jauh di "
        "bawah derau pengukuran. Dengan demikian tidak ada bukti bahwa environment memberi manfaat; yang ada "
        "hanyalah satu fold yang praktis seri.",
    )
    gambar(
        doc,
        GAMBAR / "eda_01_growth_by_age.png",
        "Gambar 1. Bobot sampel menurut umur pada dua kolam. Pola naik yang mulus menjelaskan mengapa fitur "
        "pertumbuhan saja sudah sangat kuat.",
    )

    # ------------------------------------------------------------------ 7
    h1(doc, "7  Model akhir dan bentuk rumusnya")
    p(
        doc,
        "Konfigurasi akhir dipilih dengan lima fold pada seluruh 318 baris. LinearRegression tanpa regularisasi "
        "menghasilkan MAE 2,3059 gram, praktis sama dengan Ridge alpha kecil, dan lebih baik daripada alpha besar.",
    )
    tabel(
        doc,
        "Tabel 5. Pengaruh kekuatan regularisasi terhadap galat. Alpha besar merusak model.",
        ["Konfigurasi", "MAE (g)", "RMSE (g)", "R²"],
        [
            ["LinearRegression (tanpa regularisasi)", "2,306", "3,694", "0,9893"],
            ["Ridge alpha = 0,01", "2,306", "3,693", "0,9893"],
            ["Ridge alpha = 1", "2,316", "3,667", "0,9895"],
            ["Ridge alpha = 10", "2,446", "3,703", "0,9893"],
            ["Ridge alpha = 100", "4,304", "5,797", "0,9737"],
            ["Ridge alpha = 1000", "17,560", "20,829", "0,6611"],
        ],
        lebar=[7.0, 3.0, 3.0, 3.0],
    )
    p(
        doc,
        "Alpha 100 dan 1000 menekan koefisien terlalu kuat sampai model kehilangan kemampuan membedakan ikan kecil "
        "dan besar. Karena alpha kecil tidak memberi perbaikan berarti, model tanpa regularisasi dipilih agar "
        "lebih sederhana dan lebih mudah dijelaskan.",
    )
    p(
        doc,
        "Setelah koefisien yang terstandardisasi dikembalikan ke skala asli, model dapat ditulis sebagai satu "
        "persamaan yang bisa dihitung dengan kalkulator biasa:",
    )
    rumus(
        doc,
        "W_berikutnya = 14,5061 + 0,504893·W − 2,130701·Δt + 0,257441·umur + 0,0155533·pakan + 3,987009·mati",
    )
    p(
        doc,
        "dengan W bobot sekarang (gram), Δt jeda sejak sampling sebelumnya (hari), pakan dalam gram, dan mati "
        "dalam ekor. Pembacaan koefisiennya: setiap tambahan 1 gram bobot sekarang menaikkan perkiraan bobot "
        "berikutnya sebesar 0,50 gram; setiap tambahan 1.000 gram pakan menaikkannya 15,6 gram; setiap ekor "
        "kematian menaikkannya 3,99 gram.",
    )
    p(
        doc,
        "Koefisien kematian yang positif perlu dijelaskan agar tidak disalahpahami sebagai “ikan mati membuat "
        "ikan tumbuh”. Pada data ini, kematian terjadi di siklus dengan padat tebar dan pakan tinggi, sehingga "
        "koefisien menangkap korelasi tidak langsung: sisa ikan mendapat ruang dan pakan lebih banyak. Angka ini "
        "tidak boleh dibaca sebagai hubungan sebab-akibat.",
    )
    p(
        doc,
        "Model juga menyimpan **rentang pelatihan** setiap fitur. Nilai di luar rentang dipotong ke batas, "
        "dan pemanggil diberi tanda bahwa hasilnya ekstrapolasi. Aturan ini mencegah kasus nyata: bila jeda "
        "sampling diisi 69 hari (padahal model hanya pernah melihat 7–15), model linear akan menghasilkan bobot "
        "negatif. Dengan pemotongan, hasilnya tetap masuk akal dan pengguna diberi peringatan.",
    )

    # ------------------------------------------------------------------ 8
    h1(doc, "8  Diagnostik galat")
    p(
        doc,
        "Rata-rata galat saja tidak cukup. Bagian ini menunjukkan **di mana** model melemah, karena di situlah "
        "risiko keputusan berada.",
    )
    p(
        doc,
        "Bias keseluruhan hampir nol, yaitu 0,038 gram, artinya model tidak sistematis terlalu tinggi atau terlalu "
        "rendah. Sebanyak **88,4%** prediksi meleset kurang dari 5 gram, dan **96,9%** kurang dari 10 gram. "
        "Namun sebaran galat tidak seragam.",
    )
    tabel(
        doc,
        "Tabel 6. Galat menurut kelompok bobot target. Kesalahan membesar pada ikan besar.",
        ["Kelompok bobot target (g)", "Jumlah", "Bias (g)", "MAE (g)", "RMSE (g)"],
        [
            ["4,7 – 13,4", "81", "−0,18", "0,52", "0,60"],
            ["13,4 – 36,2", "78", "+0,43", "1,10", "1,50"],
            ["36,2 – 70,8", "79", "+0,34", "2,67", "3,48"],
            ["70,8 – 143,2", "80", "−0,42", "4,95", "6,30"],
        ],
        lebar=[5.2, 2.4, 2.6, 2.6, 2.6],
    )
    p(
        doc,
        "Perbedaan antara kelompok terkecil dan terbesar hampir **sepuluh kali lipat**. Penjelasannya masuk akal: "
        "pada bobot kecil, pertambahan bobot sangat teratur sehingga mudah diramalkan; pada bobot besar, "
        "pertambahan mulai melambat dan variasi antarsiklus melebar. Justru di fase inilah keputusan panen diambil, "
        "sehingga galat 5 gram harus diperhitungkan, bukan diabaikan.",
    )
    p(
        doc,
        "Galat juga sedikit berbeda antarkolam: K04 memiliki bias −0,199 gram dengan MAE 2,181 gram, sedangkan K05 "
        "memiliki bias +0,273 gram dengan MAE 2,439 gram. Perbedaannya kecil dan tidak menunjukkan masalah "
        "sistematis pada salah satu kolam.",
    )
    p(
        doc,
        "Siklus dengan galat terbesar adalah K05-S01 (MAE 5,174 g) dan K04-S09 (4,567 g). Keduanya berada pada "
        "fold ketiga, yang juga memiliki RMSE tertinggi (5,019 g). Fold ini memuat siklus dengan pertumbuhan paling "
        "tidak seragam, sehingga menjadi batas atas yang realistis untuk performa model.",
    )
    gambar(
        doc,
        GAMBAR / "eda_02_environment_distribution.png",
        "Gambar 2. Sebaran parameter lingkungan pada data sandbox. Rentangnya sempit dan sebagian besar berada "
        "di zona aman, yang menjelaskan mengapa variabel ini tidak menambah daya prediksi.",
    )

    # ------------------------------------------------------------------ 9
    h1(doc, "9  Mengapa variabel lingkungan tidak membantu")
    p(
        doc,
        "Temuan ini sering menimbulkan pertanyaan wajar: kalau sensor lingkungan tidak berguna untuk prediksi, "
        "mengapa dipasang? Ada tiga penjelasan yang perlu disampaikan sekaligus, karena masing-masing menjawab "
        "bagian pertanyaan yang berbeda.",
    )

    h2(doc, "9.1  Sandbox tidak pernah cukup stres untuk diuji")
    p(
        doc,
        "Rentang lingkungan pada data sangat sempit: suhu 26,6–31,3 °C, DO 6,6–8,3 mg/L, pH 6,88–7,38, dan amonia "
        "0–0,283 mgN/L. Hampir seluruh pengamatan berada di zona aman. Model tidak bisa belajar pengaruh lingkungan "
        "bila lingkungannya tidak pernah bervariasi cukup jauh. Ini **keterbatasan data**, bukan bukti bahwa "
        "lingkungan tidak penting.",
    )
    p(
        doc,
        "Analoginya: kita tidak bisa menyimpulkan bahwa suhu tidak memengaruhi ikan hanya karena seluruh "
        "pengamatan dilakukan pada suhu nyaman. Untuk mengujinya, data harus memuat kondisi buruk, dan sandbox "
        "menyediakan skenario untuk itu (hujan malam, aerator mati, lonjakan amonia, ganti air) yang belum "
        "dijalankan dalam jumlah memadai.",
    )

    h2(doc, "9.2  Peran lingkungan adalah penjaga batas, bukan peramal bobot")
    p(
        doc,
        "Di sistem, sensor lingkungan lebih tepat dipakai untuk mendeteksi kondisi berbahaya yang mengubah "
        "keputusan, misalnya “jangan menunda panen bila DO di bawah 3 mg/L”. Bentuknya aturan, bukan koefisien "
        "regresi. Pertanyaan “apakah air aman?” berbeda dari pertanyaan “berapa bobot besok?”, dan keduanya "
        "memang memerlukan metode berbeda.",
    )

    h2(doc, "9.3  Lingkungan tetap berpengaruh, tetapi lewat waktu dan risiko")
    p(
        doc,
        "Pada lapisan keputusan panen, lingkungan masuk secara tidak langsung: air yang buruk memperlambat "
        "pertumbuhan, memperpanjang waktu menuju target, memperbesar biaya pakan, dan akhirnya menyempitkan margin "
        "keuntungan. Dengan demikian sensor tidak sia-sia; pengaruhnya bekerja melalui **berapa lama harus menunggu** "
        "dan **seberapa besar risiko**, bukan langsung ke angka bobot. Penjelasan lengkapnya ada di laporan "
        "integrasi model.",
    )

    # ------------------------------------------------------------------ 10
    h1(doc, "10  Batas interpretasi")
    butir(
        doc,
        "**Data sintetis.** Seluruh angka berasal dari simulasi. Kinerja pada kolam nyata belum diukur dan bisa "
        "berbeda, terutama karena kolam nyata memiliki variasi lingkungan yang lebih besar.",
    )
    butir(
        doc,
        "**Hanya dua kolam.** Validasi menahan siklus, tetapi tidak menahan kolam. Model belum diuji pada kolam "
        "yang benar-benar berbeda karakteristiknya.",
    )
    butir(
        doc,
        "**Target tidak pernah tercapai.** Karena bobot akhir hanya 86,9% target, model tidak punya contoh ikan "
        "yang benar-benar mencapai 120–140 gram. Perkiraan tanggal panen di lapisan berikutnya adalah ekstrapolasi.",
    )
    butir(
        doc,
        "**Galat membesar di fase kritis.** MAE 4,95 gram pada kelompok bobot terbesar berarti keputusan yang "
        "sangat presisi (misalnya “panen besok”) belum bisa didukung model ini sendirian.",
    )
    butir(
        doc,
        "**Prediksi satu langkah.** Model tidak dirancang untuk meramal banyak sampling ke depan sekaligus; "
        "kesalahan akan terakumulasi bila dipakai berulang tanpa penimbangan baru.",
    )
    p(
        doc,
        "Langkah lanjutan yang paling bernilai adalah menguji model pada catatan penimbangan nyata, menambah "
        "kolam, dan menjalankan skenario lingkungan yang benar-benar buruk agar pengaruh air bisa diukur, "
        "bukan hanya diduga.",
    )

    # ------------------------------------------------------------------ 11
    h1(doc, "11  Berkas pendukung")
    tabel(
        doc,
        "Tabel 7. Berkas yang menyertai laporan ini.",
        ["Berkas", "Isi"],
        [
            ["02_Notebook/Pertumbuhan/Modelling_Pertumbuhan_Lele_Sandbox.ipynb", "Notebook audit, EDA, dan pemodelan"],
            ["03_Hasil/Pertumbuhan/perbandingan_model_awal.csv", "Perbandingan awal empat pilihan fitur"],
            ["03_Hasil/Pertumbuhan/hasil_nested_validation.csv", "Evaluasi utama"],
            ["03_Hasil/Pertumbuhan/metrik_per_fold.csv", "Metrik tiap fold dan metode terpilih"],
            ["03_Hasil/Pertumbuhan/perbandingan_mae_per_fold.csv", "Selisih MAE antar-fold"],
            ["03_Hasil/Pertumbuhan/pemilihan_model_final.csv", "Pengaruh alpha"],
            ["03_Hasil/Pertumbuhan/prediksi_validasi_siklus.csv", "Prediksi out-of-fold per baris"],
            ["03_Hasil/Pertumbuhan/galat_per_siklus.csv", "Galat tiap siklus"],
            ["03_Hasil/Pertumbuhan/model_pertumbuhan_growth_saja.joblib", "Model tersimpan"],
            ["03_Hasil/Pertumbuhan/model_pertumbuhan_growth_saja_metadata.json", "Metadata fitur dan performa"],
            ["05_Implementasi/01_Aplikasi/parameter_model.json", "Koefisien siap pakai untuk backend"],
        ],
        lebar=[8.5, 7.0],
    )
    p(
        doc,
        "Seluruh angka pada laporan ini dapat dihitung ulang dari berkas di atas. Koefisien pada Persamaan 4 "
        "telah diverifikasi identik dengan model tersimpan hingga selisih di bawah 10⁻⁹ gram, dan implementasi "
        "PHP-nya diverifikasi ulang pada 318 baris latih dengan selisih 8,5 × 10⁻¹⁴ gram.",
    )

    simpan(doc, OUT)


if __name__ == "__main__":
    build()
