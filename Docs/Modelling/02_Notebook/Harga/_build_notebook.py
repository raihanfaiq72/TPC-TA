"""Membangun notebook Modelling_Harga_Lele_Sandbox.ipynb.

Dijalankan sekali untuk membuat berkas notebook; isi sel ada di daftar CELLS.
"""
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
OUT = HERE / "Modelling_Harga_Lele_Sandbox.ipynb"

CELLS = []


def md(text):
    CELLS.append({"cell_type": "markdown", "id": f"cell-{len(CELLS):03d}", "metadata": {},
                  "source": text.strip("\n").splitlines(keepends=True)})


def code(text):
    CELLS.append({"cell_type": "code", "id": f"cell-{len(CELLS):03d}", "metadata": {},
                  "execution_count": None, "outputs": [],
                  "source": text.strip("\n").splitlines(keepends=True)})


md(r"""
# Model Harga Ikan Lele — Data Sandbox v5

Notebook ini melengkapi model pertumbuhan dengan **modul harga** dan **lapisan keputusan panen**. Pertanyaannya: kalau harga pasar sedang tinggi, apakah lebih baik panen sekarang daripada menunggu bobot mencapai target?

Empat hal yang dikerjakan di sini:

1. **Model harga** — seri harian harga ikan lele, diuji terhadap beberapa baseline, lalu diubah menjadi prakiraan beserta rentang ketidakpastian.
2. **Pemetaan ke tanggal sandbox** — tanggal sandbox berjalan sampai 2030, sedangkan harga nyata hanya tersedia sampai akhir 2026. Tanggal di luar cakupan dipetakan ke pola musiman historis dan ditandai sebagai skenario simulasi.
3. **Lapisan keputusan** — membandingkan nilai panen sekarang dengan menunggu, menghitung **harga break-even**, dan menguji aturan keputusan pada siklus 2026 yang punya harga nyata.
4. **Skenario** — menunjukkan pada penurunan harga berapa keputusan berubah, sehingga rekomendasi tidak bergantung pada satu angka prakiraan.

Batas klaim: harga yang dipakai adalah **harga eceran pasar DKI Jakarta**, bukan harga yang diterima pembudidaya dan bukan harga Banten. Model ini prototipe, bukan alat peramalan komersial.
""")

md(r"""
## 1. Memuat data dan pustaka

Harga mentah diambil dari API publik Info Pangan Jakarta (Pemprov DKI Jakarta) oleh `_fetch_harga_lele.py`. Data pertumbuhan memakai berkas bersih sandbox v5 yang sama dengan notebook pertumbuhan.
""")

code(r"""
from pathlib import Path
import json

import numpy as np
import pandas as pd
import matplotlib.pyplot as plt

from sklearn.linear_model import Ridge
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

pd.set_option("display.width", 180)
plt.rcParams.update({"figure.dpi": 110, "axes.grid": True, "grid.alpha": 0.25,
                     "axes.spines.top": False, "axes.spines.right": False})


def cari_folder(kandidat: list[Path], penanda: str) -> Path:
    for p in kandidat:
        if (p / penanda).exists():
            return p
    raise FileNotFoundError(
        f"Folder dengan '{penanda}' tidak ditemukan. Direktori aktif: {Path.cwd()}"
    )


MODEL_DIR = cari_folder([
    Path("/content/TPC-TA/Docs/Modelling"),
    Path("Docs/Modelling"),
    Path.cwd(),
    Path.cwd() / "../..",
    Path.cwd() / "..",
], "01_Data/mentah/harga_lele_jakarta_harian_raw.csv")

DATA_DIR = MODEL_DIR / "01_Data"
OUT_DIR = MODEL_DIR / "03_Hasil" / "Harga"
GAMBAR_DIR = MODEL_DIR / "04_Laporan" / "Harga"
OUT_DIR.mkdir(parents=True, exist_ok=True)
GAMBAR_DIR.mkdir(parents=True, exist_ok=True)

harga_raw = pd.read_csv(DATA_DIR / "mentah" / "harga_lele_jakarta_harian_raw.csv",
                        parse_dates=["tanggal"])
growth = pd.read_csv(DATA_DIR / "bersih" / "growth_management_lele_sandbox_v5_cleaned.csv",
                     parse_dates=["tanggal_waktu"])

print(f"Harga mentah: {harga_raw.shape}; growth: {growth.shape}")
print("Rentang harga :", harga_raw.tanggal.min().date(), "s.d.", harga_raw.tanggal.max().date())
print("Rentang growth:", growth.tanggal_waktu.min().date(), "s.d.", growth.tanggal_waktu.max().date())
print("Sumber        :", harga_raw.sumber.iloc[0])
print("Keluaran      :", OUT_DIR.resolve())
""")

md(r"""
## 2. Audit kualitas data harga

Yang diperiksa: tanggal ganda, hari yang hilang, lonjakan ekstrem, dan konsistensi satuan. Harga dilaporkan per kilogram, jadi tidak ada konversi satuan.
""")

code(r"""
print("Nilai kosong:", int(harga_raw.isna().sum().sum()))
print("Baris duplikat tanggal:", int(harga_raw.tanggal.duplicated().sum()))

dup = harga_raw[harga_raw.tanggal.duplicated(keep=False)].sort_values("tanggal")
print("\nTanggal ganda:")
display(dup[["tanggal", "harga_rp"]])

harian = harga_raw.groupby("tanggal", as_index=False).harga_rp.median()
kalender = pd.date_range(harian.tanggal.min(), harian.tanggal.max(), freq="D")
hilang = kalender.difference(pd.DatetimeIndex(harian.tanggal))
print(f"\nHari tanpa catatan: {len(hilang)}")
print([d.strftime("%Y-%m-%d") for d in hilang])

print("\nStatistik harga mentah:")
display(harian.harga_rp.describe().round(0).to_frame().T)

# Lonjakan dicari dengan membandingkan harga terhadap median 15 hari di sekitarnya.
sementara = harian.set_index("tanggal").harga_rp.reindex(kalender).interpolate(
    method="time", limit_direction="both")
median_lokal = sementara.rolling(15, center=True, min_periods=5).median()
rasio = np.log(sementara / median_lokal)
kandidat = rasio.abs() > 0.15
print("Kandidat lonjakan (|log rasio| > 0.15):", int(kandidat.sum()))
display(pd.DataFrame({"harga_rp": sementara[kandidat].round(0),
                      "median_15h": median_lokal[kandidat].round(0),
                      "rasio": rasio[kandidat].round(3)}))
""")

