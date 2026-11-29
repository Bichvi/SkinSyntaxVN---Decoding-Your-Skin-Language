"""Validate the released workbook rows and absence of grading values."""
import xml.etree.ElementTree as ET
from zipfile import ZipFile

from build_annotation import build
from common import FORMS, read_json

NS = {"x": "http://schemas.openxmlformats.org/spreadsheetml/2006/main"}


def text(cell):
    return "".join(n.text or "" for n in cell.findall(".//x:t", NS))


def rows_of(workbook):
    with ZipFile(workbook) as file:
        strings = []
        if "xl/sharedStrings.xml" in file.namelist():
            root = ET.fromstring(file.read("xl/sharedStrings.xml"))
            strings = [text(si) for si in root.findall("x:si", NS)]
        sheet = ET.fromstring(file.read("xl/worksheets/sheet1.xml"))
    result = []
    for row in sheet.findall("x:sheetData/x:row", NS):
        values = {}
        for cell in row.findall("x:c", NS):
            if cell.find("x:f", NS) is not None:
                raise ValueError("Unexpected spreadsheet formula")
            key = cell.attrib["r"].rstrip("0123456789")
            val = cell.findtext("x:v", "", NS)
            kind = cell.attrib.get("t")
            values[key] = strings[int(val)] if kind == "s" else text(cell) if kind == "inlineStr" else val
        result.append([values.get(column, "") for column in "ABCDEFGHI"])
    return result


def main():
    source = build()
    if source["manifest"] != read_json(FORMS / "pool_manifest.json"):
        raise ValueError("Workbook pool manifest does not match frozen rankings")
    for reviewer in source["reviewers"]:
        path = FORMS / reviewer["file"]
        rows = rows_of(path)
        if (rows[0][0], rows[0][2], rows[0][7]) != ("question_id", "sku", "grade"):
            raise ValueError(f"{path.name} does not expose the required keys")
        actual = [[value.replace("_x000A_", "\n") for value in row] for row in rows[1:]]
        expected = [[value or "" for value in row] for row in reviewer["rows"]]
        if actual != expected:
            raise ValueError(f"{path.name} differs from the blind packet")
        print(f"{path.name}: {len(expected)} verified rows, all grades and notes blank.")


if __name__ == "__main__":
    main()
