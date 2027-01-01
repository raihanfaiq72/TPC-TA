"""Implementasi referensi (Python) untuk logika yang dijalankan di backend PHP.

Berkas ini adalah *spesifikasi yang dapat dieksekusi*. ModelPanen.php harus
menghasilkan angka yang sama persis. Uji kesetaraan ada di uji_paritas.py.

Tidak memakai pandas/sklearn: hanya aritmetika murni, supaya mudah dibandingkan
baris per baris dengan versi PHP. Pembulatan memakai aturan half-up agar sama
dengan round() di PHP (round() bawaan Python memakai banker's rounding).
"""

from __future__ import annotations

import json
import math
from datetime import date, datetime, timedelta
from pathlib import Path

HERE = Path(__file__).resolve().parent
PARAMETER = json.loads(
    (HERE.parent / "01_Aplikasi" / "parameter_model.json").read_text(encoding="utf-8"))

FITUR = PARAMETER["pertumbuhan"]["fitur"]
MEDIAN = PARAMETER["pertumbuhan"]["median_imputasi"]
KOEF_LANGSUNG = PARAMETER["pertumbuhan"]["koefisien_langsung"]
INTERSEP_LANGSUNG = PARAMETER["pertumbuhan"]["intersep_langsung"]
INTERVAL_SAMPLING = PARAMETER["pertumbuhan"]["interval_sampling_hari"]

HARGA = PARAMETER["harga"]
KEPUTUSAN = PARAMETER["keputusan"]

TANGGAL_TERAKHIR = date.fromisoformat(HARGA["tanggal_terakhir_data"])
LEVEL_ACUAN = HARGA["level_acuan_2026_rp"]
INDEKS_MUSIMAN = {int(k): v for k, v in HARGA["indeks_musiman_harian"].items()}
KUANTIL = {int(k): v for k, v in HARGA["kuantil_log_return"].items()}
JENDELA_MA = HARGA["jendela_ma_hari"]
HARGA_PAKAN = KEPUTUSAN["harga_pakan_rp_per_kg"]
BATAS_HARI = KEPUTUSAN["batas_hari_target"]
HORIZON_MAKS = KEPUTUSAN["horizon_band_maks_hari"]
RENTANG_LATIH = PARAMETER["pertumbuhan"]["rentang_latih"]


def bulat(nilai: float, digit: int = 2) -> float:
    """Pembulatan half-up, sama dengan round() PHP."""
    faktor = 10 ** digit
    return math.floor(nilai * faktor + 0.5) / faktor if nilai >= 0 \
        else math.ceil(nilai * faktor - 0.5) / faktor


def rupiah(nilai: float) -> str:
    """Format ribuan gaya Indonesia (titik), sama dengan number_format di PHP."""
    return f"{int(round(nilai)):,}".replace(",", ".")


# ------------------------------------------------------------------ pertumbuhan
def _fitur_terisi(fitur: dict) -> tuple[list[float], list[str]]:
    """Isi nilai kosong dan tahan fitur ke rentang pelatihan.

    Model linear hanya sahih di dalam rentang data latih. Nilai di luar rentang
    dipotong ke batas, dan namanya dikembalikan agar pemanggil bisa memperingatkan
    pengguna bahwa hasilnya ekstrapolasi.
    """
    terisi = dict(fitur)
    if terisi.get("hari_ke_sampling_sebelumnya") is None:
        terisi["hari_ke_sampling_sebelumnya"] = INTERVAL_SAMPLING

    nilai: list[float] = []
    di_luar: list[str] = []
    for i, nama in enumerate(FITUR):
        v = terisi.get(nama)
        if v is None or (isinstance(v, float) and math.isnan(v)):
            v = MEDIAN[i]
        v = float(v)
        batas = RENTANG_LATIH[nama]
        if v < batas["min"] or v > batas["max"]:
            di_luar.append(nama)
            v = min(max(v, batas["min"]), batas["max"])
        nilai.append(v)
    return nilai, di_luar