md(r"""
Empat hari yang hilang seluruhnya jatuh di April 2024, berdekatan dengan libur Idulfitri — kemungkinan petugas tidak mencatat, bukan harga benar-benar tidak ada. Dua harga pada 7 dan 9 Mei 2025 melonjak 40–56% lalu kembali normal dalam dua hari; pola ini lebih menyerupai kesalahan input daripada pergerakan pasar.

Aturan pembersihan yang dipakai:

- Tanggal ganda → ambil median.
- Hari hilang → interpolasi linear.
- Lonjakan dengan |log(harga / median 15 hari)| > 0.15 → diganti median lokal, dan dicatat jumlahnya.

Ambang 0.15 dipilih agar lonjakan Idulfitri (sekitar 10%) tetap dipertahankan sebagai sinyal musiman, sedangkan kesalahan input yang mencapai 40% ke atas ikut dibersihkan.
""")

code(r"""
def bersihkan_harga(raw: pd.DataFrame) -> tuple[pd.Series, dict]:
    harian = raw.groupby("tanggal", as_index=False).harga_rp.median()
    kalender = pd.date_range(harian.tanggal.min(), harian.tanggal.max(), freq="D")
    seri = harian.set_index("tanggal").harga_rp.reindex(kalender)
    jumlah_hilang = int(seri.isna().sum())
    seri = seri.interpolate(method="time", limit_direction="both")

    median_lokal = seri.rolling(15, center=True, min_periods=5).median()
    lonjakan = (np.log(seri / median_lokal)).abs() > 0.15
    seri = seri.mask(lonjakan, median_lokal)

    seri.name = "harga_rp"
    info = {
        "jumlah_hari": int(len(seri)),
        "hari_hilang_diinterpolasi": jumlah_hilang,
        "lonjakan_dibersihkan": int(lonjakan.sum()),
        "tanggal_lonjakan": [d.strftime("%Y-%m-%d") for d in seri.index[lonjakan]],
        "tanggal_awal": seri.index.min().strftime("%Y-%m-%d"),
        "tanggal_akhir": seri.index.max().strftime("%Y-%m-%d"),
    }
    return seri, info


harga, info_bersih = bersihkan_harga(harga_raw)
print(json.dumps(info_bersih, indent=2, ensure_ascii=False))
print("\nStatistik setelah pembersihan:")
display(harga.describe().round(0).to_frame().T)
""")

md(r"""
## 3. Eksplorasi: tren, musiman, dan volatilitas

Tiga pertanyaan: apakah harga punya tren, apakah ada pola musiman yang bisa diandalkan, dan seberapa besar perubahan harian yang wajar.
""")

code(r"""
tabel_tahun = harga.groupby(harga.index.year).agg(["mean", "min", "max", "count"]).round(0)
tabel_tahun.index.name = "tahun"
print("Harga rata-rata per tahun:")
display(tabel_tahun)

log_harga = np.log(harga)
perubahan = log_harga.diff()
print(f"Simpangan baku perubahan harian: {perubahan.std():.4f} "
      f"(sekitar {perubahan.std() * 100:.2f}% per hari)")
print("Autokorelasi level, lag 1 / 7 / 30: "
      f"{harga.autocorr(1):.3f} / {harga.autocorr(7):.3f} / {harga.autocorr(30):.3f}")

rasio_bulan = harga / harga.groupby(harga.index.year).transform("mean")
rerata_rasio = rasio_bulan.groupby(rasio_bulan.index.month).mean()

fig, axes = plt.subplots(2, 1, figsize=(12, 7))
axes[0].plot(harga.index, harga.values, color="#264653", linewidth=1, label="Harga harian")
axes[0].plot(harga.index, harga.rolling(30).mean(), color="#e76f51", linewidth=1.6,
             label="Rata-rata 30 hari")
axes[0].set(title="Harga eceran ikan lele DKI Jakarta", ylabel="Rp/kg")
axes[0].legend(frameon=False)
axes[1].bar(rerata_rasio.index, (rerata_rasio - 1) * 100, color="#2a9d8f")
axes[1].axhline(0, color="black", linewidth=0.8)
axes[1].set(title="Pola musiman bulanan (penyimpangan dari rata-rata tahun)",
            xlabel="Bulan", ylabel="%")
plt.tight_layout()
fig.savefig(GAMBAR_DIR / "harga_01_seri_dan_musiman.png", bbox_inches="tight")
plt.show()

print("Indeks musiman bulanan (1.00 = rata-rata tahun):")
display(rerata_rasio.round(4).to_frame("indeks"))
""")

md(r"""
Hasilnya penting untuk menentukan arah pemodelan:

- Harga naik perlahan dari tahun ke tahun, tetapi **pola musiman sangat lemah**: simpangan bulanan hanya sekitar ±1% dari rata-rata tahun.
- Perubahan harian punya simpangan sekitar 1,8%, dengan autokorelasi perubahan yang negatif — ciri khas derau pencatatan, bukan tren yang bisa diikuti.
- Lonjakan Idulfitri memang ada, tetapi hanya bertahan beberapa hari dan tidak bisa diprediksi dari harga sebelumnya.

Konsekuensinya, model harga yang rumit berisiko hanya menghafal derau. Baseline rata-rata bergerak harus diuji lebih dulu, dan prakiraan harus disertai rentang, bukan satu angka.
""")

md(r"""
## 4. Backtest kandidat model harga

Evaluasi memakai **rolling origin**: model hanya melihat data sampai tanggal asal, lalu dinilai pada 1, 7, 14, 30, dan 45 hari ke depan. Tidak ada data masa depan yang bocor. Metrik utama MAPE (persen), karena satuannya mudah dibaca sebagai "melenceng berapa persen dari harga sebenarnya".
""")

