import fs from "node:fs/promises";
import path from "node:path";
import { Workbook, SpreadsheetFile } from "@oai/artifact-tool";

const [bridge, destination, previews] = process.argv.slice(2);
const { manifest, reviewers } = JSON.parse(await fs.readFile(bridge, "utf8"));
await fs.mkdir(destination, { recursive: true });
await fs.mkdir(previews, { recursive: true });

const headings = ["question_id", "Câu hỏi", "sku", "Tên sản phẩm", "Thông tin sản phẩm",
  "Trích đoạn từ catalog", "Nguồn cố định", "grade", "notes"];
const widths = [80, 255, 85, 225, 175, 340, 139, 82, 179];

for (const reviewer of reviewers) {
  const book = Workbook.create();
  const sheet = book.worksheets.add("Chấm");
  const help = book.worksheets.add("Đọc trước");
  const last = reviewer.rows.length + 1;
  sheet.getRange("A1:I1").values = [headings];
  const rows = reviewer.rows.map(row => row.map(value =>
    typeof value === "string" && value.startsWith("=") ? "'" + value : value));
  sheet.getRange(`A2:I${last}`).values = rows;
  for (const [i, width] of widths.entries()) {
    const col = String.fromCharCode(65 + i);
    sheet.getRange(`${col}1:${col}${last}`).format.columnWidthPx = width;
  }
  const body = sheet.getRange(`A2:I${last}`);
  body.format.wrapText = true;
  body.format.rowHeight = 120;
  body.format.verticalAlignment = "top";
  body.format.font.size = 10;
  sheet.getRange("A1:I1").format.fill = "#173A50";
  sheet.getRange("A1:I1").format.font.color = "#FFFFFF";
  sheet.getRange("A1:I1").format.font.bold = true;
  sheet.getRange("A1:I1").format.rowHeight = 26;
  sheet.getRange(`H2:I${last}`).format.fill = "#FFF0CC";
  sheet.getRange(`H2:H${last}`).dataValidation = {
    rule: { type: "list", values: ["0", "1", "2"] }
  };
  sheet.freezePanes.freezeRows(1);

  help.getRange("A1:A9").values = [
    ["Phiếu đánh giá truy xuất · " + reviewer.name],
    [`${manifest.query_count} câu · ${manifest.pair_count} cặp câu–SKU`],
    ["Chấm độc lập trong sheet Chấm. Chỉ sửa grade và notes."],
    ["0 — Tài liệu không hỗ trợ yêu cầu hoặc sai SKU/điều kiện bắt buộc."],
    ["1 — Có bằng chứng trực tiếp cho một phần yêu cầu."],
    ["2 — Có bằng chứng trực tiếp cho toàn bộ yêu cầu."],
    ["Để trống nếu chưa chấm. Ghi trường hoặc trích đoạn xác minh vào notes khi cần."],
    ["Nguồn là catalog.csv cố định. Lọc ma_san_pham theo sku để mở trường đầy đủ."],
    ["Khi xong, giữ file XLSX và lưu thêm sheet Chấm dưới dạng CSV UTF-8 theo hướng dẫn."]
  ];
  help.getRange("A1:A9").format.columnWidthPx = 690;
  help.getRange("A1:A9").format.wrapText = true;
  help.getRange("A1:A9").format.rowHeight = 25;
  help.getRange("A1").format.fill = "#173A50";
  help.getRange("A1").format.font.color = "#FFFFFF";
  help.getRange("A1").format.font.bold = true;
  const out = await SpreadsheetFile.exportXlsx(book);
  await out.save(path.join(destination, reviewer.file));
  for (const [sheetName, range, suffix] of [["Chấm", "A1:I3", "form"], ["Đọc trước", "A1:A9", "help"]]) {
    try {
      const blob = await book.render({ sheetName, range, scale: 1 });
      await fs.writeFile(path.join(previews, `${reviewer.file}-${suffix}.png`),
        new Uint8Array(await blob.arrayBuffer()));
    } catch (error) {
      console.warn(`Preview ${reviewer.file} ${sheetName}: ${error.message}`);
    }
  }
}
await fs.writeFile(path.join(destination, "pool_manifest.json"), JSON.stringify(manifest, null, 2) + "\n");
