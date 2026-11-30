"""Build the StagePass Software Requirements Specification (cahier des charges) as a PDF.

Usage:
    1. Render the UML diagrams:  java -jar plantuml.jar -tpng -o ../img diagrams/[0-9]*.puml
    2. Build the document:       python docs/spec/build_spec.py

Output: docs/spec/StagePass-Specification.pdf
"""

from __future__ import annotations

import os
from datetime import date
from pathlib import Path

from PIL import Image as PILImage
from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER, TA_LEFT
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.units import cm
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import (
    BaseDocTemplate,
    Frame,
    Image,
    KeepTogether,
    NextPageTemplate,
    PageBreak,
    PageBreakIfNotEmpty,
    PageTemplate,
    Paragraph,
    Spacer,
    Table,
    TableStyle,
)
from reportlab.platypus.tableofcontents import TableOfContents

# --------------------------------------------------------------------------- #
# Document metadata — edit these before submitting.
# --------------------------------------------------------------------------- #
PROJECT = "StagePass"
DOC_TITLE = "Software Requirements Specification"
DOC_SUBTITLE = "Online and box-office ticketing for a 400-seat performance venue"
AUTHOR = "[Candidate name]"
VERSION = "1.0"
DOC_DATE = date(2026, 11, 30)
REPO_URL = "github.com/anonymnd/stagepass-billetterie"

HERE = Path(__file__).resolve().parent
IMG = HERE / "img"
OUT = HERE / "StagePass-Specification.pdf"

# --------------------------------------------------------------------------- #
# Fonts and colours
# --------------------------------------------------------------------------- #
FONT_DIR = Path(os.environ.get("WINDIR", "C:/Windows")) / "Fonts"


def _register_fonts() -> tuple[str, str, str, str]:
    """Use Calibri when present (Windows), otherwise fall back to Helvetica."""
    files = {
        "Body": "calibri.ttf",
        "Body-Bold": "calibrib.ttf",
        "Body-Italic": "calibrii.ttf",
        "Body-BoldItalic": "calibriz.ttf",
    }
    if all((FONT_DIR / f).exists() for f in files.values()):
        for name, f in files.items():
            pdfmetrics.registerFont(TTFont(name, str(FONT_DIR / f)))
        pdfmetrics.registerFontFamily(
            "Body", normal="Body", bold="Body-Bold", italic="Body-Italic", boldItalic="Body-BoldItalic"
        )
        return "Body", "Body-Bold", "Body-Italic", "Body-BoldItalic"
    return "Helvetica", "Helvetica-Bold", "Helvetica-Oblique", "Helvetica-BoldOblique"


F, FB, FI, FBI = _register_fonts()

NAVY = colors.HexColor("#1E3A5F")
BLUE = colors.HexColor("#2563EB")
SKY = colors.HexColor("#DBEAFE")
PALE = colors.HexColor("#F1F5F9")
GREY = colors.HexColor("#64748B")
LINE = colors.HexColor("#CBD5E1")
INK = colors.HexColor("#1F2937")
AMBER = colors.HexColor("#D97706")

PAGE_W, PAGE_H = A4
MARGIN_X = 2.2 * cm
MARGIN_TOP = 2.4 * cm
MARGIN_BOTTOM = 2.2 * cm
CONTENT_W = PAGE_W - 2 * MARGIN_X

# --------------------------------------------------------------------------- #
# Paragraph styles
# --------------------------------------------------------------------------- #
S = {
    "body": ParagraphStyle("body", fontName=F, fontSize=10.5, leading=14.5, textColor=INK, spaceAfter=6),
    "small": ParagraphStyle("small", fontName=F, fontSize=9, leading=11.5, textColor=INK),
    "cell": ParagraphStyle("cell", fontName=F, fontSize=9, leading=11.5, textColor=INK),
    "cellb": ParagraphStyle("cellb", fontName=FB, fontSize=9, leading=11.5, textColor=INK),
    "head": ParagraphStyle("head", fontName=FB, fontSize=9, leading=11.5, textColor=colors.white),
    "bullet": ParagraphStyle(
        "bullet", fontName=F, fontSize=10.5, leading=14.5, textColor=INK, leftIndent=14, bulletIndent=3, spaceAfter=2
    ),
    "h1": ParagraphStyle(
        "h1", fontName=FB, fontSize=19, leading=23, textColor=NAVY, spaceBefore=4, spaceAfter=10
    ),
    "h2": ParagraphStyle("h2", fontName=FB, fontSize=13.5, leading=17, textColor=NAVY, spaceBefore=12, spaceAfter=6),
    "h3": ParagraphStyle("h3", fontName=FB, fontSize=11.5, leading=15, textColor=BLUE, spaceBefore=8, spaceAfter=4),
    "caption": ParagraphStyle(
        "caption", fontName=FI, fontSize=9, leading=11, textColor=GREY, alignment=TA_CENTER, spaceBefore=4, spaceAfter=12
    ),
    "frontTitle": ParagraphStyle("frontTitle", fontName=FB, fontSize=19, leading=23, textColor=NAVY, spaceAfter=14),
    "note": ParagraphStyle(
        "note", fontName=F, fontSize=10, leading=13.5, textColor=INK, backColor=colors.HexColor("#FFFBEB"),
        borderColor=AMBER, borderWidth=0.6, borderPadding=7, spaceBefore=6, spaceAfter=12, leftIndent=7, rightIndent=7,
    ),
}

# TOC level styles
TOC_STYLES = [
    ParagraphStyle("toc0", fontName=FB, fontSize=10.5, leading=15, leftIndent=0, textColor=NAVY, spaceBefore=4),
    ParagraphStyle("toc1", fontName=F, fontSize=10, leading=13.5, leftIndent=16, textColor=INK),
    ParagraphStyle("toc2", fontName=F, fontSize=9.5, leading=12.5, leftIndent=32, textColor=GREY),
]
LIST_STYLE = [ParagraphStyle("lof", fontName=F, fontSize=10, leading=14, leftIndent=0, textColor=INK)]


# --------------------------------------------------------------------------- #
# Document template with TOC / list of figures / list of tables support
# --------------------------------------------------------------------------- #
class ListOf(TableOfContents):
    """A TableOfContents that listens to a custom notification kind (figures, tables)."""

    def __init__(self, kind: str, **kw):
        super().__init__(**kw)
        self.kind = kind

    def notify(self, kind, stuff):
        if kind == self.kind:
            self.addEntry(*stuff)


class SpecDoc(BaseDocTemplate):
    def __init__(self, filename: str, **kw):
        super().__init__(filename, pagesize=A4, **kw)
        frame = Frame(MARGIN_X, MARGIN_BOTTOM, CONTENT_W, PAGE_H - MARGIN_TOP - MARGIN_BOTTOM, id="main",
                      leftPadding=0, rightPadding=0, topPadding=0, bottomPadding=0)
        self.addPageTemplates([
            PageTemplate(id="cover", frames=[frame], onPage=draw_cover),
            PageTemplate(id="body", frames=[frame], onPage=draw_page),
        ])

    def afterFlowable(self, flowable):
        entry = getattr(flowable, "_entry", None)
        if not entry:
            return
        kind, level, text, key = entry
        self.canv.bookmarkPage(key)
        if kind == "TOCEntry":
            self.canv.addOutlineEntry(text, key, level=level, closed=level > 0)
        self.notify(kind, (level, text, self.page, key))


