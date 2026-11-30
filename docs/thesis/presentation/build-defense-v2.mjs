import fs from "node:fs/promises";
import path from "node:path";
import { Presentation, PresentationFile } from "@oai/artifact-tool";

const ROOT = "D:/xampp/htdocs/fe/SkinSyntaxVN---Decoding-Your-Skin-Language-1";
const OUT = path.join(ROOT, "docs/thesis/presentation/output");
const PREVIEW = path.join(ROOT, "docs/thesis/presentation/previews-v2");
await fs.mkdir(OUT, { recursive: true });
await fs.mkdir(PREVIEW, { recursive: true });

const C = { forest: "#254637", forest2: "#173B2E", sage: "#B8CBB0", ivory: "#F5F3EB", white: "#FFFFFF", gold: "#BAA981", ink: "#183027", muted: "#607068", red: "#A14E45", pale: "#E4ECE0", blush: "#EFE1DA" };
const FONT = "Arial";
const pres = Presentation.create({ slideSize: { width: 1280, height: 720 } });

function shape(slide, geometry, left, top, width, height, fill = "none", line = "none", radius) {
  return slide.shapes.add({ geometry, position: { left, top, width, height }, fill, line: { style: "solid", fill: line, width: line === "none" ? 0 : 1.5 }, ...(radius ? { borderRadius: radius } : {}) });
}
function text(slide, value, left, top, width, height, size = 20, color = C.ink, bold = false, align = "left") {
  const s = shape(slide, "textbox", left, top, width, height);
  s.text = value;
  s.text.style = { fontFamily: FONT, fontSize: `${size}pt`, color, bold, alignment: align, verticalAlignment: "middle", wrap: true };
  return s;
}
function bg(slide, fill = C.ivory) { slide.background.fill = fill; }
function title(slide, value, index, dark = false) {
  text(slide, String(index).padStart(2, "0"), 54, 34, 55, 24, 10, dark ? C.sage : C.gold, true);
  text(slide, value, 54, 58, 1120, 58, 29, dark ? C.white : C.forest, true);
  shape(slide, "rect", 54, 126, 72, 4, dark ? C.gold : C.forest);
}
function footer(slide, index, dark = false) {
  text(slide, "SkinSyntaxVN · Defense V2", 54, 684, 360, 18, 8, dark ? C.sage : C.muted);
  text(slide, String(index).padStart(2, "0"), 1180, 684, 48, 18, 8, dark ? C.sage : C.muted, true, "right");
}
async function addImage(slide, rel, left, top, width, height, fit = "cover", alt = "Ảnh giao diện SkinSyntaxVN", radius = "rounded-xl") {
  const full = path.join(ROOT, rel);
  const buf = await fs.readFile(full);
  return slide.images.add({ blob: buf.buffer.slice(buf.byteOffset, buf.byteOffset + buf.byteLength), contentType: /\.jpe?g$/i.test(rel) ? "image/jpeg" : "image/png", alt, fit, position: { left, top, width, height }, geometry: "roundRect", ...(radius ? { borderRadius: radius } : {}) });
}
function pill(slide, value, left, top, width, fill = C.pale, color = C.forest) {
  shape(slide, "roundRect", left, top, width, 32, fill, "none", "rounded-xl");
  text(slide, value, left + 8, top + 1, width - 16, 29, 10, color, true, "center");
}
function card(slide, left, top, width, height, heading, body, accent = C.forest) {
  shape(slide, "roundRect", left, top, width, height, C.white, C.sage, "rounded-xl");
  shape(slide, "rect", left, top, 6, height, accent);
  text(slide, heading, left + 22, top + 15, width - 38, 30, 17, C.forest, true);
  text(slide, body, left + 22, top + 52, width - 38, height - 63, 13, C.muted);
}
function arrow(slide, x1, y1, x2, y2, color = C.gold, width = 2) {
  return slide.shapes.add({ geometry: "line", position: { left: Math.min(x1, x2), top: Math.min(y1, y2), width: Math.max(1, Math.abs(x2 - x1)), height: Math.max(1, Math.abs(y2 - y1)) }, line: { style: "solid", fill: color, width, endArrowType: "triangle" }, fill: "none" });
}
function notes(slide, value) { slide.speakerNotes.text = value; }
function step(slide, n, heading, body, x, y, w, active = false) {
  shape(slide, "roundRect", x, y, w, 86, active ? C.gold : C.white, active ? C.gold : C.sage, "rounded-xl");
  shape(slide, "ellipse", x + 16, y + 18, 48, 48, active ? C.forest : C.pale, "none");
  text(slide, String(n), x + 16, y + 18, 48, 48, 16, active ? C.white : C.forest, true, "center");
  text(slide, heading, x + 78, y + 11, w - 90, 30, 15, C.forest, true);
  text(slide, body, x + 78, y + 40, w - 90, 36, 11, active ? C.forest : C.muted);
}

