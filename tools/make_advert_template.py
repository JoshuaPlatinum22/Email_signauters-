#!/usr/bin/env python3
"""Make the Word job advert template that staff download from the [unelife_job_submit] page.

Run from the repo root:  python3 tools/make_advert_template.py
Output: wordpress-plugins/unelife-job-board/assets/job-advert-template.docx
"""
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "wordpress-plugins" / "unelife-job-board" / "assets" / "job-advert-template.docx"

GREEN = RGBColor(0x92, 0xBD, 0x3E)
GREEN_DARK = RGBColor(0x55, 0x7A, 0x1C)
CHARCOAL = RGBColor(0x29, 0x29, 0x29)
HINT = RGBColor(0x80, 0x86, 0x80)


def shade(cell, hex_fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), hex_fill)
    tc_pr.append(shd)


def borders(table, color="DFE3DA"):
    tbl_pr = table._tbl.tblPr
    b = OxmlElement("w:tblBorders")
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        el = OxmlElement(f"w:{edge}")
        el.set(qn("w:val"), "single")
        el.set(qn("w:sz"), "6")
        el.set(qn("w:color"), color)
        b.append(el)
    tbl_pr.append(b)


def hint(paragraph, text):
    run = paragraph.add_run(text)
    run.italic = True
    run.font.color.rgb = HINT
    return run


def heading(doc, text):
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(11)
    p.paragraph_format.space_after = Pt(4)
    p.paragraph_format.keep_with_next = True
    run = p.add_run(text)
    run.bold = True
    run.font.size = Pt(14)
    run.font.color.rgb = GREEN_DARK
    return p


def main():
    doc = Document()
    sec = doc.sections[0]
    sec.page_height, sec.page_width = Cm(29.7), Cm(21.0)
    sec.left_margin = sec.right_margin = Cm(2.0)
    sec.top_margin = sec.bottom_margin = Cm(1.5)

    normal = doc.styles["Normal"]
    normal.font.name = "Arial"
    normal.element.rPr.rFonts.set(qn("w:eastAsia"), "Arial")
    normal.font.size = Pt(10.5)
    normal.font.color.rgb = CHARCOAL
    normal.paragraph_format.space_after = Pt(4)

    # Banner.
    banner = doc.add_table(rows=1, cols=1)
    banner.alignment = WD_TABLE_ALIGNMENT.CENTER
    cell = banner.rows[0].cells[0]
    shade(cell, "292929")
    p = cell.paragraphs[0]
    p.paragraph_format.space_before = Pt(8)
    r = p.add_run("UNE Life")
    r.bold = True
    r.font.size = Pt(22)
    r.font.color.rgb = GREEN
    p = cell.add_paragraph()
    p.paragraph_format.space_after = Pt(8)
    r = p.add_run("Job advert template")
    r.font.size = Pt(13)
    r.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)

    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(10)
    r = p.add_run("How to use this template: ")
    r.bold = True
    p.add_run(
        "replace the grey text with your own, delete any section you don't need, then save the file "
        "(PDF is best) and upload it on the website's Submit a job page using “Upload a job advert”. "
        "The job is checked before it goes live."
    )

    heading(doc, "Job title")
    hint(doc.add_paragraph(), "e.g. Barista – Café Life")

    heading(doc, "Job details")
    rows = [
        ("Area", "e.g. Café Life, The Bistro, Sport UNE, Events & Catering"),
        ("Job type", "Casual / Part-time / Full-time / Fixed-term contract / Volunteer"),
        ("Location", "e.g. Armidale campus"),
        ("Pay", "e.g. $31.20 per hour + super"),
        ("Hours", "e.g. 15–20 hours per week, including weekends"),
        ("Start date", "e.g. ASAP, or February 2027"),
        ("Applications close", "e.g. Friday 19 December 2026"),
    ]
    table = doc.add_table(rows=len(rows), cols=2)
    table.autofit = False
    borders(table)
    table.columns[0].width, table.columns[1].width = Cm(4.6), Cm(12.4)
    for i, (label, example) in enumerate(rows):
        left, right = table.rows[i].cells
        left.width, right.width = Cm(4.6), Cm(12.4)
        shade(left, "EEF5E0")
        lr = left.paragraphs[0].add_run(label)
        lr.bold = True
        hint(right.paragraphs[0], example)

    heading(doc, "Short summary")
    hint(doc.add_paragraph(), "One or two sentences that make people want to read more. This shows on the job board.")

    heading(doc, "About the role")
    hint(doc.add_paragraph(), "What the job is, the team it's in and what a typical shift or week looks like.")

    heading(doc, "Key responsibilities")
    for text in ("e.g. Prepare and serve coffee and food to a high standard",
                 "e.g. Keep the café clean, safe and well stocked",
                 "e.g. Handle cash and card payments"):
        hint(doc.add_paragraph(style="List Bullet"), text)

    heading(doc, "About you")
    for text in ("e.g. 12 months' barista experience",
                 "e.g. RSA certificate (or willing to get one)",
                 "e.g. Available weekday mornings"):
        hint(doc.add_paragraph(style="List Bullet"), text)

    heading(doc, "What we offer")
    for text in ("e.g. Staff discounts across UNE Life venues",
                 "e.g. Flexible shifts that fit around study",
                 "e.g. Training and development"):
        hint(doc.add_paragraph(style="List Bullet"), text)

    heading(doc, "How to apply")
    p = doc.add_paragraph("Email your resume and a short cover letter to ")
    hint(p, "jobs@unelife.com.au")
    p.add_run(", addressed to ")
    hint(p, "Name, Job title")
    p.add_run(", by ")
    hint(p, "closing date")
    p.add_run(".")
    p = doc.add_paragraph("Questions about the role? Contact ")
    hint(p, "name")
    p.add_run(" on ")
    hint(p, "phone")
    p.add_run(" or ")
    hint(p, "email")
    p.add_run(".")

    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(16)
    p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    r = p.add_run(
        "UNE Life is an equal opportunity employer. We welcome applications from Aboriginal and Torres "
        "Strait Islander people, people with disability, and people of all backgrounds, genders and ages."
    )
    r.italic = True
    r.font.size = Pt(9.5)
    r.font.color.rgb = HINT

    doc.core_properties.title = "UNE Life job advert template"
    doc.core_properties.author = "UNE Life"
    OUT.parent.mkdir(parents=True, exist_ok=True)
    doc.save(OUT)
    print("Wrote", OUT)


if __name__ == "__main__":
    main()
