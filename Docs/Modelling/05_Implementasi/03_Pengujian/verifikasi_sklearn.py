"""Verifikasi silang: prediksi PHP harus sama dengan model sklearn asli.

Melatih ulang pipeline yang sama dari notebook pertumbuhan pada data latih,
lalu menyimpan 318 baris beserta prediksi sklearn ke kasus_sklearn.json.
verifikasi_sklearn.php menjalankan ModelPanen.php pada baris yang sama.

Jalankan: python verifikasi_sklearn.py && php verifikasi_sklearn.php
"""

from __future__ import annotations

import json
import warnings
from pathlib import Path

import pandas as pd
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LinearRegression
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

warnings.filterwarnings("ignore")

HERE = Path(__file__).resolve().parent
MODEL_DIR = HERE.parent.parent

growth = pd.read_csv(MODEL_DIR / "01_Data" / "bersih" / "growth_management_lele_sandbox_v5_cleaned.csv",
                     parse_dates=["tanggal_waktu"])
growth = growth.sort_values(["kolam_id", "siklus_id", "tanggal_waktu"]).copy()
growth["target_bobot_berikutnya_g"] = (
    growth.groupby(["kolam_id", "siklus_id"]).bobot_rata_rata_sampel_g.shift(-1))
growth["hari_ke_sampling_sebelumnya"] = (
    growth.groupby(["kolam_id", "siklus_id"]).tanggal_waktu.diff().dt.total_seconds() / 86400)

data = growth.dropna(subset=["target_bobot_berikutnya_g"]).copy()
data["hari_ke_sampling_sebelumnya"] = data["hari_ke_sampling_sebelumnya"].fillna(data.umur_hari - 1)

FITUR = ["bobot_rata_rata_sampel_g", "umur_hari", "hari_ke_sampling_sebelumnya",
         "pakan_interval_g", "jumlah_ikan_mati_interval_ekor"]

pipeline = make_pipeline(
    SimpleImputer(strategy="median"),
    StandardScaler(),
    LinearRegression(),
).fit(data[FITUR], data["target_bobot_berikutnya_g"])

prediksi = pipeline.predict(data[FITUR])

kasus = {
    "catatan": "318 baris latih; harapan = prediksi sklearn pipeline yang sama dengan notebook",
    "rentang_latih": {
        kolom: {"min": float(data[kolom].min()), "max": float(data[kolom].max())}
        for kolom in FITUR
    },
    "baris": [
        {
            "id": f"{r.record_id}",
            "fitur": {kolom: float(getattr(r, kolom)) for kolom in FITUR},
            "harapan_g": float(p),
        }
        for r, p in zip(data.itertuples(index=False), prediksi)
    ],
}
(HERE / "kasus_sklearn.json").write_text(json.dumps(kasus, indent=1, ensure_ascii=False),
                                         encoding="utf-8")
print(f"Tersimpan {len(kasus['baris'])} baris ke kasus_sklearn.json")
