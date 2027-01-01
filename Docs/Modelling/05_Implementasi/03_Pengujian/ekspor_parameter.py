"""Mengekspor seluruh parameter model ke satu berkas JSON untuk implementasi PHP.

Sumber:
- Model pertumbuhan sandbox : 03_Hasil/Pertumbuhan/model_pertumbuhan_growth_saja.joblib
- Harga bersih              : 01_Data/bersih/harga_lele_jakarta_harian_cleaned.csv
- Indeks musiman            : 03_Hasil/Harga/indeks_musiman_harian.csv

Keluaran: parameter_model.json

Jalankan sekali. Bila notebook pertumbuhan atau harga diubah, jalankan ulang
skrip ini lalu jalankan ulang uji_paritas.py dan uji_paritas.php.
"""

from __future__ import annotations

import json
import warnings
from pathlib import Path

import joblib
import numpy as np
import pandas as pd

from fitur_pertumbuhan import data_latih

warnings.filterwarnings("ignore")

HERE = Path(__file__).resolve().parent
MODEL_DIR = HERE.parent.parent
OUT = HERE.parent / "01_Aplikasi" / "parameter_model.json"

# ---------------------------------------------------------------- pertumbuhan
model = joblib.load(MODEL_DIR / "03_Hasil" / "Pertumbuhan" / "model_pertumbuhan_growth_saja.joblib")
imputer = model.named_steps["simpleimputer"]
scaler = model.named_steps["standardscaler"]
regresi = model.named_steps["linearregression"]

fitur = list(imputer.feature_names_in_)
median = [float(v) for v in imputer.statistics_]
mean = [float(v) for v in scaler.mean_]
scale = [float(v) for v in scaler.scale_]
koef = [float(v) for v in regresi.coef_]
intersep = float(regresi.intercept_)

# Bentuk "rumus langsung": W = intersep_langsung + sum(koefisien_langsung[i] * x[i])
koef_langsung = [k / s for k, s in zip(koef, scale)]
intersep_langsung = intersep - sum(k * m / s for k, m, s in zip(koef, mean, scale))

# ---------------------------------------------------------------- harga
harga = pd.read_csv(MODEL_DIR / "01_Data" / "bersih" / "harga_lele_jakarta_harian_cleaned.csv",
                    parse_dates=["tanggal"]).set_index("tanggal").harga_rp.sort_index()
log_harga = np.log(harga)

JENDELA_MA = 30
kuantil = {}
for h in range(1, 46):
    sebaran = (log_harga.shift(-h) - log_harga).dropna().to_numpy()
    bawah, atas = np.quantile(sebaran, [0.05, 0.95])
    kuantil[str(h)] = [float(bawah), float(atas)]

indeks = pd.read_csv(MODEL_DIR / "03_Hasil" / "Harga" / "indeks_musiman_harian.csv")
indeks_musiman = {str(int(r.hari_ke)): float(r.indeks_musiman) for r in indeks.itertuples()}

level_acuan = float(harga[harga.index.year == 2026].mean())

# Rentang fitur saat pelatihan. Dipakai untuk menahan ekstrapolasi liar:
# model linear hanya sahih di dalam rentang ini.
growth_latih = data_latih()
metadata = json.loads((MODEL_DIR / "03_Hasil" / "Pertumbuhan"
                       / "model_pertumbuhan_growth_saja_metadata.json").read_text(encoding="utf-8"))

rentang_latih = {
    kolom: {"min": float(growth_latih[kolom].min()), "max": float(growth_latih[kolom].max())}
    for kolom in fitur
}

