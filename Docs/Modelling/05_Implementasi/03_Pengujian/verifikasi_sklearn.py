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

from sklearn.impute import SimpleImputer
from sklearn.linear_model import LinearRegression
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

from fitur_pertumbuhan import FITUR, data_latih

warnings.filterwarnings("ignore")

HERE = Path(__file__).resolve().parent

data = data_latih()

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