// 01 Cover
{
  const s = pres.slides.add(); bg(s, C.forest2);
  await addImage(s, "frontend/public/assets/images/hero_campaign_ai_skin.png", 790, 0, 490, 720, "cover", "Skincare premium", null);
  shape(s, "rect", 720, 0, 180, 720, C.forest2, "none");
  await addImage(s, "frontend/public/assets/images/logo.png", 62, 48, 170, 105, "contain", "Logo SkinSyntaxVN");
  text(s, "KHÓA LUẬN TỐT NGHIỆP · IUH", 62, 154, 600, 30, 12, C.gold, true);
  text(s, "Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng", 62, 210, 650, 205, 34, C.white, true);
  text(s, "SKINSYNTAXVN", 62, 430, 520, 40, 20, C.sage, true);
  text(s, "Nhóm thực hiện: SkinSyntaxVN\nGiảng viên hướng dẫn: Cô Hiền", 62, 520, 560, 72, 16, C.white);
  pill(s, "Academic Beauty Technology", 62, 625, 245, C.gold, C.forest2);
  notes(s, "Mở đầu 25 giây. Nêu đề tài, bối cảnh IUH và mục tiêu trình bày. Nguồn ảnh: frontend/public/assets/images/hero_campaign_ai_skin.png.");
}

// 02 Problem
{
  const s = pres.slides.add(); bg(s); title(s, "Một quyết định mua, ba khoảng trống", 2);
  await addImage(s, "report/upgrade-final-e2e/s05-customer-personalized.png", 54, 165, 630, 420, "cover", "Trang mua sắm cá nhân hóa");
  const items = [
    ["01", "Hiểu làn da", "Biến vấn đề da và thành phần cần tránh thành tiêu chí tìm kiếm."],
    ["02", "Hiểu sản phẩm", "Đối chiếu catalog, hoạt chất, công dụng và mức phù hợp."],
    ["03", "Hoàn tất giao dịch", "Giữ giá, tồn kho, voucher và xác nhận đơn ở backend nghiệp vụ."],
  ];
  items.forEach((it, i) => {
    const y = 165 + i * 128;
    shape(s, "ellipse", 740, y + 7, 54, 54, i === 2 ? C.gold : C.pale, "none");
    text(s, it[0], 740, y + 7, 54, 54, 13, C.forest, true, "center");
    text(s, it[1], 820, y, 330, 34, 18, C.forest, true);
    text(s, it[2], 820, y + 37, 350, 60, 13, C.muted);
  });
  text(s, "SkinSyntaxVN nối tư vấn với hành động mua, nhưng người dùng vẫn xác nhận mọi giao dịch.", 735, 555, 420, 72, 18, C.forest, true);
  footer(s, 2);
  notes(s, "45 giây. Trình bày vấn đề theo hành trình người mua, không dùng số liệu thị trường. Nguồn: audit/03_BUSINESS_ANALYSIS.md và ảnh E2E.");
}

// 03 Goals
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Mục tiêu của hệ thống", 3);
  text(s, "Một nền tảng mua sắm mỹ phẩm có thể giải thích gợi ý và giữ giao dịch trong luồng kiểm soát.", 78, 165, 1120, 82, 26, C.forest, true, "center");
  const items = [
    ["KHÁM PHÁ", "Tìm kiếm và gợi ý theo nhu cầu, hồ sơ da và ngữ cảnh."],
    ["TƯ VẤN", "SYNA truy xuất tri thức, gọi công cụ và chuẩn bị đơn nháp."],
    ["TƯƠNG TÁC", "Live commerce và AI Idol mở rộng cách tư vấn sản phẩm."],
  ];
  items.forEach((it, i) => {
    const x = 70 + i * 405;
    shape(s, "roundRect", x, 300, 360, 210, i === 1 ? C.pale : C.ivory, C.sage, "rounded-xl");
    text(s, `0${i + 1}`, x + 24, 322, 70, 50, 24, i === 1 ? C.gold : C.sage, true);
    text(s, it[0], x + 24, 382, 310, 35, 18, C.forest, true);
    text(s, it[1], x + 24, 430, 310, 62, 13, C.muted);
  });
  footer(s, 3);
  notes(s, "50 giây. Nêu ba mục tiêu. Giới hạn triển khai và kiểm thử được trình bày ở slide 14. Nguồn: audit/13_FEATURE_VERIFICATION_MATRIX.md.");
}

// 04 Solution journey
{
  const s = pres.slides.add(); bg(s, C.forest); title(s, "Hành trình SkinSyntaxVN", 4, true);
  const xs = [70, 315, 560, 805, 1050];
  const labels = [
    ["01", "Hồ sơ da", "Nhu cầu và giới hạn"],
    ["02", "Khám phá", "Search và recommendation"],
    ["03", "Tư vấn", "SYNA giải thích và thao tác"],
    ["04", "Giao dịch", "Giỏ hàng, OTP, đơn hàng"],
    ["05", "Tương tác", "Live và AI Idol"],
  ];
  labels.forEach((it, i) => {
    shape(s, "ellipse", xs[i], 230, 112, 112, i === 2 ? C.gold : C.white, "none");
    text(s, it[0], xs[i], 230, 112, 45, 13, i === 2 ? C.forest : C.gold, true, "center");
    text(s, it[1], xs[i] - 20, 276, 152, 36, 16, C.forest, true, "center");
    text(s, it[2], xs[i] - 35, 365, 182, 60, 12, C.sage, false, "center");
    if (i < labels.length - 1) arrow(s, xs[i] + 118, 286, xs[i + 1] - 12, 286, C.gold, 3);
  });
  text(s, "Năm phân hệ cùng phục vụ một hành trình, thay vì năm sản phẩm rời rạc.", 190, 515, 900, 55, 22, C.white, true, "center");
  footer(s, 4, true);
  notes(s, "55 giây. Đây là slide giải pháp tổng thể. Nguồn: audit/01_PROJECT_OVERVIEW.md và audit/11_INTEGRATION_MAP.md.");
}

