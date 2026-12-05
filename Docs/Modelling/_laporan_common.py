"""Helper pembuat dokumen .docx sesuai format laporan.

Format: Times New Roman 12 pt, spasi 1,15, margin 2,54 cm, tabel kotak biasa
tanpa tema, gambar boleh berwarna.
"""

from __future__ import annotations

import re
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

FONT = "Times New Roman"
SIZE = Pt(12)


def _set_run_font(run) -> None:
    run.font.name = FONT
    run.font.size = SIZE
    run.font.color.rgb = RGBColor(0, 0, 0)
    rpr = run._element.get_or_add_rPr()
    rfonts = rpr.find(qn("w:rFonts"))
    if rfonts is None:
        rfonts = OxmlElement("w:rFonts")
        rpr.append(rfonts)
    for attr in ("w:ascii", "w:hAnsi", "w:eastAsia", "w:cs"):
        rfonts.set(qn(attr), FONT)


def new_document() -> Document:
    doc = Document()

    section = doc.sections[0]
    section.top_margin = Cm(2.54)
    section.bottom_margin = Cm(2.54)
    section.left_margin = Cm(2.54)
    section.right_margin = Cm(2.54)

    normal = doc.styles["Normal"]
    normal.font.name = FONT
    normal.font.size = SIZE
    normal.font.color.rgb = RGBColor(0, 0, 0)
    normal.paragraph_format.line_spacing = 1.15
    normal.paragraph_format.space_before = Pt(0)
    normal.paragraph_format.space_after = Pt(6)
    rpr = normal.element.get_or_add_rPr()
    rfonts = rpr.find(qn("w:rFonts"))
    if rfonts is None:
        rfonts = OxmlElement("w:rFonts")
        rpr.append(rfonts)
    for attr in ("w:ascii", "w:hAnsi", "w:eastAsia", "w:cs"):
        rfonts.set(qn(attr), FONT)

    for name, before, after in (
        ("Title", 0, 6),
        ("Heading 1", 18, 6),
        ("Heading 2", 12, 4),
        ("Heading 3", 10, 4),
        ("Caption", 4, 10),
    ):
        try:
            style = doc.styles[name]
        except KeyError:
            continue
        style.font.name = FONT
        style.font.size = SIZE
        style.font.bold = name != "Caption"
        style.font.italic = name == "Caption"
        style.font.color.rgb = RGBColor(0, 0, 0)
        style.paragraph_format.line_spacing = 1.15
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)
        style.paragraph_format.keep_with_next = name.startswith("Heading")

    return doc


def _tulis_inline(par, teks: str, miring: bool = False) -> None:
    """Menulis teks dengan penanda **tebal** dan *miring* sederhana.

    Tanda kutip terbalik (`) dipakai untuk nama berkas; penandanya dibuang
    karena laporan memakai satu jenis huruf.
    """
    teks = teks.replace("`", "")
    pola = re.compile(r"(\*\*.+?\*\*|\*.+?\*)")
    posisi = 0
    for cocok in pola.finditer(teks):
        if cocok.start() > posisi:
            run = par.add_run(teks[posisi:cocok.start()])
            _set_run_font(run)
            run.italic = miring
        potongan = cocok.group(0)
        if potongan.startswith("**"):
            run = par.add_run(potongan[2:-2])
            run.bold = True
        else:
            run = par.add_run(potongan[1:-1])
            run.italic = True
        _set_run_font(run)
        posisi = cocok.end()
    if posisi < len(teks):
        run = par.add_run(teks[posisi:])
        _set_run_font(run)
        run.italic = miring


def judul(doc: Document, teks: str, sub: str | None = None) -> None:
    par = doc.add_paragraph(style="Title")
    par.alignment = WD_ALIGN_PARAGRAPH.CENTER
    par.paragraph_format.space_after = Pt(2)
    run = par.add_run(teks)
    _set_run_font(run)
    run.bold = True

    if sub:
        par2 = doc.add_paragraph()
        par2.alignment = WD_ALIGN_PARAGRAPH.CENTER
        par2.paragraph_format.space_after = Pt(14)
        run2 = par2.add_run(sub)
        _set_run_font(run2)
        run2.italic = True


def h1(doc: Document, teks: str) -> None:
    par = doc.add_paragraph(style="Heading 1")
    run = par.add_run(teks)
    _set_run_font(run)
    run.bold = True


def h2(doc: Document, teks: str) -> None:
    par = doc.add_paragraph(style="Heading 2")
    run = par.add_run(teks)
    _set_run_font(run)
    run.bold = True


def h3(doc: Document, teks: str) -> None:
    par = doc.add_paragraph(style="Heading 3")
    run = par.add_run(teks)
    _set_run_font(run)
    run.bold = True


def p(doc: Document, teks: str, spasi_setelah: int = 6) -> None:
    par = doc.add_paragraph()
    par.paragraph_format.space_after = Pt(spasi_setelah)
    par.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    _tulis_inline(par, teks)


def butir(doc: Document, teks: str) -> None:
    par = doc.add_paragraph(style="List Bullet")
    par.paragraph_format.space_after = Pt(3)
    par.paragraph_format.line_spacing = 1.15
    _tulis_inline(par, teks)


def bernomor(doc: Document, teks: str) -> None:
    par = doc.add_paragraph(style="List Number")
    par.paragraph_format.space_after = Pt(3)
    par.paragraph_format.line_spacing = 1.15
    _tulis_inline(par, teks)


def rumus(doc: Document, teks: str) -> None:
    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.CENTER
    par.paragraph_format.space_before = Pt(6)
    par.paragraph_format.space_after = Pt(8)
    run = par.add_run(teks)
    _set_run_font(run)
    run.italic = True