def draw_cover(canv, doc):
    canv.saveState()
    # Navy band
    canv.setFillColor(NAVY)
    canv.rect(0, PAGE_H - 11.5 * cm, PAGE_W, 11.5 * cm, stroke=0, fill=1)
    canv.setFillColor(BLUE)
    canv.rect(0, PAGE_H - 11.8 * cm, PAGE_W, 0.3 * cm, stroke=0, fill=1)

    canv.setFillColor(colors.HexColor("#93C5FD"))
    canv.setFont(FB, 10)
    canv.drawString(MARGIN_X, PAGE_H - 2.6 * cm, "PFE CHALLENGE EMC  ·  SUBJECT 1  ·  THEATRE TICKETING")

    canv.setFillColor(colors.white)
    canv.setFont(FB, 44)
    canv.drawString(MARGIN_X, PAGE_H - 5.4 * cm, PROJECT)
    canv.setFont(F, 20)
    canv.drawString(MARGIN_X, PAGE_H - 6.7 * cm, DOC_TITLE)
    canv.setFont(FI, 13)
    canv.setFillColor(colors.HexColor("#CBD5E1"))
    canv.drawString(MARGIN_X, PAGE_H - 7.6 * cm, "Cahier des charges")
    canv.setFont(F, 12.5)
    canv.setFillColor(colors.white)
    canv.drawString(MARGIN_X, PAGE_H - 9.6 * cm, DOC_SUBTITLE)

    # Information block
    rows = [
        ("Project", "StagePass ticketing platform"),
        ("Document", "Software Requirements Specification (SRS)"),
        ("Version", VERSION),
        ("Status", "Baseline for development"),
        ("Date", DOC_DATE.strftime("%d %B %Y")),
        ("Author", AUTHOR),
        ("Client", "Education Media Company (challenge sponsor)"),
        ("Repository", REPO_URL),
        ("Stack", "Symfony 7.4 · PHP 8.2+ · MySQL 8 · Doctrine · Docker"),
    ]
    y = PAGE_H - 14 * cm
    for label, value in rows:
        canv.setFillColor(GREY)
        canv.setFont(FB, 10)
        canv.drawString(MARGIN_X, y, label.upper())
        canv.setFillColor(INK)
        canv.setFont(F, 11.5)
        canv.drawString(MARGIN_X + 4 * cm, y, value)
        canv.setStrokeColor(LINE)
        canv.setLineWidth(0.4)
        canv.line(MARGIN_X, y - 0.3 * cm, PAGE_W - MARGIN_X, y - 0.3 * cm)
        y -= 1.05 * cm

    canv.setFillColor(GREY)
    canv.setFont(FI, 9)
    canv.drawString(MARGIN_X, 1.6 * cm, "Deadline: Wednesday 2 December 2026, 22:00 (Morocco time)")
    canv.drawRightString(PAGE_W - MARGIN_X, 1.6 * cm, "Confidential — for evaluation only")
    canv.restoreState()


def draw_page(canv, doc):
    canv.saveState()
    canv.setStrokeColor(LINE)
    canv.setLineWidth(0.5)
    canv.line(MARGIN_X, PAGE_H - 1.6 * cm, PAGE_W - MARGIN_X, PAGE_H - 1.6 * cm)
    canv.setFont(FB, 8.5)
    canv.setFillColor(NAVY)
    canv.drawString(MARGIN_X, PAGE_H - 1.35 * cm, PROJECT)
    canv.setFont(F, 8.5)
    canv.setFillColor(GREY)
    canv.drawRightString(PAGE_W - MARGIN_X, PAGE_H - 1.35 * cm, f"{DOC_TITLE} · v{VERSION}")
    canv.line(MARGIN_X, 1.5 * cm, PAGE_W - MARGIN_X, 1.5 * cm)
    canv.drawString(MARGIN_X, 1.05 * cm, DOC_DATE.strftime("%d %B %Y"))
    canv.drawRightString(PAGE_W - MARGIN_X, 1.05 * cm, f"Page {doc.page}")
    canv.restoreState()


# --------------------------------------------------------------------------- #
# Story helpers
# --------------------------------------------------------------------------- #
story: list = []
_pending: list = []  # headings waiting to be kept together with the next block


def emit(*flowables):
    """Append flowables, keeping any pending headings on the same page as the first one."""
    global _pending
    if _pending:
        first = flowables[0]
        inner = first._content if isinstance(first, KeepTogether) else [first]
        story.append(KeepTogether([*_pending, *inner]))
        _pending = []
        flowables = flowables[1:]
    story.extend(flowables)


_counters = {"h1": 0, "h2": 0, "h3": 0, "fig": 0, "tab": 0, "key": 0}


def _key() -> str:
    _counters["key"] += 1
    return f"k{_counters['key']}"


def h1(text: str, new_page: bool = True):
    if new_page:
        story.append(PageBreakIfNotEmpty())
    _counters["h1"] += 1
    _counters["h2"] = _counters["h3"] = 0
    label = f"{_counters['h1']}. {text}"
    p = Paragraph(label, S["h1"])
    p._entry = ("TOCEntry", 0, label, _key())
    story.append(KeepTogether([p, _rule()]))


def h2(text: str):
    _counters["h2"] += 1
    _counters["h3"] = 0
    label = f"{_counters['h1']}.{_counters['h2']} {text}"
    p = Paragraph(label, S["h2"])
    p._entry = ("TOCEntry", 1, label, _key())
    _pending.append(p)


def h3(text: str):
    _counters["h3"] += 1
    label = f"{_counters['h1']}.{_counters['h2']}.{_counters['h3']} {text}"
    p = Paragraph(label, S["h3"])
    p._entry = ("TOCEntry", 2, label, _key())
    _pending.append(p)


def appendix(letter: str, text: str):
    story.append(PageBreakIfNotEmpty())
    label = f"Appendix {letter}. {text}"
    p = Paragraph(label, S["h1"])
    p._entry = ("TOCEntry", 0, label, _key())
    story.append(KeepTogether([p, _rule()]))


def _rule():
    t = Table([[""]], colWidths=[CONTENT_W], rowHeights=[2])
    t.setStyle(TableStyle([("LINEABOVE", (0, 0), (-1, 0), 1.2, BLUE)]))
    return t


def p(text: str, style: str = "body"):
    emit(Paragraph(text, S[style]))


def note(text: str):
    emit(Paragraph(text, S["note"]))


def bullets(items: list[str]):
    for it in items:
        emit(Paragraph(it, S["bullet"], bulletText="•"))


def figure(filename: str, caption: str, max_h: float = 17.5 * cm, width_ratio: float = 1.0):
    """Add a captioned image scaled to fit the content width and max_h."""
    path = IMG / filename
    with PILImage.open(path) as im:
        w, h = im.size
    max_w = CONTENT_W * width_ratio
    scale = min(max_w / w, max_h / h)
    img = Image(str(path), width=w * scale, height=h * scale)
    _counters["fig"] += 1
    label = f"Figure {_counters['fig']}: {caption}"
    cap = Paragraph(label, S["caption"])
    cap._entry = ("LOF", 0, label, _key())
    emit(KeepTogether([img, cap]))


def table(header: list[str], rows: list[list[str]], widths: list[float], caption: str, first_bold: bool = True):
    """Add a captioned table. widths are fractions of the content width."""
    data = [[Paragraph(h, S["head"]) for h in header]]
    for r in rows:
        data.append([
            Paragraph(str(c), S["cellb"] if (i == 0 and first_bold) else S["cell"]) for i, c in enumerate(r)
        ])
    t = Table(data, colWidths=[w * CONTENT_W for w in widths], repeatRows=1)
    t.setStyle(TableStyle([
        ("BACKGROUND", (0, 0), (-1, 0), NAVY),
        ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, PALE]),
        ("GRID", (0, 0), (-1, -1), 0.4, LINE),
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("LEFTPADDING", (0, 0), (-1, -1), 5),
        ("RIGHTPADDING", (0, 0), (-1, -1), 5),
        ("TOPPADDING", (0, 0), (-1, -1), 4),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
    ]))
    _counters["tab"] += 1
    label = f"Table {_counters['tab']}: {caption}"
    cap = Paragraph(label, S["caption"])
    cap._entry = ("LOT", 0, label, _key())
    emit(KeepTogether([Spacer(1, 4), t, cap]))


def use_case(uc_id: str, name: str, fields: list[tuple[str, str]]):
    data = [[Paragraph(f"{uc_id} — {name}", S["head"]), ""]]
    for k, v in fields:
        data.append([Paragraph(k, S["cellb"]), Paragraph(v, S["cell"])])
    t = Table(data, colWidths=[0.22 * CONTENT_W, 0.78 * CONTENT_W])
    t.setStyle(TableStyle([
        ("SPAN", (0, 0), (-1, 0)),
        ("BACKGROUND", (0, 0), (-1, 0), NAVY),
        ("BACKGROUND", (0, 1), (0, -1), SKY),
        ("GRID", (0, 0), (-1, -1), 0.4, LINE),
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("LEFTPADDING", (0, 0), (-1, -1), 5),
        ("RIGHTPADDING", (0, 0), (-1, -1), 5),
        ("TOPPADDING", (0, 0), (-1, -1), 4),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
    ]))
    _counters["tab"] += 1
    label = f"Table {_counters['tab']}: Use case description {uc_id} — {name}"
    cap = Paragraph(label, S["caption"])
    cap._entry = ("LOT", 0, label, _key())
    emit(KeepTogether([Spacer(1, 4), t, cap]))


# =========================================================================== #
# FRONT MATTER
# =========================================================================== #
story.append(NextPageTemplate("body"))
story.append(PageBreak())