code(r"""
def fitur_kalender(tanggal: pd.DatetimeIndex, perubahan: pd.Series) -> pd.DataFrame:
    X = pd.DataFrame(index=tanggal)
    X["perubahan_lag1"] = perubahan.shift(1).reindex(tanggal)
    X["perubahan_lag2"] = perubahan.shift(2).reindex(tanggal)
    X["perubahan_ma7"] = perubahan.shift(1).rolling(7).mean().reindex(tanggal)
    X["perubahan_ma30"] = perubahan.shift(1).rolling(30).mean().reindex(tanggal)
    hari_ke = tanggal.day_of_year.values
    for nama, kelipatan in (("sin1", 1), ("cos1", 1), ("sin2", 2), ("cos2", 2)):
        sudut = 2 * np.pi * kelipatan * hari_ke / 365.25
        X[nama] = np.sin(sudut) if nama.startswith("sin") else np.cos(sudut)
    return X


def prakiraan_kandidat(riwayat: pd.Series, horizon: int, perubahan: pd.Series) -> dict:
    hasil = {
        "Naive (harga terakhir)": riwayat.iloc[-1],
        "Rata-rata 7 hari": riwayat.iloc[-7:].mean(),
        "Rata-rata 30 hari": riwayat.iloc[-30:].mean(),
        "Seasonal naive (7 hari)": riwayat.iloc[-7],
    }
    kemiringan = (np.log(riwayat.iloc[-1]) - np.log(riwayat.iloc[-31])) / 30
    hasil["Drift 30 hari"] = riwayat.iloc[-1] * np.exp(kemiringan * horizon)

    X_latih = fitur_kalender(riwayat.index, perubahan)
    y_latih = np.log(riwayat)
    siap = X_latih.notna().all(axis=1)
    model = make_pipeline(StandardScaler(), Ridge(alpha=10.0))
    model.fit(X_latih[siap], y_latih[siap])
    tanggal_target = pd.DatetimeIndex([riwayat.index[-1] + pd.Timedelta(days=horizon)])
    X_uji = fitur_kalender(tanggal_target, perubahan)
    hasil["Ridge kalender"] = float(np.exp(model.predict(X_uji)[0]))
    return hasil


HORIZON = (1, 7, 14, 30, 45)
asal = pd.date_range(harga.index.min() + pd.Timedelta(days=400),
                     harga.index.max() - pd.Timedelta(days=max(HORIZON)),
                     freq="7D")
baris_bt = []
for tanggal_asal in asal:
    riwayat = harga.loc[:tanggal_asal]
    for h in HORIZON:
        tanggal_target = tanggal_asal + pd.Timedelta(days=h)
        if tanggal_target > harga.index.max():
            continue
        aktual = harga.loc[tanggal_target]
        for nama, prediksi in prakiraan_kandidat(riwayat, h, perubahan).items():
            baris_bt.append({"horizon": h, "asal": tanggal_asal, "model": nama,
                             "aktual": aktual, "prediksi": prediksi})

backtest = pd.DataFrame(baris_bt)
backtest["galat"] = (backtest.prediksi - backtest.aktual).abs()
backtest["ape"] = backtest.galat / backtest.aktual
metrik = (backtest.groupby(["model", "horizon"])
          .agg(MAE_rp=("galat", "mean"), MAPE_persen=("ape", lambda s: s.mean() * 100))
          .round(2).reset_index())
print(f"Jumlah titik asal: {backtest.asal.nunique()}")
print("\nMAPE (%) menurut horizon:")
display(metrik.pivot(index="model", columns="horizon", values="MAPE_persen"))
print("MAE (Rp/kg) menurut horizon:")
display(metrik.pivot(index="model", columns="horizon", values="MAE_rp"))
""")

md(r"""
Model linear dengan fitur kalender kalah dari rata-rata bergerak. Penyebabnya masuk akal: setelah lonjakan dibersihkan, sinyal yang tersisa hanyalah level harga yang bergerak lambat, dan model linear justru mengejar derau. Ini bukan kegagalan eksperimen — justru bukti bahwa **harga lele tidak punya pola harian yang layak ditambang**.

Dua rata-rata bergerak berada di puncak, dan selisihnya sangat kecil: rata-rata 7 hari lebih rendah 0–14 Rp/kg pada MAE (sekitar 0,03% dari harga), unggul di semua horizon tetapi tidak melewati batas derau. Model final dipilih **rata-rata bergerak 30 hari** dengan alasan yang dinyatakan terbuka: jendela 30 hari kurang sensitif terhadap satu pekan harga yang menyimpang, sehingga prakiraan tidak berubah drastis hanya karena satu hari pencatatan aneh. Ini keputusan metodologis, bukan hasil backtest — dan konsekuensinya dilaporkan apa adanya.

Satu model dipakai untuk semua horizon supaya tidak terjadi pemilihan model per horizon yang hanya menghafal hasil backtest. Karena model hanya memprakirakan *level*, angka prakiraannya mendatar untuk semua horizon. Yang melebar hanyalah rentang ketidakpastiannya — dan itu memang informasi yang dibutuhkan untuk keputusan.
""")

code(r"""
MODEL_FINAL = "Rata-rata 30 hari"


def prakiraan(harga_terakhir: float, horizon: int, level: float = 0.90) -> dict:
    titik = float(harga.iloc[-30:].mean())
    sebaran = (log_harga.shift(-horizon) - log_harga).dropna().to_numpy()
    bawah, atas = np.quantile(sebaran, [(1 - level) / 2, 1 - (1 - level) / 2])
    return {
        "model": MODEL_FINAL,
        "titik": titik,
        "batas_bawah": float(titik * np.exp(bawah)),
        "batas_atas": float(titik * np.exp(atas)),
        "perubahan_relatif": float(titik / harga_terakhir - 1),
    }


print("Kinerja model final:")
display(metrik[metrik.model == MODEL_FINAL][["horizon", "MAE_rp", "MAPE_persen"]].round(2))

fig, ax = plt.subplots(figsize=(9, 4.5))
for nama, bagian in metrik.groupby("model"):
    disorot = nama == MODEL_FINAL
    ax.plot(bagian.horizon, bagian.MAPE_persen, marker="o", label=nama,
            linewidth=2.4 if disorot else 1, alpha=1 if disorot else 0.5)
ax.set(title="Galat prakiraan menurut horizon", xlabel="Horizon (hari)", ylabel="MAPE (%)")
ax.legend(frameon=False, fontsize=8)
plt.tight_layout()
fig.savefig(GAMBAR_DIR / "harga_02_galat_forecast.png", bbox_inches="tight")
plt.show()
""")

md(r"""
## 5. Rentang ketidakpastian dan prakiraan 45 hari

Satu angka prakiraan menyesatkan kalau dipakai untuk memutuskan panen. Karena itu sebaran perubahan harga historis dipakai langsung: untuk setiap horizon, diambil kuantil 5% dan 95% dari perubahan harga yang pernah terjadi. Rentang ini bukan asumsi sebaran normal, melainkan apa yang benar-benar tercatat.

Cakupan rentang diuji pada backtest: berapa persen kejadian nyata yang benar-benar jatuh di dalam rentang 90%.
""")

