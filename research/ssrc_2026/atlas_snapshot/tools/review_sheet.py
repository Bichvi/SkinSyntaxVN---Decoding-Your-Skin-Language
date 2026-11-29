"""Read literal values from the review workbook or a UTF-8 Excel CSV export."""
import csv
import posixpath
import re
import xml.etree.ElementTree as ET
from zipfile import ZipFile

X = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
R = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
ESCAPE = re.compile(r"_x([0-9a-fA-F]{4})_")


def literal_text(node):
    value = "".join(t.text or "" for t in node.iter(f"{{{X}}}t"))
    return ESCAPE.sub(lambda match: chr(int(match.group(1), 16)), value)


def workbook_sheet(path, name):
    with ZipFile(path) as file:
        book = ET.fromstring(file.read("xl/workbook.xml"))
        rels = ET.fromstring(file.read("xl/_rels/workbook.xml.rels"))
        targets = {item.get("Id"): item.get("Target") for item in rels}
        sheet = next((s for s in book.iter(f"{{{X}}}sheet") if s.get("name") == name), None)
        if sheet is None:
            raise ValueError(f"{path.name}: missing sheet {name}")
        target = targets[sheet.get(f"{{{R}}}id")]
        location = target.lstrip("/") if target.startswith("/") else posixpath.normpath("xl/" + target)
        strings = []
        if "xl/sharedStrings.xml" in file.namelist():
            shared = ET.fromstring(file.read("xl/sharedStrings.xml"))
            strings = [literal_text(item) for item in shared]
        table = ET.fromstring(file.read(location))
    rows = []
    for row in table.findall(f"./{{{X}}}sheetData/{{{X}}}row"):
        cells = {}
        for cell in row.findall(f"{{{X}}}c"):
            addr = cell.get("r")
            column = addr.rstrip("0123456789")
            style = cell.get("t")
            value = cell.findtext(f"{{{X}}}v", "")
            if style == "s":
                value = strings[int(value)]
            elif style == "inlineStr":
                value = literal_text(cell)
            cells[column] = (value, cell.findtext(f"{{{X}}}f"))
        if any(value or formula for value, formula in cells.values()):
            rows.append((int(row.get("r")), cells))
    return table, rows


def xlsx_review(path):
    _, rows = workbook_sheet(path, "Chấm")
    if not rows:
        raise ValueError("Review sheet is empty")
    selected = {"question_id", "sku", "grade", "notes", "Câu hỏi"}
    headers = {name: column for column, (name, _) in rows[0][1].items() if name in selected}
    if not {"question_id", "sku", "grade"} <= headers.keys():
        raise ValueError("Expected question_id, sku and grade columns")
    result = []
    for index, cells in rows[1:]:
        record = {}
        for key, column in headers.items():
            value, formula = cells.get(column, ("", None))
            if formula is not None:
                raise ValueError(f"Row {index}: use literal values in {key}")
            record[key] = value
        result.append((index, record))
    return result


def read_review_sheet(path):
    if path.suffix.casefold() == ".xlsx":
        return xlsx_review(path)
    if path.suffix.casefold() != ".csv":
        raise ValueError("Use .xlsx or .csv")
    with path.open(encoding="utf-8-sig", newline="") as file:
        header = file.readline()
        delimiter = max((",", ";", "\t"), key=header.count)
        file.seek(0)
        reader = csv.DictReader(file, delimiter=delimiter)
        if not {"question_id", "sku", "grade"} <= set(reader.fieldnames or []):
            raise ValueError("Expected question_id, sku and grade columns")
        return list(enumerate(reader, 2))
