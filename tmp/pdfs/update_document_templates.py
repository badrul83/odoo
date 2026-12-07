from io import BytesIO
from pathlib import Path

from pypdf import PdfReader, PdfWriter
from pypdf.generic import ArrayObject, ContentStream, TextStringObject
from reportlab.lib.colors import HexColor
from reportlab.lib.pagesizes import A4
from reportlab.pdfgen import canvas


ROOT = Path(__file__).resolve().parents[2]
TEMP = ROOT / "tmp" / "pdfs"
OUTPUT = ROOT / "output" / "pdf"


def overlay_pdf(draw_page):
    stream = BytesIO()
    page = canvas.Canvas(stream, pagesize=A4)
    draw_page(page)
    page.save()
    stream.seek(0)
    return PdfReader(stream).pages[0]


def update_text_on_page(page, owner, text_values, replacements=None):
    content = ContentStream(page.get_contents(), owner)
    for operands, operator in content.operations:
        if operator == b"Tj" and operands:
            value = str(operands[0])
            if value in (replacements or {}):
                operands[0] = TextStringObject(replacements[value])
            elif value in text_values:
                operands[0] = TextStringObject("")
        elif operator == b"TJ" and operands:
            parts = []
            for part in operands[0]:
                value = str(part) if isinstance(part, TextStringObject) else None
                if value in (replacements or {}):
                    parts.append(TextStringObject(replacements[value]))
                elif value in text_values:
                    parts.append(TextStringObject(""))
                else:
                    parts.append(part)
            operands[0] = ArrayObject(parts)
    page.replace_contents(content)


def write_updated(source, target, metadata, remove_text=None, updates=None):
    reader = PdfReader(source)
    writer = PdfWriter(clone_from=reader)
    for index, page in enumerate(writer.pages):
        page_text = (remove_text or {}).get(index, {})
        update_text_on_page(page, writer, page_text.get("remove", set()), page_text.get("replace", {}))
        draw_page = (updates or {}).get(index)
        if draw_page:
            page.merge_page(overlay_pdf(draw_page))
    writer.add_metadata(metadata)
    target.parent.mkdir(parents=True, exist_ok=True)
    with target.open("wb") as output:
        writer.write(output)


def purchase_invoice_overlay(page):
    page.setFillColor(HexColor("#202622"))
    page.setFont("Helvetica", 8.5)
    page.drawString(383, 789.5, "Purchase Invoice No.")
    page.drawString(383, 775.2, "Supplier Ref. No.")

    page.setFont("Times-Bold", 24)
    page.drawCentredString(297.6, 710.5, "Purchase Invoice")

    page.setFont("Helvetica-Bold", 8.5)
    page.setFillColor(HexColor("#FFFFFF"))
    page.drawCentredString(140.5, 679.7, "Supplier Information")


def customer_invoice_overlay(page):
    page.setFillColor(HexColor("#FFFFFF"))
    page.setFont("Helvetica-Bold", 8.5)
    page.drawCentredString(140.5, 679.7, "Customer Information")

def main():
    sales_source = TEMP / "customer-invoice-template-review.pdf"
    challan_source = OUTPUT / "delivery-challan-template-review.pdf"

    write_updated(
        sales_source,
        OUTPUT / "customer-invoice-template.pdf",
        {"/Title": "Customer Invoice Template", "/Subject": "Customer invoice layout matching the uploaded green reference"},
        remove_text={0: {"remove": {"V", "endor Bill No.", "Supplier Ref. No.", "Customer Info / Deleviry Address:"}}},
        updates={0: customer_invoice_overlay},
    )
    write_updated(
        sales_source,
        OUTPUT / "purchase-invoice-template.pdf",
        {"/Title": "Purchase Invoice Template", "/Subject": "Purchase invoice layout matching the uploaded green reference"},
        remove_text={0: {
            "remove": {"V", "endor Bill No.", "Invoice No.", "Supplier Ref. No.", "Customer Ref. No.", "Invoice", "Customer Info / Deleviry Address:"},
            "replace": {
                "Customer Name: ": "Supplier Name: ",
                "  Customer ID: ": "  Supplier ID: ",
                "Customer Received": "Supplier Received",
            },
        }},
        updates={0: purchase_invoice_overlay},
    )
    write_updated(
        challan_source,
        OUTPUT / "delivery-challan-template.pdf",
        {"/Title": "Delivery Challan Template - Customer and Office Copies", "/Subject": "Two-page delivery challan template with separate customer and office copies"},
        remove_text={1: {"remove": {"DELIVERY COPY"}}},
    )


if __name__ == "__main__":
    main()
