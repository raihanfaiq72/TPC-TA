"""Memeriksa apakah angka penting pada laporan cocok dengan sumber datanya."""

from __future__ import annotations

import json
from pathlib import Path

import pandas as pd

M = Path(".")

# ---------------------------------------------------------------- pertumbuhan
nested = pd.read_csv(M / "03_Hasil/Pertumbuhan/hasil_nested_validation.csv")
awal = pd.read_csv(M / "03_Hasil/Pertumbuhan/perbandingan_model_awal.csv")
final = pd.read_csv(M / "03_Hasil/Pertumbuhan/pemilihan_model_final.csv")
per_fold = pd.read_csv(M / "03_Hasil/Pertumbuhan/perbandingan_mae_per_fold.csv")
pred = pd.read_csv(M / "03_Hasil/Pertumbuhan/prediksi_validasi_siklus.csv")
meta = json.loads((M / "03_Hasil/Pertumbuhan/model_pertumbuhan_growth_saja_metadata.json").read_text(encoding="utf-8"))

g = nested.set_index("Fitur")
print("== laporan pertumbuhan ==")
print("MAE growth  :", round(g.loc["Growth saja", "MAE_g"], 3), "(laporan 2,311)")
print("RMSE growth :", round(g.loc["Growth saja", "RMSE_g"], 3), "(laporan 3,693)")
print("R2 growth   :", round(g.loc["Growth saja", "R2"], 4), "(laporan 0,9893)")
print("MAE combo   :", round(g.loc["Growth + environment", "MAE_g"], 3), "(laporan 2,369)")
print("MAE persist :", round(g.loc["Persistence", "MAE_g"], 3), "(laporan 11,271)")

a = awal.set_index("Fitur")
print("awal growth :", round(a.loc["Growth saja", "MAE_g"], 3), "combo:", round(a.loc["Growth + environment", "MAE_g"], 3),
      "persist:", round(a.loc["Persistence", "MAE_g"], 3), "env saja:", round(a.loc["Environment saja", "MAE_g"], 3),
      "(laporan 2,316 / 2,379 / 11,271 / 15,747)")

f = final.set_index("Metode")
print("final MAE   :", round(f.loc["LinearRegression (tanpa regularisasi)", "MAE_g"], 4), "(laporan 2,3059)")
for nama, alpha, harap in [
    ("Ridge (alpha=0.01)", None, 2.306), ("Ridge (alpha=1)", None, 2.316),
    ("Ridge (alpha=10)", None, 2.446), ("Ridge (alpha=100)", None, 4.304),
    ("Ridge (alpha=1000)", None, 17.560),
]:
    print(f"  {nama:22s} MAE {f.loc[nama,'MAE_g']:.3f} (laporan {harap})")

print("selisih MAE per fold:", [round(v * 1000) / 1000 for v in per_fold["Delta_MAE_g_combo_minus_growth"]],
      "(laporan +0,053 +0,044 +0,045 +0,153 -0,001)")

kol = [c for c in pred.columns if c.startswith("nested_pred_growth_saja")][0]
pred["res"] = pred[kol] - pred.target_bobot_berikutnya_g
bias = pred["res"].mean()
kurang5 = (pred["res"].abs() < 5).mean() * 100
kurang10 = (pred["res"].abs() < 10).mean() * 100
print("bias        :", round(bias, 3), "(laporan 0,038)")
print("|galat|<5   :", round(kurang5, 1), "(laporan 88,4)")
print("|galat|<10  :", round(kurang10, 1), "(laporan 96,9)")

q = pred.groupby(pd.qcut(pred.target_bobot_berikutnya_g, 4, duplicates="drop"), observed=True).agg(
    mae=("res", lambda x: x.abs().mean()))
print("MAE per kuartil target:", [round(v, 2) for v in q.mae], "(laporan 0,52 / 1,11 / 2,67 / 4,95)")

print("per kolam   :", pred.groupby("kolam_id").apply(
    lambda d: (round((d[kol] - d.target_bobot_berikutnya_g).mean(), 3),
               round((d[kol] - d.target_bobot_berikutnya_g).abs().mean(), 3)),
    include_groups=False).to_dict(), "(laporan K04 -0,199/2,181 ; K05 +0,273/2,439)")
print("horizon     :", meta["prediction_horizon_days_min"], "-", meta["prediction_horizon_days_max"], "(laporan 7-15)")
print("baris latih :", meta["training_rows"], "(laporan 318)")

# --------------------------------------------------------------------- harga
print()
print("== laporan harga ==")
metrik = pd.read_csv(M / "03_Hasil/Harga/metrik_backtest_harga.csv")
for model, harap in [
    ("Rata-rata 7 hari", [1.32, 1.35, 1.38, 1.66, 1.53]),
    ("Rata-rata 30 hari", [1.35, 1.31, 1.39, 1.70, 1.58]),
    ("Naive (harga terakhir)", [1.39, 1.64, 1.77, 2.06, 1.95]),
    ("Seasonal naive (7 hari)", [1.84, 1.89, 1.88, 2.26, 1.90]),
    ("Drift 30 hari", [1.43, 1.83, 2.32, 3.44, 4.06]),
    ("Ridge kalender", [3.29, 3.68, 3.87, 4.26, 4.44]),
]:
    baris = metrik[metrik.model == model].sort_values("horizon")
    print(f"  {model:24s}", [round(v, 2) for v in baris.MAPE_persen], "(laporan", harap, ")")

cak = pd.read_csv(M / "03_Hasil/Harga/cakupan_interval.csv").sort_values("horizon")
print("cakupan     :", [round(v, 1) for v in cak.cakupan_persen], "(laporan 86,5 / 89,9 / 93,3 / 88,8 / 87,6)")

ring = pd.read_csv(M / "03_Hasil/Harga/ringkasan_uji_keputusan.csv").set_index("Metrik")["Nilai"]
print("keputusan   :", ring.to_dict())

sens = pd.read_csv(M / "03_Hasil/Harga/sensitivitas_harga.csv")
print("sensitivitas:", [(int(r.perubahan_harga_persen), round(r.selisih_tunggu_minus_sekarang_rp)) for r in sens.itertuples()])

kep = pd.read_csv(M / "03_Hasil/Harga/keputusan_panen.csv")
m = kep.margin_break_even_persen
print("margin all  : median", round(m.median(), 1), "min", round(m.min(), 1), "max", round(m.max(), 1),
      "(laporan 17,4 / -7,3 / 39,1)")
print("jumlah titik:", len(kep), "(laporan 318)")

kal = pd.read_csv(M / "03_Hasil/Harga/harga_kalender_sandbox.csv")
print("kalender    :", kal.sumber_harga.value_counts().to_dict(), "(laporan 329 observasi, 1169 skenario)")
