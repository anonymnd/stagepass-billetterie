"""Build the one-page concept note PDF from NOTE_CONCEPTUELLE.md.

Usage:  python docs/note/build_note.py
Output: docs/note/note-conceptuelle.pdf (must stay on ONE page: the script fails otherwise)
"""

from __future__ import annotations

import os
import re
import sys
from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.units import cm
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import Paragraph, SimpleDocTemplate, Spacer

HERE = Path(__file__).resolve().parent
SOURCE = HERE / "NOTE_CONCEPTUELLE.md"
OUT = HERE / "note-conceptuelle.pdf"

FONTS = Path(os.environ.get("WINDIR", "C:/Windows")) / "Fonts"
if (FONTS / "calibri.ttf").exists():
    for name, file in {"Body": "calibri.ttf", "Body-Bold": "calibrib.ttf", "Body-Italic": "calibrii.ttf", "Body-BoldItalic": "calibriz.ttf"}.items():
        pdfmetrics.registerFont(TTFont(name, str(FONTS / file)))
    pdfmetrics.registerFontFamily("Body", normal="Body", bold="Body-Bold", italic="Body-Italic", boldItalic="Body-BoldItalic")
    F, FB = "Body", "Body-Bold"
else:
    F, FB = "Helvetica", "Helvetica-Bold"

NAVY = colors.HexColor("#1E3A5F")
INK = colors.HexColor("#1F2937")
GREY = colors.HexColor("#64748B")

title = ParagraphStyle("title", fontName=FB, fontSize=20, leading=24, textColor=NAVY, spaceAfter=1)
subtitle = ParagraphStyle("subtitle", fontName=F, fontSize=10.5, leading=13, textColor=GREY, spaceAfter=8)
h2 = ParagraphStyle("h2", fontName=FB, fontSize=12.5, leading=15, textColor=NAVY, spaceBefore=9, spaceAfter=3)
body = ParagraphStyle("body", fontName=F, fontSize=10.6, leading=14, textColor=INK, spaceAfter=2)
bullet = ParagraphStyle("bullet", parent=body, leftIndent=10, bulletIndent=1, spaceAfter=1)


def inline(text: str) -> str:
    """Minimal Markdown inline -> ReportLab markup (bold, italic, code)."""
    text = text.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")
    text = re.sub(r"\*\*(.+?)\*\*", r"<b>\1</b>", text)
    text = re.sub(r"\*(.+?)\*", r"<i>\1</i>", text)
    text = re.sub(r"`(.+?)`", r"<font face='Courier' size='9.4'>\1</font>", text)
    return text


def story() -> list:
    flow: list = []
    paragraph: list[str] = []

    def flush() -> None:
        if paragraph:
            flow.append(Paragraph(inline(" ".join(paragraph)), body))
            paragraph.clear()

    for raw in SOURCE.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line:
            flush()
        elif line.startswith("# "):
            flow.append(Paragraph(inline(line[2:]), title))
        elif line.startswith("## "):
            flush()
            flow.append(Paragraph(inline(line[3:]), h2))
        elif line.startswith("*") and line.endswith("*") and not line.startswith("**"):
            flow.append(Paragraph(inline(line.strip("*")), subtitle))
        elif line.startswith("- "):
            flush()
            flow.append(Paragraph(inline(line[2:]), bullet, bulletText="•"))
        elif raw.startswith("  ") and flow and isinstance(flow[-1], Paragraph) and flow[-1].style is bullet:
            previous = flow.pop()
            flow.append(Paragraph(previous.text + " " + inline(line), bullet, bulletText="•"))
        else:
            paragraph.append(line)
    flush()
    return flow


def main() -> int:
    doc = SimpleDocTemplate(str(OUT), pagesize=A4, leftMargin=1.7 * cm, rightMargin=1.7 * cm, topMargin=1.4 * cm,
                            bottomMargin=1.2 * cm, title="StagePass — Note conceptuelle", author="StagePass")
    doc.build(story())
    pages = doc.page
    print(f"Written {OUT} ({pages} page)")
    if pages != 1:
        print("ERROR: the concept note must fit on one page.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
