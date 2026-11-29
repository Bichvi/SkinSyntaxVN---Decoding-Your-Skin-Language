"""Attach native internal Excel links to the already-authored grade sheet."""
import argparse
import xml.etree.ElementTree as ET
from pathlib import Path
from zipfile import ZipFile

from common import read_json
from review_sheet import X, workbook_sheet

AFTER_LINKS = {"printOptions", "pageMargins", "pageSetup", "headerFooter", "rowBreaks", "colBreaks",
               "customProperties", "cellWatches", "ignoredErrors", "smartTags", "drawing", "legacyDrawing",
               "legacyDrawingHF", "picture", "oleObjects", "controls", "webPublishItems", "tableParts", "extLst"}


def write_links(source, destination, locations):
    sheet, values = workbook_sheet(source, "Chấm")
    if len(values) != len(locations) + 1:
        raise ValueError("Worksheet row count differs from link locations")
    if sheet.find(f"{{{X}}}hyperlinks") is not None:
        raise ValueError("Grade sheet already includes hyperlinks")
    hyperlinks = ET.Element(f"{{{X}}}hyperlinks")
    for index, (address, (row_number, cells)) in enumerate(zip(locations, values[1:], strict=True)):
        if row_number != index + 2 or cells["H"][0] != f"Mở · {address}":
            raise ValueError("Worksheet row no longer matches the evidence link")
        ET.SubElement(hyperlinks, f"{{{X}}}hyperlink", ref=f"H{row_number}", location=f"'Bằng chứng'!{address}")
    index = next((i for i, child in enumerate(sheet) if child.tag.rsplit("}", 1)[-1] in AFTER_LINKS), len(sheet))
    sheet.insert(index, hyperlinks)
    ET.register_namespace("x", X)
    new_xml = ET.tostring(sheet, encoding="utf-8", xml_declaration=True)
    with ZipFile(source) as book, ZipFile(destination, "x") as output:
        for item in book.infolist():
            # The artifact builder always creates the grade sheet first.
            output.writestr(item, new_xml if item.filename == "xl/worksheets/sheet1.xml" else book.read(item))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bridge", type=Path)
    parser.add_argument("source", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    for reviewer in read_json(args.bridge)["reviewers"]:
        name = reviewer["file"]
        write_links(args.source / name, args.output / name, [row[7] for row in reviewer["rows"]])