// 05 Product in use
{
  const s = pres.slides.add(); bg(s); title(s, "Từ gợi ý đến hành động mua", 5);
  await addImage(s, "report/upgrade-final-e2e/s08-similar-1496.png", 54, 158, 375, 440, "cover", "Sản phẩm tương tự");
  await addImage(s, "report/upgrade-final-e2e/s11-syna-serum-oily-no-retinol.png", 452, 158, 375, 440, "cover", "SYNA tư vấn sản phẩm");
  await addImage(s, "report/upgrade-final-e2e/s10-cart-routine.png", 850, 158, 375, 440, "cover", "Giỏ hàng và routine");
  pill(s, "Gợi ý có căn cứ", 130, 612, 220, C.pale, C.forest);
  pill(s, "Tư vấn trong ngữ cảnh", 530, 612, 220, C.gold, C.forest);
  pill(s, "Giao dịch do backend xác nhận", 900, 612, 275, C.pale, C.forest);
  footer(s, 5);
  notes(s, "60 giây. Dùng ba ảnh E2E thật để kể hành trình. Không đọc chi tiết UI. Nguồn: report/upgrade-final-e2e.");
}

// 06 Architecture
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Kiến trúc theo bốn tầng", 6);
  const layer = (y, label, fill) => { shape(s, "roundRect", 70, y, 170, 82, fill, "none", "rounded-xl"); text(s, label, 82, y + 15, 146, 52, 15, C.forest, true, "center"); };
  layer(165, "KÊNH\nTRẢI NGHIỆM", C.pale); layer(270, "ĐIỀU PHỐI\nNGHIỆP VỤ", C.gold); layer(375, "DỊCH VỤ\nCHUYÊN BIỆT", C.sage); layer(480, "DỮ LIỆU VÀ\nHẠ TẦNG", C.blush);
  const rows = [
    { y: 165, boxes: [["Web", 280, 180], ["Mobile", 485, 180], ["Admin", 690, 180], ["Voice", 895, 180]] },
    { y: 270, boxes: [["Nginx", 280, 180], ["PHP MVC / BFF", 485, 385], ["Auth + HMAC", 895, 180]] },
    { y: 375, boxes: [["Flask AI", 280, 180], ["Recommendation + SYNA", 485, 385], ["LiveKit", 895, 145], ["AI Idol + Celery", 1060, 165]] },
    { y: 480, boxes: [["MongoDB", 280, 180], ["Redis", 485, 180], ["Neo4j", 690, 180], ["ChromaDB", 895, 180]] },
  ];
  rows.forEach((row, ri) => row.boxes.forEach(([v, x, w]) => { shape(s, "roundRect", x, row.y, w, 82, ri === 1 ? C.ivory : C.white, ri === 1 ? C.gold : C.sage, "rounded-xl"); text(s, v, x + 10, row.y + 16, w - 20, 50, 14, C.forest, true, "center"); }));
  [258, 363, 468].forEach(y => arrow(s, 650, y - 8, 650, y + 8, C.gold, 3));
  text(s, "HTTP · SSE · Redis Streams · Celery queues · LiveKit realtime", 270, 590, 850, 34, 14, C.forest, true, "center");
  footer(s, 6);
  notes(s, "65 giây. Đi từ trên xuống theo bốn tầng; không liệt kê công nghệ ngoài ngữ cảnh. Nguồn: audit/02_SYSTEM_ARCHITECTURE.md và source manifests/config.");
}

// 07 Data flow
{
  const s = pres.slides.add(); bg(s); title(s, "Catalog là nguồn, các chỉ mục là dữ liệu dẫn xuất", 7);
  const nodes = [
    ["MongoDB", "Catalog nghiệp vụ", 70, C.forest, C.white],
    ["Redis event", "Tín hiệu thay đổi", 330, C.gold, C.forest],
    ["Catalog worker", "Chuẩn hóa và đồng bộ", 590, C.pale, C.forest],
    ["Neo4j + ChromaDB", "Graph và vectors", 850, C.sage, C.forest],
  ];
  nodes.forEach(([h, b, x, fill, color]) => { shape(s, "roundRect", x, 235, 210, 125, fill, "none", "rounded-xl"); text(s, h, x + 16, 255, 178, 38, 17, color, true, "center"); text(s, b, x + 16, 300, 178, 40, 11, color, false, "center"); });
  [300, 560, 820].forEach(x => arrow(s, x, 298, x + 25, 298, C.gold, 3));
  const uses = [["Search", 180], ["Gợi ý", 450], ["SYNA", 720], ["Vision", 990]];
  // A single serving bus keeps the derived-data flow legible and avoids crossing connectors.
  shape(s, "roundRect", 230, 408, 850, 34, C.pale, C.sage, "rounded-xl");
  text(s, "SERVING LAYER", 530, 414, 250, 20, 10, C.forest, true, "center");
  arrow(s, 955, 370, 955, 400, C.sage, 2);
  uses.forEach(([v, x]) => {
    shape(s, "roundRect", x, 475, 180, 70, C.white, C.sage, "rounded-xl");
    text(s, v, x + 10, 490, 160, 40, 15, C.forest, true, "center");
    arrow(s, x + 90, 444, x + 90, 465, C.sage, 1.5);
  });
  text(s, "MongoDB giữ trạng thái giao dịch. Neo4j và ChromaDB có thể tái tạo từ catalog.", 230, 600, 820, 40, 17, C.forest, true, "center");
  footer(s, 7);
  notes(s, "55 giây. Nhấn mạnh nguồn chuẩn và luồng đồng bộ. Nguồn: audit/08_DATABASE_DESIGN.md.");
}