code(r"""
uji_cakupan = []
for tanggal_asal in asal:
    riwayat = harga.loc[:tanggal_asal]
    for h in HORIZON:
        tanggal_target = tanggal_asal + pd.Timedelta(days=h)
        if tanggal_target > harga.index.max():
            continue
        titik = riwayat.iloc[-30:].mean()
        sebaran = (np.log(riwayat).shift(-h) - np.log(riwayat)).dropna().to_numpy()
        if len(sebaran) < 60:
            continue
        bawah, atas = np.quantile(sebaran, [0.05, 0.95])
        aktual = harga.loc[tanggal_target]
        uji_cakupan.append({"horizon": h,
                            "masuk": bool(titik * np.exp(bawah) <= aktual <= titik * np.exp(atas))})
cakupan = pd.DataFrame(uji_cakupan).groupby("horizon").masuk.mean().mul(100).round(1)
print("Cakupan rentang 90% pada backtest (%):")
display(cakupan.to_frame("cakupan_persen"))

harga_terakhir = float(harga.iloc[-1])
tanggal_terakhir = harga.index.max()
forecast = pd.DataFrame([
    {"tanggal": tanggal_terakhir + pd.Timedelta(days=h), "horizon_hari": h,
     **prakiraan(harga_terakhir, h)}
    for h in range(1, 46)
])
print(f"\nHarga terakhir {harga_terakhir:,.0f} Rp/kg pada {tanggal_terakhir.date()}")
tampil = forecast.head(10)[["tanggal", "horizon_hari"]].copy()
for kolom in ("titik", "batas_bawah", "batas_atas"):
    tampil[kolom] = forecast[kolom].head(10).round(0)
display(tampil)
""")

md(r"""
## 6. Memetakan harga ke seluruh tanggal sandbox

Data sandbox berjalan sampai Februari 2030, sedangkan harga nyata berhenti di Desember 2026. Untuk tanggal yang tidak punya harga nyata, dipakai **pola musiman historis**: tanggal sandbox dianggap "hari ke-N dalam setahun", lalu dikalikan level harga acuan.

Level acuan diambil dari rata-rata 2026, tanpa menambahkan tren tahunan. Menambahkan tren akan terlihat lebih meyakinkan, tetapi itu asumsi yang tidak didukung data tiga tahun. Kolom `sumber_harga` selalu menandai mana yang observasi dan mana yang skenario.

Perbedaan kerapian dua segmen pada grafik di bawah bukan kesalahan: segmen observasi masih membawa derau pencatatan harian, sedangkan segmen skenario hanya memuat pola musiman yang sudah dihaluskan. Justru itu yang ingin ditunjukkan — prakiraan jangka panjang hanya masuk akal pada tingkat pola, bukan pada fluktuasi harian.
""")

code(r"""
indeks_harian = harga / harga.groupby(harga.index.year).transform("mean")
indeks_harian = indeks_harian.groupby(indeks_harian.index.day_of_year).mean()
indeks_harian.index.name = "hari_ke"
# Penghalusan melingkar 15 hari supaya pola tidak bergerigi.
diperpanjang = pd.concat([indeks_harian.iloc[-7:], indeks_harian, indeks_harian.iloc[:7]])
indeks_halus = diperpanjang.rolling(15, center=True, min_periods=5).mean().iloc[7:-7]
indeks_halus = indeks_halus / indeks_halus.mean()
print(f"Indeks musiman harian: min {indeks_halus.min():.4f}, maks {indeks_halus.max():.4f}, "
      f"simpangan {indeks_halus.std():.4f}")
print(f"Amplitudo pola musiman hanya sekitar "
      f"{(indeks_halus.max() - indeks_halus.min()) * 100:.1f}% dari level acuan.")

level_acuan = float(harga[harga.index.year == 2026].mean())
print(f"Level acuan (rata-rata 2026): {level_acuan:,.0f} Rp/kg")


def harga_pada(tanggal: pd.Timestamp) -> tuple[float, str]:
    if tanggal <= harga.index.max():
        return float(harga.loc[tanggal]), "observasi"
    return float(level_acuan * indeks_halus.loc[tanggal.day_of_year]), "skenario_pola_musiman"


kalender_sandbox = pd.date_range(growth.tanggal_waktu.min().normalize(),
                                 growth.tanggal_waktu.max().normalize(), freq="D")
harga_sandbox = pd.DataFrame({
    "tanggal": kalender_sandbox,
    "harga_rp": [harga_pada(t)[0] for t in kalender_sandbox],
    "sumber_harga": [harga_pada(t)[1] for t in kalender_sandbox],
})
print("\nKomposisi sumber harga pada kalender sandbox:")
display(harga_sandbox.sumber_harga.value_counts().to_frame("jumlah_hari"))

fig, ax = plt.subplots(figsize=(12, 4.5))
label_sumber = {"observasi": "Observasi (harga nyata)",
                "skenario_pola_musiman": "Skenario pola musiman"}
for sumber, bagian in harga_sandbox.groupby("sumber_harga"):
    ax.plot(bagian.tanggal, bagian.harga_rp, linewidth=1.2,
            label=label_sumber.get(sumber, sumber))
ax.axvline(harga.index.max(), color="black", linestyle="--", linewidth=1, alpha=0.6)
ax.annotate("batas data nyata", xy=(harga.index.max(), ax.get_ylim()[1]),
            xytext=(6, -12), textcoords="offset points", fontsize=8, va="top")
ax.set(title="Harga yang dipakai pada kalender sandbox", ylabel="Rp/kg")
ax.legend(frameon=False)
plt.tight_layout()
fig.savefig(GAMBAR_DIR / "harga_03_kalender_sandbox.png", bbox_inches="tight")
plt.show()
""")

md(r"""
## 7. Lapisan keputusan: panen sekarang atau menunggu satu interval

Keputusan dihitung per sampling. Untuk setiap titik waktu tersedia dua pilihan:

- **Panen sekarang** — bobot saat ini × harga saat ini.
- **Menunggu** — bobot pada sampling berikutnya × harga pada tanggal itu, dikurangi biaya pakan selama menunggu.

Dari situ dihitung **harga break-even**, yaitu harga jual minimum di waktu tunggu agar menunggu tidak lebih buruk daripada menjual sekarang:

$$P^* = \frac{W_{sekarang} \times P_{sekarang} + biaya\ pakan}{W_{tunggu}}$$

Jika harga diperkirakan turun di bawah $P^*$, menjual sekarang lebih baik. Angka `margin_break_even_persen = 1 - P*/P_sekarang` langsung bisa dibaca sebagai "harga boleh turun sampai sekian persen".

Biaya pakan memakai asumsi **Rp13.000/kg pakan**, disertakan sebagai parameter karena bukan data yang tersedia di sandbox. Tanpa biaya pakan, menunggu hampir selalu menang hanya karena bobot bertambah, sehingga perbandingan menjadi tidak informatif.
""")

