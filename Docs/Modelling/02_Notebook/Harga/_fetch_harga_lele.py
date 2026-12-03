"""Ambil seri harian harga ikan lele dari API publik Info Pangan Jakarta.

Sumber : https://infopangan.jakarta.go.id  (Pemprov DKI Jakarta)
Endpoint: /api2/v1/public/master-data/commodity/transaction/daily
Komoditas: Ikan Lele (commodityId=30), satuan Rp/kg, level harga eceran pasar.

Skrip ini hanya mengunduh dan menyimpan apa adanya (tanpa pembersihan).
Jalankan dari mana saja; path keluaran dihitung relatif terhadap file ini.
"""

from __future__ import annotations

import csv
import json
import urllib.parse
import urllib.request
from datetime import date, datetime
from pathlib import Path

API = "https://infopangan.jakarta.go.id/api2/v1/public/master-data/commodity/transaction/daily"
COMMODITY_ID = 30  # Ikan Lele
COMMODITY_NAME = "Ikan Lele"
REGION = "DKI Jakarta"
LEVEL = "eceran pasar"
UNIT = "Rp/kg"
START = date(2024, 1, 1)
END = date.today()

HERE = Path(__file__).resolve().parent
OUT_DIR = HERE.parent.parent / "01_Data" / "mentah"
OUT_DIR.mkdir(parents=True, exist_ok=True)
OUT_CSV = OUT_DIR / "harga_lele_jakarta_harian_raw.csv"
OUT_META = OUT_DIR / "harga_lele_jakarta_harian_raw_metadata.json"


def fetch(start: date, end: date) -> list[dict]:
    query = urllib.parse.urlencode(
        {
            "commodityId": COMMODITY_ID,
            "startDate": start.isoformat(),
            "endDate": end.isoformat(),
        }
    )
    request = urllib.request.Request(
        f"{API}?{query}",
        headers={
            "Accept": "application/json",
            "User-Agent": "Mozilla/5.0 (research; modelling TA)",
            "Referer": "https://infopangan.jakarta.go.id/",
        },
    )
    with urllib.request.urlopen(request, timeout=60) as response:
        payload = json.loads(response.read().decode("utf-8"))
    return payload["data"]["data"]


def main() -> None:
    rows = fetch(START, END)
    fetched_at = datetime.now().isoformat(timespec="seconds")

    with OUT_CSV.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.writer(handle)
        writer.writerow(
            [
                "tanggal",
                "komoditas",
                "level_harga",
                "wilayah",
                "satuan",
                "harga_rp",
                "sumber",
                "url_sumber",
                "tanggal_ambil",
            ]
        )
        for row in rows:
            writer.writerow(
                [
                    row["time"],
                    COMMODITY_NAME,
                    LEVEL,
                    REGION,
                    UNIT,
                    row["value"],
                    "Info Pangan Jakarta (Pemprov DKI Jakarta)",
                    API,
                    fetched_at,
                ]
            )

    metadata = {
        "komoditas": COMMODITY_NAME,
        "commodity_id": COMMODITY_ID,
        "wilayah": REGION,
        "level_harga": LEVEL,
        "satuan": UNIT,
        "sumber": "Info Pangan Jakarta (Pemprov DKI Jakarta)",
        "endpoint": API,
        "rentang_diminta": [START.isoformat(), END.isoformat()],
        "jumlah_baris": len(rows),
        "tanggal_pertama": rows[0]["time"] if rows else None,
        "tanggal_terakhir": rows[-1]["time"] if rows else None,
        "tanggal_ambil": fetched_at,
        "catatan": (
            "Harga eceran pasar tingkat provinsi DKI Jakarta. "
            "Bukan harga yang diterima pembudidaya dan bukan harga Banten."
        ),
    }
    OUT_META.write_text(json.dumps(metadata, indent=2, ensure_ascii=False), encoding="utf-8")

    print(f"Tersimpan: {OUT_CSV} ({len(rows)} baris)")
    print(f"Metadata : {OUT_META}")


if __name__ == "__main__":
    main()