// 08 Recommendation
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Recommendation: từ nhu cầu đến danh sách có giải thích", 8);
  await addImage(s, "report/upgrade-e2e/u05-suggest.png", 54, 165, 505, 430, "cover", "Smart Search recommendation");
  step(s, 1, "Nhận ngữ cảnh", "Query, hồ sơ da, giỏ hàng", 610, 165, 520);
  step(s, 2, "Tạo ứng viên", "Graph, semantic, popularity", 610, 265, 520);
  step(s, 3, "Xếp hạng", "Rule, BM25, vectors, RRF", 610, 365, 520, true);
  step(s, 4, "Lọc và giải thích", "Business filter và lý do gợi ý", 610, 465, 520);
  pill(s, "6 bề mặt: Search · Home · Similar · Cart · Routine · Deals/Chat", 200, 620, 850, C.pale, C.forest);
  footer(s, 8);
  notes(s, "70 giây. Giải thích quy trình, không liệt kê sáu khối như audit. Không phải cả sáu bề mặt đều dùng LLM. Nguồn: audit/05_RECOMMENDATION_AUDIT.md.");
}

// 09 SYNA
{
  const s = pres.slides.add(); bg(s, C.forest); title(s, "SYNA chuẩn bị đơn nháp, người dùng xác nhận", 9, true);
  await addImage(s, "report/chat-agent-changes/01-draft.png", 54, 165, 600, 420, "cover", "Đơn nháp trong SYNA");
  const stages = [
    ["1", "Hiểu ý định", "10 intent"],
    ["2", "Truy xuất hoặc gọi tool", "Tối đa 11 tools"],
    ["3", "Tạo đơn nháp", "Không mutation trực tiếp"],
    ["4", "Xác nhận OTP", "PHP tạo đơn thật"],
  ];
  stages.forEach((it, i) => {
    const y = 165 + i * 102;
    shape(s, "ellipse", 720, y + 5, 52, 52, i === 3 ? C.gold : C.white, "none");
    text(s, it[0], 720, y + 5, 52, 52, 14, C.forest, true, "center");
    text(s, it[1], 800, y, 340, 32, 17, C.white, true);
    text(s, it[2], 800, y + 36, 340, 28, 12, C.sage);
  });
  text(s, "Legacy Chatbot và Agent v2 có tool scope khác nhau.", 710, 590, 450, 36, 14, C.gold, true);
  footer(s, 9, true);
  notes(s, "70 giây. Nêu ranh giới an toàn draft và OTP. Nguồn: audit/06_CHATBOT_AUDIT.md và report/chat-agent-changes/01-draft.png.");
}

// 10 Live
{
  const s = pres.slides.add(); bg(s); title(s, "Live Commerce giữ tư vấn và mua hàng trong cùng phiên", 10);
  await addImage(s, "report/live-full-e2e/D-viewer-live.png", 54, 160, 760, 470, "cover", "Viewer Live Commerce");
  const list = [["01", "LiveKit", "Âm thanh và video realtime"], ["02", "Tương tác", "Chat, reaction, ghim sản phẩm"], ["03", "Commerce", "Deal queue, voucher, thêm giỏ"], ["04", "Vận hành", "Recording và replay"]];
  list.forEach((it, i) => { const y = 170 + i * 105; text(s, it[0], 865, y, 55, 28, 12, C.gold, true); text(s, it[1], 930, y - 4, 240, 32, 17, C.forest, true); text(s, it[2], 865, y + 35, 330, 32, 12, C.muted); });
  pill(s, "Khác với video AI Idol dựng sẵn", 865, 590, 320, C.forest, C.white);
  footer(s, 10);
  notes(s, "55 giây. Dùng ảnh E2E thật. Nguồn: report/live-full-e2e/D-viewer-live.png và LiveController.");
}

// 11 AI Idol
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Syna Studio đặt kiểm duyệt trước khi sinh media", 11);
  await addImage(s, "report/ai-idol-syna-native/studio-contract-desktop.png", 54, 165, 610, 430, "cover", "Syna Studio");
  await addImage(s, "report/ai-idol-syna-native/syna-motion-v2-t5.png", 700, 165, 190, 190, "contain", "Avatar Syna");
  const pipeline = [["Brief", 700], ["Script", 830], ["Review", 960], ["TTS + render", 1090]];
  pipeline.forEach(([v, x], i) => { shape(s, "roundRect", x, 410, i === 3 ? 150 : 110, 70, i === 2 ? C.gold : C.pale, "none", "rounded-xl"); text(s, v, x + 8, 425, (i === 3 ? 134 : 94), 40, 13, C.forest, true, "center"); if (i < 3) arrow(s, x + 112, 445, x + 126, 445, C.gold, 2); });
  text(s, "Manual campaign luôn chờ duyệt. Auto publish mặc định tắt.", 700, 525, 500, 58, 17, C.red, true, "center");
  footer(s, 11);
  notes(s, "60 giây. Tách review khỏi bước render. Nguồn: audit/07_AI_IDOL_AUDIT.md và ảnh Syna Studio.");
}