story.append(Paragraph("Document control", S["frontTitle"]))
story.append(_rule())
story.append(Spacer(1, 6))
p("<b>Version history</b>")
table(
    ["Version", "Date", "Author", "Changes"],
    [
        ["0.1", "30/11/2026", AUTHOR, "Reading of the brief, scope and actors identified."],
        ["0.5", "30/11/2026", AUTHOR, "Domain model, UML diagrams and business rules."],
        ["1.0", "30/11/2026", AUTHOR, "Complete baseline: requirements, architecture, test plan, planning."],
    ],
    [0.12, 0.15, 0.25, 0.48],
    "Version history",
)
p("<b>Distribution and approval</b>")
table(
    ["Role", "Name", "Responsibility", "Approval"],
    [
        ["Author / developer", AUTHOR, "Writes, implements and maintains this specification.", "Author"],
        ["Client representative", "EMC evaluation team", "Validates scope and business rules.", "Pending"],
        ["Technical reviewer", "EMC evaluation team", "Reviews architecture, tests and delivery.", "Pending"],
    ],
    [0.22, 0.22, 0.4, 0.16],
    "Distribution and approval",
)
note(
    "<b>How to read this document.</b> Each requirement has a stable identifier "
    "(<b>FR</b> functional, <b>NFR</b> non-functional, <b>BR</b> business rule, <b>UC</b> use case). "
    "Identifiers are reused in commit messages, tests and the decision log so that every line of code "
    "can be traced back to a requirement. Priorities follow the MoSCoW scale: <b>M</b>ust, <b>S</b>hould, "
    "<b>C</b>ould, <b>W</b>on't (this time)."
)

story.append(PageBreak())
story.append(Paragraph("Table of contents", S["frontTitle"]))
story.append(_rule())
toc = TableOfContents(levelStyles=TOC_STYLES, dotsMinLevel=0)
story.append(toc)

story.append(PageBreak())
story.append(Paragraph("List of figures", S["frontTitle"]))
story.append(_rule())
story.append(ListOf("LOF", levelStyles=LIST_STYLE, dotsMinLevel=0))
story.append(Spacer(1, 18))
story.append(Paragraph("List of tables", S["frontTitle"]))
story.append(_rule())
story.append(ListOf("LOT", levelStyles=LIST_STYLE, dotsMinLevel=0))

# =========================================================================== #
# 1. INTRODUCTION
# =========================================================================== #
h1("Introduction")
h2("Purpose of the document")
p(
    "This document is the software requirements specification (<i>cahier des charges</i>) of <b>StagePass</b>, "
    "an online and box-office ticketing platform for a 400-seat performance venue. It describes what the system "
    "must do, the business rules it must enforce, its data model, its architecture and the way it will be tested "
    "and delivered. It is the reference used during development and the baseline against which the delivered "
    "application is accepted."
)
h2("Product scope")
p(
    "StagePass replaces the current paper and telephone process with a single system shared by the public and "
    "the box office. It covers the description of the venue, the programming of events and performances, "
    "pricing, online and on-site sales, seat holds, payment (simulated), electronic tickets, cancellations and "
    "refunds, dashboards for management, and an automatic synchronisation of sales to a Google Sheets "
    "spreadsheet shared with the direction."
)
h2("Intended audience")
table(
    ["Reader", "What they will look for"],
    [
        ["Client / venue direction", "Scope, objectives, business rules, dashboards (sections 2 to 6)."],
        ["Developer", "Requirements, data model, sequences, architecture (sections 5 to 13)."],
        ["Tester / reviewer", "Business rules, acceptance criteria and test plan (sections 6 and 14)."],
        ["Evaluation jury", "Approach, decisions and planning (sections 15 to 17)."],
    ],
    [0.3, 0.7],
    "Intended audience",
)
h2("Definitions and acronyms")
table(
    ["Term", "Definition"],
    [
        ["Venue", "The physical hall (400 seats) where performances take place."],
        ["Seat", "A physical, numbered place in the venue, identified by a row and a number."],
        ["Zone", "A group of seats (or a standing area) sharing the same price level, e.g. Orchestra, Balcony, Pit."],
        ["Seating layout", "A reusable configuration of the venue: the list of zones and the seats they contain."],
        ["Event", "An artistic production (concert, play, conference) that can be performed several times."],
        ["Performance", "One dated occurrence of an event, with its own layout, prices and seat inventory."],
        ["Tariff type", "A pricing category: full, reduced, group, invitation."],
        ["Hold", "A temporary reservation of a seat while the buyer completes the purchase."],
        ["Order", "A purchase made by one buyer, containing one or more tickets."],
        ["Ticket", "The right to attend one performance, on one seat (or in one standing zone), with a QR code."],
        ["Box office", "The physical counter of the venue (guichet) where cashiers sell tickets."],
        ["Outbox", "A database table recording events to be sent to an external system, for reliable delivery."],
        ["SRS", "Software Requirements Specification."],
        ["CRUD", "Create, Read, Update, Delete."],
        ["MoSCoW", "Prioritisation scale: Must, Should, Could, Won't."],
        ["QR code", "Two-dimensional barcode encoding the unique ticket code."],
    ],
    [0.22, 0.78],
    "Glossary",
)
h2("References")
table(
    ["Ref.", "Document"],
    [
        ["[R1]", "PFE Challenge EMC — <i>La démarche</i> (framework, deliverables and grading)."],
        ["[R2]", "PFE Challenge EMC — <i>Sujet 1 : Billetterie d'une salle de spectacle</i>."],
        ["[R3]", "Symfony 7.4 documentation — symfony.com/doc/7.4"],
        ["[R4]", "Doctrine ORM 3 documentation — Transactions and concurrency (pessimistic and optimistic locking)."],
        ["[R5]", "Google Sheets API v4 reference — developers.google.com/sheets/api"],
        ["[R6]", "MySQL 8.0 Reference Manual — InnoDB locking and SELECT ... FOR UPDATE."],
    ],
    [0.1, 0.9],
    "Reference documents",
)

# =========================================================================== #
# 2. CONTEXT
# =========================================================================== #
h1("Project context")
h2("The organisation")
p(
    "The client is a performance venue with a capacity of 400 seats. It hosts three kinds of events: concerts, "
    "theatre plays and conferences. An event may be performed several times (for example a play running for "
    "three evenings). The venue employs cashiers at the box office and an administrative team that programmes "
    "the season and follows sales."
)
h2("Current situation")
p(
    "Tickets are sold at the box office and by telephone. Bookings are written on paper seat plans, one per "
    "performance. There is no online channel and no consolidated view of sales."
)
h2("Problems identified")
table(
    ["#", "Problem", "Consequence"],
    [
        ["P1", "Two channels (counter and phone) write on separate paper plans.", "Seats sold twice; conflicts at the entrance."],
        ["P2", "No temporary reservation mechanism.", "A seat promised on the phone can be sold at the counter meanwhile."],
        ["P3", "No online sales.", "Lost revenue; queues at the box office."],
        ["P4", "Sales tracked on paper.", "No vision of occupancy or revenue before the evening."],
        ["P5", "Prices and discounts applied manually.", "Inconsistent prices; no control over invitations."],
        ["P6", "Cancellations handled case by case.", "No refund traceability."],
    ],
    [0.07, 0.48, 0.45],
    "Problems of the current process",
)
h2("Objectives")
table(
    ["#", "Objective", "Measure of success"],
    [
        ["O1", "Eliminate double sales.", "Zero seat sold twice, proven by an automated concurrency test."],
        ["O2", "Open an online sales channel.", "A customer buys a ticket end-to-end in under 3 minutes."],
        ["O3", "Unify online and box-office sales.", "Both channels use the same seat inventory in real time."],
        ["O4", "Give management real-time visibility.", "Dashboard shows occupancy and revenue per tariff and zone."],
        ["O5", "Share sales with the direction without manual work.", "Google Sheet updated within 1 minute of a sale."],
        ["O6", "Make the system easy to install and evaluate.", "One command starts the full stack on a clean machine."],
    ],
    [0.07, 0.43, 0.5],
    "Project objectives",
)
h2("Constraints")
bullets([
    "<b>Imposed stack:</b> Symfony 7.4, PHP 8.2 or later, MySQL 8, Doctrine ORM and migrations.",
    "<b>Deadline:</b> Wednesday 2 December 2026 at 22:00 (Morocco time).",
    "<b>Individual work</b>, AI tools allowed and documented.",
    "<b>Public GitHub repository</b> with a complete, unrewritten history from the first day.",
    "<b>Payment is simulated:</b> no real payment provider is integrated.",
    "<b>Free external API only:</b> Google Sheets API with a Google Cloud service account.",
])