def prediksi_bobot(fitur: dict) -> float:
    """Prediksi bobot rata-rata pada sampling berikutnya (gram).

    fitur: dict dengan kunci sesuai FITUR. Nilai kosong diisi median latih, dan
    `hari_ke_sampling_sebelumnya` yang kosong diisi interval sampling baku.
    """
    nilai, _ = _fitur_terisi(fitur)
    return INTERSEP_LANGSUNG + sum(k * v for k, v in zip(KOEF_LANGSUNG, nilai))


def fitur_di_luar_rentang(fitur: dict) -> list[str]:
    return _fitur_terisi(fitur)[1]


def fitur_populasi(pakan_interval_g, mati_interval, hidup: float) -> dict:
    """Pakan dan kematian interval relatif terhadap populasi, seperti data latih."""
    awal = hidup + float(mati_interval or 0)
    return {
        "pakan_per_ekor_g": None if pakan_interval_g is None or hidup <= 0
        else float(pakan_interval_g) / hidup,
        "kematian_interval_persen": None if mati_interval is None or awal <= 0
        else float(mati_interval) / awal * 100.0,
    }


def estimasi_hari_ke_target(bobot_sekarang_g: float, target_g: float,
                            fitur: dict) -> dict | None:
    """Perkiraan hari sampai bobot menyentuh target.

    Bobot sampling berikutnya diprediksi model, lalu laju pertumbuhan spesifik
    (SGR) dari prediksi itu dipakai untuk mengekstrapolasi tanggal target.
    Horizon laju selalu INTERVAL_SAMPLING: model memprediksi sampling
    *berikutnya*, sehingga jeda ke sampling sebelumnya tidak relevan di sini.
    Mengembalikan None bila model memperkirakan bobot tidak bertambah.
    """
    if bobot_sekarang_g <= 0:
        return None
    if target_g <= bobot_sekarang_g:
        return {"hari_ke_target": 0.0, "sgr_harian": None,
                "bobot_berikutnya_g": bobot_sekarang_g,
                "sgr_dari": "sudah_mencapai_target", "terpotong_batas": False}

    bobot_berikutnya = prediksi_bobot(fitur)
    if bobot_berikutnya <= bobot_sekarang_g:
        return None

    sgr = math.log(bobot_berikutnya / bobot_sekarang_g) / INTERVAL_SAMPLING
    hari = math.log(target_g / bobot_sekarang_g) / sgr
    return {
        "hari_ke_target": min(hari, float(BATAS_HARI)),
        "sgr_harian": sgr,
        "bobot_berikutnya_g": bobot_berikutnya,
        "sgr_dari": "model",
        "terpotong_batas": hari > BATAS_HARI,
    }


def bobot_pada_hari(bobot_sekarang_g: float, sgr_harian: float, hari: float) -> float:
    return bobot_sekarang_g * math.exp(sgr_harian * hari)


# ------------------------------------------------------------------------ harga
def ke_tanggal(nilai) -> date:
    if isinstance(nilai, datetime):
        return nilai.date()
    if isinstance(nilai, date):
        return nilai
    return date.fromisoformat(str(nilai)[:10])


def rata_bergerak(harga_harian: list[float], jendela: int = JENDELA_MA) -> float:
    if not harga_harian:
        raise ValueError("Riwayat harga kosong")
    dipakai = harga_harian[-jendela:]
    return sum(dipakai) / len(dipakai)


