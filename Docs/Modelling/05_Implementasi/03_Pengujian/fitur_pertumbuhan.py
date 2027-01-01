"""Penyusunan fitur model pertumbuhan. Dipakai bersama oleh skrip latih,
ekspor, dan verifikasi supaya definisi fitur hanya ada di satu tempat.

Pakan dan kematian dinyatakan relatif terhadap populasi. Total per kolam hanya
benar untuk kolam seukuran data latih (100-120 ekor).
"""

from __future__ import annotations

from pathlib import Path

import pandas as pd

MODEL_DIR = Path(__file__).resolve().parent.parent.parent
CSV_GROWTH = MODEL_DIR / "01_Data" / "bersih" / "growth_management_lele_sandbox_v5_cleaned.csv"

FITUR = [
    "bobot_rata_rata_sampel_g",
    "umur_hari",
    "hari_ke_sampling_sebelumnya",
    "pakan_per_ekor_g",
    "kematian_interval_persen",
]
TARGET = "target_bobot_berikutnya_g"


def data_latih() -> pd.DataFrame:
    """Satu baris per pasangan sampling berurutan dalam siklus yang sama."""
    growth = pd.read_csv(CSV_GROWTH, parse_dates=["tanggal_waktu"])
    growth = growth.sort_values(["kolam_id", "siklus_id", "tanggal_waktu"]).copy()
    siklus = growth.groupby(["kolam_id", "siklus_id"])

    growth[TARGET] = siklus.bobot_rata_rata_sampel_g.shift(-1)
    growth["hari_ke_sampling_sebelumnya"] = (
        siklus.tanggal_waktu.diff().dt.total_seconds() / 86400)

    mati = growth.jumlah_ikan_mati_interval_ekor
    hidup = growth.jumlah_ikan_ditebar_ekor - siklus.jumlah_ikan_mati_interval_ekor.cumsum()
    growth["pakan_per_ekor_g"] = growth.pakan_interval_g / hidup
    # Penyebut: ikan hidup pada awal interval.
    growth["kematian_interval_persen"] = mati / (hidup + mati) * 100

    data = growth.dropna(subset=[TARGET]).copy()
    data["hari_ke_sampling_sebelumnya"] = (
        data.hari_ke_sampling_sebelumnya.fillna(data.umur_hari - 1))
    return data