params = {
    "meta": {
        "dibuat_oleh": "ekspor_parameter.py",
        "sumber_pertumbuhan": "model_pertumbuhan_growth_saja.joblib (sandbox v5)",
        "sumber_harga": "harga_lele_jakarta_harian_cleaned.csv (Info Pangan Jakarta)",
        "catatan": "Prototipe pada data sandbox; bukan validasi lapangan.",
    },
    "pertumbuhan": {
        "target": "bobot rata-rata sampel (g) pada sampling berikutnya",
        "fitur": fitur,
        "median_imputasi": median,
        "scaler_mean": mean,
        "scaler_scale": scale,
        "koefisien_terstandar": koef,
        "intersep_terstandar": intersep,
        "koefisien_langsung": koef_langsung,
        "intersep_langsung": intersep_langsung,
        "formula": "W = intersep_langsung + sum(koefisien_langsung[i] * x[i])",
        "catatan_fitur": "hari_ke_sampling_sebelumnya diisi interval_sampling_hari bila kosong; "
                         "pakan dan kematian relatif terhadap ikan hidup",
        "rentang_latih": rentang_latih,
        "interval_sampling_hari": 7.0,
        "interval_min_hari": 7.0,
        "interval_maks_hari": 15.0,
        "validasi": metadata["validation"],
        "mae_g": metadata["cv_mae_g"],
        "rmse_g": metadata["cv_rmse_g"],
        "r2": metadata["cv_r2"],
        "jumlah_data_latih": metadata["training_rows"],
        "jumlah_siklus_latih": metadata["training_cycles"],
    },
    "harga": {
        "jendela_ma_hari": JENDELA_MA,
        "tanggal_terakhir_data": harga.index.max().strftime("%Y-%m-%d"),
        "harga_terakhir_rp": float(harga.iloc[-1]),
        "level_acuan_2026_rp": level_acuan,
        "kuantil_log_return": kuantil,
        "indeks_musiman_harian": indeks_musiman,
        "mape_persen": {"1": 1.35, "7": 1.31, "14": 1.39, "30": 1.70, "45": 1.58},
        "komoditas": "Ikan Lele",
        "level_harga": "eceran pasar",
        "wilayah_acuan": "DKI Jakarta",
    },
    "keputusan": {
        "harga_pakan_rp_per_kg": 13000,
        "batas_hari_target": 60,
        "horizon_band_maks_hari": 45,
    },
}

OUT.write_text(json.dumps(params, indent=2, ensure_ascii=False), encoding="utf-8")

# ---------------------------------------------------------------- verifikasi
# Model adalah regresi linear murni, jadi rumus langsung harus identik dengan
# urutan imputasi -> standardisasi -> dot product. Tidak memakai sklearn.predict
# karena versi pustaka di mesin ini berbeda dengan saat model disimpan.
rng = np.random.default_rng(0)
X = pd.DataFrame({
    "bobot_rata_rata_sampel_g": rng.uniform(2, 140, 500),
    "umur_hari": rng.uniform(8, 85, 500),
    "hari_ke_sampling_sebelumnya": rng.uniform(7, 15, 500),
    "pakan_per_ekor_g": rng.uniform(0.5, 36, 500),
    "kematian_interval_persen": rng.uniform(0, 2, 500),
})[fitur].to_numpy().copy()

# Sebagian baris dikosongkan untuk menguji jalur imputasi.
X[::17, 3] = np.nan
median_arr = np.array(median)
X_isi = np.where(np.isnan(X), median_arr, X)
Z = (X_isi - np.array(mean)) / np.array(scale)
dua_langkah = intersep + Z @ np.array(koef)
satu_langkah = intersep_langsung + X_isi @ np.array(koef_langsung)
selisih = np.abs(dua_langkah - satu_langkah).max()

print(f"Parameter tersimpan: {OUT}")
print(f"Fitur pertumbuhan  : {fitur}")
print(f"Selisih maks rumus dua langkah vs satu langkah: {selisih:.12f} g")
print(f"Harga terakhir     : Rp{harga.iloc[-1]:,.0f} ({harga.index.max().date()})")
print(f"Level acuan 2026   : Rp{level_acuan:,.0f}")
print(f"Indeks musiman     : {len(indeks_musiman)} hari")
assert selisih < 1e-9, "Rumus langsung tidak cocok dengan urutan dua langkah"
print("Verifikasi lolos.")