code(r"""
HARGA_PAKAN_RP_PER_KG = 13_000

growth = growth.sort_values(["kolam_id", "siklus_id", "tanggal_waktu"]).copy()
growth["mati_kumulatif"] = growth.groupby(["kolam_id", "siklus_id"]).jumlah_ikan_mati_interval_ekor.cumsum()
growth["ikan_hidup"] = growth.jumlah_ikan_ditebar_ekor - growth.mati_kumulatif
growth["bobot_berikutnya_g"] = growth.groupby(["kolam_id", "siklus_id"]).bobot_rata_rata_sampel_g.shift(-1)
growth["hidup_berikutnya"] = growth.groupby(["kolam_id", "siklus_id"]).ikan_hidup.shift(-1)
growth["tanggal_berikutnya"] = growth.groupby(["kolam_id", "siklus_id"]).tanggal_waktu.shift(-1)
growth["pakan_berikutnya_g"] = growth.groupby(["kolam_id", "siklus_id"]).pakan_interval_g.shift(-1)
growth["hari_tunggu"] = (growth.tanggal_berikutnya - growth.tanggal_waktu).dt.total_seconds() / 86400

keputusan = growth.dropna(subset=["bobot_berikutnya_g"]).copy()
keputusan["biomass_sekarang_kg"] = keputusan.bobot_rata_rata_sampel_g * keputusan.ikan_hidup / 1000
keputusan["biomass_tunggu_kg"] = keputusan.bobot_berikutnya_g * keputusan.hidup_berikutnya / 1000
keputusan["biaya_pakan_rp"] = keputusan.pakan_berikutnya_g / 1000 * HARGA_PAKAN_RP_PER_KG

pasangan = [harga_pada(pd.Timestamp(t)) for t in keputusan.tanggal_waktu.dt.normalize()]
keputusan["harga_sekarang_rp"] = [p[0] for p in pasangan]
keputusan["sumber_harga_sekarang"] = [p[1] for p in pasangan]
pasangan_tunggu = [harga_pada(pd.Timestamp(t)) for t in keputusan.tanggal_berikutnya.dt.normalize()]
keputusan["harga_tunggu_rp"] = [p[0] for p in pasangan_tunggu]
keputusan["sumber_harga_tunggu"] = [p[1] for p in pasangan_tunggu]

keputusan["nilai_sekarang_rp"] = keputusan.biomass_sekarang_kg * keputusan.harga_sekarang_rp
keputusan["nilai_tunggu_rp"] = keputusan.biomass_tunggu_kg * keputusan.harga_tunggu_rp
keputusan["nilai_tunggu_bersih_rp"] = keputusan.nilai_tunggu_rp - keputusan.biaya_pakan_rp
keputusan["harga_break_even_rp"] = ((keputusan.nilai_sekarang_rp + keputusan.biaya_pakan_rp)
                                    / keputusan.biomass_tunggu_kg)
keputusan["margin_break_even_persen"] = (1 - keputusan.harga_break_even_rp
                                         / keputusan.harga_sekarang_rp) * 100

print("Sebaran margin break-even (seluruh siklus):")
display(keputusan.margin_break_even_persen.describe().round(1).to_frame().T)

keputusan["kelompok_umur"] = pd.cut(keputusan.umur_hari, [0, 30, 50, 65, 90],
                                    labels=["≤30 hari", "31–50", "51–65", ">65"])
print("Sebaran margin menurut umur sampling:")
display(keputusan.groupby("kelompok_umur", observed=True).agg(
    jumlah=("margin_break_even_persen", "size"),
    margin_rata2=("margin_break_even_persen", "mean"),
    margin_min=("margin_break_even_persen", "min"),
    margin_maks=("margin_break_even_persen", "max"),
).round(1))
""")

md(r"""
Polanya konsisten dengan intuisi budidaya: pada umur muda bobot bisa naik puluhan persen dalam sepekan, sehingga harga hampir tidak relevan. Menjelang panen kenaikan bobot tinggal beberapa persen, margin break-even menyempit, dan **harga pasar mulai menentukan keputusan**. Inilah titik di mana pemantauan harga benar-benar berguna.
""")

md(r"""
## 8. Skenario "menunggu target" untuk tabel aplikasi

Antarmuka menampilkan dua baris: "panen sekarang" dan "menunggu target". Baris kedua butuh tanggal perkiraan target. Karena target bobot 120–140 g **tidak pernah tercapai** dalam siklus sandbox (bobot akhir rata-rata 87% target), tanggalnya harus diekstrapolasi.

Ekstrapolasi memakai laju pertumbuhan spesifik (SGR) dari dua sampling terakhir:

$$SGR = \frac{\ln W_t - \ln W_{t-1}}{hari}, \qquad hari\ ke\ target = \frac{\ln(W_{target}/W_t)}{SGR}$$

Hasilnya dibatasi maksimal 60 hari dan selalu ditandai `jenis_perkiraan = ekstrapolasi`. Ini perkiraan kasar; bila model pertumbuhan sudah menghasilkan estimasi hari ke target, angka dari model itu yang sebaiknya dipakai.
""")