// 12 Demo plan
{
  const s = pres.slides.add(); bg(s, C.forest2); title(s, "Demo trong 90 giây", 12, true);
  const demos = [
    ["01", "Recommendation + SYNA", "Tìm theo nhu cầu, xem lý do, tạo draft", "report/upgrade-final-e2e/s11-syna-serum-oily-no-retinol.png"],
    ["02", "Live Commerce", "Viewer, sản phẩm ghim, chat, thêm giỏ", "report/live-full-e2e/G-buy.png"],
    ["03", "AI Idol", "Kịch bản, duyệt, render clip Syna", "report/ai-idol-syna-native/studio-contract-desktop.png"],
  ];
  for (let i = 0; i < demos.length; i++) {
    const [n, h, b, img] = demos[i]; const x = 54 + i * 405;
    shape(s, "roundRect", x, 165, 365, 430, C.white, "none", "rounded-xl");
    await addImage(s, img, x + 14, 179, 337, 210, "cover", h);
    text(s, n, x + 20, 410, 55, 35, 18, C.gold, true);
    text(s, h, x + 76, 405, 260, 42, 17, C.forest, true);
    text(s, b, x + 20, 460, 320, 65, 12, C.muted);
    pill(s, i === 0 ? "40 giây" : "25 giây", x + 110, 540, 145, i === 0 ? C.gold : C.pale, C.forest);
  }
  footer(s, 12, true);
  notes(s, "105 giây gồm dẫn. Thành viên B thực hiện demo. Nếu live lỗi, dùng ảnh và video quay sẵn.");
}

// 13 Testing
{
  const s = pres.slides.add(); bg(s); title(s, "Kết quả đo theo từng phạm vi", 13);
  text(s, "Recommendation · benchmark 30 truy vấn", 54, 158, 520, 30, 16, C.forest, true);
  s.charts.add("bar", { position: { left: 54, top: 195, width: 520, height: 260 }, categories: ["Semantic", "Hybrid RRF", "Rerank"], series: [{ name: "Hit@5", values: [0, 0.2, 0.233], fill: C.forest }], hasLegend: false, dataLabels: { showValue: false }, xAxis: { minimumScale: 0, maximumScale: 0.25 }, yAxis: { majorGridlines: { style: "solid", fill: C.sage, width: 1 } } });
  text(s, "0", 130, 418, 60, 22, 10, C.ink, true, "center"); text(s, "0,200", 300, 265, 75, 22, 10, C.ink, true, "center"); text(s, "0,233", 460, 230, 75, 22, 10, C.ink, true, "center");
  text(s, "AI Idol · 100 prompt", 650, 158, 500, 30, 16, C.forest, true);
  [["Thường", 700, [27, 15, 58]], ["Tự động", 950, [50, 32, 18]]].forEach(([label, x, vals]) => {
    vals.forEach((v, i) => { const colors = [C.forest, C.gold, C.red]; const h = v * 3.35; shape(s, "rect", x + i * 48, 450 - h, 34, h, colors[i], "none"); text(s, String(v), x + i * 48 - 2, 425 - h, 38, 20, 10, C.ink, true, "center"); });
    text(s, label, x - 10, 460, 150, 24, 11, C.muted, true, "center");
  });
  pill(s, "Rerank 8,55 s/query", 80, 520, 220, C.blush, C.red); pill(s, "RAGAS judge 43/90", 330, 520, 220, C.pale, C.forest); pill(s, "Vision M7 44/50", 700, 520, 190, C.pale, C.forest); pill(s, "not-label 3/3", 920, 520, 170, C.pale, C.forest);
  text(s, "Các tập đo khác nhau, không gộp thành một chỉ số độ chính xác chung.", 220, 600, 840, 38, 15, C.forest, true, "center");
  footer(s, 13);
  notes(s, "75 giây. Nêu phạm vi từng phép đo. Nguồn: audit/12_METRICS_RECONCILIATION.md.");
}

// 14 Contributions
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Đóng góp và giới hạn", 14);
  const rows = [
    ["ĐÓNG GÓP", "Kết nối commerce, recommendation, agent, live và media trong một kiến trúc có ranh giới.", C.forest],
    ["GIỚI HẠN", "Chưa deploy; regression nghiệp vụ chưa hoàn tất; rerank chậm; benchmark còn thiếu judge score.", C.red],
    ["TIẾP THEO", "Đóng băng release candidate, chạy test sandbox, hiệu chỉnh retrieval và đo tải.", C.gold],
  ];
  rows.forEach((it, i) => { const y = 170 + i * 145; shape(s, "roundRect", 80, y, 1120, 112, i === 1 ? C.blush : C.ivory, C.sage, "rounded-xl"); shape(s, "rect", 80, y, 12, 112, it[2]); text(s, it[0], 120, y + 19, 220, 70, 17, it[2], true); text(s, it[1], 360, y + 15, 790, 80, 16, C.ink, i === 0); });
  footer(s, 14);
  notes(s, "60 giây. Không gán đóng góp cá nhân. Nguồn: audit/13_FEATURE_VERIFICATION_MATRIX.md và audit/18_OPEN_QUESTIONS.md.");
}

