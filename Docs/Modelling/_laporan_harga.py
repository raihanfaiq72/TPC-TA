"""Membangun laporan model harga dan keputusan panen."""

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
OUT = HERE / "04_Laporan" / "Harga" / "Laporan_Model_Harga_dan_Keputusan_Panen.docx"
GAMBAR = HERE / "04_Laporan" / "Harga"


def build() -> None:
    doc = new_document()

    judul(
        doc,
        "Laporan Pemodelan Harga Ikan Lele dan Keputusan Waktu Panen",
        "Peramalan harga pasar, harga break-even, dan alasan di balik setiap keputusan panen",
    )

    # ------------------------------------------------------------------ 1
    h1(doc, "1  Ringkasan")
    p(
        doc,
        "Laporan ini menjawab satu pertanyaan yang muncul saat presentasi: bila harga pasar sedang tinggi, "
        "apakah lebih baik memanen sekarang daripada menunggu bobot mencapai target? Untuk menjawabnya, "
        "dibangun **model harga** dan **lapisan keputusan** yang membandingkan dua pilihan secara terukur.",
    )
    p(
        doc,
        "Hasil utamanya tiga. Pertama, harga lele harian **sulit diramalkan**: pola musiman hanya sekitar 3%, "
        "dan model statistik yang lebih rumit justru kalah dari rata-rata bergerak sederhana. Kedua, "
        "**nilai tambah sistem bukan pada ketepatan ramalan**, melainkan pada **harga break-even**, yaitu batas "
        "harga di mana menunggu berhenti menguntungkan. Ketiga, pada data 2026, menunggu baru merugikan bila "
        "harga turun lebih dari **sekitar 6%** selama satu interval tunggu.",
    )
    p(
        doc,
        "Model harga final memakai rata-rata bergerak 30 hari dengan galat 1,31–1,70% pada horizon 7–45 hari. "
        "Harga acuan adalah harga eceran pasar DKI Jakarta, sumber data nyata dari Info Pangan Jakarta, "
        "mencakup 1.068 hari dari 1 Januari 2024 sampai 3 Desember 2026.",
    )
    kotak_catatan(
        doc,
        "Tiga hal yang harus dipahami sebelum membaca angka",
        [
            "**Harga acuan adalah harga eceran**, yaitu yang dibayar pembeli di pasar, bukan harga yang diterima "
            "pembudidaya. Selisih ke harga pengepul bisa 20–30% lebih rendah.",
            "**Data harga berhenti 3 Desember 2026**, sedangkan siklus sandbox berjalan sampai 2030. Tanggal target "
            "yang melewati batas itu memakai skenario musiman, bukan prakiraan.",
            "**Biaya pakan Rp13.000/kg adalah asumsi**, bukan data lapangan. Angka ini bisa diganti tanpa mengubah "
            "model.",
        ],
    )

    # ------------------------------------------------------------------ 2
    h1(doc, "2  Latar belakang dan pertanyaan yang dijawab")
    p(
        doc,
        "Sistem sebelumnya sudah memperkirakan kapan bobot mencapai target. Namun rekomendasi “tunggu 5 hari lagi” "
        "mengabaikan satu hal: selama 5 hari itu, harga bisa turun lebih banyak daripada tambahan bobot yang "
        "diperoleh. Sebaliknya, saat harga sedang tinggi, menjual lebih awal bisa lebih untung meski bobot belum "
        "mencapai target.",
    )
    p(
        doc,
        "Karena itu muncul dua pertanyaan turunan yang harus dijawab terpisah.",
    )
    butir(
        doc,
        "**Apakah harga bisa diramalkan cukup akurat untuk dipakai?** Bila tidak, sistem tidak boleh berpura-pura "
        "memberi angka pasti.",
    )
    butir(
        doc,
        "**Kalau ramalan tidak akurat, bagaimana tetap bisa mengambil keputusan yang berguna?** Jawabannya adalah "
        "mengubah ramalan menjadi **ambang**, bukan angka tunggal.",
    )
    p(
        doc,
        "Pertanyaan lain yang sering muncul: apakah sistem perlu data harga terbaru setiap saat? **Tidak.** "
        "Harga pasar bergerak harian, bukan per detik. Yang dibutuhkan hanya dua hal: satu harga terakhir beserta "
        "tanggalnya, dan riwayat 1–2 tahun untuk pola musiman. Sensor kualitas air tetap diperlukan pada interval "
        "rapat karena kondisi air bisa berubah dalam jam; harga tidak.",
    )

    # ------------------------------------------------------------------ 3
    h1(doc, "3  Data harga")
    h2(doc, "3.1  Pemilihan sumber dan alasannya")
    p(
        doc,
        "Empat sumber diperiksa sebelum data diambil. Pemilihannya tidak bebas, karena tidak semua lembaga "
        "mencatat ikan lele.",
    )
    tabel(
        doc,
        "Tabel 1. Sumber harga yang diperiksa dan hasilnya.",
        ["Sumber", "Memuat lele?", "Keterangan"],
        [
            ["Panel Harga Pangan (Badan Pangan Nasional)", "Tidak", "Lele bukan komoditas strategis, tidak masuk panel"],
            ["PIHPS (Bank Indonesia)", "Tidak", "Sama, hanya pangan strategis"],
            ["SISIK Ikan (Pemprov Banten)", "Ya", "Ada Pasar Rau Serang, tetapi memblokir akses otomatis"],
            ["Info Pangan Jakarta (Pemprov DKI)", "Ya", "API publik, harian, gratis, 2024–2026"],
        ],
        lebar=[6.2, 2.6, 6.7],
    )
    p(
        doc,
        "Info Pangan Jakarta dipilih karena satu-satunya yang menyediakan seri harian panjang dan dapat diakses "
        "ulang secara terprogram. Konsekuensinya harus dinyatakan terbuka: **wilayahnya DKI Jakarta, bukan Banten**, "
        "dan **levelnya eceran, bukan produsen**.",
    )
    p(
        doc,
        "Perbedaan level harga bukan hal kecil. Harga eceran adalah yang dibayar konsumen di pasar; pembudidaya "
        "menjual ke pengepul pada harga lebih rendah. Karena itu aplikasi **tidak memakai harga absolut** dari "
        "model ini untuk wilayah lain, melainkan **perubahan relatif**: aplikasi mengalikan persentase perubahan "
        "dengan harga lokal terakhir. Dengan cara itu, perbedaan level antarwilayah tidak merusak perkiraan.",
    )

    h2(doc, "3.2  Cakupan dan pemeriksaan mutu")
    p(
        doc,
        "Data mentah berisi 1.065 baris untuk 1.068 hari kalender. Empat pemeriksaan dilakukan, dan setiap "
        "temuan ditangani dengan aturan yang dinyatakan.",
    )
    tabel(
        doc,
        "Tabel 2. Temuan audit data harga dan penanganannya.",
        ["Temuan", "Jumlah", "Penanganan", "Alasan"],
        [
            ["Tanggal ganda", "1", "Diambil median", "Dua nilai pada hari yang sama; median meredam nilai ekstrem"],
            ["Hari tanpa catatan", "4", "Interpolasi linear", "Semua di April 2024, berdekatan dengan libur Idulfitri"],
            ["Lonjakan ekstrem", "2", "Diganti median lokal", "Nilai melonjak 40–56% lalu normal dalam dua hari"],
            ["Nilai kosong", "0", "—", "Tidak ada"],
        ],
        lebar=[3.4, 1.8, 3.4, 6.9],
    )
    p(
        doc,
        "Dua lonjakan yang dibersihkan terjadi pada 7 Mei 2025 (Rp45.913, sedangkan median sekitarnya Rp29.310) "
        "dan 9 Mei 2025 (Rp42.780). Pola melonjak lalu kembali normal dalam dua hari lebih menyerupai kesalahan "
        "input daripada pergerakan pasar. Ambang pembersihan dipilih 15% dari median 15 hari, dengan alasan: "
        "lonjakan Idulfitri yang wajar (sekitar 10%) tetap dipertahankan sebagai sinyal musiman, sedangkan "
        "kesalahan input yang mencapai 40% ke atas ikut dibersihkan.",
    )
    tabel(
        doc,
        "Tabel 3. Statistik harga setelah pembersihan (Rp/kg).",
        ["Ukuran", "Nilai"],
        [
            ["Jumlah hari", "1.068"],
            ["Rata-rata", "29.453"],
            ["Simpangan baku", "1.013"],
            ["Minimum", "26.320"],
            ["Median", "29.202"],
            ["Maksimum", "33.082"],
        ],
        lebar=[6.0, 5.0],
    )

    # ------------------------------------------------------------------ 4
    h1(doc, "4  Mengapa harga sulit diramalkan")
    p(
        doc,
        "Sebelum memilih model, data diperiksa untuk mengetahui apakah ada pola yang layak ditambang. "
        "Hasilnya menentukan arah seluruh pemodelan.",
    )

    h2(doc, "4.1  Tren tahunan nyata tetapi lambat")
    tabel(
        doc,
        "Tabel 4. Harga rata-rata per tahun.",
        ["Tahun", "Rata-rata (Rp/kg)", "Terendah", "Tertinggi", "Jumlah hari"],
        [
            ["2024", "28.531", "27.270", "29.367", "366"],
            ["2025", "29.263", "26.320", "32.500", "365"],
            ["2026", "30.660", "27.850", "33.082", "337"],
        ],
        lebar=[2.4, 4.0, 3.0, 3.0, 3.0],
    )
    p(
        doc,
        "Harga naik sekitar 7,5% dalam tiga tahun, atau sekitar 2,5% per tahun. Kenaikan ini nyata tetapi terlalu "
        "lambat untuk menentukan keputusan harian.",
    )

    h2(doc, "4.2  Pola musiman sangat lemah")
    p(
        doc,
        "Indeks musiman bulanan dihitung dengan membandingkan harga setiap hari terhadap rata-rata tahunnya. "
        "Hasilnya berkisar 0,991 pada Februari sampai 1,014 pada Desember, artinya penyimpangan hanya sekitar "
        "**±1% dari rata-rata tahun**. Lonjakan Idulfitri memang ada, tetapi hanya bertahan beberapa hari dan tidak "
        "bisa diprediksi dari harga sebelumnya.",
    )
    gambar(
        doc,
        GAMBAR / "harga_01_seri_dan_musiman.png",
        "Gambar 1. Seri harga harian dengan rata-rata 30 hari (atas) dan pola musiman bulanan (bawah). "
        "Garis musiman hampir datar, tanda bahwa pola musiman bukan sumber sinyal utama.",
    )

    h2(doc, "4.3  Perubahan harian didominasi derau")
    p(
        doc,
        "Simpangan baku perubahan harga harian adalah **1,76%**, dan autokorelasi perubahan bernilai negatif. "
        "Pola seperti ini khas derau pencatatan: kenaikan hari ini cenderung diikuti koreksi kecil besok, "
        "bukan tren yang bisa diikuti. Autokorelasi level tetap tinggi (0,869 pada lag 1) hanya karena harga "
        "bergerak lambat, bukan karena ada pola harian yang dapat diprediksi.",
    )
    p(
        doc,
        "Kesimpulan praktisnya penting: **model yang rumit berisiko hanya menghafal derau**. Karena itu baseline "
        "sederhana diuji lebih dulu, dan setiap ramalan harus disertai rentang, bukan satu angka.",
    )

    # ------------------------------------------------------------------ 5
    h1(doc, "5  Model harga dan hasil backtest")
    h2(doc, "5.1  Cara menguji")
    p(
        doc,
        "Evaluasi memakai **rolling origin**: model hanya melihat data sampai tanggal asal, lalu dinilai pada "
        "1, 7, 14, 30, dan 45 hari ke depan. Cara ini meniru kondisi nyata, di mana masa depan belum diketahui. "
        "Ada 89 titik asal, berjarak satu minggu, mencakup periode yang cukup panjang untuk mewakili berbagai "
        "kondisi harga.",
    )
    p(
        doc,
        "Metrik utama adalah **MAPE** (persen), karena paling mudah dibaca: “meleset berapa persen dari harga "
        "sebenarnya”. MAE dalam rupiah disertakan agar besarnya kesalahan terasa secara nominal.",
    )

    h2(doc, "5.2  Enam kandidat dan alasan masing-masing diuji")
    tabel(
        doc,
        "Tabel 5. Kandidat model harga dan alasan pengujiannya.",
        ["Kandidat", "Alasan diuji"],
        [
            ["Naive (harga terakhir)", "Pembanding paling dasar; jika kalah, model tidak berguna"],
            ["Rata-rata 7 hari", "Menghaluskan derau mingguan, tetap responsif"],
            ["Rata-rata 30 hari", "Lebih tahan terhadap lonjakan pendek"],
            ["Seasonal naive (7 hari)", "Menguji apakah ada pola mingguan"],
            ["Drift 30 hari", "Menguji apakah tren jangka pendek layak diteruskan"],
            ["Ridge dengan fitur kalender", "Menguji apakah pola musiman dan lag bisa ditambang"],
        ],
        lebar=[5.4, 10.1],
    )

    h2(doc, "5.3  Hasil")
    tabel(
        doc,
        "Tabel 6. MAPE (%) menurut horizon. Angka lebih kecil lebih baik.",
        ["Model", "1 hari", "7 hari", "14 hari", "30 hari", "45 hari"],
        [
            ["Rata-rata 7 hari", "1,32", "1,35", "1,38", "1,66", "1,53"],
            ["Rata-rata 30 hari", "1,35", "1,31", "1,39", "1,70", "1,58"],
            ["Naive (harga terakhir)", "1,39", "1,64", "1,77", "2,06", "1,95"],
            ["Seasonal naive (7 hari)", "1,84", "1,89", "1,88", "2,26", "1,90"],
            ["Drift 30 hari", "1,43", "1,83", "2,32", "3,44", "4,06"],
            ["Ridge dengan fitur kalender", "3,29", "3,68", "3,87", "4,26", "4,44"],
        ],
        lebar=[5.4, 2.0, 2.0, 2.0, 2.1, 2.1],
    )
    tabel(
        doc,
        "Tabel 7. MAE (Rp/kg) menurut horizon untuk model terpilih.",
        ["Horizon", "1 hari", "7 hari", "14 hari", "30 hari", "45 hari"],
        [
            ["MAE rata-rata 30 hari", "398", "393", "418", "507", "475"],
            ["MAPE (%)", "1,35", "1,31", "1,39", "1,70", "1,58"],
        ],
        lebar=[5.4, 2.0, 2.0, 2.0, 2.1, 2.1],
    )
    gambar(
        doc,
        GAMBAR / "harga_02_galat_forecast.png",
        "Gambar 2. Galat menurut horizon. Model dengan fitur kalender justru paling buruk, sedangkan dua "
        "rata-rata bergerak berada paling dekat dengan sumbu bawah.",
    )

    h2(doc, "5.4  Mengapa model yang lebih rumit kalah")
    p(
        doc,
        "Ridge dengan fitur kalender (lag perubahan, rata-rata bergerak, dan komponen sinus-kosinus musiman) "
        "menghasilkan MAPE 3,3–4,4%, dua sampai tiga kali lebih buruk daripada rata-rata bergerak. Penyebabnya "
        "bukan kesalahan teknis, melainkan karakter data: setelah lonjakan dibersihkan, sinyal yang tersisa "
        "hanyalah level harga yang bergerak lambat. Model linear dengan banyak fitur justru mengejar derau, "
        "sehingga kesalahannya membesar.",
    )
    p(
        doc,
        "Ini temuan yang dilaporkan apa adanya. Model sederhana dipilih bukan karena kurang ambisi, tetapi karena "
        "data tidak mendukung model yang lebih rumit. Menyajikan model rumit dengan skor lebih buruk hanya akan "
        "menyesatkan.",
    )

    h2(doc, "5.5  Pemilihan model final dan alasan yang terbuka")
    p(
        doc,
        "Rata-rata 7 hari sedikit lebih baik pada sebagian horizon: pada MAE, selisihnya 0–14 Rp/kg, sekitar "
        "0,03% dari harga. Selisih sebesar itu berada di bawah derau pengukuran, sehingga bukan alasan kuat "
        "untuk memilih salah satunya berdasarkan backtest semata.",
    )
    p(
        doc,
        "Model final memilih **rata-rata 30 hari** dengan alasan yang dinyatakan terbuka: jendela 30 hari kurang "
        "sensitif terhadap satu pekan harga yang menyimpang, sehingga ramalan tidak berubah drastis hanya karena "
        "satu hari pencatatan aneh. Ini keputusan metodologis, bukan hasil backtest, dan konsekuensinya dilaporkan: "
        "pada horizon 7 hari, rata-rata 7 hari unggul tipis.",
    )
    p(
        doc,
        "Satu model dipakai untuk semua horizon, bukan memilih model berbeda per horizon. Alasannya, memilih "
        "model terbaik untuk setiap horizon berdasarkan hasil backtest berarti menghafal hasil uji itu sendiri, "
        "dan performanya belum tentu bertahan pada data baru.",
    )
    p(
        doc,
        "Karena model hanya memperkirakan **level** harga, angka ramalannya mendatar untuk semua horizon. "
        "Yang melebar hanyalah rentang ketidakpastiannya. Ini disengaja: memberi angka berbeda untuk setiap "
        "horizon tanpa dasar pola akan menciptakan kesan presisi yang tidak nyata.",
    )

    # ------------------------------------------------------------------ 6
    h1(doc, "6  Rentang ketidakpastian")
    p(
        doc,
        "Satu angka ramalan menyesatkan bila dipakai untuk memutuskan panen. Karena itu dipakai sebaran perubahan "
        "harga historis: untuk setiap horizon, diambil kuantil 5% dan 95% dari perubahan harga yang pernah terjadi, "
        "lalu dikalikan dengan level ramalan.",
    )
    rumus(doc, "batas_bawah = harga × exp(kuantil 5%)      batas_atas = harga × exp(kuantil 95%)")
    p(
        doc,
        "Metode ini dipilih karena **tidak mengasumsikan sebaran normal**. Harga pasar memiliki lonjakan yang "
        "tidak simetris, sehingga rentang berbasis kejadian nyata lebih jujur daripada rumus statistik yang "
        "mengandaikan bentuk tertentu.",
    )
    tabel(
        doc,
        "Tabel 8. Cakupan rentang 90% pada backtest. Nilai mendekati 90% berarti rentang cukup jujur.",
        ["Horizon", "1 hari", "7 hari", "14 hari", "30 hari", "45 hari"],
        [
            ["Kejadian nyata di dalam rentang (%)", "86,5", "89,9", "93,3", "88,8", "87,6"],
        ],
        lebar=[6.0, 1.9, 1.9, 1.9, 1.9, 1.9],
    )
    p(
        doc,
        "Cakupan berada di sekitar 90%, dengan variasi 86,5–93,3%. Artinya rentang yang disajikan memang menutup "
        "sekitar sembilan dari sepuluh kejadian nyata. Pada horizon 1 hari cakupannya sedikit di bawah target "
        "(86,5%), yang wajar karena perubahan harian paling dekat dengan derau.",
    )

    # ------------------------------------------------------------------ 7
    h1(doc, "7  Menghubungkan harga dengan kalender sandbox")
    p(
        doc,
        "Di sinilah muncul persoalan yang harus ditangani dengan jujur. Data pertumbuhan berasal dari **sandbox** "
        "dengan kalender dipercepat yang berjalan sampai 2030. Data harga berasal dari **pasar nyata** yang berhenti "
        "3 Desember 2026. Keduanya tidak bisa dipasangkan begitu saja.",
    )
    tabel(
        doc,
        "Tabel 9. Dua kalender yang tidak boleh dicampur.",
        ["Aspek", "Pertumbuhan", "Harga"],
        [
            ["Sumber", "Simulasi sandbox", "Data pasar nyata"],
            ["Rentang", "2026-09 s.d. 2030", "2024-01-01 s.d. 2026-12-03"],
            ["Sifat", "Kalender dipercepat", "Tanggal dan nilai sebenarnya"],
            ["Perlakuan", "Tidak diubah", "Dipetakan dengan aturan eksplisit"],
        ],
        lebar=[3.0, 5.5, 7.0],
    )
    p(
        doc,
        "Aturan yang dipakai ada tiga, dan semuanya bisa diperiksa pengguna.",
    )
    bernomor_huruf = [
        "**Tanggal pertumbuhan tidak pernah diubah.** Semua perhitungan umur, laju pertumbuhan, dan target memakai "
        "kalender sandbox apa adanya, karena itulah data yang dimiliki.",
        "**Harga memakai tanggal nyata terakhir yang tersedia**, yaitu 3 Desember 2026, dan antarmuka menyebutnya "
        "“harga pasar nyata s.d. 3 Des 2026”.",
        "**Tanggal target yang melewati batas data** memakai pola musiman 2024–2026 dikalikan level acuan 2026, "
        "dan ditandai `skenario_pola_musiman`. Ini bukan prakiraan, dan antarmuka menyebutnya sebagai skenario.",
    ]
    for teks in bernomor_huruf:
        butir(doc, teks)

    p(
        doc,
        "Indeks musiman harian dihitung dari rasio harga terhadap rata-rata tahunnya, dihaluskan dengan jendela "
        "15 hari agar tidak bergerigi, lalu dinormalkan. Amplitudonya hanya **3,3% dari level acuan**, yang "
        "menegaskan kembali bahwa pola musiman bukan sumber sinyal kuat.",
    )
    p(
        doc,
        "Pada kalender sandbox, komposisinya 329 hari memakai **observasi nyata** dan 1.169 hari memakai "
        "**skenario**. Perbandingan ini penting untuk disebut saat presentasi: sebagian besar tanggal di sandbox "
        "tidak punya padanan harga nyata.",
    )
    gambar(
        doc,
        GAMBAR / "harga_03_kalender_sandbox.png",
        "Gambar 3. Harga yang dipakai pada kalender sandbox. Garis putus-putus menandai batas data nyata; "
        "segmen sesudahnya adalah skenario musiman yang lebih halus karena tidak memuat derau harian.",
    )

    # ------------------------------------------------------------------ 8
    h1(doc, "8  Harga break-even: inti keputusan")
    p(
        doc,
        "Bagian ini adalah jawaban langsung atas pertanyaan “kalau harga naik, kenapa harus menunggu target?”. "
        "Alih-alih membandingkan dua angka ramalan yang keduanya tidak pasti, sistem menghitung **harga minimum** "
        "yang membuat menunggu layak dilakukan.",
    )
    h2(doc, "8.1  Definisi dan rumus")
    p(
        doc,
        "Harga break-even adalah harga jual per kilogram pada tanggal target yang membuat nilai menunggu **sama "
        "dengan** nilai menjual sekarang. Bila harga diperkirakan di atas angka itu, menunggu lebih untung; "
        "bila di bawahnya, menjual sekarang lebih untung.",
    )
    rumus(doc, "P* = (nilai panen sekarang + biaya pakan menunggu) ÷ bobot pada saat target")
    p(
        doc,
        "Pembilang terdiri atas dua bagian. **Nilai panen sekarang** adalah bobot saat ini dikalikan harga hari ini. "
        "**Biaya pakan menunggu** adalah pakan yang harus dikeluarkan selama menunggu, dihitung dari pakan yang "
        "benar-benar tercatat pada data. Penyebutnya adalah bobot yang diharapkan pada saat target.",
    )

    h2(doc, "8.2  Contoh perhitungan lengkap")
    p(
        doc,
        "Agar rumus tidak menjadi kotak hitam, berikut contoh dengan angka nyata dari satu kolam.",
    )
    tabel(
        doc,
        "Tabel 10. Contoh perhitungan break-even pada satu kolam.",
        ["Komponen", "Nilai", "Keterangan"],
        [
            ["Bobot sekarang", "106,8 g × 120 ekor = 12,81 kg", "Biomassa saat ini"],
            ["Harga sekarang", "Rp31.458/kg", "Harga pasar nyata 3 Des 2026"],
            ["Nilai panen sekarang", "Rp403.049", "12,81 kg × Rp31.458"],
            ["Biaya pakan menunggu", "Rp51.234", "Pakan tercatat selama ±7 hari"],
            ["Bobot saat target", "16,02 kg", "Target 133,5 g × 120 ekor"],
            ["Harga break-even", "Rp28.357/kg", "(403.049 + 51.234) ÷ 16,02"],
            ["Margin break-even", "9,9%", "Harga boleh turun sampai 9,9%"],
        ],
        lebar=[4.6, 6.0, 5.4],
    )
    p(
        doc,
        "Cara membacanya: pada kolam ini, menunggu tetap menguntungkan selama harga di tanggal target masih di atas "
        "**Rp28.357/kg**. Karena harga sekarang Rp31.458/kg, harga boleh turun sekitar 9,9% sebelum keputusan "
        "berbalik menjadi “jual sekarang”.",
    )

    h2(doc, "8.3  Mengapa biaya pakan harus dihitung")
    p(
        doc,
        "Tanpa biaya pakan, menunggu hampir selalu menang, karena bobot pasti bertambah. Perbandingan seperti itu "
        "tidak informatif dan akan mendorong penundaan panen yang merugikan. Dengan memasukkan biaya pakan, "
        "pertanyaan berubah menjadi lebih jujur: **apakah tambahan bobot cukup untuk membayar pakan dan menutup "
        "risiko harga turun?**",
    )
    p(
        doc,
        "Harga pakan Rp13.000/kg dipakai sebagai asumsi karena sandbox tidak mencatat harga pakan. Angka ini "
        "disimpan sebagai parameter, sehingga bisa diganti tanpa mengubah kode.",
    )

    h2(doc, "8.4  Kapan harga benar-benar menentukan")
    p(
        doc,
        "Margin break-even dihitung untuk seluruh titik keputusan pada 32 siklus, lalu dikelompokkan menurut umur.",
    )
    tabel(
        doc,
        "Tabel 11. Margin break-even menurut umur sampling. Semakin kecil, semakin besar peran harga.",
        ["Kelompok umur", "Jumlah titik", "Margin rata-rata", "Terendah", "Tertinggi"],
        [
            ["≤ 30 hari", "127", "27,6%", "12,6%", "39,1%"],
            ["31–50 hari", "92", "15,1%", "1,9%", "28,5%"],
            ["51–65 hari", "63", "9,1%", "−5,7%", "20,1%"],
            ["> 65 hari", "36", "7,4%", "−7,3%", "20,3%"],
        ],
        lebar=[3.8, 3.0, 3.4, 2.8, 2.8],
    )
    p(
        doc,
        "Polanya konsisten dengan intuisi budidaya. Pada umur muda, bobot bisa naik puluhan persen dalam sepekan, "
        "sehingga harga hampir tidak relevan: margin 27,6% berarti harga boleh turun sangat banyak sebelum "
        "menunggu merugikan. Menjelang panen, kenaikan bobot tinggal beberapa persen, margin menyempit menjadi "
        "7,4%, bahkan bisa negatif. **Di situlah harga pasar benar-benar menentukan keputusan.**",
    )
    p(
        doc,
        "Margin negatif berarti menunggu sudah tidak layak bahkan tanpa penurunan harga, karena biaya pakan "
        "melebihi tambahan nilai dari bobot yang diperoleh.",
    )

    # ------------------------------------------------------------------ 9
    h1(doc, "9  Evaluasi keputusan pada data nyata")
    p(
        doc,
        "Aturan diuji pada 79 titik keputusan dari delapan siklus yang tanggalnya tercakup data harga nyata "
        "(K04 dan K05 siklus 1–4). Untuk setiap titik dihitung tiga hal: nilai bila menjual sekarang, nilai bila "
        "menunggu (dengan harga dan bobot yang benar-benar terjadi), dan keputusan menurut aturan.",
    )
    tabel(
        doc,
        "Tabel 12. Hasil pengujian aturan keputusan pada 79 titik.",
        ["Ukuran", "Nilai"],
        [
            ["Titik keputusan", "79"],
            ["Keputusan benar", "97,5%"],
            ["Nilai bila selalu panen sekarang", "Rp9.412.240"],
            ["Nilai bila selalu menunggu", "Rp10.939.044"],
            ["Nilai dengan aturan", "Rp10.940.127"],
            ["Nilai terbaik yang mungkin", "Rp10.944.096"],
            ["Kerugian aturan (regret)", "Rp3.969"],
        ],
        lebar=[8.0, 5.0],
    )
    p(
        doc,
        "Aturan menghasilkan nilai hampir sama dengan pilihan terbaik yang mungkin, dengan kerugian hanya "
        "Rp3.969 dari total sekitar Rp10,9 juta, atau 0,04%. Namun angka “97,5% benar” **tidak boleh dibaca "
        "sebagai bukti model hebat**. Pada data 2026, harga relatif stabil dan cenderung naik, sementara bobot "
        "masih bertambah, sehingga menunggu hampir selalu menang. Mayoritas kasus memang mudah.",
    )

    h2(doc, "9.1  Analisis sensitivitas: bagian yang paling berguna")
    p(
        doc,
        "Karena base rate mudah, nilai sesungguhnya ada pada pertanyaan: **pada penurunan harga berapa keputusan "
        "berbalik?** Pertanyaan ini dijawab dengan menggeser harga target secara sistematis.",
    )
    tabel(
        doc,
        "Tabel 13. Sensitivitas keputusan pada titik terakhir delapan siklus 2026.",
        ["Perubahan harga", "Selisih nilai menunggu − sekarang", "Siklus memilih menunggu"],
        [
            ["−20%", "−Rp56.502", "0 dari 8"],
            ["−15%", "−Rp36.246", "0 dari 8"],
            ["−10%", "−Rp15.990", "2 dari 8"],
            ["−5%", "+Rp4.266", "6 dari 8"],
            ["0%", "+Rp24.522", "8 dari 8"],
            ["+5%", "+Rp44.778", "8 dari 8"],
            ["+10%", "+Rp65.034", "8 dari 8"],
        ],
        lebar=[3.4, 6.6, 4.0],
    )
    gambar(
        doc,
        GAMBAR / "harga_04_sensitivitas_harga.png",
        "Gambar 4. Kapan menunggu berhenti menguntungkan. Titik potong berada sekitar −6%, artinya pada data 2026 "
        "menunggu baru merugikan bila harga turun lebih dari 6% selama satu interval tunggu.",
    )
    p(
        doc,
        "Titik potongnya berada di sekitar **−6%**. Inilah yang bisa disampaikan ke pengguna dalam satu kalimat: "
        "“menunggu masih aman selama harga tidak turun lebih dari 6%”. Kalimat itu jauh lebih berguna daripada "
        "“harga diprediksi Rp30.370”, karena tidak menuntut pengguna memercayai satu angka ramalan.",
    )

    # ------------------------------------------------------------------ 10
    h1(doc, "10  Batas interpretasi")
    butir(
        doc,
        "**Harga acuan bukan harga pembudidaya.** Harga eceran DKI Jakarta lebih tinggi daripada harga pengepul "
        "di Banten. Untuk wilayah lain, gunakan perubahan relatif, bukan harga absolut.",
    )
    butir(
        doc,
        "**Sebagian besar tanggal sandbox memakai skenario.** Dari 1.498 hari, hanya 329 yang punya harga nyata. "
        "Keputusan pada tanggal sesudah Desember 2026 harus disebut sebagai ilustrasi, bukan rekomendasi.",
    )
    butir(
        doc,
        "**Biaya pakan adalah asumsi.** Rp13.000/kg belum diverifikasi di lapangan; perubahan angka ini langsung "
        "menggeser break-even.",
    )
    butir(
        doc,
        "**Ramalan bersifat level, bukan pola.** Model tidak memprediksi kapan harga naik atau turun, hanya "
        "memperkirakan kisaran levelnya. Karena itu sistem memakai ambang, bukan tanggal jual yang presisi.",
    )
    butir(
        doc,
        "**Data uji keputusan hanya delapan siklus.** Angka 97,5% dan regret Rp3.969 berasal dari periode yang "
        "harganya relatif stabil, sehingga belum menguji kondisi pasar yang benar-benar bergejolak.",
    )
    p(
        doc,
        "Langkah lanjutan yang paling bernilai: menambah riwayat harga dari sumber produsen atau pengepul lokal, "
        "memperbarui data harga secara berkala, dan menguji ulang aturan pada periode dengan penurunan harga besar, "
        "misalnya saat panen raya.",
    )

    # ------------------------------------------------------------------ 11
    h1(doc, "11  Berkas pendukung")
    tabel(
        doc,
        "Tabel 14. Berkas yang menyertai laporan ini.",
        ["Berkas", "Isi"],
        [
            ["02_Notebook/Harga/_fetch_harga_lele.py", "Pengunduh data harga"],
            ["02_Notebook/Harga/Modelling_Harga_Lele_Sandbox.ipynb", "Notebook audit, EDA, dan pemodelan"],
            ["03_Hasil/Harga/audit_harga.csv", "Ringkasan audit data"],
            ["03_Hasil/Harga/metrik_backtest_harga.csv", "MAPE dan MAE semua kandidat"],
            ["03_Hasil/Harga/cakupan_interval.csv", "Cakupan rentang 90%"],
            ["03_Hasil/Harga/prakiraan_harga_45_hari.csv", "Ramalan beserta batas"],
            ["03_Hasil/Harga/harga_kalender_sandbox.csv", "Harga per tanggal sandbox + penanda sumber"],
            ["03_Hasil/Harga/keputusan_panen.csv", "Break-even tiap titik keputusan"],
            ["03_Hasil/Harga/uji_keputusan_2026.csv", "Pengujian aturan pada data nyata"],
            ["03_Hasil/Harga/sensitivitas_harga.csv", "Titik balik keputusan"],
            ["03_Hasil/Harga/kontrak_harga_untuk_aplikasi.json", "Kontrak data untuk backend"],
        ],
        lebar=[8.5, 7.0],
    )

    simpan(doc, OUT)


if __name__ == "__main__":
    build()