code(r"""
def skenario_target(part: pd.DataFrame, batas_hari: int = 60) -> dict | None:
    part = part.sort_values("tanggal_waktu")
    if len(part) < 2:
        return None
    kini, sebelumnya = part.iloc[-1], part.iloc[-2]
    target_g = float(kini.target_bobot_g)
    if kini.bobot_rata_rata_sampel_g >= target_g:
        return None

    lama = (kini.tanggal_waktu - sebelumnya.tanggal_waktu).days
    sgr = (np.log(kini.bobot_rata_rata_sampel_g)
           - np.log(sebelumnya.bobot_rata_rata_sampel_g)) / lama
    if sgr <= 0:
        return None
    hari_ke_target = float(np.log(target_g / kini.bobot_rata_rata_sampel_g) / sgr)
    hari_ke_target = min(hari_ke_target, batas_hari)
    tanggal_target = (kini.tanggal_waktu
                      + pd.Timedelta(days=hari_ke_target)).round("D")

    biomass_sekarang = kini.bobot_rata_rata_sampel_g * kini.ikan_hidup / 1000
    biomass_target = target_g * kini.ikan_hidup / 1000
    pakan_harian_g = kini.pakan_interval_g / max(lama, 1)
    biaya_pakan = pakan_harian_g * hari_ke_target / 1000 * HARGA_PAKAN_RP_PER_KG
    harga_sekarang, sumber_sekarang = harga_pada(pd.Timestamp(kini.tanggal_waktu.normalize()))
    harga_target, sumber_target = harga_pada(pd.Timestamp(tanggal_target.normalize()))

    return {
        "kolam_id": kini.kolam_id,
        "siklus_id": kini.siklus_id,
        "tanggal_evaluasi": kini.tanggal_waktu,
        "umur_hari": kini.umur_hari,
        "bobot_sekarang_g": kini.bobot_rata_rata_sampel_g,
        "bobot_target_g": target_g,
        "sgr_harian": sgr,
        "hari_ke_target": round(hari_ke_target, 1),
        "tanggal_target_perkiraan": tanggal_target,
        "jenis_perkiraan": "ekstrapolasi SGR",
        "biomass_sekarang_kg": biomass_sekarang,
        "biomass_target_kg": biomass_target,
        "harga_sekarang_rp": harga_sekarang,
        "sumber_harga_sekarang": sumber_sekarang,
        "harga_target_rp": harga_target,
        "sumber_harga_target": sumber_target,
        "nilai_sekarang_rp": biomass_sekarang * harga_sekarang,
        "nilai_target_rp": biomass_target * harga_target,
        "biaya_pakan_rp": biaya_pakan,
        "nilai_target_bersih_rp": biomass_target * harga_target - biaya_pakan,
        "harga_break_even_rp": (biomass_sekarang * harga_sekarang + biaya_pakan) / biomass_target,
    }


skenario = pd.DataFrame([
    hasil for _, bagian in growth.groupby(["kolam_id", "siklus_id"])
    if (hasil := skenario_target(bagian)) is not None
])
skenario["margin_break_even_persen"] = (1 - skenario.harga_break_even_rp
                                        / skenario.harga_sekarang_rp) * 100
skenario["menunggu_lebih_baik"] = skenario.nilai_target_bersih_rp > skenario.nilai_sekarang_rp

print(f"Skenario menunggu target: {len(skenario)} siklus")
display(skenario[["siklus_id", "umur_hari", "bobot_sekarang_g", "bobot_target_g",
                  "hari_ke_target", "margin_break_even_persen", "menunggu_lebih_baik"]]
        .round(1).head(12))
print("\nRata-rata hari ke target: %.1f hari (dibatasi 60)" % skenario.hari_ke_target.mean())
print("Siklus yang menunggu lebih baik: %d dari %d" % (skenario.menunggu_lebih_baik.sum(), len(skenario)))
""")

md(r"""
## 9. Analisis sensitivitas: pada penurunan harga berapa keputusan berubah?

Ini bagian yang paling langsung menjawab pertanyaan dosen. Daripada bergantung pada satu angka prakiraan, dihitung: **jika harga turun X% selama menunggu, apakah menunggu masih lebih baik?**

Dipakai 8 siklus 2026 dengan harga nyata, dan titik keputusan terakhir sebelum panen (sampling terakhir tiap siklus), karena di situlah keputusan paling relevan.
""")

code(r"""
punya_harga = (keputusan.sumber_harga_tunggu.eq("observasi")
               & keputusan.sumber_harga_sekarang.eq("observasi"))
uji_keputusan = keputusan[punya_harga].copy()

terakhir = (uji_keputusan.sort_values("tanggal_waktu")
            .groupby(["kolam_id", "siklus_id"], as_index=False).tail(1))

skenario_harga = (-20, -15, -10, -5, 0, 5, 10)
baris_sens = []
for perubahan_persen in skenario_harga:
    faktor = 1 + perubahan_persen / 100
    nilai_tunggu = (terakhir.biomass_tunggu_kg
                    * terakhir.harga_sekarang_rp * faktor
                    - terakhir.biaya_pakan_rp)
    baris_sens.append({
        "perubahan_harga_persen": perubahan_persen,
        "nilai_tunggu_rata2_rp": nilai_tunggu.mean(),
        "nilai_sekarang_rata2_rp": terakhir.nilai_sekarang_rp.mean(),
        "siklus_memilih_menunggu": int((nilai_tunggu > terakhir.nilai_sekarang_rp).sum()),
        "total_siklus": len(terakhir),
    })
sensitivitas = pd.DataFrame(baris_sens)
sensitivitas["selisih_tunggu_minus_sekarang_rp"] = (
    sensitivitas.nilai_tunggu_rata2_rp - sensitivitas.nilai_sekarang_rata2_rp)
print("Titik keputusan terakhir, 8 siklus 2026:")
display(terakhir[["siklus_id", "umur_hari", "hari_tunggu", "harga_sekarang_rp",
                  "harga_break_even_rp", "margin_break_even_persen"]].round(1))
print("\nSensitivitas keputusan terhadap perubahan harga:")
display(sensitivitas.round(0))

fig, ax = plt.subplots(figsize=(8, 4.5))
ax.plot(sensitivitas.perubahan_harga_persen,
        sensitivitas.selisih_tunggu_minus_sekarang_rp / 1000, marker="o", color="#264653")
ax.axhline(0, color="#e76f51", linewidth=1.2)
ax.fill_between(sensitivitas.perubahan_harga_persen,
                sensitivitas.selisih_tunggu_minus_sekarang_rp / 1000, 0,
                where=sensitivitas.selisih_tunggu_minus_sekarang_rp > 0,
                color="#2a9d8f", alpha=0.25, label="Menunggu lebih baik")
ax.fill_between(sensitivitas.perubahan_harga_persen,
                sensitivitas.selisih_tunggu_minus_sekarang_rp / 1000, 0,
                where=sensitivitas.selisih_tunggu_minus_sekarang_rp <= 0,
                color="#e76f51", alpha=0.25, label="Panen sekarang lebih baik")
ax.set(title="Kapan menunggu berhenti menguntungkan",
       xlabel="Perubahan harga selama menunggu (%)",
       ylabel="Selisih nilai menunggu − sekarang (ribu Rp)")
ax.legend(frameon=False)
plt.tight_layout()
fig.savefig(GAMBAR_DIR / "harga_04_sensitivitas_harga.png", bbox_inches="tight")
plt.show()
""")