// 15 Conclusion
{
  const s = pres.slides.add(); bg(s, C.forest2);
  await addImage(s, "frontend/public/assets/images/syna_happy.png", 820, 135, 340, 430, "contain", "Mascot Syna");
  text(s, "15", 54, 38, 45, 24, 10, C.sage, true);
  text(s, "Kết luận", 54, 72, 520, 60, 31, C.white, true); shape(s, "rect", 54, 142, 72, 4, C.gold);
  text(s, "SkinSyntaxVN đưa gợi ý, tư vấn và tương tác bán hàng vào cùng một hành trình có kiểm soát.", 70, 205, 680, 180, 30, C.white, true);
  text(s, "Giá trị nằm ở cách phân tách dữ liệu nghiệp vụ, lớp AI và bước xác nhận giao dịch.", 70, 410, 650, 95, 18, C.sage);
  text(s, "XIN CẢM ƠN HỘI ĐỒNG", 70, 570, 560, 42, 18, C.gold, true);
  footer(s, 15, true);
  notes(s, "25 giây. Thành viên A kết luận và mời Hội đồng đặt câu hỏi.");
}

// 16 Appendix use case
{
  const s = pres.slides.add(); bg(s); title(s, "Phụ lục A · Tác nhân và nghiệp vụ", 16);
  const rows = [
    ["Khách vãng lai", "Catalog · tìm kiếm · nội dung", C.sage],
    ["Khách hàng", "Hồ sơ · giỏ hàng · checkout · live", C.forest],
    ["Nhân viên", "Catalog · đơn hàng · hỗ trợ · live", C.gold],
    ["Quản trị viên", "Hệ thống · chiến dịch · báo cáo", C.red],
  ];
  shape(s, "roundRect", 500, 188, 280, 350, C.forest, "none", "rounded-xl");
  text(s, "SKINSYNTAXVN", 510, 275, 260, 45, 18, C.white, true, "center");
  text(s, "Ranh giới nghiệp vụ", 530, 330, 220, 35, 13, C.sage, false, "center");
  rows.forEach(([actor, scope, accent], i) => {
    const y = 170 + i * 112;
    shape(s, "roundRect", 65, y, 300, 78, C.white, C.sage, "rounded-xl");
    shape(s, "rect", 65, y, 7, 78, accent);
    text(s, actor, 90, y + 13, 250, 50, 16, C.forest, true);
    arrow(s, 372, y + 39, 490, y + 39, C.gold, 2);
    shape(s, "roundRect", 915, y, 300, 78, C.white, C.sage, "rounded-xl");
    text(s, scope, 940, y + 10, 250, 58, 14, C.muted, true, "center");
    arrow(s, 790, y + 39, 905, y + 39, C.gold, 2);
  });
  text(s, "TÁC NHÂN", 140, 625, 150, 28, 11, C.gold, true, "center");
  text(s, "NHÓM NGHIỆP VỤ", 980, 625, 170, 28, 11, C.gold, true, "center");
  footer(s, 16);
  notes(s, "Sơ đồ rút gọn để trình chiếu; UML đầy đủ nằm trong tài liệu kỹ thuật. Nguồn: audit/03_BUSINESS_ANALYSIS.md.");
}

// 17 Appendix recommendation matrix
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Phụ lục B · Sáu bề mặt Recommendation", 17);
  const items = [["Smart Search", "Graph · semantic · popularity · personal"], ["Homepage", "Seen · skin · concern"], ["Similar", "Graph similarity + business filters"], ["Smart Cart", "Conflict + routine gaps"], ["Routine Hybrid", "BM25 + vectors + RRF + planner"], ["Deals + Chat", "TF-IDF · rating · tool retrieval"]];
  items.forEach((it, i) => { const col = i % 3, row = Math.floor(i / 3); const x = 60 + col * 405, y = 165 + row * 205; shape(s, "roundRect", x, y, 365, 165, i >= 4 ? C.pale : C.ivory, C.sage, "rounded-xl"); text(s, `0${i + 1}`, x + 22, y + 16, 52, 30, 13, C.gold, true); text(s, it[0], x + 82, y + 15, 245, 34, 17, C.forest, true); text(s, it[1], x + 22, y + 65, 320, 58, 13, C.muted); pill(s, i >= 4 ? "Mixed" : "Deterministic", x + 95, y + 126, 175, i >= 4 ? C.gold : C.sage, C.forest); });
  footer(s, 17);
  notes(s, "Nguồn: audit/05_RECOMMENDATION_AUDIT.md.");
}

// 18 Appendix formulas
{
  const s = pres.slides.add(); bg(s); title(s, "Phụ lục C · Công thức scoring", 18);
  card(s, 60, 165, 550, 150, "BM25 IDF", "IDF(t) = ln(1 + (N − df + 0,5) / (df + 0,5))\nk1 = 1,5 · b = 0,75", C.forest);
  card(s, 650, 165, 550, 150, "RRF", "(1 − α)/(k + ranklex) + α/(k + ranksem)\nk = 60 · code default α = 0,5", C.gold);
  card(s, 60, 350, 550, 150, "TF-IDF + Cosine", "IDF = ln((1 + N)/(1 + df)) + 1\ncos(q,d) = q·d / (||q|| × ||d||)", C.sage);
  card(s, 650, 350, 550, 150, "IMDb Weighted Rating", "WR = v/(v+m) × R + m/(v+m) × C\nm = 21 · C = 4,889", C.red);
  text(s, "Jaccard xuất hiện ở graph similarity, cart overlap và label matching; không gộp ba pipeline.", 160, 560, 960, 45, 15, C.forest, true, "center");
  footer(s, 18);
  notes(s, "Nguồn: audit/05_RECOMMENDATION_AUDIT.md và source scoring.");
}