def prakiraan_harga(harga_harian: list[float], tanggal_acuan, horizon_hari: int,
                    tanggal_data_terakhir: str | None = None) -> dict:
    """Prakiraan harga pada tanggal_acuan + horizon_hari.

    - Bila tanggal target masih di dalam rentang data: rata-rata bergerak
      ditambah rentang 90% dari sebaran historis.
    - Bila target melewati data tetapi masih di dalam horizon kalibrasi
      (<= horizon_maks hari): prakiraan maju, rata-rata bergerak + rentang.
    - Bila target terlalu jauh melewati data: skenario pola musiman, tanpa
      rentang.
    """
    acuan = ke_tanggal(tanggal_acuan)
    target = acuan + timedelta(days=int(horizon_hari))

    batas_data = TANGGAL_TERAKHIR if tanggal_data_terakhir is None \
        else ke_tanggal(tanggal_data_terakhir)
    # Jarak dihitung dari data harga terakhir, bukan dari tanggal acuan.
    # Tanggal acuan bisa berasal dari kalender sandbox yang berjalan lebih
    # cepat, sehingga jarak sebenarnya ke data nyata bisa jauh lebih besar.
    jarak_dari_data = (target - batas_data).days

    if jarak_dari_data > HORIZON_MAKS:
        indeks = INDEKS_MUSIMAN.get(target.timetuple().tm_yday, 1.0)
        return {"tanggal": target.isoformat(), "harga_rp": LEVEL_ACUAN * indeks,
                "sumber": "skenario_pola_musiman",
                "batas_bawah_rp": None, "batas_atas_rp": None,
                "kepastian": "skenario", "jarak_dari_data_hari": jarak_dari_data}

    titik = rata_bergerak(harga_harian)
    h = min(max(jarak_dari_data, 1), HORIZON_MAKS)
    bawah, atas = KUANTIL[h]
    return {"tanggal": target.isoformat(), "harga_rp": titik, "sumber": "prakiraan",
            "batas_bawah_rp": titik * math.exp(bawah),
            "batas_atas_rp": titik * math.exp(atas),
            "kepastian": "rentang_90", "jarak_dari_data_hari": jarak_dari_data}