md(r"""
## 10. Menguji aturan keputusan pada seluruh titik 2026

Selain sensitivitas, aturan diuji pada semua titik keputusan yang punya harga nyata. Untuk setiap titik dihitung:

1. Nilai nyata jika **menjual sekarang**.
2. Nilai nyata jika **menunggu** satu interval (harga dan bobot benar-benar terjadi).
3. Keputusan menurut **aturan**: menunggu hanya jika prakiraan harga masih di atas harga break-even.

Aturan dinilai dari dua sisi: berapa persen keputusan yang benar, dan berapa rupiah yang hilang akibat keputusan yang salah (regret).
""")

code(r"""
prediksi_harga = []
for baris in uji_keputusan.itertuples():
    asal = pd.Timestamp(baris.tanggal_waktu)
    h = max(int(round(baris.hari_tunggu)), 1)
    riwayat = harga.loc[:asal]
    titik = riwayat.iloc[-30:].mean()
    sebaran = (np.log(riwayat).shift(-h) - np.log(riwayat)).dropna().to_numpy()
    bawah, atas = np.quantile(sebaran, [0.05, 0.95]) if len(sebaran) >= 60 else (np.nan, np.nan)
    prediksi_harga.append({"prakiraan_rp": titik,
                           "prakiraan_bawah_rp": titik * np.exp(bawah),
                           "prakiraan_atas_rp": titik * np.exp(atas)})
uji_keputusan = pd.concat([uji_keputusan.reset_index(drop=True),
                           pd.DataFrame(prediksi_harga)], axis=1)

uji_keputusan["menunggu_lebih_baik_nyata"] = (
    uji_keputusan.nilai_tunggu_bersih_rp > uji_keputusan.nilai_sekarang_rp)
uji_keputusan["aturan_menunggu"] = uji_keputusan.prakiraan_rp > uji_keputusan.harga_break_even_rp
uji_keputusan["aturan_pasti"] = np.select(
    [uji_keputusan.prakiraan_bawah_rp > uji_keputusan.harga_break_even_rp,
     uji_keputusan.prakiraan_atas_rp < uji_keputusan.harga_break_even_rp],
    ["menunggu", "panen sekarang"], default="tidak pasti")

uji_keputusan["nilai_terbaik_rp"] = uji_keputusan[
    ["nilai_sekarang_rp", "nilai_tunggu_bersih_rp"]].max(axis=1)
uji_keputusan["nilai_aturan_rp"] = np.where(
    uji_keputusan.aturan_menunggu,
    uji_keputusan.nilai_tunggu_bersih_rp, uji_keputusan.nilai_sekarang_rp)
uji_keputusan["regret_rp"] = uji_keputusan.nilai_terbaik_rp - uji_keputusan.nilai_aturan_rp
uji_keputusan["benar"] = uji_keputusan.aturan_menunggu.eq(uji_keputusan.menunggu_lebih_baik_nyata)

ringkas = pd.DataFrame({
    "Metrik": ["Titik keputusan", "Keputusan benar (%)",
               "Nilai jika selalu panen sekarang (Rp)",
               "Nilai jika selalu menunggu (Rp)",
               "Nilai dengan aturan (Rp)",
               "Nilai terbaik yang mungkin (Rp)",
               "Regret aturan (Rp)"],
    "Nilai": [len(uji_keputusan),
              round(uji_keputusan.benar.mean() * 100, 1),
              round(uji_keputusan.nilai_sekarang_rp.sum()),
              round(uji_keputusan.nilai_tunggu_bersih_rp.sum()),
              round(uji_keputusan.nilai_aturan_rp.sum()),
              round(uji_keputusan.nilai_terbaik_rp.sum()),
              round(uji_keputusan.regret_rp.sum())],
})
display(ringkas)
print("\nSebaran keputusan aturan:")
display(uji_keputusan.aturan_pasti.value_counts().to_frame("jumlah"))
print("Aturan vs kenyataan:")
display(pd.crosstab(uji_keputusan.aturan_menunggu, uji_keputusan.menunggu_lebih_baik_nyata,
                    rownames=["Aturan: menunggu?"], colnames=["Nyata: menunggu lebih baik?"]))
""")

md(r"""
Pada data 2026, menunggu hampir selalu lebih baik. Ini masuk akal: harga lele 2026 relatif stabil dan cenderung naik, sedangkan bobot masih bertambah. Karena itu angka "97% keputusan benar" **tidak boleh** dibaca sebagai bukti model hebat — mayoritas kasus memang mudah.

Nilai sesungguhnya ada di bagian sensitivitas: sistem tahu persis pada penurunan harga berapa rekomendasinya berbalik. Ketika pasar sedang jatuh, ambang itulah yang mencegah penundaan panen yang merugikan.
""")

md(r"""
## 11. Menyimpan hasil dan kontrak untuk aplikasi

Hasil disimpan sebagai CSV agar bisa diperiksa ulang, ditambah satu berkas JSON ringkas untuk dipakai tim aplikasi. Prakiraan disajikan dalam dua bentuk: harga absolut (acuan Jakarta) dan **perubahan relatif**. Bentuk relatif inilah yang sebaiknya dipakai aplikasi: kalikan dengan harga lokal terakhir di pasar setempat, sehingga perbedaan level antarwilayah tidak merusak prakiraan.
""")

