#!/usr/bin/env python3
"""Generate diagram revisi Proposal SmartAqua dari kondisi kode aktual.

Semua gambar dibuat sebagai SVG deterministik lalu dirender ke PNG dengan
rsvg-convert. Tidak memakai AI image generator agar teks/relasi akurat.
"""
from __future__ import annotations

import html
import json
import os
import subprocess
from pathlib import Path

OUT = Path(__file__).parent / "gambar_revisi"
OUT.mkdir(parents=True, exist_ok=True)

FONT = "Inter, Helvetica, Arial, sans-serif"
NAVY = "#14235c"
BLUE = "#2f4bb5"
BLUE_LIGHT = "#eef3fb"
BLUE_BORDER = "#b9c8e6"
TEAL = "#0f6b63"
TEAL_LIGHT = "#eaf6f3"
AMBER = "#9a5b08"
AMBER_LIGHT = "#fff7e8"
AMBER_BORDER = "#e7c27d"
RED = "#b42318"
RED_LIGHT = "#fef1ef"
GRAY = "#5b6b82"
GRID = "#d7e0ee"
TEXT = "#172033"
WHITE = "#ffffff"

DEFS = f"""
<defs>
  <marker id="arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="{NAVY}"/>
  </marker>
  <marker id="arrow-dash" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="{BLUE}"/>
  </marker>
  <marker id="arrow-gray" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="{GRAY}"/>
  </marker>
  <filter id="shadow" x="-10%" y="-10%" width="120%" height="125%">
    <feDropShadow dx="0" dy="3" stdDeviation="4" flood-color="#1b2b50" flood-opacity="0.10"/>
  </filter>
</defs>
"""


def esc(s: str) -> str:
    return html.escape(str(s), quote=True)


def svg(width: int, height: int, body: str) -> str:
    return f'''<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="{height}" viewBox="0 0 {width} {height}">
{DEFS}
<rect x="0" y="0" width="{width}" height="{height}" fill="{WHITE}"/>
<g font-family="{FONT}" fill="{TEXT}">
{body}
</g>
</svg>'''


def text(x, y, s, size=16, weight=400, fill=TEXT, anchor="start", italic=False, opacity=1.0):
    style = ' font-style="italic"' if italic else ""
    return (f'<text x="{x}" y="{y}" font-size="{size}" font-weight="{weight}" '
            f'fill="{fill}" text-anchor="{anchor}" opacity="{opacity}"{style}>{esc(s)}</text>')


def lines(x, cy, arr, size=15, weight=400, fill=TEXT, anchor="start", lh=None, italic=False):
    lh = lh or size + 6
    n = len(arr)
    first_y = cy - (n - 1) * lh / 2 + size * 0.34
    out = []
    for i, line in enumerate(arr):
        out.append(text(x, first_y + i * lh, line, size=size, weight=weight, fill=fill, anchor=anchor, italic=italic))
    return "".join(out)


def rect(x, y, w, h, fill=WHITE, stroke=GRID, rx=14, sw=1.5, dash=None, shadow=False, opacity=1.0):
    d = f' stroke-dasharray="{dash}"' if dash else ""
    f = ' filter="url(#shadow)"' if shadow else ""
    return (f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{rx}" fill="{fill}" '
            f'stroke="{stroke}" stroke-width="{sw}"{d} opacity="{opacity}"{f}/>')


def box(x, y, w, h, title=None, content=None, fill=WHITE, stroke=BLUE_BORDER, title_fill=None,
        title_size=17, size=14, rx=14, shadow=True, title_color=NAVY, align="center", bullet=None, lh=None, weight=500):
    out = [rect(x, y, w, h, fill=fill, stroke=stroke, rx=rx, shadow=shadow)]
    if title is not None:
        if title_fill:
            out.append(f'<path d="M {x+rx} {y} H {x+w-rx} Q {x+w} {y} {x+w} {y+rx} V {y+36} H {x} V {y+rx} Q {x} {y} {x+rx} {y} Z" fill="{title_fill}"/>')
        out.append(text(x + w / 2, y + 24, title, size=title_size, weight=700, fill=title_color, anchor="middle"))
        content_top = y + 40
    else:
        content_top = y + 12
    if content:
        if isinstance(content, str):
            content = [content]
        if bullet:
            yy = content_top + 8
            lh2 = lh or size + 8
            for line in content:
                out.append(f'<circle cx="{x+18}" cy="{yy+size*0.32}" r="2.8" fill="{BLUE}"/>')
                out.append(text(x + 30, yy + size * 0.35, line, size=size, fill=TEXT, weight=weight))
                yy += lh2
        else:
            if align == "center":
                out.append(lines(x + w / 2, (content_top + y + h) / 2 - 2, content, size=size, fill=TEXT, anchor="middle", lh=lh))
            else:
                out.append(lines(x + 18, (content_top + y + h) / 2 - 2, content, size=size, fill=TEXT, anchor="start", lh=lh))
    return "".join(out)