// 19 Appendix KG
{
  const s = pres.slides.add(); bg(s, C.ivory); title(s, "Phụ lục D · Knowledge Graph", 19);
  shape(s, "roundRect", 510, 292, 260, 120, C.forest, "none", "rounded-xl");
  text(s, "PRODUCT", 540, 320, 200, 46, 22, C.white, true, "center");
  text(s, "nút trung tâm", 540, 365, 200, 24, 11, C.sage, false, "center");
  const left = [["Company", 175], ["Category", 305], ["Ingredient", 435]];
  const right = [["SkinType", 175], ["Concern", 305], ["Benefit", 435]];
  shape(s, "rect", 470, 210, 3, 330, C.gold);
  shape(s, "rect", 807, 210, 3, 330, C.gold);
  arrow(s, 475, 352, 500, 352, C.gold, 2);
  arrow(s, 780, 352, 805, 352, C.gold, 2);
  left.forEach(([v, y], i) => {
    shape(s, "roundRect", 100, y, 260, 78, i === 2 ? C.pale : C.white, C.sage, "rounded-xl");
    text(s, v, 120, y + 17, 220, 44, 16, C.forest, true, "center");
    arrow(s, 370, y + 39, 468, y + 39, C.gold, 1.5);
  });
  right.forEach(([v, y], i) => {
    shape(s, "roundRect", 920, y, 260, 78, i === 1 ? C.pale : C.white, C.sage, "rounded-xl");
    text(s, v, 940, y + 17, 220, 44, 16, C.forest, true, "center");
    arrow(s, 812, y + 39, 910, y + 39, C.gold, 1.5);
  });
  text(s, "Các quan hệ dẫn xuất từ catalog để phục vụ tìm kiếm và gợi ý; MongoDB vẫn là nguồn chuẩn.", 230, 585, 820, 48, 15, C.forest, true, "center");
  footer(s, 19);
  notes(s, "Nguồn: audit/08_DATABASE_DESIGN.md.");
}

// 20 Appendix intents/tools
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Phụ lục E · Intent và Commerce Tools", 20);
  text(s, "10 intent", 70, 165, 260, 38, 19, C.forest, true); text(s, "Tối đa 11 tools theo scope", 680, 165, 460, 38, 19, C.forest, true);
  const intents = ["ADVISE", "PRODUCT_INFO", "KNOWLEDGE", "BUY", "CART", "ORDER_STATUS", "STORE_SUPPORT", "SKIN_SURVEY", "SMALLTALK", "OUT_OF_SCOPE"];
  intents.forEach((v, i) => pill(s, v, 70 + (i % 2) * 220, 225 + Math.floor(i / 2) * 62, 190, i === 3 ? C.gold : C.pale, C.forest));
  const tools = ["search_products", "get_product", "compare_products", "check_conflicts", "view_cart", "add_to_cart", "remove_from_cart", "get_checkout_defaults", "prepare_order_draft", "reorder_from_order", "get_order_status"];
  tools.forEach((v, i) => { text(s, String(i + 1).padStart(2, "0"), 680 + (i % 2) * 255, 222 + Math.floor(i / 2) * 58, 38, 30, 10, C.gold, true); text(s, v, 725 + (i % 2) * 255, 219 + Math.floor(i / 2) * 58, 210, 34, 12, C.muted, true); });
  footer(s, 20);
  notes(s, "Nguồn: audit/06_CHATBOT_AUDIT.md.");
}

// 21 Appendix order sequence
{
  const s = pres.slides.add(); bg(s); title(s, "Phụ lục F · Đặt hàng qua chatbot", 21);
  const actors = [["Khách hàng", 100], ["PHP UI/BFF", 330], ["Agent v2", 560], ["Scoped tools", 790], ["Draft/OTP/Order", 1020]];
  actors.forEach(([v, x]) => { shape(s, "roundRect", x, 160, 160, 48, C.white, C.sage, "rounded-xl"); text(s, v, x + 8, 170, 144, 28, 12, C.forest, true, "center"); shape(s, "line", x + 80, 210, 1, 360, "none", C.sage); });
  const msgs = [[180, 410, 250, "Yêu cầu mua"], [410, 640, 315, "message + context"], [640, 870, 380, "HMAC + scope"], [870, 1100, 445, "prepare_order_draft"], [1100, 410, 510, "Xác nhận + OTP"]];
  msgs.forEach(([x1, x2, y, v]) => { arrow(s, x1, y, x2, y, C.gold, 2); text(s, v, Math.min(x1, x2) + 10, y - 28, Math.abs(x2 - x1) - 20, 25, 10, C.muted, true, "center"); });
  text(s, "Agent không tạo đơn thật. PHP kiểm tra OTP, ownership, tồn kho và thực hiện mutation.", 180, 610, 920, 42, 15, C.forest, true, "center");
  footer(s, 21);
  notes(s, "Nguồn: audit/06_CHATBOT_AUDIT.md và controller/tool source.");
}