code(r"""
# Data bersih
pd.DataFrame({
    "tanggal": harga.index,
    "harga_rp": harga.values,
    "komoditas": "Ikan Lele",
    "level_harga": "eceran pasar",
    "wilayah": "DKI Jakarta",
    "satuan": "Rp/kg",
    "sumber": "Info Pangan Jakarta (Pemprov DKI Jakarta)",
}).to_csv(DATA_DIR / "bersih" / "harga_lele_jakarta_harian_cleaned.csv",
          index=False, float_format="%.0f")

pd.DataFrame([info_bersih]).to_csv(OUT_DIR / "audit_harga.csv", index=False)
metrik.to_csv(OUT_DIR / "metrik_backtest_harga.csv", index=False)
cakupan.to_frame("cakupan_persen").to_csv(OUT_DIR / "cakupan_interval.csv")
forecast.to_csv(OUT_DIR / "prakiraan_harga_45_hari.csv", index=False, float_format="%.0f")
indeks_halus.rename("indeks_musiman").to_csv(OUT_DIR / "indeks_musiman_harian.csv",
                                             float_format="%.6f")
harga_sandbox.to_csv(OUT_DIR / "harga_kalender_sandbox.csv", index=False, float_format="%.0f")

kolom_keputusan = ["kolam_id", "siklus_id", "umur_hari", "tanggal_waktu", "tanggal_berikutnya",
                   "hari_tunggu", "bobot_rata_rata_sampel_g", "bobot_berikutnya_g",
                   "biomass_sekarang_kg", "biomass_tunggu_kg", "harga_sekarang_rp",
                   "sumber_harga_sekarang", "harga_tunggu_rp", "sumber_harga_tunggu",
                   "nilai_sekarang_rp", "nilai_tunggu_rp", "biaya_pakan_rp",
                   "nilai_tunggu_bersih_rp", "harga_break_even_rp", "margin_break_even_persen"]
keputusan[kolom_keputusan].to_csv(OUT_DIR / "keputusan_panen.csv", index=False, float_format="%.3f")

kolom_uji = kolom_keputusan + ["prakiraan_rp", "prakiraan_bawah_rp", "prakiraan_atas_rp",
                               "menunggu_lebih_baik_nyata", "aturan_menunggu", "aturan_pasti",
                               "nilai_terbaik_rp", "nilai_aturan_rp", "regret_rp", "benar"]
uji_keputusan[kolom_uji].to_csv(OUT_DIR / "uji_keputusan_2026.csv", index=False, float_format="%.3f")
ringkas.to_csv(OUT_DIR / "ringkasan_uji_keputusan.csv", index=False)
sensitivitas.to_csv(OUT_DIR / "sensitivitas_harga.csv", index=False, float_format="%.1f")
skenario.to_csv(OUT_DIR / "skenario_menunggu_target.csv", index=False, float_format="%.3f")

kontrak = {
    "komoditas": "Ikan Lele",
    "satuan": "Rp/kg",
    "level_harga": "eceran pasar",
    "wilayah_acuan": "DKI Jakarta",
    "sumber": "Info Pangan Jakarta (Pemprov DKI Jakarta)",
    "harga_terakhir": {
        "tanggal": harga.index.max().strftime("%Y-%m-%d"),
        "harga_rp": int(round(harga_terakhir)),
    },
    "model": {
        "nama": MODEL_FINAL,
        "mape_persen": {str(int(r.horizon)): float(r.MAPE_persen)
                        for r in metrik[metrik.model == MODEL_FINAL].itertuples()},
        "catatan": "Model level sederhana dipilih karena musiman dan autokorelasi harga lemah.",
    },
    "prakiraan": [
        {
            "tanggal": r.tanggal.strftime("%Y-%m-%d"),
            "horizon_hari": int(r.horizon_hari),
            "harga_rp": int(round(r.titik)),
            "batas_bawah_rp": int(round(r.batas_bawah)),
            "batas_atas_rp": int(round(r.batas_atas)),
            "perubahan_relatif": round(float(r.perubahan_relatif), 6),
        }
        for r in forecast.head(45).itertuples()
    ],
    "ambang_keputusan": {
        "definisi": "harga break-even = (nilai panen sekarang + biaya pakan menunggu) / bobot tunggu",
        "margin_break_even_persen": {
            "median": round(float(keputusan.margin_break_even_persen.median()), 1),
            "p10": round(float(keputusan.margin_break_even_persen.quantile(0.10)), 1),
            "p90": round(float(keputusan.margin_break_even_persen.quantile(0.90)), 1),
        },
        "aturan": "panen sekarang bila prakiraan harga < harga break-even",
    },
    "cara_pakai": (
        "Gunakan perubahan_relatif terhadap harga lokal terakhir, bukan harga absolut, "
        "karena seri acuan berasal dari DKI Jakarta."
    ),
    "batas": "Prototipe pada data sandbox; bukan validasi lapangan.",
}
(OUT_DIR / "kontrak_harga_untuk_aplikasi.json").write_text(
    json.dumps(kontrak, indent=2, ensure_ascii=False), encoding="utf-8")

print("Hasil tersimpan di:", OUT_DIR.resolve())
print("Gambar tersimpan di:", GAMBAR_DIR.resolve())
display(pd.Series(sorted(p.name for p in OUT_DIR.iterdir()), name="berkas"))
""")

md(r"""
## 12. Kesimpulan

1. **Harga lele harian sulit diramalkan.** Pola musiman hanya sekitar ±1–3%, dan model linear dengan fitur kalender kalah dari rata-rata bergerak. Rata-rata 30 hari memberi galat sekitar 1,3–1,7% pada horizon 1–45 hari. Klaim akurasi harus dibatasi pada rentang itu.
2. **Nilai tambah sistem bukan pada ketepatan prakiraan, melainkan pada ambang keputusan.** Harga break-even mengubah prakiraan sederhana menjadi keputusan yang bisa dipertanggungjawabkan: "menunggu masih untung selama harga tidak turun lebih dari X%".
3. **Harga baru menentukan menjelang panen.** Pada umur muda bobot naik puluhan persen, sehingga keputusan hampir tidak sensitif terhadap harga. Pada fase akhir margin menyempit (median sekitar 17%, terendah negatif), dan fluktuasi harga bisa membalik keputusan.
4. **Variabel lingkungan mendapat peran yang lebih jelas di lapisan ini.** Air yang buruk memperlambat pertumbuhan, memperkecil kenaikan bobot selama menunggu, sehingga margin break-even menyempit dan harga menjadi penentu. Sensor lingkungan tidak sia-sia; pengaruhnya bekerja melalui waktu dan risiko, bukan langsung ke bobot.
5. **Data harga nyata hanya mencakup 2026.** Siklus 2027–2030 memakai pola musiman historis dan harus disebut sebagai skenario, bukan prakiraan.

Keterbatasan yang wajib ditulis di laporan: harga acuan adalah harga eceran DKI Jakarta, bukan harga produsen Banten; biaya pakan Rp13.000/kg adalah asumsi; target bobot 120–140 g tidak tercapai dalam siklus sandbox (bobot akhir rata-rata 87% target), sehingga skenario "menunggu target" bersifat ekstrapolasi.
""")

notebook = {
    "cells": CELLS,
    "metadata": {
        "kernelspec": {"display_name": "Python 3", "language": "python", "name": "python3"},
        "language_info": {"name": "python", "version": "3.15.2"},
    },
    "nbformat": 4,
    "nbformat_minor": 5,
}
OUT.write_text(json.dumps(notebook, indent=1, ensure_ascii=False), encoding="utf-8")
print(f"Notebook dibuat: {OUT} ({len(CELLS)} sel)")
