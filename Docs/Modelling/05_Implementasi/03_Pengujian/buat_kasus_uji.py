"""Membuat kasus uji beserta jawaban acuan dari referensi_python.py.

Keluaran: kasus_uji.json — dibaca oleh uji_paritas.php.
"""

from __future__ import annotations

import json
import sys
from datetime import date, timedelta
from pathlib import Path

import numpy as np
import pandas as pd

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / "02_Referensi"))

import referensi_python as ref  # noqa: E402

MODEL_DIR = HERE.parent.parent

rng = np.random.default_rng(42)

harga = pd.read_csv(MODEL_DIR / "01_Data" / "bersih" / "harga_lele_jakarta_harian_cleaned.csv",
                    parse_dates=["tanggal"]).set_index("tanggal").harga_rp.sort_index()


def riwayat_harga(akhir: int, panjang: int = 30) -> list[float]:
    return [float(v) for v in harga.iloc[akhir - panjang + 1: akhir + 1]]


kasus = {"pertumbuhan": [], "estimasi": [], "harga": [], "rekomendasi": []}

# ---------------------------------------------------------------- pertumbuhan
for i in range(80):
    fitur = {
        "bobot_rata_rata_sampel_g": float(rng.uniform(2, 140)),
        "umur_hari": float(rng.uniform(8, 85)),
        "hari_ke_sampling_sebelumnya": None if i % 5 == 0 else float(rng.uniform(7, 15)),
        "pakan_interval_g": None if i % 7 == 0 else float(rng.uniform(50, 3000)),
        "jumlah_ikan_mati_interval_ekor": None if i % 11 == 0 else float(rng.integers(0, 2)),
    }
    kasus["pertumbuhan"].append({
        "id": f"tumb-{i:03d}",
        "masukan": fitur,
        "harapan": {"bobot_berikutnya_g": ref.bulat(ref.prediksi_bobot(fitur), 6)},
    })

# ------------------------------------------------------------------- estimasi
for i in range(80):
    bobot = float(rng.uniform(2, 140))
    target = float(rng.uniform(118, 142))
    fitur = {
        "bobot_rata_rata_sampel_g": bobot,
        "umur_hari": float(rng.uniform(8, 85)),
        "hari_ke_sampling_sebelumnya": float(rng.uniform(7, 15)),
        "pakan_interval_g": float(rng.uniform(100, 3000)),
        "jumlah_ikan_mati_interval_ekor": float(rng.integers(0, 2)),
    }
    interval = None if i % 4 == 0 else float(rng.choice([7.0, 10.0, 14.0]))
    hasil = ref.estimasi_hari_ke_target(bobot, target, fitur, interval)
    kasus["estimasi"].append({
        "id": f"est-{i:03d}",
        "masukan": {"bobot_sekarang_g": bobot, "target_bobot_g": target,
                    "interval_hari": interval, "fitur": fitur},
        "harapan": None if hasil is None else {
            "hari_ke_target": ref.bulat(hasil["hari_ke_target"], 6),
            "sgr_harian": None if hasil["sgr_harian"] is None
            else ref.bulat(hasil["sgr_harian"], 9),
            "bobot_berikutnya_g": ref.bulat(hasil["bobot_berikutnya_g"], 6),
            "sgr_dari": hasil["sgr_dari"],
        },
    })

# ---------------------------------------------------------------------- harga
titik_akhir = list(range(29, len(harga)))
for i, akhir in enumerate(rng.choice(titik_akhir, 40, replace=False)):
    tanggal_acuan = harga.index[akhir].date()
    horizon = int(rng.integers(1, 46))
    hasil = ref.prakiraan_harga(riwayat_harga(int(akhir)), tanggal_acuan, horizon)
    kasus["harga"].append({
        "id": f"harga-{i:03d}",
        "masukan": {"tanggal_acuan": tanggal_acuan.isoformat(), "horizon_hari": horizon,
                    "harga_harian_terakhir": riwayat_harga(int(akhir))},
        "harapan": {
            "tanggal": hasil["tanggal"],
            "harga_rp": ref.bulat(hasil["harga_rp"], 6),
            "sumber": hasil["sumber"],
            "batas_bawah_rp": None if hasil["batas_bawah_rp"] is None
            else ref.bulat(hasil["batas_bawah_rp"], 6),
            "batas_atas_rp": None if hasil["batas_atas_rp"] is None
            else ref.bulat(hasil["batas_atas_rp"], 6),
        },
    })

# kasus khusus: tanggal jauh di luar data (skenario musiman) dan leap year
for i, (acuan, horizon) in enumerate([("2027-05-01", 10), ("2028-02-20", 5),
                                     ("2029-12-25", 30), ("2030-01-15", 45)]):
    hasil = ref.prakiraan_harga(riwayat_harga(500), acuan, horizon)
    kasus["harga"].append({
        "id": f"harga-skenario-{i}",
        "masukan": {"tanggal_acuan": acuan, "horizon_hari": horizon,
                    "harga_harian_terakhir": riwayat_harga(500)},
        "harapan": {
            "tanggal": hasil["tanggal"],
            "harga_rp": ref.bulat(hasil["harga_rp"], 6),
            "sumber": hasil["sumber"],
            "batas_bawah_rp": None, "batas_atas_rp": None,
        },
    })

# ----------------------------------------------------------------- rekomendasi
skenario = [
    ("2026-01-30", 20.0, 133.5), ("2026-02-20", 55.0, 133.5),
    ("2026-03-13", 95.0, 133.5), ("2026-04-10", 118.0, 120.0),
    ("2026-06-01", 140.0, 132.0), ("2026-09-01", 60.0, 140.0),
    ("2026-11-20", 110.0, 127.0), ("2027-03-10", 45.0, 130.0),
    ("2028-07-01", 90.0, 135.0), ("2029-11-05", 105.0, 128.0),
]
for i in range(110):
    if i < len(skenario):
        tanggal_str, bobot, target = skenario[i]
    else:
        tanggal_str = (date(2026, 1, 5) + timedelta(days=int(rng.integers(0, 1400)))).isoformat()
        bobot = float(rng.uniform(2, 145))
        target = float(rng.uniform(118, 142))
    akhir = int(rng.integers(29, len(harga)))
    masukan = {
        "tanggal_evaluasi": tanggal_str,
        "bobot_sekarang_g": bobot,
        "target_bobot_g": target,
        "umur_hari": float(rng.uniform(8, 85)),
        "pakan_interval_g": float(rng.uniform(80, 3000)),
        "jumlah_ikan_mati_interval_ekor": float(rng.integers(0, 2)),
        "jumlah_ikan_ditebar": 120.0,
        "jumlah_ikan_mati_kumulatif": float(rng.integers(0, 4)),
        "harga_sekarang_rp": float(harga.iloc[akhir]),
        "harga_harian_terakhir": riwayat_harga(akhir),
    }
    if i % 9 == 0:
        masukan["hari_ke_sampling_sebelumnya"] = float(rng.uniform(7, 15))
    if i % 13 == 0:
        masukan["interval_hari"] = 14.0
    kasus["rekomendasi"].append({
        "id": f"rek-{i:03d}",
        "masukan": masukan,
        "harapan": ref.rekomendasi(masukan),
    })

(HERE / "kasus_uji.json").write_text(json.dumps(kasus, indent=1, ensure_ascii=False), encoding="utf-8")

jumlah = {k: len(v) for k, v in kasus.items()}
print("Kasus uji tersimpan:", jumlah)
print("Total:", sum(jumlah.values()))