def _set_borders(tabel) -> None:
    tbl_pr = tabel._tbl.tblPr
    borders = OxmlElement("w:tblBorders")
    for sisi in ("top", "left", "bottom", "right", "insideH", "insideV"):
        el = OxmlElement(f"w:{sisi}")
        el.set(qn("w:val"), "single")
        el.set(qn("w:sz"), "4")
        el.set(qn("w:space"), "0")
        el.set(qn("w:color"), "000000")
        borders.append(el)
    tbl_pr.append(borders)


def _cegah_baris_terbelah(tabel) -> None:
    """Baris tabel tidak boleh terpotong di antara dua halaman."""
    for row in tabel.rows:
        tr_pr = row._tr.get_or_add_trPr()
        cant_split = OxmlElement("w:cantSplit")
        tr_pr.append(cant_split)


def _jaga_tabel_utuh(tabel, jumlah_baris: int) -> None:
    """Tabel pendek dipindah utuh ke halaman berikutnya, bukan terbelah.

    Diterapkan hanya bila tabel muat dalam satu halaman. Untuk tabel panjang,
    header yang berulang sudah cukup.
    """
    if jumlah_baris > 9:
        return

    semua = tabel.rows
    for row in semua[:-1]:
        for sel in row.cells:
            for par in sel.paragraphs:
                par.paragraph_format.keep_with_next = True


def _ulang_header(tabel) -> None:
    """Baris pertama menjadi header yang berulang pada halaman berikutnya."""
    tr_pr = tabel.rows[0]._tr.get_or_add_trPr()
    tbl_header = OxmlElement("w:tblHeader")
    tbl_header.set(qn("w:val"), "true")
    tr_pr.append(tbl_header)


def tabel(doc: Document, judul_tabel: str, kepala: list[str], baris: list[list[str]],
          lebar: list[float] | None = None) -> None:
    if judul_tabel:
        cap = doc.add_paragraph()
        cap.paragraph_format.space_before = Pt(8)
        cap.paragraph_format.space_after = Pt(4)
        cap.paragraph_format.keep_with_next = True
        run = cap.add_run(judul_tabel)
        _set_run_font(run)
        run.bold = True

    tabel_doc = doc.add_table(rows=1, cols=len(kepala))
    tabel_doc.alignment = WD_TABLE_ALIGNMENT.CENTER
    tabel_doc.autofit = True
    _set_borders(tabel_doc)

    kepala_row = tabel_doc.rows[0]
    for i, teks in enumerate(kepala):
        sel = kepala_row.cells[i]
        sel.text = ""
        par = sel.paragraphs[0]
        par.paragraph_format.space_before = Pt(2)
        par.paragraph_format.space_after = Pt(2)
        par.paragraph_format.line_spacing = 1.0
        run = par.add_run(teks)
        _set_run_font(run)
        run.bold = True

    for nilai in baris:
        row = tabel_doc.add_row()
        for i, teks in enumerate(nilai):
            sel = row.cells[i]
            sel.text = ""
            par = sel.paragraphs[0]
            par.paragraph_format.space_before = Pt(2)
            par.paragraph_format.space_after = Pt(2)
            par.paragraph_format.line_spacing = 1.0
            run = par.add_run(str(teks))
            _set_run_font(run)

    if lebar:
        total = sum(lebar)
        batas = 15.6
        if total > batas:
            lebar = [cm * batas / total for cm in lebar]
        for row in tabel_doc.rows:
            for i, cm in enumerate(lebar):
                row.cells[i].width = Cm(cm)

    _cegah_baris_terbelah(tabel_doc)
    _ulang_header(tabel_doc)
    _jaga_tabel_utuh(tabel_doc, len(baris))

    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def gambar(doc: Document, lokasi: Path, judul_gambar: str, lebar_cm: float = 15.5) -> None:
    if not Path(lokasi).exists():
        return
    doc.add_picture(str(lokasi), width=Cm(lebar_cm))
    doc.paragraphs[-1].alignment = WD_ALIGN_PARAGRAPH.CENTER
    doc.paragraphs[-1].paragraph_format.space_before = Pt(6)
    doc.paragraphs[-1].paragraph_format.space_after = Pt(2)

    cap = doc.add_paragraph(style="Caption")
    cap.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cap.paragraph_format.space_after = Pt(10)
    run = cap.add_run(judul_gambar)
    _set_run_font(run)
    run.italic = True


def kotak_catatan(doc: Document, judul_kotak: str, isi: list[str]) -> None:
    """Kotak ringkas satu sel untuk menarik perhatian pembaca."""
    tabel_doc = doc.add_table(rows=1, cols=1)
    tabel_doc.alignment = WD_TABLE_ALIGNMENT.CENTER
    _set_borders(tabel_doc)
    sel = tabel_doc.rows[0].cells[0]
    sel.text = ""

    par = sel.paragraphs[0]
    par.paragraph_format.space_before = Pt(2)
    par.paragraph_format.space_after = Pt(4)
    run = par.add_run(judul_kotak)
    _set_run_font(run)
    run.bold = True

    for teks in isi:
        par2 = sel.add_paragraph()
        par2.paragraph_format.space_after = Pt(3)
        par2.paragraph_format.line_spacing = 1.15
        par2.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
        _tulis_inline(par2, teks)

    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def simpan(doc: Document, lokasi: Path) -> None:
    lokasi.parent.mkdir(parents=True, exist_ok=True)
    doc.save(str(lokasi))
    print(f"tersimpan: {lokasi}")