def arrow(points, color=NAVY, width=2.0, dashed=False, marker="arrow", start_marker=None, label=None, label_pos=None, label_size=13, label_bg=True):
    d = "M " + " L ".join(f"{x},{y}" for x, y in points)
    dash = ' stroke-dasharray="7 5"' if dashed else ""
    sm = f' marker-start="url(#{start_marker})"' if start_marker else ""
    out = [f'<path d="{d}" fill="none" stroke="{color}" stroke-width="{width}"{dash} marker-end="url(#{marker})"{sm}/>']
    if label:
        if label_pos is None:
            label_pos = points[len(points) // 2]
        lx, ly = label_pos
        if label_bg:
            tw = len(label) * label_size * 0.56 + 12
            out.append(f'<rect x="{lx-tw/2:.1f}" y="{ly-label_size*0.9:.1f}" width="{tw:.1f}" height="{label_size*1.45:.1f}" rx="4" fill="{WHITE}" opacity="0.92"/>')
        out.append(text(lx, ly, label, size=label_size, weight=500, fill=color, anchor="middle"))
    return "".join(out)


def poly_arrow(points, **kw):
    return arrow(points, **kw)


def stick_figure(cx, top, label_lines, color=NAVY):
    out = [
        f'<circle cx="{cx}" cy="{top+22}" r="15" fill="{WHITE}" stroke="{color}" stroke-width="2.5"/>',
        f'<path d="M {cx} {top+37} V {top+82} M {cx-28} {top+55} H {cx+28} M {cx} {top+82} L {cx-22} {top+116} M {cx} {top+82} L {cx+22} {top+116}" stroke="{color}" stroke-width="2.5" fill="none" stroke-linecap="round"/>',
    ]
    out.append(lines(cx, top + 150, label_lines, size=15, weight=600, fill=TEXT, anchor="middle", lh=19))
    return "".join(out)


def diamond(cx, cy, w, h, lines_arr, fill=BLUE_LIGHT, stroke=BLUE, size=14):
    pts = f"{cx},{cy-h/2} {cx+w/2},{cy} {cx},{cy+h/2} {cx-w/2},{cy}"
    out = [f'<polygon points="{pts}" fill="{fill}" stroke="{stroke}" stroke-width="1.8"/>']
    out.append(lines(cx, cy, lines_arr, size=size, weight=600, fill=NAVY, anchor="middle", lh=size + 5))
    return "".join(out)


def write_svg(name: str, content: str, png_width: int | None = None):
    svg_path = OUT / f"{name}.svg"
    png_path = OUT / f"{name}.png"
    svg_path.write_text(content, encoding="utf-8")
    cmd = ["rsvg-convert", str(svg_path), "-o", str(png_path)]
    if png_width:
        cmd += ["-w", str(png_width)]
    subprocess.run(cmd, check=True)
    print("generated", png_path)


# ============================================================================
# 1. ARSITEKTUR SISTEM
# ============================================================================
def diagram_arsitektur():
    W, H = 1900, 1180
    b = []
    b.append(text(W / 2, 52, "Arsitektur Implementasi SmartAqua", size=30, weight=800, fill=NAVY, anchor="middle"))
    b.append(text(W / 2, 80, "Sesuai kode aplikasi Laravel 13 + Svelte 5/Inertia.js (model analitik berjalan di PHP, bukan Python di server)", size=15, fill=GRAY, anchor="middle"))

    # Actor
    b.append(stick_figure(95, 390, ["Pengelola", "Budidaya"]))

    # Client block
    cx, cy, cw, ch = 205, 140, 320, 520
    b.append(box(cx, cy, cw, ch, title="KLIEN (BROWSER)", title_fill=BLUE_LIGHT, title_color=NAVY, content=None, stroke=BLUE_BORDER))
    b.append(box(cx + 18, cy + 52, cw - 36, 62, content=["Svelte 5 + Inertia.js", "TypeScript"], fill="#f8fbff", stroke=BLUE_BORDER, size=14, shadow=False))
    b.append(box(cx + 18, cy + 128, cw - 36, 92, content=["Halaman: Beranda", "Daftar Kolam • Detail Kolam", "Pengaturan (preferensi lokal)"], fill="#f8fbff", stroke=BLUE_BORDER, size=13.5, shadow=False, lh=19))
    b.append(box(cx + 18, cy + 234, cw - 36, 82, content=["fetch() JSON ke /api/*", "Grafik SVG + kanvas ikan", "Polling data & waktu virtual"], fill="#f8fbff", stroke=BLUE_BORDER, size=13.5, shadow=False, lh=19))
    b.append(box(cx + 18, cy + 330, cw - 36, 78, content=["localStorage:", "preferensi UI, sesi alert,", "konfigurasi auto-pilot"], fill="#fff7e8", stroke=AMBER_BORDER, size=13, shadow=False, lh=18))
    b.append(box(cx + 18, cy + 422, cw - 36, 72, content=["Foto kolam dari", "storage/app/public", "(public/storage)"], fill="#eaf6f3", stroke="#9fd3c8", size=13, shadow=False, lh=18))

    # Server block
    sx, sy, sw, sh = 590, 115, 700, 855
    b.append(box(sx, sy, sw, sh, title="APLIKASI LARAVEL 13 (PHP 8.3+)", title_fill=NAVY, title_color=WHITE, content=None, stroke=NAVY, rx=16))
    # routing/auth
    b.append(box(sx + 20, sy + 52, sw - 40, 92, content=[
        "Routing Web (Inertia) + Laravel Fortify (login, registrasi, reset sandi)",
        "Settings (profil, keamanan, tampilan) + Routing API /api/* (throttle 600/menit)"
    ], fill="#f8fbff", stroke=BLUE_BORDER, size=13, shadow=False, lh=22, align="left"))
    # controller api
    b.append(text(sx + 24, sy + 176, "CONTROLLER API", size=12.5, weight=800, fill=BLUE))
    ctrls = ["Kolam", "Lingkungan", "Pakan", "Ikan", "Sensor", "Analisis", "Sampling", "Siklus", "Simulasi", "Panen", "Harga", "Dataset"]
    gx0, gy0 = sx + 22, sy + 188
    bw, bh, gap = 104, 32, 7
    for i, c in enumerate(ctrls):
        r, cidx = divmod(i, 6)
        x = gx0 + cidx * (bw + gap)
        y = gy0 + r * (bh + gap)
        b.append(rect(x, y, bw, bh, fill=WHITE, stroke=BLUE_BORDER, rx=7, sw=1.2))
        b.append(text(x + bw / 2, y + 21, c, size=12.5, weight=600, fill=NAVY, anchor="middle"))
    # Domain services
    b.append(text(sx + 24, sy + 292, "LAYANAN / SERVICE DOMAIN", size=12.5, weight=800, fill=BLUE))
    services = [
        "KolamCycleService — rencana, reset & perpindahan siklus",
        "PanenRecommendationService — masukan DB → ModelPanen",
        "HargaPasarService — seri harga dari harga_pasars / CSV",
        "PerbaruiHargaService — impor CSV & sinkronisasi harian",
        "PrakiraanHargaService — catat & nilai prakiraan harga",
        "SumberHargaService — HTTP client Info Pangan Jakarta",
    ]
    b.append(box(sx + 20, sy + 302, sw - 40, 196, content=services, fill="#f8fbff", stroke=BLUE_BORDER, size=13, shadow=False, lh=24, align="left", bullet=True))
    # Model & sandbox
    b.append(text(sx + 24, sy + 536, "MODEL & SANDBOX OPERASIONAL", size=12.5, weight=800, fill=BLUE))
    b.append(box(sx + 20, sy + 548, (sw - 52) / 2, 145, title="ModelPanen (PHP murni)", title_fill="#eaf6f3", title_color=TEAL, content=[
        "Prediksi bobot linear, SGR,", "estimasi hari ke target,", "rata-rata harga 30 hari,",
        "rentang kuantil, break-even,", "keputusan panen"
    ], fill=WHITE, stroke="#9fd3c8", size=12.5, shadow=False, lh=18))
    b.append(box(sx + 32 + (sw - 52) / 2, sy + 548, (sw - 52) / 2, 145, title="Sandbox engine", title_fill="#eaf6f3", title_color=TEAL, content=[
        "SimulasiController::tick,", "lingkungan 2 zona, pakan,", "sensor virtual, alert,",
        "gerak & proses harian ikan,", "rekomendasi harian"
    ], fill=WHITE, stroke="#9fd3c8", size=12.5, shadow=False, lh=18))
    # JSON param
    b.append(box(sx + 20, sy + 713, sw - 40, 68, content=[
        "Parameter model: storage/app/modelling/parameter_model.json",
        "(koefisien pertumbuhan, kuantil harga, indeks musiman; dibaca singleton ModelPanen)"
    ], fill="#fff7e8", stroke=AMBER_BORDER, size=12.5, shadow=False, lh=20))
    # offline note inside bottom
    b.append(rect(sx + 20, sy + 795, sw - 40, 48, fill="#f8fafc", stroke=GRID, rx=9, dash="5 4"))
    b.append(lines(sx + sw / 2, sy + 819, [
        "Offline: Notebook Python untuk eksperimen/pelatihan → mengekspor parameter_model.json",
        "Tidak ada layanan Python yang berjalan di server produksi/aplikasi"
    ], size=12, fill=GRAY, anchor="middle", lh=17))

    # Right column: CLI/scheduler
    rx0, rw = 1410, 440
    b.append(box(rx0, 115, rw, 258, title="PROSES LATAR / ANTARMUKA CLI", title_fill="#eef3fb", content=None, stroke=BLUE_BORDER))
    cli_items = [
        "Scheduler Laravel: harga:perbarui harian 08:00",
        "php artisan aqua:tui — manajemen kolam (TUI)",
        "php artisan aqua:simulate — simulasi TUI + worker",
        "php artisan aqua:simulate:worker — worker headless",
        "php artisan panen:rekomendasi — evaluasi model",
        "php artisan harga:status — kesegaran & akurasi"
    ]
    b.append(box(rx0 + 14, 165, rw - 28, 196, content=cli_items, fill="#f8fbff", stroke=BLUE_BORDER, size=12, shadow=False, lh=23, align="left", bullet=True))
    # External API
    b.append(box(rx0, 425, rw, 140, title="SUMBER EKSTERNAL", title_fill="#fff7e8", title_color=AMBER, content=[
        "API Info Pangan Jakarta (HTTPS)",
        "Komoditas Ikan Lele • eceran pasar",
        "DKI Jakarta • Rp/kg",
        "Diakses SumberHargaService (timeout 20 s, retry 2×)"
    ], fill=WHITE, stroke=AMBER_BORDER, size=12.8, lh=19))
    # Storage / DB
    b.append(box(rx0, 615, rw, 355, title="PENYIMPANAN DATA", title_fill="#eaf6f3", title_color=TEAL, content=None, stroke="#9fd3c8"))
    storage_items = [
        "MariaDB — 20 tabel domain:",
        "  kolam, zona, siklus, profil lingkungan, keadaan zona",
        "  perangkat, sensor, aturan ambang, alert, skenario",
        "  ikan, log harian ikan, jenis pakan, jadwal & log pakan",
        "  sampling pertumbuhan, rekomendasi panen",
        "  harga pasar, log prakiraan harga",
        "  + tabel framework Laravel (users, sessions, cache, jobs)",
        "Storage disk public: foto kolam (kolam/{path})",
        "Database dev/test juga didukung SQLite (konfigurasi .env)"
    ]
    b.append(box(rx0 + 14, 665, rw - 28, 290, content=storage_items, fill="#f8fbff", stroke="#9fd3c8", size=11.3, shadow=False, lh=23, align="left", bullet=True))

    # Arrows
    b.append(arrow([(140, 500), (205, 500)], width=2.2, label="interaksi", label_pos=(172, 485), label_size=12))
    # Client <-> Server double arrow
    b.append(arrow([(525, 340), (590, 340)], width=2.4, marker="arrow", start_marker="arrow", label="Inertia + JSON /api", label_pos=(558, 322), label_size=11))
    b.append(arrow([(590, 700), (525, 700)], width=2.0, color=BLUE, marker="arrow", dashed=True, label="data & aksi", label_pos=(558, 683), label_size=10.5))
    # Client <-> public storage (bottom route)
    b.append(arrow([(365, 660), (365, 1018), (1605, 1018), (1605, 970)], color=GRAY, width=1.6, dashed=True, marker="arrow-gray", label="foto kolam (public/storage)", label_pos=(980, 1004), label_size=11.5))
    # CLI -> Server (label dua baris di celah antar-blok)
    b.append(arrow([(rx0, 316), (1290, 316)], width=2.2))
    b.append(text(1350, 288, "tick • sampling", size=10.8, weight=600, fill=NAVY, anchor="middle"))
    b.append(text(1350, 303, "rekomendasi • harga", size=10.8, weight=600, fill=NAVY, anchor="middle"))
    # Server -> external API (bidirectional)
    b.append(arrow([(1290, 475), (rx0, 475)], width=2.0, color=AMBER, marker="arrow", start_marker="arrow", label="HTTPS GET & upsert", label_pos=(1350, 456), label_size=10.5))
    # Server -> storage
    b.append(arrow([(1290, 760), (rx0, 760)], width=2.2, label="Eloquent / SQL", label_pos=(1350, 741), label_size=10.5))
    b.append(arrow([(1290, 880), (rx0, 880)], width=1.8, color=TEAL, marker="arrow", label="simpan/baca foto", label_pos=(1350, 862), label_size=10.2))
    # Offline note arrow to JSON inside server? Optional no
    write_svg("01_arsitektur_sistem", svg(W, H, "".join(b)), png_width=3800)


# ============================================================================
# 2. USE CASE DIAGRAM
# ============================================================================
def diagram_usecase():
    W, H = 2040, 1400
    b = []
    b.append(text(W / 2, 48, "Diagram Use Case SmartAqua", size=30, weight=800, fill=NAVY, anchor="middle"))
    b.append(text(W / 2, 75, "Berdasarkan halaman, route, dan controller yang benar-benar tersedia pada aplikasi", size=14.5, fill=GRAY, anchor="middle"))

    # boundary
    bx, by, bw, bh = 350, 95, 990, 1075
    b.append(rect(bx, by, bw, bh, fill="#fbfdff", stroke=BLUE_BORDER, rx=18, sw=1.8))
    b.append(text(bx + bw / 2, by + 28, "SISTEM SMARTAQUA (APLIKASI WEB)", size=15, weight=800, fill=BLUE, anchor="middle"))

    # Actor left
    b.append(stick_figure(135, 520, ["Pengelola", "Budidaya"]))
    b.append(text(135, 720, "(pengguna terautentikasi)", size=12.5, fill=GRAY, anchor="middle"))

    usecases = [
        ("UC-01", "Autentikasi & kelola akun (login, registrasi, reset sandi, profil)"),
        ("UC-02", "Lihat dashboard ringkasan seluruh kolam"),
        ("UC-03", "Kelola kolam, foto, target & rencana siklus"),
        ("UC-04", "Pantau sensor & kualitas air dua zona"),
        ("UC-05", "Tinjau peringatan ambang kualitas air"),
        ("UC-06", "Pantau populasi, pertumbuhan & kematian ikan"),
        ("UC-07", "Catat sampling pertumbuhan (ambil, simpan, ubah, hapus)"),
        ("UC-08", "Jalankan simulasi & auto-pilot budidaya"),
        ("UC-09", "Atur jadwal pakan harian"),
        ("UC-10", "Lihat kesiapan & rencana panen"),
        ("UC-11", "Analisis harga & keputusan ekonomi panen"),
        ("UC-12", "Ekspor dataset ringkas/lengkap (CSV/JSON)"),
        ("UC-13", "Atur preferensi tampilan lokal (localStorage)"),
    ]
    cx = 850
    cy0 = 176
    step = 77
    ys = {}
    for i, (code, label) in enumerate(usecases):
        cy = cy0 + i * step
        ys[code] = cy
        fill = "#eef6f3" if code in ("UC-08", "UC-10", "UC-11") else BLUE_LIGHT
        stroke = "#7fb8ac" if code in ("UC-08", "UC-10", "UC-11") else BLUE_BORDER
        b.append(f'<ellipse cx="{cx}" cy="{cy}" rx="385" ry="26" fill="{fill}" stroke="{stroke}" stroke-width="1.5"/>')
        b.append(text(cx, cy + 5, f"{code}  {label}", size=14.2, weight=600, fill=NAVY, anchor="middle"))
        # actor association
        b.append(arrow([(185, 600), (cx - 385, cy)], color=GRAY, width=1.3, marker="arrow-gray"))

    # Right actors
    b.append(stick_figure(1815, 230, ["Scheduler Laravel", "/ Worker CLI"]))
    b.append(text(1815, 435, "trigger tick, sampling,", size=11.5, fill=GRAY, anchor="middle"))
    b.append(text(1815, 452, "dan pembaruan harga", size=11.5, fill=GRAY, anchor="middle"))
    b.append(stick_figure(1815, 1010, ["API Info Pangan", "Jakarta"]))
    b.append(text(1815, 1215, "penyedia data harga eceran", size=11.5, fill=GRAY, anchor="middle"))
    b.append(text(1815, 1232, "(SumberHargaService)", size=11.5, fill=GRAY, anchor="middle"))
    # associations right actors
    b.append(arrow([(1765, 320), (cx + 385, ys["UC-08"])], color=GRAY, width=1.4, marker="arrow-gray"))
    b.append(arrow([(1765, 350), (cx + 385, ys["UC-11"])], color=GRAY, width=1.4, marker="arrow-gray"))
    b.append(arrow([(1765, 1100), (cx + 385, ys["UC-11"])], color=AMBER, width=1.6, marker="arrow-gray"))

    # include arrows in dedicated channels
    def include(src, dst, channel_x, offset=0):
        y1, y2 = ys[src], ys[dst]
        x_edge = cx + 385
        pts = [(x_edge, y1), (channel_x, y1), (channel_x, y2), (x_edge + 4, y2)]
        out = arrow(pts, color=BLUE, width=1.45, dashed=True, marker="arrow-dash")
        ly = (y1 + y2) / 2 + offset
        out += f'<rect x="{channel_x-36}" y="{ly-9}" width="72" height="17" rx="4" fill="#fbfdff" opacity="0.96"/>'
        out += text(channel_x, ly + 4, "«include»", size=10.8, weight=600, fill=BLUE, anchor="middle")
        return out

    b.append(include("UC-08", "UC-04", 1360))
    b.append(include("UC-08", "UC-09", 1392, offset=8))
    b.append(include("UC-08", "UC-10", 1424, offset=10))
    b.append(include("UC-10", "UC-07", 1456, offset=-8))
    b.append(include("UC-10", "UC-11", 1360, offset=6))

    # notes
    b.append(rect(60, 1190, 1090, 104, fill="#fff7e8", stroke=AMBER_BORDER, rx=12))
    b.append(text(80, 1218, "Catatan akurasi:", size=12.4, weight=800, fill=AMBER))
    b.append(lines(80, 1254, [
        "• UC-13 menyimpan preferensi (target, batas DO/pH, mode hitam-putih, WhatsApp) hanya di localStorage browser — tidak mengubah bobot_target_panen_g maupun tabel aturan_ambangs di server.",
        "• Ambang kualitas air dievaluasi dari tabel aturan_ambangs (seeder) lewat AnalisisController::evaluasiAlert; UI tidak menyediakan CRUD ambang. Target panen, siklus, dan jadwal pakan diatur pada kolam/detail kolam (UC-03, UC-09).",
        "• Di dalam UC-08, setiap tick juga memanggil evaluasi ambang (UC-05), gerak & proses harian ikan (UC-06), dan auto-pilot mengambil sampling otomatis tiap 7 hari (UC-07)."
    ], size=11.4, fill=AMBER, anchor="start", lh=18))
    b.append(lines(60, 1350, [
        "Legenda: garis abu-abu = asosiasi aktor dengan use case; panah putus-putus biru «include» = use case memerlukan/memanggil fungsi tersebut di dalam alurnya."
    ], size=12, fill=GRAY))
    write_svg("02_use_case_diagram", svg(W, H, "".join(b)), png_width=4080)


# ============================================================================
# 3. ALUR PENGGUNAAN
# ============================================================================
def diagram_alur():
    W, H = 1740, 1880
    b = []
    b.append(text(W / 2, 48, "Alur Penggunaan SmartAqua", size=30, weight=800, fill=NAVY, anchor="middle"))
    b.append(text(W / 2, 75, "Alur navigasi dan keputusan pada aplikasi web yang terimplementasi (termasuk percabangan data belum tersedia)", size=14.5, fill=GRAY, anchor="middle"))

    cxm = 690

    def terminator(cx, y, label, fill=NAVY, color=WHITE, w=150, h=48):
        b.append(rect(cx - w / 2, y - h / 2, w, h, fill=fill, stroke=fill, rx=h / 2))
        b.append(text(cx, y + 5.5, label, size=15, weight=700, fill=color, anchor="middle"))

    def process(cx, y, w, h, arr, fill=WHITE, stroke=BLUE_BORDER):
        b.append(box(cx - w / 2, y - h / 2, w, h, content=arr, fill=fill, stroke=stroke, size=13.8, shadow=True, lh=19))

    def decision(cx, cy, w, h, arr):
        b.append(diamond(cx, cy, w, h, arr, size=13.2))

    def v_arrow(y1, y2, x=cxm, label=None, label_pos=None):
        b.append(arrow([(x, y1), (x, y2)], width=1.8, label=label, label_pos=label_pos or (x + 38, (y1 + y2) / 2), label_size=11.5))

    terminator(cxm, 115, "Mulai")
    v_arrow(139, 166)
    process(cxm, 205, 600, 74, [
        "Autentikasi pengguna",
        "Login / registrasi / reset kata sandi (Laravel Fortify)"
    ])
    v_arrow(242, 286)
    process(cxm, 328, 680, 80, [
        "Beranda — ringkasan semua kolam",
        "GET /api/kolam + sensor terbaru, rekomendasi, sampling, alert"
    ])
    v_arrow(368, 412)
    process(cxm, 456, 700, 84, [
        "Pilih kolam → Halaman Detail Kolam",
        "Topologi 2 zona, sensor, grafik, sampling, siklus, rencana panen"
    ])
    v_arrow(498, 548)

    # Decision simulation side action
    decision(cxm, 590, 430, 84, ["Jalankan simulasi /", "percepatan waktu?"])
    b.append(text(cxm - 90, 574, "Ya", size=12.5, weight=700, fill=TEAL))
    b.append(arrow([(cxm - 215, 590), (435, 590)], width=1.8, color=TEAL))
    b.append(box(45, 535, 390, 116, content=[
        "Sandbox operasional / Auto-pilot",
        "Tick 10 menit virtual; auto-pilot mengatur jadwal pakan,",
        "timbang otomatis tiap 7 hari, lanjut siklus; target",
        "bobot tercapai → kolam berstatus selesai"
    ], fill=TEAL_LIGHT, stroke="#8bc4bb", size=12.2, shadow=False, lh=17))
    b.append(arrow([(45, 560), (22, 560), (22, 500), (340, 500)], width=1.4, color=TEAL, dashed=True, marker="arrow", label="perbarui data", label_pos=(130, 518), label_size=11))
    b.append(text(cxm + 45, 654, "Tidak / lanjut evaluasi", size=12.5, weight=700, fill=GRAY))
    v_arrow(632, 700)

    process(cxm, 742, 720, 80, [
        "Catat sampling pertumbuhan (form timbang)",
        "Validasi ≥7 hari sejak tebar/timbang terakhir & jumlah sampel ≤ ikan hidup",
        "POST /api/kolam/{id}/sampling → memicu rekomendasiPanen"
    ])
    v_arrow(782, 838)

    # Data availability decision
    decision(cxm, 886, 520, 92, ["Data sampling, siklus,", "dan harga tersedia?"])
    b.append(text(cxm + 270, 872, "Tidak", size=12.5, weight=700, fill=AMBER))
    b.append(arrow([(cxm + 260, 886), (1050, 886)], width=1.7, color=AMBER))
    b.append(box(1050, 836, 480, 100, content=[
        "Tampilkan status belum tersedia",
        "Contoh: belum ada sampling / harga belum tersedia.",
        "Sistem tidak menampilkan angka perkiraan."
    ], fill=AMBER_LIGHT, stroke=AMBER_BORDER, size=12.2, shadow=False, lh=18))
    b.append(text(cxm - 48, 944, "Ya", size=12.5, weight=700, fill=TEAL))
    v_arrow(932, 970)

    # Pakan decision
    decision(cxm, 1024, 560, 92, ["Catatan pakan interval tersedia?", "(umur > 3 hari)"])
    b.append(text(cxm + 290, 1010, "Tidak", size=12.5, weight=700, fill=AMBER))
    b.append(arrow([(cxm + 280, 1024), (1050, 1024)], width=1.7, color=AMBER))
    b.append(box(1050, 974, 480, 100, content=[
        "Keputusan ekonomi ditahan",
        "Status tidak_dapat_diestimasi: biaya pakan belum ada;",
        "tampilkan alasan dan permintaan melengkapi data pakan."
    ], fill=AMBER_LIGHT, stroke=AMBER_BORDER, size=12.2, shadow=False, lh=18))
    b.append(text(cxm - 48, 1082, "Ya", size=12.5, weight=700, fill=TEAL))
    v_arrow(1070, 1100)

    # Model process
    process(cxm, 1200, 800, 160, [
        "Jalankan ModelPanen + HargaPasarService (PHP, parameter_model.json)",
        "• Prediksi bobot berikutnya & SGR → estimasi hari ke target (maks. 60 hari)",
        "• Biomassa sekarang/target = bobot × ikan hidup (tebar − mati)",
        "• Harga sekarang dari harga_pasars; prakiraan harga = rata-rata 30 hari + rentang 90%",
        "  (jika tanggal target > 45 hari dari data nyata → skenario pola musiman)",
        "• Harga break-even = (nilai sekarang + biaya pakan menunggu) ÷ biomassa target",
        "• Keputusan: menunggu / panen_sekarang / tidak_pasti (pasti, rentang, skenario)"
    ], fill="#f8fbff", stroke=BLUE_BORDER)
    v_arrow(1280, 1330)

    # Target decision
    decision(cxm, 1375, 480, 90, ["Bobot rata-rata ikan hidup", "≥ target bobot panen?"])
    b.append(text(cxm + 250, 1360, "Ya", size=12.5, weight=700, fill=TEAL))
    b.append(arrow([(cxm + 240, 1375), (1060, 1375)], width=1.8, color=TEAL))
    b.append(box(1060, 1318, 500, 112, content=[
        "Kolam selesai / siap panen",
        "Simulasi berhenti. Auto-pilot memanggil /siklus/next:",
        "tutup siklus aktif; jika ada siklus pending → reset &",
        "mulai siklus berikutnya; jika habis → semua siklus selesai."
    ], fill=TEAL_LIGHT, stroke="#8bc4bb", size=12.2, shadow=False, lh=18))
    # selesai -> review box top
    b.append(arrow([(1310, 1430), (1310, 1640)], width=1.6, color=TEAL))
    # No branch down
    b.append(text(cxm - 65, 1434, "Belum", size=12.5, weight=700, fill=GRAY))
    v_arrow(1420, 1462)
    process(cxm, 1500, 520, 56, [
        "Lanjutkan pemeliharaan / simulasi atau ubah target"
    ], fill=WHITE)
    # loop back to sampling/detail (jalur kiri luar box info)
    b.append(arrow([(cxm - 260, 1500), (20, 1500), (20, 742), (330, 742)], width=1.5, color=GRAY, dashed=True, marker="arrow-gray"))
    b.append(text(250, 1524, "kembali ke detail / simulasi", size=11, weight=500, fill=GRAY, anchor="middle"))

    # info box pembaruan harga (kiri bawah, tidak memotong jalur)
    b.append(box(40, 1360, 360, 136, content=[
        "Pembaruan harga pasar (opsional)",
        "Tombol Perbarui harga atau scheduler 08:00:",
        "Info Pangan Jakarta → harga_pasars;",
        "prakiraan_harga_logs dicatat & dinilai.",
        "POST /api/harga/perbarui"
    ], fill=AMBER_LIGHT, stroke=AMBER_BORDER, size=11.8, shadow=False, lh=17))

    # Side outcome arrows to review (route kanan luar, tidak melewati box)
    b.append(arrow([(1530, 886), (1635, 886), (1635, 1665), (1460, 1665)], width=1.5, color=AMBER, marker="arrow"))
    b.append(arrow([(1530, 1024), (1635, 1024), (1635, 1665)], width=1.5, color=AMBER))
    # blue dashed from model to review
    b.append(arrow([(cxm + 400, 1200), (1670, 1200), (1670, 1720), (1460, 1720)], width=1.35, color=BLUE, dashed=True, marker="arrow-dash"))

    # Review box centered under flow
    process(830, 1680, 1260, 86, [
        "Pengelola meninjau hasil, alasan, dan ketidakpastian",
        "Dapat mengekspor dataset (CSV/JSON) atau menjalankan Perbarui harga (POST /api/harga/perbarui)"
    ], fill=BLUE_LIGHT, stroke=BLUE_BORDER)
    # arrow from lanjutkan? not needed; end
    terminator(830, 1805, "Selesai", fill="#eaf6f3", color=TEAL, w=180, h=42)
    b.append(arrow([(830, 1723), (830, 1784)], width=1.8))
    b.append(text(W - 30, H - 16, "Sumber: routes/api.php, SimulasiController, SamplingController, PanenController, PanenRecommendationService, ModelPanen", size=11.5, fill=GRAY, anchor="end"))
    write_svg("03_alur_penggunaan", svg(W, H, "".join(b)), png_width=3480)


# ============================================================================
# 4. ERD
# ============================================================================
# Kolom: (nama, tipe, badge) badge: PK, FK, U, G (generated), null tidak ditandai
ENTITIES = {
    "users": [
        ("id", "bigint", "PK"), ("name", "varchar(255)", ""), ("email", "varchar(255)", "U"),
        ("email_verified_at", "timestamp", ""), ("password", "varchar(255)", ""),
        ("remember_token", "varchar(100)", ""), ("created_at / updated_at", "timestamp", ""),
    ],
    "kolams": [
        ("id", "int", "PK"), ("kode", "varchar(20)", "U"), ("nama", "varchar(100)", ""),
        ("foto_path", "varchar(255)", ""), ("jenis", "enum(terpal,beton,tanah)", ""),
        ("panjang_m", "decimal(6,2)", ""), ("lebar_m", "decimal(6,2)", ""),
        ("tinggi_air_m", "decimal(5,2)", ""), ("volume_air_m3", "decimal(10,3)", "G"),
        ("jumlah_ikan_awal", "int unsigned", ""), ("bobot_awal_rata_g", "decimal(8,2)", ""),
        ("bobot_awal_sd_g", "decimal(8,2)", ""), ("panjang_awal_rata_cm", "decimal(6,2)", ""),
        ("koef_a", "decimal(12,8)", ""), ("biomassa_awal_g", "decimal(12,2)", ""),
        ("padat_tebar_per_m3", "decimal(10,2)", ""), ("dosis_harian_persen", "decimal(5,2)", ""),
        ("bobot_target_panen_g", "decimal(8,2)", ""), ("waktu_mulai_sandbox", "datetime", ""),
        ("waktu_sandbox_sekarang", "datetime", ""), ("waktu_sandbox_sinkron", "datetime", ""),
        ("kecepatan_waktu", "decimal(8,2)", ""), ("status", "enum(aktif,selesai)", ""),
        ("auto_pilot_aktif", "boolean", ""), ("created_at", "timestamp", ""),
    ],
    "zona_kolams": [
        ("id", "int", "PK"), ("kolam_id", "int", "FK"), ("nama", "enum(atas,bawah)", ""),
        ("kedalaman_cm", "int", ""), ("porsi_volume", "decimal(3,2)", ""),
        ("UNIQUE(kolam_id, nama)", "", "U"),
    ],
    "jenis_perangkats": [
        ("id", "int", "PK"), ("kode", "varchar(20)", "U"), ("nama", "varchar(60)", ""),
        ("parameter", "varchar(20)", ""), ("satuan", "varchar(10)", ""),
        ("nilai_min_fisik", "decimal(10,3)", ""), ("nilai_maks_fisik", "decimal(10,3)", ""),
        ("interval_default_menit", "int", ""), ("tingkat", "enum(zona,kolam)", ""),
        ("noise_sd", "decimal(8,4)", ""), ("peluang_error", "decimal(5,4)", ""),
    ],
    "perangkats": [
        ("id", "int", "PK"), ("kode", "varchar(40)", "U"), ("kolam_id", "int", "FK"),
        ("zona_id", "int nullable", "FK"), ("jenis_perangkat_id", "int", "FK"),
        ("status", "enum(aktif,mati,error)", ""), ("interval_menit", "int", ""),
        ("terakhir_baca", "datetime", ""), ("baterai_persen", "decimal(5,2)", ""),
        ("tanggal_kalibrasi", "date", ""),
    ],
    "pembacaan_sensors": [
        ("id", "bigint", "PK"), ("perangkat_id", "int", "FK"), ("kolam_id", "int", "L"),
        ("zona_id", "int nullable", "L"), ("parameter", "varchar(20)", ""),
        ("nilai", "decimal(10,3)", ""), ("satuan", "varchar(10)", ""),
        ("waktu_ukur", "datetime", ""), ("waktu_diterima", "datetime", ""),
        ("kualitas_data", "enum(normal,outlier,gagal)", ""),
        ("baterai_persen", "tinyint", ""), ("sinyal_rssi", "smallint", ""),
    ],
    "jenis_pakans": [
        ("id", "int", "PK"), ("merek", "varchar(60)", ""), ("bentuk", "enum(apung,tenggelam)", ""),
        ("protein_persen", "decimal(5,2)", ""), ("lemak_persen", "decimal(5,2)", ""),
    ],
    "jadwal_pakans": [
        ("id", "int", "PK"), ("kolam_id", "int", "FK"), ("jenis_pakan_id", "int", "FK"),
        ("jam", "time", ""), ("porsi_dosis_persen", "decimal(5,2)", ""), ("aktif", "boolean", ""),
    ],
    "log_pakans": [
        ("id", "bigint", "PK"), ("kolam_id", "int", "FK"), ("perangkat_id", "int nullable", "L"),
        ("jadwal_id", "int nullable", "L"), ("jenis_pakan_id", "int", "L"),
        ("waktu", "datetime", ""), ("jumlah_g", "decimal(10,2)", ""),
        ("pemicu", "enum(jadwal,manual)", ""),
    ],
    "keadaan_zonas": [
        ("zona_id", "int", "PK/FK"), ("kolam_id", "int", "L"), ("suhu_asli", "decimal(7,3)", ""),
        ("ph_asli", "decimal(7,3)", ""), ("do_asli", "decimal(7,3)", ""),
        ("amonia_asli", "decimal(7,3)", ""), ("sisa_pakan_g", "decimal(10,3)", ""),
        ("diperbarui_pada", "datetime", ""),
    ],
    "ikans": [
        ("id", "bigint", "PK"), ("kolam_id", "int", "FK"), ("kode", "varchar(30)", ""),
        ("faktor_genetik", "decimal(5,3)", ""), ("preferensi_zona", "decimal(4,3)", ""),
        ("bobot_awal_g", "decimal(10,3)", ""), ("panjang_awal_cm", "decimal(7,3)", ""),
        ("bobot_g", "decimal(10,3)", ""), ("panjang_cm", "decimal(7,3)", ""),
        ("zona_id", "int", "L"), ("isi_lambung_persen", "decimal(5,2)", ""), ("stres", "decimal(5,2)", ""),
        ("status", "enum(hidup,mati)", ""), ("tanggal_mati", "date", ""), ("penyebab_mati", "varchar(40)", ""),
        ("hari_tick_atas / bawah", "smallint unsigned", ""), ("hari_sum_suhu", "double", ""),
        ("hari_sum_ph", "double", ""), ("hari_sum_do", "double", ""), ("hari_sum_amonia", "double", ""),
        ("hari_pakan_g", "double", ""), ("UNIQUE(kolam_id, kode)", "", "U"),
    ],
    "ikan_log_harians": [
        ("id", "bigint", "PK"), ("ikan_id", "bigint", "FK"), ("tanggal_sandbox", "date", ""),
        ("bobot_g", "decimal(10,3)", ""), ("panjang_cm", "decimal(7,3)", ""),
        ("sgr_hari_persen", "decimal(8,4)", ""), ("jam_di_atas", "decimal(5,2)", ""),
        ("jam_di_bawah", "decimal(5,2)", ""), ("suhu_terpapar", "decimal(7,3)", ""),
        ("ph_terpapar", "decimal(7,3)", ""), ("do_terpapar", "decimal(7,3)", ""),
        ("amonia_terpapar", "decimal(7,3)", ""), ("pakan_dimakan_g", "decimal(10,3)", ""),
        ("faktor_ransum", "decimal(5,3)", ""), ("stres", "decimal(5,2)", ""),
        ("UNIQUE(ikan_id, tanggal_sandbox)", "", "U"),
    ],
    "profil_lingkungans": [
        ("id", "int", "PK"), ("kolam_id", "int", "L"), ("zona_id", "int", "FK"),
        ("parameter", "varchar(20)", ""), ("nilai_dasar", "decimal(8,3)", ""),
        ("amplitudo_harian", "decimal(8,3)", ""), ("offset_zona", "decimal(8,3)", ""),
        ("UNIQUE(zona_id, parameter)", "", "U"),
    ],
    "skenario_simulasis": [
        ("id", "int", "PK"), ("kolam_id", "int", "FK"),
        ("jenis_kejadian", "enum(hujan_malam,ganti_air,lonjakan_amonia,aerator_mati)", ""),
        ("besar_dampak", "decimal(8,3)", ""), ("mulai", "datetime", ""),
        ("selesai", "datetime", ""), ("sudah_diterapkan", "boolean", ""),
    ],
    "sampling_pertumbuhans": [
        ("id", "int", "PK"), ("kolam_id", "int", "FK"), ("tanggal", "date", ""),
        ("jumlah_sampel", "int unsigned", ""), ("jumlah_mati", "int unsigned", ""),
        ("bobot_total_sampel_g", "decimal(10,2)", ""), ("bobot_rata_g", "decimal(8,3)", "G"),
        ("panjang_rata_cm", "decimal(6,2)", ""), ("dibuat_pada", "timestamp", ""),
    ],
    "aturan_ambangs": [
        ("id", "int", "PK"), ("parameter", "varchar(20)", ""), ("zona", "enum(atas,bawah) null", ""),
        ("batas_min", "decimal(10,3)", ""), ("batas_maks", "decimal(10,3)", ""),
        ("tingkat", "enum(aman,waspada,kritis)", ""), ("sumber_rujukan", "varchar(255)", ""),
    ],
    "alerts": [
        ("id", "bigint", "PK"), ("kolam_id", "int", "FK"), ("zona_id", "int nullable", "L"),
        ("aturan_id", "int", "L"), ("parameter", "varchar(20)", ""), ("nilai", "decimal(10,3)", ""),
        ("tingkat", "enum(aman,waspada,kritis)", ""), ("waktu", "datetime", ""),
        ("status", "enum(baru,ditangani)", ""),
    ],
    "rekomendasi_panens": [
        ("id", "int", "PK"), ("kolam_id", "int", "FK"), ("tanggal_evaluasi", "datetime", ""),
        ("bobot_rata_g", "decimal(8,3)", ""), ("harga_sekarang_rp", "decimal(12,2)", ""),
        ("harga_target_rp", "decimal(12,2)", ""), ("harga_break_even_rp", "decimal(12,2)", ""),
        ("margin_break_even_persen", "decimal(6,2)", ""), ("nilai_sekarang_rp", "decimal(14,2)", ""),
        ("nilai_target_bersih_rp", "decimal(14,2)", ""), ("skor_bobot", "decimal(5,2)", ""),
        ("skor_air", "decimal(5,2)", ""), ("skor_kesiapan", "decimal(5,2)", ""),
        ("estimasi_hari_ke_target", "decimal(6,1)", ""), ("status", "enum(belum siap,hampir siap,siap panen)", ""),
        ("keputusan", "varchar(20)", ""), ("kepastian", "varchar(20)", ""),
        ("sumber_harga_target", "varchar(30)", ""), ("alasan", "text", ""),
    ],
    "siklus_kolams": [
        ("id", "int", "PK"), ("kolam_id", "int", "FK"), ("urutan", "int unsigned", ""),
        ("jumlah_tebar", "int unsigned", ""), ("target_bobot_g", "decimal(8,2)", ""),
        ("status", "enum(pending,aktif,selesai)", ""), ("tanggal_mulai", "datetime", ""),
        ("tanggal_selesai", "datetime", ""), ("bobot_akhir_g", "decimal(8,2)", ""),
        ("biomassa_akhir_g", "decimal(12,2)", ""), ("jumlah_mati", "int unsigned", ""),
        ("created_at", "timestamp", ""), ("UNIQUE(kolam_id, urutan)", "", "U"),
    ],
    "harga_pasars": [
        ("id", "bigint", "PK"), ("tanggal", "date", ""), ("harga_rp", "decimal(12,2)", ""),
        ("komoditas", "varchar(50)", ""), ("level_harga", "varchar(30)", ""),
        ("wilayah", "varchar(50)", ""), ("satuan", "varchar(15)", ""), ("sumber", "varchar(100)", ""),
        ("diambil_pada", "timestamp", ""), ("created_at / updated_at", "timestamp", ""),
        ("UNIQUE(tanggal, komoditas, level_harga, wilayah)", "", "U"),
    ],
    "prakiraan_harga_logs": [
        ("id", "bigint", "PK"), ("tanggal_acuan", "date", ""), ("horizon_hari", "smallint unsigned", ""),
        ("tanggal_target", "date", ""), ("harga_ramalan_rp", "decimal(12,2)", ""),
        ("batas_bawah_rp", "decimal(12,2)", ""), ("batas_atas_rp", "decimal(12,2)", ""),
        ("model", "varchar(40)", ""), ("harga_aktual_rp", "decimal(12,2)", ""),
        ("galat_rp", "decimal(12,2)", ""), ("ape_persen", "decimal(8,3)", ""),
        ("dalam_rentang", "boolean", ""), ("dinilai_pada", "timestamp", ""),
        ("created_at / updated_at", "timestamp", ""),
        ("UNIQUE(tanggal_acuan, horizon_hari, model)", "", "U"),
    ],
}

GROUPS = {
    "core": ("#eef3fb", "#8fa7d8", NAVY),
    "sensor": ("#eef7f5", "#83bfb4", TEAL),
    "fish": ("#f4f1fb", "#b6a4dd", "#4b2c82"),
    "harvest": ("#fff7e8", "#dfbb76", AMBER),
    "price": ("#f7f8fb", "#b8c2d3", GRAY),
}


def erd_box(name, x, y, w, group):
    rows = ENTITIES[name]
    rh = 18.5
    head_h = 33
    h = head_h + len(rows) * rh + 10
    fill_g, stroke_g, color_g = GROUPS[group]
    parts = [f'<g filter="url(#shadow)">', rect(x, y, w, h, fill=WHITE, stroke=stroke_g, rx=8, sw=1.3),
             f'<path d="M {x+8} {y} H {x+w-8} Q {x+w} {y} {x+w} {y+8} V {y+head_h} H {x} V {y+8} Q {x} {y} {x+8} {y} Z" fill="{fill_g}"/>',
             text(x + 12, y + 22, name, size=14.5, weight=800, fill=color_g),
             f'<line x1="{x}" y1="{y+head_h}" x2="{x+w}" y2="{y+head_h}" stroke="{stroke_g}" stroke-width="1"/>']
    yy = y + head_h + 2
    for cname, ctype, badge in rows:
        ty = yy + 14
        parts.append(text(x + 11, ty, cname, size=11.6, weight=600 if badge in ("PK", "PK/FK") else 450, fill=TEXT))
        # badge
        if badge:
            bcol = {"PK": "#b42318", "PK/FK": "#b42318", "FK": BLUE, "U": "#6b4fa3", "G": TEAL, "L": GRAY}[badge]
            bg = {"PK": "#fde8e6", "PK/FK": "#fde8e6", "FK": "#e8effc", "U": "#f0eafb", "G": "#e6f4f1", "L": "#eef1f5"}[badge]
            bx = x + 11 + len(cname) * 6.25 + 6
            parts.append(f'<rect x="{bx:.1f}" y="{yy+2}" width="{len(badge)*7.2+8:.1f}" height="14" rx="3" fill="{bg}"/>')
            parts.append(text(bx + (len(badge) * 7.2 + 8) / 2, yy + 12.3, badge, size=9.2, weight=700, fill=bcol, anchor="middle"))
        # type right aligned
        parts.append(text(x + w - 10, ty, ctype, size=10.2, weight=400, fill=GRAY, anchor="end"))
        yy += rh
    parts.append("</g>")
    return "".join(parts), h


def crow_foot(x, y, direction="left"):
    """Child marker: three prongs at attachment point."""
    if direction == "left":
        return (f'<path d="M {x} {y} L {x+11} {y-6} M {x} {y} L {x+11} {y} M {x} {y} L {x+11} {y+6}" '
                f'stroke="{NAVY}" stroke-width="1.5" fill="none"/>')
    if direction == "right":
        return (f'<path d="M {x} {y} L {x-11} {y-6} M {x} {y} L {x-11} {y} M {x} {y} L {x-11} {y+6}" '
                f'stroke="{NAVY}" stroke-width="1.5" fill="none"/>')
    if direction == "top":
        return (f'<path d="M {x} {y} L {x-6} {y+11} M {x} {y} L {x} {y+11} M {x} {y} L {x+6} {y+11}" '
                f'stroke="{NAVY}" stroke-width="1.5" fill="none"/>')
    return (f'<path d="M {x} {y} L {x-6} {y-11} M {x} {y} L {x} {y-11} M {x} {y} L {x+6} {y-11}" '
            f'stroke="{NAVY}" stroke-width="1.5" fill="none"/>')


def diagram_erd():
    W, H = 2200, 2140
    b = []
    b.append(text(W / 2, 48, "Entity Relationship Diagram (ERD) SmartAqua — Skema Aktual", size=30, weight=800, fill=NAVY, anchor="middle"))
    b.append(text(W / 2, 75, "Disusun dari 20 tabel domain pada migrasi Laravel; tanda PK/FK/U/G/L dan relasi mengikuti constraint skema sebenarnya", size=14, fill=GRAY, anchor="middle"))

    # positions: x, y, w, group
    col_w = 380
    xs = [50, 470, 890, 1310, 1750]
    boxes = {
        "users": (xs[0], 150, 360, 360, "price"),
        "kolams": (900, 115, 400, 400, "core"),
        "zona_kolams": (xs[0], 820, 360, 360, "core"),
        "keadaan_zonas": (xs[0], 1020, 360, 360, "core"),
        "profil_lingkungans": (xs[0], 1250, 360, 360, "core"),
        "skenario_simulasis": (xs[0], 1490, 360, 360, "core"),
        "siklus_kolams": (xs[0], 1730, 360, 360, "core"),
        "jenis_perangkats": (xs[1], 820, 360, 360, "sensor"),
        "perangkats": (xs[1], 1105, 360, 360, "sensor"),
        "pembacaan_sensors": (xs[1], 1400, 360, 360, "sensor"),
        "jenis_pakans": (xs[2], 820, 370, 370, "fish"),
        "jadwal_pakans": (xs[2], 1000, 370, 370, "fish"),
        "log_pakans": (xs[2], 1200, 370, 370, "fish"),
        "ikans": (xs[2], 1430, 370, 370, "fish"),
        "sampling_pertumbuhans": (xs[3], 820, 380, 380, "harvest"),
        "rekomendasi_panens": (xs[3], 1090, 380, 380, "harvest"),
        "ikan_log_harians": (xs[3], 1620, 380, 380, "fish"),
        "aturan_ambangs": (xs[4], 820, 390, 390, "sensor"),
        "alerts": (xs[4], 1050, 390, 390, "sensor"),
        "harga_pasars": (xs[4], 1360, 390, 390, "price"),
        "prakiraan_harga_logs": (xs[4], 1690, 390, 390, "price"),
    }
    heights = {}
    for name, (x, y, w, _, g) in boxes.items():
        rows = ENTITIES[name]
        heights[name] = 33 + len(rows) * 18.5 + 10

    # --- connectors (drawn first) ---
    def conn(points, parent=None, child=None, child_dir="left", dashed=False, color=NAVY, width=1.6, labels=None):
        d = "M " + " L ".join(f"{px},{py}" for px, py in points)
        dash = ' stroke-dasharray="6 4"' if dashed else ""
        b.append(f'<path d="{d}" fill="none" stroke="{color}" stroke-width="{width}"{dash}/>')
        if parent:
            px, py = parent
            b.append(text(px, py, "1", size=12, weight=800, fill=color, anchor="middle"))
        if child:
            cx_, cy_ = child
            b.append(crow_foot(cx_, cy_, child_dir))
            if labels:
                b.append(text(labels[0], labels[1], labels[2], size=10.5, weight=600, fill=color, anchor="middle"))

    # helper anchors
    def left(name, frac=0.5):
        x, y, w, _, _ = boxes[name]
        return x, y + heights[name] * frac

    def right(name, frac=0.5):
        x, y, w, _, _ = boxes[name]
        return x + w, y + heights[name] * frac

    def top(name, frac=0.5):
        x, y, w, _, _ = boxes[name]
        return x + w * frac, y

    def bottom(name, frac=0.5):
        x, y, w, _, _ = boxes[name]
        return x + w * frac, y + heights[name]

    kx, ky, kw, _, _ = boxes["kolams"]
    kbottom_y = ky + heights["kolams"]
    # kolams -> zona_kolams: bottom left drop then to top
    conn([(kx + 80, kbottom_y), (kx + 80, 760), (xs[0] + 180, 760), (xs[0] + 180, 820)],
         parent=(kx + 80, kbottom_y + 17), child=(xs[0] + 180, 820), child_dir="top")
    # kolams -> perangkats (left edge in col2 y=1180)
    conn([(kx + 40, kbottom_y), (kx + 40, 735), (435, 735), (435, 1180), (xs[1], 1180)],
         parent=(kx + 40, kbottom_y + 17), child=(xs[1], 1180), child_dir="left")
    # kolams -> jadwal_pakans left edge
    conn([(kx + 140, kbottom_y), (kx + 140, 720), (860, 720), (860, 1080), (xs[2], 1080)],
         parent=(kx + 140, kbottom_y + 17), child=(xs[2], 1080), child_dir="left")
    # kolams -> log_pakans left edge
    conn([(kx + 210, kbottom_y), (kx + 210, 705), (845, 705), (845, 1320), (xs[2], 1320)],
         parent=(kx + 210, kbottom_y + 17), child=(xs[2], 1320), child_dir="left")
    # kolams -> ikans left edge
    conn([(kx + 280, kbottom_y), (kx + 280, 690), (830, 690), (830, 1560), (xs[2], 1560)],
         parent=(kx + 280, kbottom_y + 17), child=(xs[2], 1560), child_dir="left")
    # kolams -> sampling top
    conn([(kx + kw - 100, kbottom_y), (kx + kw - 100, 760), (xs[3] + 190, 760), (xs[3] + 190, 820)],
         parent=(kx + kw - 100, kbottom_y + 17), child=(xs[3] + 190, 820), child_dir="top")
    # kolams -> rekomendasi left edge
    conn([(kx + kw - 20, ky + heights["kolams"] * 0.55), (kx + kw + 12, ky + heights["kolams"] * 0.55),
          (kx + kw + 12, 1210), (xs[3] - 2, 1210), (xs[3], 1210)],
         parent=(kx + kw - 5, ky + heights["kolams"] * 0.55 - 14), child=(xs[3], 1210), child_dir="left")
    # kolams -> alerts left edge via channel x=1700
    conn([(kx + kw - 5, ky + 250), (1700, ky + 250), (1700, 1160), (xs[4], 1160)],
         parent=(kx + kw - 12, ky + 250), child=(xs[4], 1160), child_dir="left")
    # kolams -> skenario left edge via left margin
    conn([(kx, ky + 210), (24, ky + 210), (24, 1600), (xs[0], 1600)],
         parent=(kx - 12, ky + 210), child=(xs[0], 1600), child_dir="left")
    # kolams -> siklus left edge via left margin lower
    conn([(kx, ky + 260), (10, ky + 260), (10, 1860), (xs[0], 1860)],
         parent=(kx - 12, ky + 260), child=(xs[0], 1860), child_dir="left")

    # zona -> keadaan (1:1), profil
    zx, zy, zw, _, _ = boxes["zona_kolams"]
    zh = heights["zona_kolams"]
    conn([(xs[0] + 180, zy + zh), (xs[0] + 180, 1020)],
         parent=(xs[0] + 180, zy + zh + 17), child=(xs[0] + 180, 1020), child_dir="top")
    # zona -> profil via left channel x=35 (avoid keadaan box)
    conn([(xs[0], zy + zh * 0.75), (35, zy + zh * 0.75), (35, 1345), (xs[0], 1345)],
         parent=(xs[0] - 11, zy + zh * 0.75 - 10), child=(xs[0], 1345), child_dir="left")
    # jenis perangkat -> perangkats
    jy = boxes["jenis_perangkats"][1]; jh = heights["jenis_perangkats"]
    conn([(xs[1] + 180, jy + jh), (xs[1] + 180, 1105)],
         parent=(xs[1] + 180, jy + jh + 17), child=(xs[1] + 180, 1105), child_dir="top")
    py = boxes["perangkats"][1]; ph = heights["perangkats"]
    conn([(xs[1] + 180, py + ph), (xs[1] + 180, 1400)],
         parent=(xs[1] + 180, py + ph + 17), child=(xs[1] + 180, 1400), child_dir="top")
    # jenis_pakans -> jadwal
    jp_y = boxes["jenis_pakans"][1]; jp_h = heights["jenis_pakans"]
    conn([(xs[2] + 185, jp_y + jp_h), (xs[2] + 185, 1000)],
         parent=(xs[2] + 185, jp_y + jp_h + 17), child=(xs[2] + 185, 1000), child_dir="top")
    # ikans -> ikan_log_harians (right-to-left across gap)
    ix, iy, iw, _, _ = boxes["ikans"]
    conn([(ix + iw, 1710), (xs[3], 1710)],
         parent=(ix + iw - 12, 1710 - 14), child=(xs[3], 1710), child_dir="left")
    # aturan -> alerts logical dashed
    ax, ay, aw, _, _ = boxes["aturan_ambangs"]
    ah = heights["aturan_ambangs"]
    conn([(xs[4] + 195, ay + ah), (xs[4] + 195, 1050)],
         parent=(xs[4] + 195, ay + ah + 17), child=(xs[4] + 195, 1050), child_dir="top", dashed=True, color=BLUE, width=1.4)
    b.append(text(xs[4] + 270, (ay + ah + 1050) / 2 + 4, "aturan_id (logis)", size=10.5, weight=600, fill=BLUE))

    # --- boxes on top ---
    for name, (x, y, w, _, g) in boxes.items():
        content, h = erd_box(name, x, y, w, g)
        b.append(content)

    # --- top-left user note & top-right legend ---
    b.append(rect(60, 430, 350, 290, fill="#f8fafc", stroke=GRID, rx=12))
    b.append(text(80, 462, "Tabel autentikasi", size=15, weight=800, fill=NAVY))
    b.append(lines(80, 545, [
        "users adalah tabel Laravel Fortify.",
        "Tidak memiliki foreign key ke tabel domain",
        "(kolam belum terikat ke user_id).",
        "Tabel framework lain (sessions, cache,",
        "jobs, password_reset_tokens) tidak",
        "digambarkan karena bukan entitas domain."
    ], size=12.2, fill=GRAY, lh=20))

    lx, ly, lw, lh = 1370, 150, 800, 570
    b.append(rect(lx, ly, lw, lh, fill="#f8fafc", stroke=BLUE_BORDER, rx=14))
    b.append(text(lx + 22, ly + 36, "LEGENDA & CATATAN INTEGRITAS SKEMA", size=15, weight=800, fill=NAVY))
    # badges legend
    items = [
        ("PK", "Primary Key", "#b42318", "#fde8e6"),
        ("FK", "Foreign Key constraint", BLUE, "#e8effc"),
        ("U", "Unique constraint", "#6b4fa3", "#f0eafb"),
        ("G", "Generated / stored column", TEAL, "#e6f4f1"),
        ("L", "Kolom referensi logis tanpa FK", GRAY, "#eef1f5"),
    ]
    yy = ly + 64
    for badge, desc, col, bg in items:
        b.append(f'<rect x="{lx+22}" y="{yy-12}" width="{len(badge)*7.2+12:.1f}" height="17" rx="4" fill="{bg}"/>')
        b.append(text(lx + 28 + (len(badge) * 7.2 + 12) / 2 - 3, yy + 1, badge, size=10, weight=700, fill=col, anchor="middle"))
        b.append(text(lx + 95, yy + 1, desc, size=12.5, fill=TEXT))
        yy += 24
    yy += 10
    b.append(text(lx + 22, yy, "Relasi solid = foreign key constraint pada migrasi.", size=12.5, weight=600, fill=NAVY))
    yy += 22
    b.append(text(lx + 22, yy, "Relasi putus-putus = relasi logis (tanpa constraint FK di basis data).", size=12.5, weight=600, fill=BLUE))
    yy += 28
    b.append(text(lx + 22, yy, "Kolom referensi logis (L):", size=12.5, weight=700, fill=GRAY))
    yy += 21
    for line in [
        "• pembacaan_sensors.kolam_id → kolams; zona_id → zona_kolams",
        "• keadaan_zonas.kolam_id, profil_lingkungans.kolam_id → kolams",
        "• ikans.zona_id → zona_kolams",
        "• log_pakans.perangkat_id → perangkats; jadwal_id → jadwal_pakans;",
        "  jenis_pakan_id → jenis_pakans",
        "• alerts.zona_id → zona_kolams; aturan_id → aturan_ambangs"
    ]:
        b.append(text(lx + 28, yy, line, size=11.8, fill=GRAY))
        yy += 19
    yy += 8
    b.append(text(lx + 22, yy, "harga_pasars dan prakiraan_harga_logs berdiri sendiri (tanpa FK);", size=11.8, fill=GRAY))
    yy += 19
    b.append(text(lx + 22, yy, "prakiraan dihitung & dinilai oleh PrakiraanHargaService / ModelPanen.", size=11.8, fill=GRAY))

    # footer note
    b.append(text(60, H - 24, "Sumber: database/migrations/2026_* (25 migrasi skema domain + migrasi users) — diverifikasi terhadap Model dan Controller.", size=12, fill=GRAY))
    write_svg("04_erd_smartaqua", svg(W, H, "".join(b)), png_width=4400)


# ============================================================================
# 5. ACTIVITY DIAGRAM SIMULASI
# ============================================================================
def diagram_aktivitas():
    W, H = 1800, 1550
    b = []
    b.append(text(W / 2, 48, "Diagram Aktivitas Simulasi Budidaya (SimulasiController::tick)", size=29, weight=800, fill=NAVY, anchor="middle"))
    b.append(text(W / 2, 75, "Urutan aktual satu tick = 10 menit waktu virtual; termasuk proses harian dan evaluasi rekomendasi panen", size=14, fill=GRAY, anchor="middle"))

    mx = 610
    fx, fw = 160, 900
    dx, dw = 1120, 580

    def act(y, w, h, arr, fill=WHITE, stroke=BLUE_BORDER, size=13.5, lh=19):
        b.append(box(mx - w / 2, y, w, h, content=arr, fill=fill, stroke=stroke, size=size, shadow=True, lh=lh))

    steps = [
        (58, [
            "1. LingkunganController::perbarui(id, waktuTick)",
            "Hitung suhu (relaksasi + siklus harian), DO (reaerasi, respirasi biomassa, sisa pakan),",
            "pH, amonia, sisa pakan per zona atas/bawah; terapkan skenario (hujan, ganti air,",
            "lonjakan amonia, aerator mati); campur antar zona; simpan keadaan_zonas"
        ], "#eef7f5", "#9fd3c8"),
        (74, [
            "2. PakanController::jalankanJadwal(id, waktuTick)",
            "Jika jam jadwal jatuh pada rentang tick: dosis = biomassa hidup × dosis_harian_persen × porsi_dosis",
            "Bagikan ke kapasitas lambung ikan (isi_lambung_persen, hari_pakan_g); catat log_pakans;",
            "sisa pakan yang tidak termakan ditambahkan ke sisa_pakan_g zona atas"
        ], WHITE, BLUE_BORDER),
        (70, [
            "3. SensorController::bacaSemua(id, waktuTick)",
            "Sensor berstatus aktif & interval terpenuhi (kecuali feeder): hitung nilai + noise, simpan / tandai",
            "kualitas_data = normal | outlier | gagal; clamp batas fisik; update terakhir_baca & baterai;",
            "simpan pembacaan_sensors (C07: 10 perangkat = 8 sensor zona + feeder + level)"
        ], "#eef7f5", "#9fd3c8"),
        (62, [
            "4. AnalisisController::evaluasiAlert(id, waktuTick)",
            "Cocokkan pembacaan normal dengan pita aturan_ambangs (aman/waspada/kritis, filter zona);",
            "buat baris alerts baru bila belum ada alert status 'baru' dengan parameter/tingkat/zona sama dalam 6 jam"
        ], "#fff7e8", AMBER_BORDER),
        (62, [
            "5. IkanController::gerak(id, waktuTick)",
            "Tiap ikan hidup mempertimbangkan pindah zona (preferensi, dekat jadwal pakan, lapar, DO rendah, suhu);",
            "akumulasi hari_tick, hari_sum_suhu/ph/do/amonia, isi_lambung_persen per ikan"
        ], WHITE, BLUE_BORDER),
    ]
    fy = 520
    yy = fy + 52
    for h, *_ in steps:
        yy += h + 26
    dec_hari_cy = yy + 45
    yy2 = yy + 150
    exit_cy = yy2 + 45
    fh = (yy2 + 125) - fy

    b.append(rect(mx - 110, 105, 220, 44, fill=NAVY, stroke=NAVY, rx=22))
    b.append(text(mx, 133, "Mulai (trigger tick)", size=14, weight=700, fill=WHITE, anchor="middle"))
    b.append(arrow([(mx, 149), (mx, 182)]))

    act(182, 780, 62, [
        "Trigger: pengguna (Play / percepatan 1×–10×), Auto-pilot, Worker CLI, atau TUI",
        "POST /api/kolam/{id}/simulasi/tick { menit } → DB transaction + lock baris kolam"
    ], fill=BLUE_LIGHT, stroke=BLUE_BORDER, size=13)
    b.append(arrow([(mx, 244), (mx, 276)]))

    act(276, 700, 58, [
        "Hitung waktu virtual live: waktu_sandbox_sekarang + selisih waktu_sandbox_sinkron",
        "Cek awal: status kolam = selesai ATAU rata-rata bobot ikan hidup ≥ target?"
    ])
    b.append(arrow([(mx, 334), (mx, 384)]))
    b.append(diamond(mx, 430, 470, 92, ["Target sudah tercapai?"], fill=BLUE_LIGHT, size=13.5))
    b.append(text(mx + 252, 416, "Ya", size=12.5, weight=700, fill=AMBER))
    b.append(arrow([(mx + 235, 430), (1190, 430)], width=1.7, color=AMBER))
    b.append(box(1190, 382, 510, 94, content=[
        "Set status kolam = selesai, auto_pilot_aktif = false",
        "Tidak menjalankan tick (tick_dijalankan = 0)",
        "Simpan waktu & kembalikan ringkasan JSON"
    ], fill=AMBER_LIGHT, stroke=AMBER_BORDER, size=12.5, shadow=False, lh=20))
    b.append(text(mx - 50, 486, "Tidak", size=12.5, weight=700, fill=TEAL))
    b.append(arrow([(mx, 476), (mx, 515)]))

    # loop frame
    b.append(rect(fx, fy, fw, fh, fill="#f9fbff", stroke=BLUE_BORDER, rx=12, sw=1.7))
    b.append(f'<path d="M {fx+12} {fy} H {fx+fw-12} Q {fx+fw} {fy} {fx+fw} {fy+12} V {fy+34} H {fx} V {fy+12} Q {fx} {fy} {fx+12} {fy} Z" fill="{BLUE_LIGHT}"/>')
    b.append(text(fx + 16, fy + 23, "LOOP PER TICK  —  1 tick = 10 menit virtual  •  maks. 720 tick & 15 detik per request", size=12, weight=800, fill=BLUE))

    yy = fy + 52
    for h, arr, fill, stroke in steps:
        act(yy, 820, h, arr, fill=fill, stroke=stroke, size=12.6, lh=18)
        b.append(arrow([(mx, yy + h), (mx, yy + h + 26)]))
        yy += h + 26

    # decision ganti hari
    b.append(diamond(mx, dec_hari_cy, 430, 86, ["Tanggal virtual berganti?", "(hari selesai)"], fill=BLUE_LIGHT, size=13))
    b.append(text(mx - 44, dec_hari_cy + 63, "Tidak", size=12.5, weight=700, fill=GRAY))
    b.append(arrow([(mx, dec_hari_cy + 43), (mx, yy2 - 4)], width=1.7, label="lanjut tick berikutnya", label_pos=(mx + 115, dec_hari_cy + 76), label_size=11.5))
    daily_y = dec_hari_cy - 10
    b.append(text(mx + 228, dec_hari_cy - 8, "Ya", size=12.5, weight=700, fill=TEAL))
    b.append(arrow([(mx + 215, dec_hari_cy), (dx, dec_hari_cy)], width=1.8, color=TEAL))

    # Daily steps right column
    b.append(box(dx, daily_y - 45, dw, 104, content=[
        "6a. IkanController::prosesHarian(id, tanggalSelesai)",
        "SGR efektif = SGR_maks(bobot) × faktor ransum × suhu × DO × pH ×",
        "amonia × faktor_genetik; update bobot_g & panjang_cm; simpan",
        "ikan_log_harians; hitung risiko kematian & penyebab_mati;",
        "bangkai menambah amonia; reset akumulator harian semua ikan"
    ], fill="#eef7f5", stroke="#9fd3c8", size=11.8, shadow=False, lh=16.5))
    b.append(arrow([(dx + dw / 2, daily_y + 59), (dx + dw / 2, daily_y + 92)], color=TEAL, width=1.6))
    b.append(box(dx, daily_y + 92, dw, 84, content=[
        "6b. AnalisisController::rekomendasiPanen(id, waktuBerikutnya)",
        "Sampling terakhir: skor bobot = bobot/target × 100; skor air =",
        "pembacaan aman 7 hari terakhir; skor = 0,7×bobot + 0,3×air;",
        "status belum siap / hampir siap (≥85%) / siap panen; simpan rekomendasi_panens"
    ], fill="#fff7e8", stroke=AMBER_BORDER, size=11.8, shadow=False, lh=16.5))
    b.append(arrow([(dx + dw / 2, daily_y + 176), (dx + dw / 2, daily_y + 208)], color=TEAL, width=1.6))
    b.append(box(dx, daily_y + 208, dw, 62, content=[
        "6c. Cek ulang target: rata-rata bobot ikan hidup ≥ target?",
        "Jika ya → targetTercapai = true (loop berhenti di bawah)"
    ], fill=TEAL_LIGHT, stroke="#8bc4bb", size=11.8, shadow=False, lh=18))

    # exit decision
    b.append(diamond(mx, exit_cy, 500, 90, ["Target tercapai", "atau kuota tick/time habis?"], fill=BLUE_LIGHT, size=13))
    b.append(text(mx - 55, exit_cy + 58, "Belum", size=12.5, weight=700, fill=TEAL))
    # loop back outside left frame
    b.append(arrow([(mx - 250, exit_cy), (120, exit_cy), (120, 601), (200, 601)], width=1.55, color=GRAY, marker="arrow-gray"))
    b.append(f'<rect x="8" y="855" width="132" height="20" rx="4" fill="{WHITE}" opacity="0.9"/>')
    b.append(text(12, 869, "Belum: tick berikutnya", size=10.8, weight=600, fill=GRAY))
    b.append(text(mx + 40, exit_cy + 58, "Ya / selesai", size=12.5, weight=700, fill=AMBER))
    b.append(arrow([(mx, exit_cy + 45), (mx, exit_cy + 80)], width=1.7))

    post_y = yy2 + 135
    act(post_y, 850, 78, [
        "Update kolam: waktu_sandbox_sekarang = waktuSekarang, waktu_sandbox_sinkron = now,",
        "status (selesai bila target tercapai), auto_pilot_aktif = false bila selesai",
        "Return JSON: waktu, menit/tick dijalankan, bobot rata-rata hidup, pakan, alert_baru"
    ], fill=BLUE_LIGHT, stroke=BLUE_BORDER, size=12.5, lh=19)
    b.append(arrow([(mx, post_y + 78), (mx, post_y + 118)]))
    act(post_y + 118, 900, 72, [
        "Di luar tick — Auto-pilot frontend / Worker CLI:",
        "Bila target_tercapai → POST /api/kolam/{id}/siklus/next (KolamCycleService::advance):",
        "tutup siklus aktif (bobot/biomassa akhir, jumlah_mati); aktifkan siklus pending + resetForCycle;",
        "jika tidak ada siklus pending → kolam selesai & auto_pilot_aktif = false"
    ], fill="#fff7e8", stroke=AMBER_BORDER, size=12.2, lh=18)
    write_svg("05_activity_simulasi", svg(W, H, "".join(b)), png_width=3600)


if __name__ == "__main__":
    diagram_arsitektur()
    diagram_usecase()
    diagram_alur()
    diagram_erd()
    diagram_aktivitas()
