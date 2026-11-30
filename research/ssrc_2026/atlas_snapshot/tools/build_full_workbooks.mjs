
import fs from "node:fs/promises";
import path from "node:path";
import { Workbook, SpreadsheetFile } from "@oai/artifact-tool";

const [bridge, output, previews] = process.argv.slice(2);
const plan = JSON.parse(await fs.readFile(bridge, "utf8"));
await fs.mkdir(output, { recursive: true });
await fs.mkdir(previews, { recursive: true });

function styleHeader(sheet, address) {
  const range = sheet.getRange(address);
  range.format.fill = "#183A50";
  range.format.font.color = "#FFFFFF";
  range.format.font.bold = true;
  range.format.rowHeightPx = 31;
  range.format.verticalAlignment = "center";
}

function configure(sheet, headings, widths, size, rowHeight) {
  sheet.getRangeByIndexes(0, 0, 1, headings.length).values = [headings];
  const data = sheet.getRangeByIndexes(1, 0, size, headings.length);
  data.format.wrapText = true;
  data.format.verticalAlignment = "top";
  data.format.font.size = 10;
  data.format.rowHeightPx = rowHeight;
  for (const [index, width] of widths.entries()) {
    sheet.getRangeByIndexes(0, index, size + 1, 1).format.columnWidthPx = width;
  }
  const endColumn = String.fromCharCode(65 + headings.length - 1);
  styleHeader(sheet, "A1:" + endColumn + "1");
  sheet.freezePanes.freezeRows(1);
}

function writeBatches(sheet, rows) {
  for (let offset = 0; offset < rows.length; offset += 1000) {
    const batch = rows.slice(offset, offset + 1000).map(row => row.map(value =>
      typeof value === "string" && value.startsWith("=") ? "'" + value : value));
    sheet.getRangeByIndexes(offset + 1, 0, batch.length, rows[0].length).values = batch;
  }
}

async function preview(book, filename, sheetName, range) {
  const blob = await book.render({ sheetName, range, scale: 1 });
  await fs.writeFile(path.join(previews, filename + "-" + sheetName + ".png"),
    new Uint8Array(await blob.arrayBuffer()));
}

for (const reviewer of plan.reviewers) {
  const workbook = Workbook.create();
  const grades = workbook.worksheets.add("Chấm");
  const evidence = workbook.worksheets.add("Bằng chứng");
  const guide = workbook.worksheets.add("Đọc trước");
  configure(grades, ["question_id", "Câu hỏi", "sku", "Tên sản phẩm", "grade", "notes", "Thuộc tính",
    "Mở bằng chứng", "Nguồn cố định"], [83, 248, 65, 222, 67, 201, 181, 112, 136],
    reviewer.rows.length, 108);
  configure(evidence, ["sku", "Trường nguồn", "Đoạn", "Toàn văn từ snapshot"],
    [80, 265, 75, 765], reviewer.evidence.length, 25);

  const rows = reviewer.rows.map(row => [...row.slice(0, 7), "Mở · " + row[7], row[8]]);
  writeBatches(grades, rows);
  writeBatches(evidence, reviewer.evidence);
  grades.getRange(`E2:E${rows.length + 1}`).dataValidation = {
    rule: { type: "list", values: ["0", "1", "2"] }
  };
  grades.getRange(`E2:F${rows.length + 1}`).format.fill = "#FFF0CC";
  grades.getRange(`H2:H${rows.length + 1}`).format.font.color = "#155C86";

  for (const [i, [, label, , value]] of reviewer.evidence.entries()) {
    if (label === "Tên sản phẩm") {
      evidence.getRangeByIndexes(i + 1, 0, 1, 4).format.fill = "#CFE7EF";
      evidence.getRangeByIndexes(i + 1, 0, 1, 4).format.font.bold = true;
    }
    if (value.length > 100) {
      evidence.getRangeByIndexes(i + 1, 0, 1, 4).format.rowHeightPx = value.length > 300 ? 90 : 63;
    }
  }

  guide.getRange("A1:A10").values = [
    ["Phiếu chấm · " + reviewer.name],
    [`50 câu · ${plan.pair_count} cặp · ${reviewer.embedded_skus} SKU có bằng chứng trong phiếu`],
    ["Ở tab Chấm, chỉ điền grade và notes. Giữ nguyên question_id và sku."],
    ["Bấm Mở bằng chứng. Hoặc Ctrl+G và nhập địa chỉ ở cột đó, ví dụ 'Bằng chứng'!A2."],
    ["Các dòng có số đoạn 1/n, 2/n… là nội dung nối tiếp. Đọc đủ các đoạn cùng trường."],
    ["0 — Sai sản phẩm/phiên bản/điều kiện bắt buộc hoặc có đủ dữ liệu để xác định không hỗ trợ."],
    ["1 — Đúng một phần yêu cầu. 2 — Một tài liệu đáp ứng đầy đủ yêu cầu."],
    ["Nếu thiếu trường bắt buộc và chưa thể quyết định, để grade trống và ghi rõ trường trong notes."],
    ["Q046–Q050 thuộc phần nhận biết thiếu thông tin. Tồn kho snapshot không xác thực tồn kho hiện tại."],
    ["Danh mục 2.853 SKU và hướng dẫn chấm chi tiết nằm cạnh hai phiếu."]
  ];
  guide.getRange("A1:A10").format.columnWidthPx = 735;
  guide.getRange("A1:A10").format.rowHeightPx = 32;
  guide.getRange("A1:A10").format.wrapText = true;
  styleHeader(guide, "A1");
  const file = await SpreadsheetFile.exportXlsx(workbook);
  await file.save(path.join(output, reviewer.file));
  await preview(workbook, reviewer.file, "Chấm", "A1:I3");
  await preview(workbook, reviewer.file, "Bằng chứng", "A1:D14");
  await preview(workbook, reviewer.file, "Đọc trước", "A1:A10");
}