# =========================================================================== #
# 3. STAKEHOLDERS AND ACTORS
# =========================================================================== #
h1("Stakeholders and actors")
h2("Stakeholders")
table(
    ["Stakeholder", "Interest", "Influence"],
    [
        ["Venue direction", "Revenue, occupancy, simple reporting in a spreadsheet.", "High"],
        ["Administrators", "Programme the season, set prices, manage staff accounts.", "High"],
        ["Cashiers", "Sell quickly at the counter, check tickets at the door.", "Medium"],
        ["Customers", "Find a show, choose a good seat, pay, receive a ticket.", "Medium"],
        ["Evaluation jury (EMC)", "Quality of method, code, tests and documentation.", "High"],
    ],
    [0.25, 0.6, 0.15],
    "Stakeholders",
)
h2("System actors")
table(
    ["Actor", "Type", "Description", "Symfony role"],
    [
        ["Visitor", "Human", "Anonymous user browsing the programme and seat availability.", "PUBLIC_ACCESS"],
        ["Customer", "Human", "Registered user who buys, downloads and cancels tickets.", "ROLE_CUSTOMER"],
        ["Cashier", "Human", "Venue staff selling at the box office and scanning tickets.", "ROLE_CASHIER"],
        ["Administrator", "Human", "Manages venue, programme, prices, users; sees all dashboards.", "ROLE_ADMIN"],
        ["Scheduler", "System", "Cron and Messenger worker running background jobs.", "—"],
        ["Google Sheets", "External system", "Spreadsheet receiving the sales feed.", "—"],
    ],
    [0.16, 0.14, 0.5, 0.2],
    "System actors",
)
p(
    "Role hierarchy: <b>ROLE_ADMIN</b> inherits <b>ROLE_CASHIER</b>, which inherits <b>ROLE_CUSTOMER</b>. "
    "A cashier may therefore also buy tickets online for themself."
)

# =========================================================================== #
# 4. SCOPE
# =========================================================================== #
h1("Scope")
h2("In scope")
bullets([
    "Venue modelling: seats, zones, reusable seating layouts, including standing areas.",
    "Programme: events, performances, sales windows, cancellation of a performance.",
    "Pricing: tariff types, prices per performance, zone and tariff; tariff restrictions by role and channel.",
    "Sales: seat holds with expiry, online checkout, box-office sale, simulated payment.",
    "Tickets: PDF ticket with QR code, ticket validation at the entrance.",
    "After-sales: order cancellation, full and partial refunds, mass refund on cancelled performance.",
    "Accounts and roles: customer, cashier, administrator.",
    "Dashboards: occupancy by performance and zone, revenue by tariff, sales by channel.",
    "Integration: automatic synchronisation of sales and refunds to Google Sheets.",
    "Delivery: Docker Compose environment, migrations, demo data, INSTALL.md.",
])
h2("Out of scope")
bullets([
    "Real payment processing (card acquiring, 3-D Secure, PCI-DSS). Payment is simulated behind an interface.",
    "Multiple venues or multiple organisations (multi-tenancy).",
    "Season passes, subscriptions, gift cards and dynamic pricing.",
    "Native mobile applications (the web interface is responsive).",
    "Physical ticket printers and turnstile hardware.",
])
h2("Delivery levels")
p("The challenge defines five cumulative levels. Each level is a releasable increment.")
table(
    ["Level", "Theme", "Main deliverables", "Points"],
    [
        ["1", "Model", "Entities, migrations, realistic fixtures, back-office CRUD.", "15"],
        ["2", "Enforce the rules", "Seat uniqueness under concurrency, holds, cancellation and refund, tests.", "15"],
        ["3", "Make it a product", "Accounts and roles, seat map purchase flow, PDF + QR tickets, dashboard.", "10"],
        ["4", "Open to the world", "Automatic Google Sheets synchronisation.", "7"],
        ["5", "Deliver", "docker compose up, automatic migrations and fixtures, INSTALL.md.", "8"],
    ],
    [0.08, 0.2, 0.62, 0.1],
    "Delivery levels",
)

# =========================================================================== #
# 5. FUNCTIONAL REQUIREMENTS
# =========================================================================== #
h1("Functional requirements")
h2("Use case diagrams")
p("The use cases are split into three diagrams by audience, for readability.")
figure("uc-online.png", "Use cases — public site and online sales", max_h=15 * cm)
figure("uc-staff.png", "Use cases — box office and back office", max_h=17 * cm)
figure("uc-system.png", "Use cases — automated processes", max_h=6 * cm, width_ratio=0.8)

h2("Detailed use case descriptions")
use_case("UC04/UC05", "Hold seats and check out online", [
    ("Actor", "Customer (logged in before payment)."),
    ("Goal", "Buy one or more tickets for a performance, with chosen seats."),
    ("Pre-conditions", "Performance status is ON_SALE and the current time is inside its sales window."),
    ("Trigger", "The customer selects seats on the seat map and clicks <i>Continue</i>."),
    ("Main flow",
     "1. The system displays the seat map with live availability.<br/>"
     "2. The customer selects up to 10 seats and a tariff for each.<br/>"
     "3. The system locks the selected seats, checks they are AVAILABLE and marks them HELD for 10 minutes.<br/>"
     "4. The system creates a PENDING order and shows the basket with a countdown.<br/>"
     "5. The customer logs in if needed and confirms payment.<br/>"
     "6. The simulated payment gateway returns success.<br/>"
     "7. The system marks seats SOLD, issues tickets with frozen prices, and sets the order to PAID.<br/>"
     "8. The system shows the confirmation and download links; a sync message is queued."),
    ("Alternative flows",
     "3a. A seat is no longer available: nothing is held, the map is refreshed, a message names the seat.<br/>"
     "5a. The hold expires before payment: order EXPIRED, seats released, customer invited to start again.<br/>"
     "6a. Payment fails: order CANCELLED, seats released immediately."),
    ("Post-conditions", "Seats are SOLD exactly once; the order is PAID; tickets are downloadable."),
    ("Rules", "BR-01, BR-02, BR-03, BR-04, BR-06, BR-07."),
])
use_case("UC10", "Sell at the box office", [
    ("Actor", "Cashier."),
    ("Goal", "Sell tickets to a person at the counter, including restricted tariffs."),
    ("Pre-conditions", "Cashier is logged in; performance is ON_SALE, SOLD_OUT or CLOSED but not started."),
    ("Main flow",
     "1. The cashier opens the performance in box-office mode.<br/>"
     "2. The cashier selects seats and tariffs (group, reduced...) allowed for the BOX_OFFICE channel and role.<br/>"
     "3. The system holds the seats (same mechanism as online, 5-minute hold).<br/>"
     "4. The cashier records the payment method (cash or card terminal) and confirms.<br/>"
     "5. The system issues tickets and prints or emails them."),
    ("Alternative flows",
     "2a. Group tariff with fewer than 10 seats: the tariff is refused.<br/>"
     "2b. Invitation tariff selected by a cashier: refused, administrator only."),
    ("Post-conditions", "Order PAID with channel BOX_OFFICE and the cashier recorded as seller."),
    ("Rules", "BR-01, BR-02, BR-08, BR-09."),
])
use_case("UC07", "Cancel an order and refund", [
    ("Actor", "Customer (own orders) or Administrator (any order)."),
    ("Goal", "Cancel all or part of a paid order and receive a refund."),
    ("Pre-conditions", "Order PAID or PARTIALLY_REFUNDED; tickets not USED."),
    ("Main flow",
     "1. The actor opens the order and selects the tickets to cancel.<br/>"
     "2. The system applies the cancellation policy (deadline, refundable amount).<br/>"
     "3. The actor confirms.<br/>"
     "4. The system refunds through the payment gateway, marks tickets REFUNDED, releases seats and updates "
     "the order status; a sync message is queued."),
    ("Alternative flows",
     "2a. Less than 48 hours before the performance: customer cancellation refused; administrator may override "
     "with a mandatory reason.<br/>2b. Invitation tickets: cancelled without refund (amount 0)."),
    ("Post-conditions", "Refund recorded and traceable; seats AVAILABLE again for sale."),
    ("Rules", "BR-10, BR-11, BR-12."),
])
use_case("UC23", "Cancel a performance", [
    ("Actor", "Administrator."),
    ("Goal", "Cancel a scheduled performance and refund every buyer."),
    ("Main flow",
     "1. The administrator cancels the performance and enters a reason.<br/>"
     "2. The system sets the performance to CANCELLED and stops sales immediately.<br/>"
     "3. The system refunds every paid ticket in full (including fees) in a background job.<br/>"
     "4. Each customer receives an email; the dashboard shows the progress of the refunds."),
    ("Post-conditions", "All orders of the performance are REFUNDED; nothing can be sold for it."),
    ("Rules", "BR-13."),
])
use_case("UC12", "Validate a ticket at the entrance", [
    ("Actor", "Cashier (door control)."),
    ("Main flow",
     "1. The cashier scans the QR code.<br/>2. The system checks the ticket exists, is VALID and belongs to a "
     "performance starting within 2 hours.<br/>3. The system marks the ticket USED with a timestamp and shows "
     "the seat."),
    ("Alternative flows", "2a. Ticket already USED, REFUNDED or for another performance: red screen with the reason."),
    ("Rules", "BR-14."),
])