# --------------------------------------------------------------------- keputusan
def rekomendasi(masukan: dict) -> dict:
    """Rekomendasi panen untuk satu kolam pada satu waktu evaluasi."""
    bobot = float(masukan["bobot_sekarang_g"])
    target_g = float(masukan["target_bobot_g"])
    tanggal = ke_tanggal(masukan["tanggal_evaluasi"])
    ditebar = float(masukan["jumlah_ikan_ditebar"])
    mati_kumulatif = float(masukan.get("jumlah_ikan_mati_kumulatif") or 0)
    hidup = max(ditebar - mati_kumulatif, 0.0)
    harga_sekarang = float(masukan["harga_sekarang_rp"])
    interval = float(masukan.get("interval_hari") or INTERVAL_SAMPLING)

    fitur = {
        "bobot_rata_rata_sampel_g": bobot,
        "umur_hari": masukan.get("umur_hari"),
        "hari_ke_sampling_sebelumnya": masukan.get("hari_ke_sampling_sebelumnya"),
        **fitur_populasi(masukan.get("pakan_interval_g"),
                         masukan.get("jumlah_ikan_mati_interval_ekor"), hidup),
    }
    estimasi = estimasi_hari_ke_target(bobot, target_g, fitur)

    biomass_sekarang = bobot * hidup / 1000.0
    nilai_sekarang = biomass_sekarang * harga_sekarang

    if estimasi is None:
        return {
            "status": "tidak_dapat_diestimasi",
            "alasan": "Model pertumbuhan memperkirakan bobot tidak bertambah; "
                      "periksa pakan dan kondisi air.",
            "nilai_sekarang_rp": bulat(nilai_sekarang, 2),
            "biomass_sekarang_kg": bulat(biomass_sekarang, 4),
        }

    hari = estimasi["hari_ke_target"]
    tanggal_target = tanggal + timedelta(days=hari)
    # Bila bobot sudah melewati target, patokan memakai bobot sebenarnya.
    bobot_patokan = max(bobot, target_g)
    biomass_target = bobot_patokan * hidup / 1000.0

    prakiraan = prakiraan_harga(masukan["harga_harian_terakhir"], tanggal, hari,
                                masukan.get("tanggal_data_terakhir"))
    harga_target = prakiraan["harga_rp"]

    pakan_per_hari = float(masukan.get("pakan_interval_g") or 0) / interval
    biaya_pakan = pakan_per_hari * hari / 1000.0 * HARGA_PAKAN

    nilai_target_kotor = biomass_target * harga_target
    nilai_target_bersih = nilai_target_kotor - biaya_pakan
    break_even = (nilai_sekarang + biaya_pakan) / biomass_target if biomass_target > 0 else 0.0
    margin = (1 - break_even / harga_sekarang) * 100 if harga_sekarang > 0 else 0.0

    if hari <= 0:
        keputusan, kepastian = "panen_sekarang", "pasti"
        alasan = "Bobot sudah mencapai target."
    elif prakiraan["batas_bawah_rp"] is not None:
        if prakiraan["batas_bawah_rp"] > break_even:
            keputusan, kepastian = "menunggu", "pasti"
            alasan = (f"Bahkan batas bawah prakiraan (Rp{rupiah(prakiraan['batas_bawah_rp'])}/kg) "
                      f"masih di atas harga break-even Rp{rupiah(break_even)}/kg.")
        elif prakiraan["batas_atas_rp"] < break_even:
            keputusan, kepastian = "panen_sekarang", "pasti"
            alasan = (f"Bahkan batas atas prakiraan (Rp{rupiah(prakiraan['batas_atas_rp'])}/kg) "
                      f"di bawah harga break-even Rp{rupiah(break_even)}/kg.")
        else:
            keputusan, kepastian = "tidak_pasti", "rentang"
            alasan = (f"Harga break-even Rp{rupiah(break_even)}/kg berada di dalam rentang "
                      f"prakiraan Rp{rupiah(prakiraan['batas_bawah_rp'])}–"
                      f"Rp{rupiah(prakiraan['batas_atas_rp'])}/kg.")
    else:
        keputusan = "menunggu" if harga_target > break_even else "panen_sekarang"
        kepastian = "skenario"
        alasan = ("Belum ada harga pasar nyata untuk tanggal target pada kalender sandbox. "
                  "Angka menunggu memakai pola musiman 2024–2026, bukan prakiraan.")

    return {
        "status": "ok",
        "hari_ke_target": bulat(hari, 2),
        "hari_terpotong_batas": estimasi["terpotong_batas"],
        "tanggal_target": tanggal_target.isoformat(),
        "sgr_harian": None if estimasi["sgr_harian"] is None else bulat(estimasi["sgr_harian"], 6),
        "bobot_berikutnya_g": bulat(estimasi["bobot_berikutnya_g"], 4),
        "bobot_target_g": target_g,
        "ikan_hidup_ekor": hidup,
        "biomass_sekarang_kg": bulat(biomass_sekarang, 4),
        "biomass_target_kg": bulat(biomass_target, 4),
        "harga_sekarang_rp": bulat(harga_sekarang, 2),
        "harga_target_rp": bulat(harga_target, 2),
        "sumber_harga_target": prakiraan["sumber"],
        "harga_target_bawah_rp": None if prakiraan["batas_bawah_rp"] is None
        else bulat(prakiraan["batas_bawah_rp"], 2),
        "harga_target_atas_rp": None if prakiraan["batas_atas_rp"] is None
        else bulat(prakiraan["batas_atas_rp"], 2),
        "nilai_sekarang_rp": bulat(nilai_sekarang, 2),
        "nilai_target_kotor_rp": bulat(nilai_target_kotor, 2),
        "biaya_pakan_rp": bulat(biaya_pakan, 2),
        "nilai_target_bersih_rp": bulat(nilai_target_bersih, 2),
        "harga_break_even_rp": bulat(break_even, 2),
        "margin_break_even_persen": bulat(margin, 2),
        "keputusan": keputusan,
        "kepastian": kepastian,
        "fitur_di_luar_rentang": fitur_di_luar_rentang(fitur),
        "alasan": alasan,
    }