// 22 Appendix LiveKit
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Phụ lục G · Kiến trúc LiveKit", 22);
  const boxes = [["Host Studio", 70, 230, C.forest, C.white], ["LiveKit Room", 330, 230, C.gold, C.forest], ["Viewer", 590, 230, C.pale, C.forest], ["PHP LiveController", 850, 230, C.sage, C.forest]];
  boxes.forEach(([v, x, y, fill, color], i) => { shape(s, "roundRect", x, y, 210, 100, fill, "none", "rounded-xl"); text(s, v, x + 15, y + 24, 180, 52, 16, color, true, "center"); if (i < boxes.length - 1) arrow(s, x + 212, y + 50, x + 248, y + 50, C.gold, 3); });
  shape(s, "roundRect", 330, 440, 210, 92, C.ivory, C.sage, "rounded-xl"); text(s, "Recording / Replay", 345, 463, 180, 44, 15, C.forest, true, "center"); arrow(s, 435, 340, 435, 430, C.gold, 2);
  shape(s, "roundRect", 850, 440, 210, 92, C.ivory, C.sage, "rounded-xl"); text(s, "MongoDB / Session", 865, 463, 180, 44, 15, C.forest, true, "center"); arrow(s, 955, 340, 955, 430, C.gold, 2);
  text(s, "Host/Admin/Staff có quyền quản trị; viewer dùng quyền hạn chế.", 270, 590, 740, 40, 15, C.forest, true, "center"); footer(s, 22);
  notes(s, "Nguồn: audit/02_SYSTEM_ARCHITECTURE.md và LiveController.");
}

// 23 Appendix AI Idol
{
  const s = pres.slides.add(); bg(s); title(s, "Phụ lục H · AI Idol và Human-in-the-loop", 23);
  const top = [["Intent", 60], ["Resolver", 210], ["Campaign", 360], ["Script", 510], ["Review", 660], ["Approval", 810]];
  const bottom = [["TTS", 210], ["Avatar", 360], ["FFmpeg", 510], ["Schedule", 660], ["Broadcast", 810]];
  top.forEach(([v, x], i) => { shape(s, "roundRect", x, 190, 120, 65, i >= 4 ? C.gold : C.white, C.sage, "rounded-xl"); text(s, v, x + 8, 205, 104, 35, 12, C.forest, true, "center"); if (i < top.length - 1) arrow(s, x + 122, 222, x + 146, 222, C.gold, 2); });
  bottom.forEach(([v, x], i) => { shape(s, "roundRect", x, 390, 120, 65, C.pale, C.sage, "rounded-xl"); text(s, v, x + 8, 405, 104, 35, 12, C.forest, true, "center"); if (i < bottom.length - 1) arrow(s, x + 122, 422, x + 146, 422, C.gold, 2); });
  arrow(s, 870, 265, 870, 380, C.gold, 2);
  card(s, 970, 170, 250, 150, "Manual campaign", "Chờ duyệt câu chữ trước khi sinh media.", C.red);
  card(s, 970, 350, 250, 150, "Auto / product video", "Auto-approve theo policy; auto publish mặc định false.", C.forest);
  text(s, "Failure handling: checkpoint · retry/backoff · WAITING_LLM · repair exhausted", 220, 570, 840, 36, 13, C.muted, true, "center"); footer(s, 23);
  notes(s, "Nguồn: audit/07_AI_IDOL_AUDIT.md.");
}

// 24 Appendix benchmark limits
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Phụ lục I · Benchmark và giới hạn", 24);
  const cats = [["Semantic", 110, 19.2, 0], ["Hybrid", 280, 32.4, 20.0], ["Rerank", 450, 32.3, 23.3]];
  cats.forEach(([label, x, f, h]) => { const bottom = 470, scale = 6.3; shape(s, "rect", x, bottom - f * scale, 52, f * scale, C.forest, "none"); shape(s, "rect", x + 62, bottom - h * scale, 52, Math.max(2, h * scale), C.gold, "none"); text(s, f.toFixed(1), x, bottom - f * scale - 28, 52, 22, 10, C.forest, true, "center"); text(s, h.toFixed(1), x + 62, bottom - h * scale - 28, 52, 22, 10, C.gold, true, "center"); text(s, label, x - 10, 482, 135, 28, 11, C.muted, true, "center"); });
  card(s, 670, 165, 500, 120, "RAGAS", "30 query × 3 cấu hình. Chỉ 43/90 có judge score. Silver labels và single judge.", C.red);
  card(s, 670, 315, 500, 120, "Latency", "Mean retrieval: 0,07 s · 0,15 s · 8,55 s. Rerank vượt ngân sách tương tác.", C.gold);
  card(s, 670, 465, 500, 120, "Ranh giới kết luận", "Không gọi đây là overall recommendation accuracy hoặc production SLA.", C.forest);
  footer(s, 24);
  notes(s, "Nguồn: audit/12_METRICS_RECONCILIATION.md.");
}

for (const [i, slide] of pres.slides.items.entries()) {
  const png = await pres.export({ slide, format: "png", scale: 1 });
  await fs.writeFile(path.join(PREVIEW, `slide-${String(i + 1).padStart(2, "0")}.png`), new Uint8Array(await png.arrayBuffer()));
}
const montage = await pres.export({ format: "webp", montage: true });
await fs.writeFile(path.join(PREVIEW, "deck-montage.webp"), new Uint8Array(await montage.arrayBuffer()));
const pptx = await PresentationFile.exportPptx(pres);
await pptx.save(path.join(OUT, "SkinSyntaxVN_KhoaLuan_Defense_V2_DRAFT.pptx"));
console.log(`slides=${pres.slides.items.length}`);