h2("Requirements by module")
h3("Venue and seating layouts")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-01", "The administrator describes the venue: name, address, total capacity.", "M", "1"],
        ["FR-02", "The administrator creates numbered seats (row, number, position on the plan, accessible flag).", "M", "1"],
        ["FR-03", "The administrator defines seating layouts made of zones, each zone grouping seats.", "M", "1"],
        ["FR-04", "A zone can be SEATED (numbered seats) or STANDING (capacity only, no seat number).", "S", "2"],
        ["FR-05", "A layout is reusable: several performances can use the same layout.", "M", "1"],
        ["FR-06", "A layout can be duplicated to create a variant (e.g. concert with standing pit).", "C", "3"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — venue and layouts",
)
h3("Programme")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-10", "The administrator creates events (title, category, description, duration, poster).", "M", "1"],
        ["FR-11", "The administrator schedules one or more performances per event, each with a date and a layout.", "M", "1"],
        ["FR-12", "Each performance has a sales window (opening and closing date and time).", "M", "2"],
        ["FR-13", "Publishing a performance generates its seat inventory (one row per seat of the layout).", "M", "2"],
        ["FR-14", "Visitors browse upcoming performances, filter by category and date, and see availability.", "M", "3"],
        ["FR-15", "The administrator can cancel a performance (see UC23).", "M", "2"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — programme",
)
h3("Tariffs and prices")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-20", "The administrator manages tariff types: code, label, allowed channels, allowed roles, minimum quantity.", "M", "1"],
        ["FR-21", "A price is defined per performance, zone and tariff type.", "M", "1"],
        ["FR-22", "Only tariffs allowed for the current channel and user role are offered.", "M", "2"],
        ["FR-23", "Changing a price never changes tickets already sold.", "M", "2"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — tariffs and prices",
)
h3("Sales, holds and payment")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-30", "Visitors see an interactive seat map with available, held, sold and blocked seats.", "M", "3"],
        ["FR-31", "Selecting seats creates a hold of 10 minutes online and 5 minutes at the box office.", "M", "2"],
        ["FR-32", "A seat can be held or sold by only one order at a time, including under concurrent requests.", "M", "2"],
        ["FR-33", "Expired holds are released automatically every minute and also lazily on access.", "M", "2"],
        ["FR-34", "Payment is processed by a simulated gateway behind a PaymentGateway interface.", "M", "2"],
        ["FR-35", "A customer may buy at most 10 tickets per order online.", "S", "2"],
        ["FR-36", "Cashiers sell from the same inventory and record cash or card-terminal payments.", "M", "3"],
        ["FR-37", "Every order has a unique human-readable reference (e.g. SP-2026-000123).", "M", "1"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — sales, holds and payment",
)
h3("Tickets")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-40", "Each ticket has a unique non-guessable code (UUID v4) encoded in a QR code.", "M", "3"],
        ["FR-41", "The customer downloads tickets as a PDF from the confirmation page and from <i>My orders</i>.", "M", "3"],
        ["FR-42", "The ticket shows event, date, zone, row and seat, tariff, price paid and order reference.", "M", "3"],
        ["FR-43", "Cashiers validate tickets by scanning or typing the code; a ticket is usable once.", "S", "3"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — tickets",
)
h3("Cancellation and refunds")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-50", "A customer cancels all or some tickets of an order until 48 hours before the performance.", "M", "2"],
        ["FR-51", "An administrator cancels any order at any time, with a mandatory reason.", "M", "2"],
        ["FR-52", "Every refund is recorded (amount, date, author, reason) and linked to the original payment.", "M", "2"],
        ["FR-53", "A refunded seat becomes available for sale again.", "M", "2"],
        ["FR-54", "Cancelling a performance refunds all its paid tickets in full and notifies buyers by email.", "M", "2"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — cancellation and refunds",
)
h3("Accounts, dashboards and integration")
table(
    ["ID", "Requirement", "Prio.", "Level"],
    [
        ["FR-60", "Visitors register with email and password and log in; passwords are hashed.", "M", "3"],
        ["FR-61", "Administrators create cashier accounts and change roles.", "M", "3"],
        ["FR-62", "Customers see their orders, tickets and refunds.", "M", "3"],
        ["FR-70", "Dashboard: occupancy rate per performance and per zone.", "M", "3"],
        ["FR-71", "Dashboard: revenue per tariff type, per channel and per event, net of refunds.", "M", "3"],
        ["FR-72", "Dashboard: list of sync failures with a retry button.", "S", "4"],
        ["FR-80", "Each paid order, refund or cancellation is written to the shared Google Sheet automatically.", "M", "4"],
        ["FR-81", "The sync is idempotent: re-sending an order updates its rows instead of duplicating them.", "M", "4"],
        ["FR-82", "A failure of Google Sheets never blocks or rolls back a sale.", "M", "4"],
    ],
    [0.1, 0.7, 0.08, 0.12],
    "Requirements — accounts, dashboards and integration",
)

# =========================================================================== #
# 6. BUSINESS RULES
# =========================================================================== #
h1("Business rules")
p("Business rules are enforced in the service layer and, where possible, also by database constraints.")
table(
    ["ID", "Rule", "Enforced by"],
    [
        ["BR-01", "A seat is sold at most once per performance, whatever the channel and the timing.",
         "Unique key (performance_id, seat_id) + SELECT ... FOR UPDATE in a transaction"],
        ["BR-02", "A held seat cannot be held or sold by another order until its hold expires.",
         "SeatHoldService, status + hold_expires_at"],
        ["BR-03", "A hold lasts 10 minutes online and 5 minutes at the box office; it is not extended.",
         "Configuration, scheduler command"],
        ["BR-04", "An order can be paid only while all its holds are valid.", "OrderService::pay()"],
        ["BR-05", "Standing zone sales never exceed the zone capacity.", "Locked counter on the zone inventory row"],
        ["BR-06", "The price paid is copied on the ticket at sale time and never recalculated.", "Ticket.unitPrice (immutable)"],
        ["BR-07", "Sales are possible only when the performance is ON_SALE and inside its sales window.", "Performance status + voter"],
        ["BR-08", "Group tariff requires at least 10 tickets in the same order.", "TariffPolicy"],
        ["BR-09", "Invitation tariff (price 0) is reserved to administrators.", "TariffPolicy + TariffType.allowedRoles"],
        ["BR-10", "Customers can cancel until 48 hours before the performance; refund = 100 % of the price paid.", "CancellationPolicy"],
        ["BR-11", "A USED ticket can never be refunded.", "CancellationPolicy"],
        ["BR-12", "The total refunded for an order never exceeds the total paid.", "RefundService + check constraint"],
        ["BR-13", "A cancelled performance refunds every paid ticket in full; it cannot be reopened.", "Performance state machine"],
        ["BR-14", "A ticket is valid at the door once, only for its own performance.", "TicketValidator"],
        ["BR-15", "A performance cannot be published without a layout and a price for every zone.", "Publish guard"],
    ],
    [0.09, 0.56, 0.35],
    "Business rules",
)

# =========================================================================== #
# 7. DATA MODEL
# =========================================================================== #
h1("Data model")
h2("Class diagram")
p(
    "The model separates four concerns: the <b>venue</b> (what physically exists), the <b>programme</b> "
    "(what is performed and at what price), the <b>sales</b> (who bought what) and <b>identity and "
    "integration</b>. The key design choice is the <b>PerformanceSeat</b> inventory: one row per seat and per "
    "performance, created when the performance is published. All concurrency control happens on these rows."
)
figure("class-diagram.png", "Domain class diagram", max_h=21 * cm)
figure("enums.png", "Enumerations used by the domain", max_h=8 * cm, width_ratio=0.9)

