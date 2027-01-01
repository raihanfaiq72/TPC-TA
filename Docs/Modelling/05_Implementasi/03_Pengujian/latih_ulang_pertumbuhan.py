"""Melatih ulang model pertumbuhan dengan fitur pakan per ekor.

Validasi: GroupKFold 5 lipatan dengan kelompok = siklus, sehingga satu siklus
tidak pernah muncul di data latih dan data uji sekaligus. Fitur lama (total per
kolam) dihitung ulang pada lipatan yang sama sebagai pembanding.

Jalankan: python latih_ulang_pertumbuhan.py && python ekspor_parameter.py
"""

from __future__ import annotations

import json

import joblib
import pandas as pd
import sklearn
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LinearRegression
from sklearn.metrics import mean_absolute_error, r2_score, root_mean_squared_error
from sklearn.model_selection import GroupKFold, cross_val_predict
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

from fitur_pertumbuhan import FITUR, MODEL_DIR, TARGET, data_latih

OUT_DIR = MODEL_DIR / "03_Hasil" / "Pertumbuhan"
FITUR_LAMA = FITUR[:3] + ["pakan_interval_g", "jumlah_ikan_mati_interval_ekor"]


def pipeline():
    return make_pipeline(SimpleImputer(strategy="median"), StandardScaler(), LinearRegression())


data = data_latih()
hasil = []
for nama, fitur in [("total per kolam (lama)", FITUR_LAMA), ("per ekor (baru)", FITUR)]:
    prediksi = cross_val_predict(pipeline(), data[fitur], data[TARGET],
                                 cv=GroupKFold(n_splits=5), groups=data.siklus_id)
    hasil.append({
        "fitur": nama,
        "MAE_g": mean_absolute_error(data[TARGET], prediksi),
        "RMSE_g": root_mean_squared_error(data[TARGET], prediksi),
        "R2": r2_score(data[TARGET], prediksi),
    })

metrik = pd.DataFrame(hasil)
metrik.to_csv(OUT_DIR / "metrik_fitur_per_ekor.csv", index=False)
print(metrik.round(4).to_string(index=False))

model = pipeline().fit(data[FITUR], data[TARGET])
joblib.dump(model, OUT_DIR / "model_pertumbuhan_growth_saja.joblib")

baru = hasil[-1]
metadata = {
    "model": "LinearRegression (tanpa regularisasi)",
    "target": TARGET,
    "target_definition": "bobot rata-rata pada sampling berikutnya dalam siklus yang sama",
    "features": FITUR,
    "feature_note": "pakan_per_ekor_g = pakan_interval_g / ikan hidup saat sampling; "
                    "kematian_interval_persen = mati / ikan hidup awal interval x 100; "
                    "hari_ke_sampling_sebelumnya untuk sampling pertama diisi umur_hari - 1",
    "training_rows": int(len(data)),
    "training_cycles": int(data.siklus_id.nunique()),
    "ponds": sorted(data.kolam_id.unique().tolist()),
    "validation": "GroupKFold 5 lipatan, kelompok = siklus_id",
    "cv_mae_g": baru["MAE_g"],
    "cv_rmse_g": baru["RMSE_g"],
    "cv_r2": baru["R2"],
    "data_scope": "sandbox; bukan validasi lapangan",
    "scikit_learn_version": sklearn.__version__,
}
(OUT_DIR / "model_pertumbuhan_growth_saja_metadata.json").write_text(
    json.dumps(metadata, indent=2, ensure_ascii=False), encoding="utf-8")
print(f"Model dan metadata tersimpan di {OUT_DIR}")
