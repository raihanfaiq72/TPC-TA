#!/usr/bin/env python3
"""Ambil screenshot UI terbaru dari instance bersih (C07) dengan viewport desktop."""
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = "http://localhost:8012"
OUT = Path(__file__).parent / "screenshots"
OUT.mkdir(parents=True, exist_ok=True)
CHROME = "/Users/stev/Library/Caches/ms-playwright/chromium-1259/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing"

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=CHROME, headless=True)
    context = browser.new_context(viewport={"width": 1600, "height": 1000}, device_scale_factor=1)
    page = context.new_page()

    page.goto(f"{BASE}/login", wait_until="domcontentloaded")
    page.wait_for_selector("input[type=email]", timeout=15000)
    page.fill("input[type=email]", "test@example.com")
    page.fill("input[type=password]", "password")
    page.click("button[type=submit]")
    page.wait_for_url("**/dashboard", timeout=15000)
    page.wait_for_timeout(2500)

    page.screenshot(path=str(OUT / "4.3_dashboard.png"), full_page=True)

    page.goto(f"{BASE}/kolam", wait_until="domcontentloaded")
    page.wait_for_timeout(2000)
    page.screenshot(path=str(OUT / "4.4_daftar_kolam.png"), full_page=True)

    page.goto(f"{BASE}/pengaturan", wait_until="domcontentloaded")
    page.wait_for_timeout(1200)
    page.screenshot(path=str(OUT / "4.5_pengaturan.png"), full_page=True)

    page.goto(f"{BASE}/kolam/1", wait_until="domcontentloaded")
    page.wait_for_selector("text=Kolam C07", timeout=15000)
    page.wait_for_timeout(3500)
    page.screenshot(path=str(OUT / "detail_full.png"), full_page=True)

    # simpan posisi elemen untuk crop
    import json
    rects = page.evaluate("""() => {
      const out = {};
      for (const sel of ['.pond-detail-hero','.simulator-deck','.pool-map-card','.sensor-chart-section','.pond-calendar-section','.pond-cycles-section','.sampling-chart-section','.harvest-plan','.harvest-status-card','.harvest-growth-card','.harvest-lower-grid']) {
        const el = document.querySelector(sel); if (!el) continue;
        const r = el.getBoundingClientRect();
        out[sel] = {top: Math.round(r.top + window.scrollY), height: Math.round(r.height), left: Math.round(r.left), width: Math.round(r.width)};
      }
      out._meta = {scrollH: document.documentElement.scrollHeight, innerW: window.innerWidth, innerH: window.innerHeight};
      return out;
    }""")
    (OUT / "rects.json").write_text(json.dumps(rects, indent=2))
    print("done", rects.get("_meta"))
    browser.close()