h2("Data dictionary")
table(
    ["Entity", "Main attributes", "Notes"],
    [
        ["Venue", "name, address, capacity", "Single venue in this release."],
        ["Seat", "row_label, number, pos_x, pos_y, accessible", "Unique (venue_id, row_label, number). Position drives the seat map."],
        ["SeatingLayout", "name, description, is_default", "Reusable venue configuration."],
        ["Zone", "name, color, type, standing_capacity", "Many-to-many with Seat through zone_seat."],
        ["Event", "title, category, description, duration_min, poster_url", "Category: CONCERT, THEATRE, CONFERENCE, OTHER."],
        ["Performance", "starts_at, sales_open_at, sales_close_at, status", "References one layout."],
        ["TariffType", "code, label, channels (JSON), allowed_roles (JSON), min_quantity", "FULL, REDUCED, GROUP, INVITATION."],
        ["Price", "amount DECIMAL(10,2), currency", "Unique (performance_id, zone_id, tariff_type_id)."],
        ["PerformanceSeat", "status, hold_expires_at, order_id, version", "Unique (performance_id, seat_id). Locked during holds."],
        ["Order", "reference, channel, status, total_amount, expires_at", "customer_id nullable for walk-in box-office sales."],
        ["Ticket", "code (UUID), unit_price, tariff_label, status, scanned_at", "Price and label frozen at sale."],
        ["Payment", "method, amount, status, provider_ref, paid_at", "Simulated provider reference."],
        ["Refund", "amount, reason, created_at, created_by", "Sum of refunds &lt;= payment amount."],
        ["User", "email, password (hash), roles (JSON), first_name, last_name", "Unique email."],
        ["SyncOutbox", "aggregate, aggregate_id, status, attempts, last_error", "Reliable delivery to Google Sheets."],
    ],
    [0.18, 0.42, 0.4],
    "Data dictionary",
)
h2("Integrity constraints")
table(
    ["Constraint", "Table", "Purpose"],
    [
        ["UNIQUE (performance_id, seat_id)", "performance_seat", "One inventory row per seat and performance (BR-01)."],
        ["UNIQUE (venue_id, row_label, number)", "seat", "No duplicate seat labels."],
        ["UNIQUE (performance_id, zone_id, tariff_type_id)", "price", "One price per zone and tariff."],
        ["UNIQUE (code)", "ticket", "QR codes are globally unique."],
        ["UNIQUE (reference)", "order", "Human-readable order reference."],
        ["UNIQUE (email)", "user", "One account per email."],
        ["CHECK (amount &gt;= 0)", "price, ticket, payment, refund", "No negative amounts."],
        ["FOREIGN KEY ... ON DELETE RESTRICT", "all sales tables", "Sales history is never deleted by cascade."],
        ["version (optimistic lock)", "performance_seat", "Second line of defence against lost updates."],
    ],
    [0.4, 0.22, 0.38],
    "Database integrity constraints",
)
h2("State machines")
p("Three objects have a life cycle. Transitions not shown are forbidden and rejected by the service layer.")
figure("state-order.png", "Order life cycle", max_h=11 * cm, width_ratio=0.85)
figure("state-seat.png", "Seat inventory life cycle (PerformanceSeat)", max_h=9 * cm, width_ratio=0.7)
figure("state-performance.png", "Performance life cycle", max_h=12 * cm, width_ratio=0.6)

# =========================================================================== #
# 8. DYNAMIC BEHAVIOUR
# =========================================================================== #
h1("Dynamic behaviour")
h2("Purchase workflow")
figure("activity-purchase.png", "Activity diagram — online purchase", max_h=20 * cm)
h2("Online purchase sequence")
figure("seq-online-purchase.png", "Sequence diagram — hold, pay and issue tickets", max_h=21 * cm)
h2("Concurrent purchase of the same seat")
p(
    "The most important rule of the system is that a seat cannot be sold twice. The sequence below shows "
    "two simultaneous requests for the same seat: the database row lock serialises them, and the second "
    "request sees the seat as already held."
)
figure("seq-concurrency.png", "Sequence diagram — two buyers, one seat", max_h=14 * cm, width_ratio=0.75)
h2("Cancellation and refund")
figure("seq-cancel-refund.png", "Sequence diagram — cancel an order and refund", max_h=16 * cm)
h2("Google Sheets synchronisation")
figure("seq-sheets-sync.png", "Sequence diagram — asynchronous spreadsheet sync", max_h=17 * cm)

# =========================================================================== #
# 9. USER INTERFACE
# =========================================================================== #
h1("User interface")
h2("Screen inventory")
table(
    ["Screen", "Audience", "Content"],
    [
        ["Home / programme", "Everyone", "Upcoming performances, filters by category and date, availability badge."],
        ["Event page", "Everyone", "Description, poster, list of performances, price range."],
        ["Seat map", "Everyone", "Interactive SVG plan, colour per zone, legend, selected seats, total."],
        ["Basket / checkout", "Customer", "Selected seats and tariffs, countdown, simulated payment form."],
        ["Confirmation", "Customer", "Order reference, ticket download links."],
        ["My orders", "Customer", "Orders, tickets, cancel button with refundable amount."],
        ["Login / register", "Visitor", "Email and password forms, CSRF-protected."],
        ["Box office", "Cashier", "Performance picker, seat map in fast mode, tariff picker, payment method."],
        ["Door control", "Cashier", "QR scanner (camera) or code input, green or red result."],
        ["Back office", "Administrator", "CRUD for venue, seats, layouts, zones, events, performances, tariffs, users."],
        ["Dashboard", "Administrator", "Occupancy and revenue charts, sync status, refunds in progress."],
    ],
    [0.2, 0.15, 0.65],
    "Screen inventory",
)
h2("Seat map specification")
bullets([
    "Rendered as inline SVG from seat coordinates (pos_x, pos_y); one colour per zone.",
    "Seat states: available (zone colour), selected (outlined), held or sold (grey), blocked (hatched), accessible (icon).",
    "Availability refreshed with Turbo when the user returns to the page and after any conflict.",
    "Keyboard accessible: each seat is focusable and announces row, number, zone and price.",
    "Standing zones appear as an area with a quantity selector instead of individual seats.",
])
h2("UX principles")
bullets([
    "Mobile first: every customer screen works at 360 px width.",
    "Every error message says what happened and what to do next (e.g. <i>Seat B-12 was just sold, choose another seat</i>).",
    "The hold countdown is always visible during checkout.",
    "French is the interface language; the code and this document are in English.",
])

# =========================================================================== #
# 10. EXTERNAL INTEGRATION
# =========================================================================== #
h1("External integration: Google Sheets")
h2("Goal")
p(
    "The direction follows sales in a Google Sheet. StagePass keeps that sheet up to date without any "
    "manual action: every paid order, refund and cancellation appears within one minute."
)
h2("Authentication")
bullets([
    "A Google Cloud project with the Sheets API enabled, and a <b>service account</b>.",
    "The spreadsheet is shared with the service account email as <i>Editor</i>.",
    "The JSON key is mounted as a file outside the repository; its path is given by an environment variable.",
    "The library <i>google/apiclient</i> handles the OAuth 2.0 JWT bearer flow and token caching.",
])
h2("Spreadsheet structure")
table(
    ["Column", "Content", "Example"],
    [
        ["A", "Order reference (row key)", "SP-2026-000123"],
        ["B", "Ticket code (short)", "7F3A-91C2"],
        ["C", "Event", "Gnawa Night"],
        ["D", "Performance date and time", "2026-12-12 20:30"],
        ["E", "Zone / row / seat", "Orchestra / C / 14"],
        ["F", "Tariff", "Reduced"],
        ["G", "Price paid (MAD)", "120.00"],
        ["H", "Channel", "ONLINE"],
        ["I", "Status", "PAID / REFUNDED"],
        ["J", "Sold at", "2026-11-30 18:04"],
        ["K", "Refunded amount (MAD)", "0.00"],
    ],
    [0.1, 0.5, 0.4],
    "Google Sheet columns (tab Sales)",
)
h2("Reliability strategy")
bullets([
    "<b>Transactional outbox:</b> the sale and the outbox row are written in the same transaction. No sale is "
    "lost even if the worker is down.",
    "<b>Asynchronous delivery:</b> a Symfony Messenger worker sends the rows; the user never waits for Google.",
    "<b>Idempotency:</b> rows are upserted by order reference and ticket code; retries never create duplicates.",
    "<b>Retries:</b> exponential backoff (1, 5, 30 minutes), then failure transport and dashboard alert.",
    "<b>Quotas:</b> batch updates; the free quota (300 requests per minute per project) is far above the need.",
    "<b>Full resync command:</b> <i>app:sheets:resync</i> rebuilds the sheet from the database.",
])

# =========================================================================== #
# 11. NON-FUNCTIONAL REQUIREMENTS
# =========================================================================== #
h1("Non-functional requirements")
table(
    ["ID", "Category", "Requirement", "Verification"],
    [
        ["NFR-01", "Consistency", "No seat sold twice under 50 concurrent purchase attempts on the same seat.", "Concurrency test"],
        ["NFR-02", "Performance", "Seat map of 400 seats renders in under 1 s (p95) on the demo stack.", "Profiler"],
        ["NFR-03", "Performance", "Hold and payment requests answer in under 500 ms (p95), excluding external calls.", "Profiler"],
        ["NFR-04", "Availability", "A Google Sheets outage has no effect on sales.", "Test with API mocked down"],
        ["NFR-05", "Security", "OWASP Top 10 basics: CSRF on forms, hashed passwords, voters, escaped output.", "Review + tests"],
        ["NFR-06", "Security", "No secret in the repository; secrets in env vars or mounted files.", "Repository scan"],
        ["NFR-07", "Usability", "A first-time customer completes a purchase in under 3 minutes.", "Manual test"],
        ["NFR-08", "Accessibility", "WCAG 2.1 AA on customer screens: contrast, keyboard, labels.", "Audit"],
        ["NFR-09", "Maintainability", "Business logic in services covered by tests; PHPStan level 6; PSR-12.", "CI"],
        ["NFR-10", "Portability", "Full stack starts with docker compose up on Linux, macOS and Windows.", "Clean-machine test"],
        ["NFR-11", "Traceability", "Every sale, refund and cancellation records who, when and why.", "Data review"],
        ["NFR-12", "Localisation", "Interface in French, amounts in MAD, dates in Africa/Casablanca time zone.", "Manual test"],
    ],
    [0.1, 0.15, 0.53, 0.22],
    "Non-functional requirements",
)

# =========================================================================== #
# 12. SECURITY
# =========================================================================== #
h1("Security and access control")
h2("Permission matrix")
table(
    ["Action", "Visitor", "Customer", "Cashier", "Admin"],
    [
        ["Browse programme and seat map", "Yes", "Yes", "Yes", "Yes"],
        ["Buy online (full, reduced)", "—", "Yes", "Yes", "Yes"],
        ["Sell at box office", "—", "—", "Yes", "Yes"],
        ["Group tariff", "—", "—", "Yes", "Yes"],
        ["Invitation tariff (free)", "—", "—", "—", "Yes"],
        ["Cancel own order (&gt; 48 h)", "—", "Yes", "Yes", "Yes"],
        ["Cancel any order / override deadline", "—", "—", "—", "Yes"],
        ["Validate tickets at the door", "—", "—", "Yes", "Yes"],
        ["Manage venue, events, prices", "—", "—", "—", "Yes"],
        ["Cancel a performance", "—", "—", "—", "Yes"],
        ["Manage users and roles", "—", "—", "—", "Yes"],
        ["View dashboard", "—", "—", "Own sales", "Yes"],
    ],
    [0.4, 0.15, 0.15, 0.15, 0.15],
    "Permission matrix",
)
h2("Security measures")
bullets([
    "Symfony Security: form login, password hashing (auto algorithm, bcrypt or argon2id), remember-me optional.",
    "Authorisation with role hierarchy and <b>voters</b> for object-level checks (own order, tariff allowed).",
    "CSRF tokens on every state-changing form; POST only for state changes.",
    "Twig auto-escaping; Doctrine parameter binding (no SQL concatenation).",
    "Ticket codes are random UUID v4, not sequential IDs, to prevent guessing.",
    "Login throttling (5 attempts per minute) with the RateLimiter component.",
    "Secrets via environment variables; <i>.env.example</i> contains names only.",
])

# =========================================================================== #
# 13. ARCHITECTURE
# =========================================================================== #
h1("Technical architecture")
h2("Technology stack")
table(
    ["Layer", "Technology", "Reason"],
    [
        ["Language", "PHP 8.3", "Imposed (8.2+); readonly classes and enums map the domain."],
        ["Framework", "Symfony 7.4 LTS", "Imposed; security, forms, Messenger, Scheduler."],
        ["Database", "MySQL 8.0 (InnoDB)", "Imposed; row-level locks and transactions."],
        ["ORM", "Doctrine ORM 3 + Migrations", "Imposed; versioned schema."],
        ["Front", "Twig, Stimulus, Turbo, Chart.js", "Server rendering, small JS for the seat map and charts."],
        ["Async", "Symfony Messenger (doctrine transport)", "No extra broker to install."],
        ["PDF / QR", "dompdf + endroid/qr-code", "Pure PHP, no system dependency."],
        ["Google", "google/apiclient", "Official client for Sheets API v4."],
        ["Tests", "PHPUnit, Symfony test client, Foundry", "Unit, integration and functional tests."],
        ["Quality", "PHPStan, PHP-CS-Fixer, GitHub Actions", "Static analysis and CI on every push."],
        ["Delivery", "Docker Compose (nginx, php-fpm, worker, mysql, mailpit)", "One command to run everything."],
    ],
    [0.14, 0.38, 0.48],
    "Technology stack",
)
h2("Logical architecture")
p(
    "The application follows a layered architecture inside a Symfony monolith. Controllers stay thin; business "
    "rules live in application services that can be tested without HTTP; infrastructure adapters isolate "
    "external dependencies (payment, Google) behind interfaces so that they can be replaced by fakes in tests."
)
figure("components.png", "Component diagram", max_h=16 * cm)
h2("Physical architecture")
figure("deployment.png", "Deployment diagram (Docker Compose)", max_h=12 * cm, width_ratio=0.85)
h2("Repository structure")
table(
    ["Path", "Content"],
    [
        ["src/Entity, src/Repository", "Doctrine entities and repositories."],
        ["src/Service", "SeatHoldService, OrderService, RefundService, CancellationPolicy, TariffPolicy."],
        ["src/Controller", "Public, Checkout, Account, BoxOffice, Admin, Dashboard controllers."],
        ["src/Security/Voter", "OrderVoter, TariffVoter, PerformanceVoter."],
        ["src/Message, src/MessageHandler", "SyncSaleMessage and its handler."],
        ["src/Integration", "PaymentGateway and SheetsClient interfaces and adapters."],
        ["src/Command", "app:holds:release, app:sheets:resync, app:performances:close."],
        ["src/DataFixtures", "Realistic demo data."],
        ["migrations/", "Doctrine migrations."],
        ["tests/Unit, tests/Integration, tests/Functional", "Automated tests."],
        ["docker/, compose.yaml", "Container definitions."],
        ["docs/", "MODELE.md, DECISIONS.md, this specification and diagrams."],
    ],
    [0.38, 0.62],
    "Repository structure",
)

# =========================================================================== #
# 14. QUALITY ASSURANCE
# =========================================================================== #
h1("Quality assurance and testing")
h2("Test strategy")
table(
    ["Level", "Scope", "Tools", "Examples"],
    [
        ["Unit", "Policies and value objects, no database.", "PHPUnit", "CancellationPolicy deadline, TariffPolicy group minimum."],
        ["Integration", "Services with a real MySQL test database.", "KernelTestCase, Foundry", "Hold, pay, refund, hold expiry."],
        ["Concurrency", "Two connections racing for one seat.", "PHPUnit + two DBAL connections", "Exactly one hold succeeds (BR-01)."],
        ["Functional", "HTTP flows and access control.", "WebTestCase", "Customer cannot open another's order; cashier cannot use invitation."],
        ["Contract", "Google Sheets adapter.", "Mocked HTTP client", "Upsert payload, retry on 429, idempotency."],
        ["Manual", "Seat map UX, PDF rendering, install.", "Checklist", "Clean-machine docker compose up."],
    ],
    [0.13, 0.3, 0.22, 0.35],
    "Test strategy",
)
h2("Acceptance criteria")
table(
    ["#", "Given / When / Then", "Rule"],
    [
        ["AC-01", "Given seat C-14 is AVAILABLE, when two buyers hold it at the same time, then exactly one succeeds and the other gets a conflict.", "BR-01"],
        ["AC-02", "Given a hold created 11 minutes ago, when the scheduler runs, then the seat is AVAILABLE and the order EXPIRED.", "BR-03"],
        ["AC-03", "Given a sold ticket at 150 MAD, when the price changes to 180 MAD, then the ticket still shows 150 MAD.", "BR-06"],
        ["AC-04", "Given a cashier selling 6 seats, when choosing the group tariff, then the tariff is refused.", "BR-08"],
        ["AC-05", "Given a performance in 30 hours, when the customer cancels, then cancellation is refused.", "BR-10"],
        ["AC-06", "Given a performance with 40 paid tickets, when it is cancelled, then 40 refunds exist and all seats are released.", "BR-13"],
        ["AC-07", "Given a ticket already scanned, when it is scanned again, then the door screen shows <i>already used</i>.", "BR-14"],
        ["AC-08", "Given Google Sheets returns 503, when a sale is paid, then the sale succeeds and the outbox row is retried.", "FR-82"],
    ],
    [0.09, 0.79, 0.12],
    "Acceptance criteria",
)
h2("Definition of done")
bullets([
    "The code is pushed in small, explicit commits on <i>main</i> (no rewrite of history).",
    "The related business rules are covered by automated tests that pass in CI.",
    "Migrations and fixtures run from scratch without error.",
    "DECISIONS.md is updated when an assumption is made.",
    "README.md reflects the levels reached and what remains.",
])

# =========================================================================== #
# 15. PLANNING
# =========================================================================== #
h1("Planning and deliverables")
h2("Schedule")
p(
    "The project runs from 30 November to 2 December 2026. The order follows the dependencies: the data model "
    "comes first because every level builds on it; business rules and tests come before the interface so that "
    "the interface is built on proven behaviour."
)
figure("planning.png", "Gantt chart", max_h=11 * cm, width_ratio=0.75)
h2("Milestones")
table(
    ["Milestone", "Date", "Exit criteria"],
    [
        ["M0 Kick-off", "30/11", "Repository created, README, specification v1.0."],
        ["M1 Model", "01/12 morning", "Entities, migrations, fixtures, back office (level 1)."],
        ["M2 Rules", "01/12 evening", "Holds, concurrency, refunds, tests green (level 2)."],
        ["M3 Product", "02/12 midday", "Accounts, seat map, PDF tickets, dashboard (level 3)."],
        ["M4 Integration and delivery", "02/12 evening", "Sheets sync, Docker, INSTALL.md (levels 4 and 5)."],
        ["Submission", "02/12 22:00", "Email with repository link, subject, concept note, AI traces."],
    ],
    [0.3, 0.18, 0.52],
    "Milestones",
)
h2("Deliverables")
table(
    ["Deliverable", "Description"],
    [
        ["Public GitHub repository", "Complete history from the first day."],
        ["README.md", "Subject, levels reached, what works, what remains, how to run."],
        ["docs/MODELE.md", "Data model (Mermaid) and design choices."],
        ["docs/DECISIONS.md", "Dated decision log and answers to the open questions."],
        ["tests/", "Automated test suite."],
        [".env.example", "Required variables, no secret."],
        ["INSTALL.md", "Step-by-step installation, demo accounts, troubleshooting."],
        ["Concept note (PDF)", "One page on the approach."],
        ["AI traces (ZIP)", "Conversations, prompts and LISEZMOI.md (bonus)."],
    ],
    [0.3, 0.7],
    "Deliverables",
)

# =========================================================================== #
# 16. RISKS
# =========================================================================== #
h1("Risk management")
table(
    ["Risk", "Prob.", "Impact", "Mitigation"],
    [
        ["Very short deadline (3 days)", "High", "High", "Cumulative levels; three solid levels before the rest; daily push."],
        ["Concurrency bug selling a seat twice", "Medium", "High", "Row locks + unique key + dedicated concurrency test."],
        ["Deadlocks under load", "Low", "Medium", "Lock seats in ascending id order; retry once."],
        ["Google credentials or quota issues", "Medium", "Medium", "Outbox + retries; fake adapter in tests; resync command."],
        ["Docker install fails on reviewer machine", "Medium", "High", "Pinned images, health checks, test on a clean machine."],
        ["AI-generated code with hidden errors", "Medium", "Medium", "Review every change, tests first for rules, keep AI traces."],
        ["Scope creep on UI polish", "Medium", "Low", "MoSCoW priorities; Could items only after levels 1 to 5."],
    ],
    [0.32, 0.1, 0.1, 0.48],
    "Risk register",
)

# =========================================================================== #
# 17. DECISIONS
# =========================================================================== #
h1("Design decisions and open questions")
p(
    "The subject ends with questions left to the candidate. The answers below are the baseline; they are "
    "also recorded, dated, in docs/DECISIONS.md."
)
table(
    ["Question", "Decision", "Rationale"],
    [
        ["Does a sold ticket's price change if the tariff is modified later?",
         "No. The price and tariff label are copied on the ticket at sale time.",
         "A sale is a contract; accounting and refunds must use the amount actually paid."],
        ["Can a performance use a different venue configuration (e.g. standing pit)?",
         "Yes. Each performance references a seating layout; a layout may contain STANDING zones with a capacity.",
         "Reuse of layouts across events; the physical seats stay the same."],
        ["What happens to a seat whose payment fails?",
         "It is released immediately; if the browser is closed, the hold expires after 10 minutes.",
         "Seats must not stay blocked; the scheduler guarantees release even without user action."],
        ["What happens to sold tickets if a performance is cancelled?",
         "All paid tickets are refunded in full automatically and buyers are emailed.",
         "Protects customers and the venue's reputation; avoids manual handling."],
        ["Who may sell at which tariff?",
         "Full and reduced: everyone, all channels. Group (10+): box office only. Invitation: administrators only.",
         "Restricted tariffs carry a financial risk and need control and traceability."],
    ],
    [0.27, 0.38, 0.35],
    "Answers to the open questions",
)
h2("Other architecture decisions")
table(
    ["#", "Decision", "Alternatives considered"],
    [
        ["AD-01", "Per-performance seat inventory (PerformanceSeat) with pessimistic locks.", "Unique key on tickets only; Redis locks."],
        ["AD-02", "Holds stored in MySQL, not in session or cache.", "Session storage (lost on restart, not shared)."],
        ["AD-03", "Transactional outbox + Messenger for Google Sheets.", "Synchronous API call during checkout."],
        ["AD-04", "Simulated payment behind an interface.", "Stripe test mode (more setup, out of scope)."],
        ["AD-05", "Server-rendered Twig + Stimulus instead of a SPA.", "React/Vue front (heavier for 3 days)."],
    ],
    [0.1, 0.5, 0.4],
    "Architecture decision record (summary)",
)

# =========================================================================== #
# APPENDICES
# =========================================================================== #
appendix("A", "Demo data")
table(
    ["Data", "Volume", "Details"],
    [
        ["Venue", "1", "400 seats: Orchestra (rows A-L, 240 seats), Balcony (rows M-R, 120), Boxes (40)."],
        ["Layouts", "2", "All seated; Concert with standing pit replacing Orchestra rows A-D (capacity 150)."],
        ["Events", "6", "2 concerts, 2 plays, 2 conferences."],
        ["Performances", "12", "Past, current and future, one CANCELLED."],
        ["Tariff types", "4", "Full, Reduced, Group, Invitation."],
        ["Users", "1 admin, 2 cashiers, 20 customers", "Demo credentials listed in INSTALL.md."],
        ["Orders", "about 300", "Mixed channels, some refunded, realistic occupancy curves."],
    ],
    [0.18, 0.22, 0.6],
    "Demo data set",
)
appendix("B", "Environment variables")
table(
    ["Variable", "Example", "Purpose"],
    [
        ["APP_ENV", "dev", "Symfony environment."],
        ["APP_SECRET", "(generated)", "Symfony secret, never committed."],
        ["DATABASE_URL", "mysql://app:app@db:3306/stagepass?serverVersion=8.0", "Database connection."],
        ["MESSENGER_TRANSPORT_DSN", "doctrine://default", "Async transport."],
        ["MAILER_DSN", "smtp://mailpit:1025", "Email delivery (dev)."],
        ["HOLD_TTL_ONLINE", "600", "Hold duration online, in seconds."],
        ["HOLD_TTL_BOX_OFFICE", "300", "Hold duration at the box office, in seconds."],
        ["GOOGLE_SHEETS_ENABLED", "false", "Turns the integration on."],
        ["GOOGLE_SHEETS_SPREADSHEET_ID", "1AbC...", "Target spreadsheet."],
        ["GOOGLE_APPLICATION_CREDENTIALS", "/run/secrets/google.json", "Path to the service account key."],
    ],
    [0.36, 0.38, 0.26],
    "Environment variables",
)


def main():
    doc = SpecDoc(
        str(OUT),
        title=f"{PROJECT} — {DOC_TITLE}",
        author=AUTHOR,
        subject=DOC_SUBTITLE,
        creator="build_spec.py (ReportLab)",
    )
    doc.multiBuild(story)
    print(f"Written {OUT}")


if __name__ == "__main__":
    main()
