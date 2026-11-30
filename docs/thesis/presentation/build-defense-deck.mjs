import fs from "node:fs/promises";
import path from "node:path";
import { Presentation, PresentationFile } from "@oai/artifact-tool";

const ROOT = "D:/xampp/htdocs/fe/SkinSyntaxVN---Decoding-Your-Skin-Language-1";
const OUT = path.join(ROOT, "docs/thesis/presentation/output");
const PREVIEW = path.join(ROOT, "docs/thesis/presentation/previews");
await fs.mkdir(OUT, { recursive: true });
await fs.mkdir(PREVIEW, { recursive: true });

const C = { forest: "#254637", sage: "#B8CBB0", ivory: "#F5F3EB", white: "#FFFFFF", gold: "#BAA981", ink: "#183027", muted: "#607068", red: "#A14E45", pale: "#E4ECE0" };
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
function title(slide, value, index, dark = false) {
  text(slide, String(index).padStart(2, "0"), 58, 42, 58, 30, 12, dark ? C.sage : C.gold, true);
  text(slide, value, 58, 70, 1110, 58, 30, dark ? C.white : C.forest, true);
  shape(slide, "rect", 58, 137, 78, 4, dark ? C.gold : C.forest);
}
function footer(slide, index, dark = false) {
  text(slide, "SkinSyntaxVN · Khóa luận tốt nghiệp", 58, 681, 470, 20, 9, dark ? C.sage : C.muted);
  text(slide, String(index).padStart(2, "0"), 1170, 681, 52, 20, 9, dark ? C.sage : C.muted, true, "right");
}
function addImage(slide, rel, left, top, width, height, fit = "cover", alt = "Ảnh giao diện SkinSyntaxVN") {
  const full = path.join(ROOT, rel);
  return fs.readFile(full).then(buf => slide.images.add({ blob: buf.buffer.slice(buf.byteOffset, buf.byteOffset + buf.byteLength), contentType: rel.toLowerCase().endsWith(".jpg") || rel.toLowerCase().endsWith(".jpeg") ? "image/jpeg" : "image/png", alt, fit, position: { left, top, width, height }, geometry: "roundRect", borderRadius: "rounded-xl" }));
}
function label(slide, value, left, top, width, color = C.forest, fill = C.sage) {
  shape(slide, "roundRect", left, top, width, 34, fill, "none", "rounded-xl");
  text(slide, value, left + 10, top + 2, width - 20, 30, 11, color, true, "center");
}
function card(slide, left, top, width, height, heading, body, accent = C.forest) {
  shape(slide, "roundRect", left, top, width, height, C.white, C.sage, "rounded-xl");
  shape(slide, "rect", left, top, 7, height, accent);
  text(slide, heading, left + 24, top + 18, width - 42, 34, 18, C.forest, true);
  text(slide, body, left + 24, top + 57, width - 42, height - 70, 14, C.muted);
}
function arrow(slide, x1, y1, x2, y2, color = C.gold) {
  const reverse = x2 < x1 || y2 < y1;
  const ln = slide.shapes.add({ geometry: "line", position: { left: Math.min(x1,x2), top: Math.min(y1,y2), width: Math.max(1,Math.abs(x2-x1)), height: Math.max(1,Math.abs(y2-y1)) }, line: { style: "solid", fill: color, width: 2, ...(reverse ? { startArrowType: "triangle" } : { endArrowType: "triangle" }) }, fill: "none" });
  return ln;
}
function notes(slide, value) { slide.speakerNotes.text = value; }
function bg(slide, fill = C.ivory) { slide.background.fill = fill; }
function baseBars(slide, x, faith, hit, category) {
  const bottom = 445, scale = 6.2;
  shape(slide,"rect",x,bottom-faith*scale,52,faith*scale,C.forest,"none");
  shape(slide,"rect",x+60,bottom-hit*scale,52,Math.max(2,hit*scale),C.gold,"none");
  text(slide,faith.toFixed(1),x,bottom-faith*scale-30,52,26,11,C.forest,true,"center");
  text(slide,hit.toFixed(1),x+60,bottom-hit*scale-30,52,26,11,C.gold,true,"center");
  text(slide,category,x-10,455,132,30,11,C.muted,true,"center");
}

// 01 Cover
{
  const s = pres.slides.add(); bg(s, C.forest);
  shape(s, "ellipse", 820, -130, 560, 560, C.sage, "none");
  shape(s, "ellipse", 930, 315, 430, 430, C.gold, "none");
  await addImage(s, "frontend/public/assets/images/logo.png", 890, 86, 245, 155, "contain", "Logo SkinSyntaxVN");
  text(s, "TRƯỜNG ĐẠI HỌC CÔNG NGHIỆP TP. HỒ CHÍ MINH", 66, 58, 710, 28, 11, C.sage, true);
  text(s, "KHOA CÔNG NGHỆ THÔNG TIN · HỆ THỐNG THÔNG TIN", 66, 91, 710, 26, 10, C.gold, true);
  text(s, "Xây dựng hệ thống thương mại điện tử mỹ phẩm tích hợp trí tuệ nhân tạo hỗ trợ tư vấn và bán hàng", 66, 178, 690, 250, 32, C.white, true);
  text(s, "SkinSyntaxVN | Khóa luận tốt nghiệp — Defense V1", 66, 438, 680, 32, 15, C.sage, true);
  text(s, "Sinh viên: [HỌ TÊN 1] · [HỌ TÊN 2]\nGiảng viên hướng dẫn: Cô Hiền", 66, 520, 650, 80, 17, C.white);
  text(s, "Tên đề tài và thông tin nhóm là trường chỉnh sửa", 66, 635, 650, 25, 10, C.gold);
  notes(s, "Nguồn: docs/thesis/audit/14_THESIS_FACT_BASE.md. Tên đề tài tạm thời theo brief, chưa phải tên chính thức.");
}

// 02 Problem
{
  const s = pres.slides.add(); bg(s); title(s, "Bài toán lựa chọn mỹ phẩm và mua hàng", 2);
  text(s, "Người mua phải nối ba loại thông tin vốn nằm rời rạc", 58, 160, 720, 45, 22, C.forest, true);
  card(s, 58, 230, 330, 145, "Hiểu làn da", "Loại da, vấn đề da và thành phần cần tránh không dễ chuyển thành tiêu chí tìm kiếm.", C.forest);
  card(s, 420, 230, 330, 145, "Hiểu sản phẩm", "Catalog lớn, tên gọi không đồng nhất và thông tin thành phần khó đối chiếu.", C.gold);
  card(s, 782, 230, 330, 145, "Ra quyết định mua", "Giá, tồn kho, voucher, giỏ hàng và xác nhận đơn thuộc luồng nghiệp vụ riêng.", C.sage);
  text(s, "Hệ thống cần hỗ trợ quyết định mà vẫn giữ quyền kiểm soát giao dịch ở người dùng và backend nghiệp vụ.", 160, 455, 960, 78, 22, C.forest, true, "center");
  shape(s, "rect", 240, 560, 800, 2, C.gold);
  text(s, "Không sử dụng số liệu thị trường chưa có nguồn", 360, 583, 560, 28, 12, C.muted, false, "center"); footer(s, 2);
  notes(s, "Nguồn: audit/03_BUSINESS_ANALYSIS.md; audit/14_THESIS_FACT_BASE.md.");
}

// 03 Objectives
{
  const s = pres.slides.add(); bg(s); title(s, "Mục tiêu và phạm vi", 3);
  text(s, "Mục tiêu tổng quát", 58, 165, 330, 35, 18, C.gold, true);
  text(s, "Xây dựng nền tảng thương mại điện tử mỹ phẩm có hỗ trợ gợi ý cá nhân hóa, tư vấn có kiểm soát và tương tác bán hàng.", 58, 205, 470, 120, 23, C.forest, true);
  shape(s, "line", 575, 170, 1, 430, "none", C.sage);
  card(s, 630, 165, 520, 105, "Lõi nghiệp vụ", "Tài khoản, catalog, tìm kiếm, giỏ hàng, checkout, đơn hàng, voucher và quản trị.", C.forest);
  card(s, 630, 290, 520, 105, "Lớp hỗ trợ quyết định", "Sáu bề mặt recommendation, SYNA Chatbot, Vision AI và dữ liệu hồ sơ da.", C.gold);
  card(s, 630, 415, 520, 105, "Mở rộng kỹ thuật", "Interactive Live Commerce, AI Idol, rewards, mobile, voice và mascot theo mức xác minh.", C.sage);
  label(s, "Chưa deploy", 58, 510, 145, C.white, C.red); label(s, "Chưa hoàn tất regression toàn hệ thống", 220, 510, 330, C.forest, C.pale); footer(s, 3);
  notes(s, "Nguồn: audit/04_ECOMMERCE_AUDIT.md; audit/13_FEATURE_VERIFICATION_MATRIX.md; audit/18_OPEN_QUESTIONS.md.");
}

// 04 Evolution
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Quá trình phát triển", 4);
  text(s, "Đồ án môn học", 105, 175, 360, 38, 22, C.forest, true);
  text(s, "Phiên bản khóa luận hiện tại", 720, 175, 430, 38, 22, C.forest, true);
  shape(s, "rect", 110, 236, 330, 270, C.ivory, C.sage); shape(s, "rect", 725, 236, 430, 270, C.pale, C.forest);
  text(s, "PHP MVC\nMongoDB\nChatbot Flask\nRecommendation Flask\nKiến trúc đơn giản hơn", 145, 270, 260, 190, 20, C.muted, false, "center");
  text(s, "PHP BFF + Flask AI\nRedis · Neo4j · ChromaDB\nLangGraph Agent v2\nLiveKit Commerce\nAI Idol + Celery", 770, 270, 340, 190, 20, C.forest, true, "center");
  arrow(s, 465, 370, 690, 370, C.gold);
  text(s, "Mở rộng kiến trúc và ranh giới kiểm soát", 420, 525, 470, 36, 16, C.gold, true, "center");
  text(s, "Slide cũ 22 trang phản ánh phiên bản trước; mô tả port 5002/LlamaIndex không còn đại diện kiến trúc hiện tại.", 140, 590, 1000, 46, 13, C.muted, false, "center"); footer(s, 4);
  notes(s, "Nguồn: audit/10_OLD_VS_CURRENT.md; docs/thesis/source/old_course_slides.pdf.");
}

// 05 Overview
{
  const s = pres.slides.add(); bg(s, C.forest); title(s, "Tổng quan SkinSyntaxVN", 5, true);
  const items = [
    ["01", "E-Commerce", "Nghiệp vụ mua bán và quản trị"], ["02", "Recommendation", "Tìm kiếm, gợi ý, routine và cart"],
    ["03", "SYNA Chatbot", "Tư vấn và commerce agent"], ["04", "Live Commerce", "LiveKit, chat, pin, cart, replay"], ["05", "AI Idol", "Tạo và phát media theo lịch"]
  ];
  items.forEach((it,i)=>{ const x=58+i*238; shape(s,"roundRect",x,190,205,300,i===2?C.gold:C.white,"none","rounded-xl"); text(s,it[0],x+18,210,55,32,13,i===2?C.forest:C.gold,true); text(s,it[1],x+18,260,170,70,21,C.forest,true); text(s,it[2],x+18,350,170,95,14,C.muted); });
  text(s, "Vision · Voucher · Rewards · Mobile · Voice · Mascot", 140, 555, 1000, 42, 18, C.sage, true, "center");
  text(s, "Các chức năng hỗ trợ được trình bày theo trạng thái VERIFIED hoặc PARTIALLY VERIFIED", 210, 610, 860, 30, 12, C.white, false, "center"); footer(s, 5, true);
  notes(s, "Nguồn: audit/01_PROJECT_OVERVIEW.md; audit/13_FEATURE_VERIFICATION_MATRIX.md.");
}

// 06 Use case
{
  const s = pres.slides.add(); bg(s); title(s, "Tác nhân và nghiệp vụ", 6);
  await addImage(s, "docs/thesis/diagrams/use-case/SkinSyntaxVN_UseCase_Overview.png", 52, 155, 720, 480, "contain", "Use case tổng quan SkinSyntaxVN");
  card(s, 820, 170, 360, 90, "Khách vãng lai", "Khám phá catalog, tìm kiếm, xem nội dung.", C.sage);
  card(s, 820, 280, 360, 90, "Khách hàng", "Hồ sơ da, giỏ hàng, checkout, đơn hàng, live.", C.forest);
  card(s, 820, 390, 360, 90, "Nhân viên", "Vận hành catalog, nội dung, hỗ trợ và phiên live.", C.gold);
  card(s, 820, 500, 360, 90, "Quản trị viên", "Quản trị hệ thống, chiến dịch, AI Idol và báo cáo.", C.red); footer(s, 6);
  notes(s, "Nguồn hình: docs/thesis/diagrams/use-case/SkinSyntaxVN_UseCase_Overview.png; audit/03_BUSINESS_ANALYSIS.md.");
}

// 07 Architecture
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Kiến trúc tổng thể", 7);
  const nodes = [
    [60,190,145,62,"Web / Mobile",C.ivory,C.forest], [245,190,120,62,"Nginx",C.sage,C.forest],
    [420,145,170,70,"PHP MVC / BFF",C.forest,C.white], [420,315,170,70,"Flask AI",C.forest,C.white],
    [655,90,180,64,"AI Idol + Celery",C.gold,C.forest], [655,190,180,64,"LiveKit",C.gold,C.forest],
    [655,310,180,70,"MongoDB",C.ivory,C.forest], [920,90,170,70,"Redis",C.ivory,C.forest],
    [920,230,170,70,"Neo4j",C.ivory,C.forest], [920,370,170,70,"ChromaDB",C.ivory,C.forest]
  ];
  nodes.forEach(n=>{shape(s,"roundRect",n[0],n[1],n[2],n[3],n[4],C.sage,"rounded-xl");});
  // replace labels explicitly to keep helper compact
  ["Web / Mobile","Nginx","PHP MVC / BFF","Flask AI","AI Idol + Celery","LiveKit","MongoDB","Redis","Neo4j","ChromaDB"].forEach((v,i)=>text(s,v,nodes[i][0]+8,nodes[i][1]+8,nodes[i][2]-16,nodes[i][3]-16,15,nodes[i][5],true,"center"));
  [[205,221,245,221],[365,221,420,180],[505,215,505,315],[590,180,655,122],[590,180,655,222],[590,350,655,345],[590,350,920,125],[590,350,920,265],[590,350,920,405]].forEach(a=>arrow(s,...a,C.gold));
  text(s, "Operational", 675, 395, 140, 24, 10, C.muted, true, "center"); text(s, "Cache / Queue", 935, 170, 140, 24, 10, C.muted, true,"center"); text(s, "Graph", 935, 310, 140, 24, 10, C.muted,true,"center"); text(s, "Vectors", 935, 450, 140, 24,10,C.muted,true,"center");
  text(s, "HTTP · SSE · Redis Streams · Celery queues · LiveKit realtime", 210, 565, 860, 40, 16, C.forest, true, "center"); footer(s, 7);
  notes(s, "Nguồn: docker-compose.yml; audit/02_SYSTEM_ARCHITECTURE.md; audit/11_INTEGRATION_MAP.md. Sơ đồ nguồn editable: docs/thesis/presentation/diagrams/system-architecture.drawio.");
}

// 08 Data architecture
{
  const s = pres.slides.add(); bg(s); title(s, "Kiến trúc dữ liệu", 8);
  text(s, "MongoDB giữ dữ liệu nghiệp vụ. Các kho còn lại phục vụ truy xuất và điều phối.", 58, 160, 950, 42, 20, C.forest, true);
  const ds = [["MongoDB","Operational database","Catalog · profile · cart · order · live · campaign",C.forest],["Neo4j","Knowledge graph","Product · Ingredient · SkinType · Concern · relations",C.gold],["ChromaDB","Vector database","Embeddings cho semantic retrieval",C.sage],["Redis","Cache + message queue","Cache · rate limit · Streams · Celery broker",C.red]];
  ds.forEach((d,i)=>{const y=220+i*95; shape(s,"roundRect",60,y,190,70,d[3],"none","rounded-xl");text(s,d[0],70,y+12,170,46,18,C.white,true,"center"); text(s,d[1],285,y,245,30,16,C.forest,true);text(s,d[2],285,y+35,600,35,13,C.muted); if(i<3) arrow(s,930,y+35,1060,y+130,C.gold);});
  shape(s,"roundRect",1000,240,200,250,C.white,C.sage,"rounded-xl"); text(s,"Catalog sync",1020,260,160,35,19,C.forest,true,"center"); text(s,"MongoDB\n\nRedis event\n\nCatalog worker\n\nNeo4j + Chroma",1020,315,160,150,16,C.muted,false,"center");
  text(s, "Neo4j và ChromaDB là dữ liệu dẫn xuất, không thay thế nguồn nghiệp vụ.", 230, 615, 820, 34, 15, C.gold, true, "center"); footer(s, 8);
  notes(s, "Nguồn: audit/08_DATABASE_DESIGN.md; audit/11_INTEGRATION_MAP.md.");
}

// 09 Recommendation
{
  const s = pres.slides.add(); bg(s, C.white); title(s, "Recommendation System", 9);
  const recs=[["Smart Search","Graph · semantic · popularity · personal","Deterministic"],["Homepage","Seen · skin · concern","Deterministic"],["Similar","Graph similarity + business filters","Deterministic"],["Smart Cart","Conflict + routine gaps","Deterministic"],["Routine Hybrid","BM25 + vectors + RRF + planner","Mixed"],["Deals + Chat","TF-IDF · rating · tool retrieval","Mixed"]];
  recs.forEach((r,i)=>{const col=i%3,row=Math.floor(i/3),x=58+col*390,y=175+row*190; shape(s,"roundRect",x,y,345,145,i===4?C.pale:C.ivory,C.sage,"rounded-xl");text(s,`0${i+1}`,x+20,y+18,42,28,12,C.gold,true);text(s,r[0],x+72,y+15,240,36,18,C.forest,true);text(s,r[1],x+20,y+62,305,42,13,C.muted);label(s,r[2],x+20,y+108,120,r[2]==="Mixed"?C.white:C.forest,r[2]==="Mixed"?C.gold:C.sage);});
  text(s, "Không phải cả sáu khối đều dùng LLM", 300, 585, 680, 40, 20, C.forest, true, "center"); footer(s, 9);
  notes(s, "Nguồn: audit/05_RECOMMENDATION_AUDIT.md. Công thức và cờ cấu hình ở phụ lục.");
}

// 10 Chatbot
{
  const s = pres.slides.add(); bg(s, C.forest); title(s, "SYNA Chatbot và Commerce Agent v2", 10, true);
  await addImage(s, "report/chat-agent-e2e/02-draft-card.png", 65, 175, 430, 420, "contain", "Thẻ đơn nháp trong SYNA Chatbot");
  text(s, "Legacy Chatbot", 550, 175, 255, 35, 18, C.sage, true); text(s,"4 tools · tư vấn/RAG",550,215,260,35,14,C.white);
  text(s, "Agent v2", 850, 175, 255, 35, 18, C.gold, true); text(s,"10 intent · tối đa 11 tools",850,215,320,35,14,C.white);
  const pipe=[["1","Intent Router"],["2","Retrieval / tools"],["3","Generation"],["4","Guardrails"],["5","Draft + OTP"]];
  pipe.forEach((p,i)=>{const y=300+i*58;shape(s,"roundRect",550,y,540,42,i===4?C.gold:C.white,"none","rounded-xl");text(s,p[0],565,y+5,35,30,12,i===4?C.forest:C.gold,true,"center");text(s,p[1],615,y+5,430,30,15,C.forest,true);});
  text(s, "Agent chuẩn bị đơn nháp. Khách hàng xác nhận, PHP mới tạo đơn thật.", 540,610,630,42,15,C.sage,true,"center"); footer(s, 10, true);
  notes(s, "Nguồn: audit/06_CHATBOT_AUDIT.md; agent_graph/router.py; agent_graph/tools.py; ảnh report/chat-agent-e2e/02-draft-card.png.");
}

// 11 Live commerce
{
  const s = pres.slides.add(); bg(s); title(s, "Interactive Live Commerce", 11);
  await addImage(s, "report/live-full-e2e/D-viewer-live.png", 55, 160, 720, 430, "contain", "Giao diện viewer Live Commerce");
  text(s,"LiveKit realtime",830,165,330,34,20,C.forest,true);
  const live=["Host / Viewer + token","Audio / video thời gian thực","Chat + reaction","Ghim sản phẩm + deal queue","Thêm giỏ hàng trong live","Voucher + recording + replay"];
  live.forEach((v,i)=>{shape(s,"ellipse",830,220+i*58,24,24,i<2?C.gold:C.sage,"none");text(s,v,870,211+i*58,320,42,15,C.ink,i===0);});
  label(s,"Tách biệt với video AI Idol dựng sẵn",815,585,360,C.white,C.forest); footer(s,11);
  notes(s,"Nguồn: backend/app/controllers/LiveController.php; e2e/live-full.e2e.cjs; ảnh report/live-full-e2e/D-viewer-live.png.");
}

// 12 AI Idol
{
  const s = pres.slides.add(); bg(s,C.white); title(s,"AI Idol / Syna Studio",12);
  await addImage(s,"report/syna-self-healing-e2e/desktop-04-approval-card.png",55,165,520,400,"contain","Màn hình duyệt kịch bản Syna Studio");
  await addImage(s,"ai-idol-service/storage/avatars/syna.jpg",610,165,210,300,"cover","Avatar Syna");
  const steps=["Yêu cầu","Intent + resolver","Kịch bản","Review / duyệt","TTS","Avatar + FFmpeg","Lịch phát / RTMP"];
  steps.forEach((v,i)=>{const y=165+i*57;shape(s,"roundRect",860,y,300,40,i===3?C.gold:C.pale,"none","rounded-xl");text(s,`${i+1}. ${v}`,878,y+4,265,32,14,C.forest,true);});
  text(s,"Auto publish mặc định tắt. Manual campaign giữ human approval.",610,570,550,42,15,C.red,true,"center"); footer(s,12);
  notes(s,"Nguồn: audit/07_AI_IDOL_AUDIT.md; ai-idol-service/config.py; core/pipeline.py; ảnh report/syna-self-healing-e2e/desktop-04-approval-card.png.");
}

// 13 Demo
{
  const s = pres.slides.add(); bg(s,C.forest); title(s,"Kịch bản demo dự phòng",13,true);
  const demos=[
    ["Recommendation","Tìm kiếm theo nhu cầu → gợi ý → giải thích","report/upgrade-e2e/u09-mobile-375.png"],
    ["SYNA","Tư vấn → tool result → đơn nháp → OTP","report/chat-agent-e2e/02-draft-card.png"],
    ["Live Commerce","Viewer → pin sản phẩm → chat → giỏ hàng","report/live-full-e2e/G-buy.png"],
    ["AI Idol","Kịch bản → duyệt → render → video","report/syna-self-healing-e2e/desktop-04-approval-card.png"]
  ];
  for(let i=0;i<4;i++){const x=55+(i%2)*610,y=165+Math.floor(i/2)*240;shape(s,"roundRect",x,y,570,205,C.white,"none","rounded-xl");await addImage(s,demos[i][2],x+12,y+12,235,181,"contain",demos[i][0]);text(s,demos[i][0],x+270,y+28,270,35,18,C.forest,true);text(s,demos[i][1],x+270,y+75,260,80,14,C.muted);label(s,"Video 20–35 giây",x+270,y+155,170,C.white,C.gold);}
  text(s,"Ưu tiên video quay sẵn, không phụ thuộc model hoặc RTMP khi bảo vệ",260,650,760,28,13,C.sage,true,"center"); footer(s,13,true);
  notes(s,"Các khung dùng screenshot thật. Video chưa được nhúng vào PPTX; danh sách quay nằm trong CANVA_MANUAL_STEPS.md.");
}

// 14 Evaluation
{
  const s = pres.slides.add(); bg(s); title(s,"Kiểm thử và đánh giá",14);
  text(s,"Hit@5 trên benchmark 30 truy vấn",58,165,520,30,17,C.forest,true);
  s.charts.add("bar",{position:{left:58,top:205,width:520,height:260},categories:["Semantic","Hybrid RRF","Rerank"],series:[{name:"Hit@5",values:[0,0.2,0.233],fill:C.forest}],hasLegend:false,dataLabels:{showValue:false},xAxis:{minimumScale:0,maximumScale:0.25},yAxis:{majorGridlines:{style:"solid",fill:C.sage,width:1}}});
  text(s,"0",135,425,60,24,10,C.ink,true,"center");
  text(s,"0,200",305,270,70,24,10,C.ink,true,"center");
  text(s,"0,233",465,235,70,24,10,C.ink,true,"center");
  text(s,"AI Idol 100 prompt",650,165,460,30,17,C.forest,true);
  [["Đạt",C.forest,665],["Một phần",C.gold,790],["Không đạt",C.red,945]].forEach(([v,c,x])=>{shape(s,"rect",x,207,14,14,c,"none");text(s,v,x+20,202,105,24,10,C.muted,true);});
  const idolBars=[
    {label:"Thường",x:700,values:[[27,C.forest],[15,C.gold],[58,C.red]]},
    {label:"Tự động",x:945,values:[[50,C.forest],[32,C.gold],[18,C.red]]},
  ];
  idolBars.forEach(group=>{
    group.values.forEach(([value,color],i)=>{const h=value*3.45;const x=group.x+i*47;shape(s,"rect",x,455-h,34,h,color,"none");text(s,String(value),x-2,430-h,38,22,10,C.ink,true,"center");});
    text(s,group.label,group.x-10,465,150,26,11,C.muted,true,"center");
  });
  label(s,"Rerank: 8,55 s/query",70,510,220,C.white,C.red); label(s,"RAGAS judge: 43/90",315,510,220,C.forest,C.sage); label(s,"Vision M7: 44/50",660,510,210,C.forest,C.sage); label(s,"not-label: 3/3",895,510,180,C.forest,C.sage);
  text(s,"Các chỉ số thuộc những tập đo khác nhau, không gộp thành “độ chính xác AI”.",190,590,900,42,16,C.forest,true,"center"); footer(s,14);
  notes(s,"Nguồn: ai-service-flask/report/ragas-benchmark/run-20261116-full/summary.md; report/ai-idol-testcases/prompt-test-100-ketqua.md; report/label-scan-e2e/results.md. Hit@5 0/0,200/0,233; AI Idol 27/15/58 và 50/32/18.");
}

// 15 Contributions and limits
{
  const s = pres.slides.add(); bg(s,C.white); title(s,"Đóng góp, hạn chế và hướng phát triển",15);
  card(s,58,175,350,330,"Đóng góp kỹ thuật","Tích hợp e-commerce với recommendation nhiều bề mặt.\n\nAgent có tool scope, HMAC và ranh giới draft–OTP.\n\nHai kênh media: LiveKit realtime và AI Idol dựng sẵn.",C.forest);
  card(s,465,175,350,330,"Hạn chế hiện tại","Chưa deploy.\n\nChưa hoàn tất regression nghiệp vụ toàn hệ thống.\n\nRAGAS thiếu 47 judge score.\n\nRTMP, voice và mobile còn phụ thuộc cấu hình hoặc prototype.",C.red);
  card(s,872,175,350,330,"Hướng phát triển","Đóng băng release candidate.\n\nChạy test theo rủi ro và môi trường sandbox.\n\nHiệu chỉnh retrieval/rerank.\n\nĐo tải, độ trễ và hành vi người dùng.",C.gold);
  text(s,"Không suy ra phân công đóng góp của hai thành viên từ commit history.",300,575,680,40,14,C.muted,true,"center"); footer(s,15);
  notes(s,"Nguồn: audit/13_FEATURE_VERIFICATION_MATRIX.md; audit/18_OPEN_QUESTIONS.md.");
}

// 16 Conclusion
{
  const s=pres.slides.add();bg(s,C.forest);title(s,"Kết luận",16,true);
  await addImage(s,"frontend/public/assets/images/syna_happy.png",760,125,390,480,"contain","Mascot Syna");
  text(s,"SkinSyntaxVN kết nối nghiệp vụ thương mại điện tử với hỗ trợ quyết định và tương tác bán hàng có kiểm soát.",70,180,610,160,31,C.white,true);
  text(s,"Giá trị chính nằm ở cách tích hợp các phân hệ, phân tách dữ liệu chuẩn với dữ liệu dẫn xuất, và giữ giao dịch thật ở backend nghiệp vụ.",70,375,610,120,19,C.sage);
  shape(s,"rect",70,540,520,2,C.gold); text(s,"Xin cảm ơn Hội đồng",70,565,520,55,25,C.gold,true); footer(s,16,true);
  notes(s,"Kết luận dựa trên audit/14_THESIS_FACT_BASE.md. Không tuyên bố đã deploy hoặc hoàn tất toàn bộ kiểm thử.");
}

// 17 Appendix recommendation details
{
  const s=pres.slides.add();bg(s);title(s,"Phụ lục A · Sáu khối Recommendation",17);
  const rows=[
    ["Smart Search","query + profile","0,35 graph + 0,30 semantic + 0,20 popularity + 0,15 personal","Graph off; semantic on"],
    ["Homepage","profile + seen","seen / skin / concern scoring","degraded fallback"],
    ["Similar","product + graph","base + 0,15 leaf + 0,05 sold + 0,10 skin","brand cap 3"],
    ["Smart Cart","cart IDs","0,5 benefit + 0,3 sold + 0,2 skin","co-purchase off"],
    ["Routine Hybrid","query + skin","BM25 + vectors + RRF","reranker fallback"],
    ["Deals + Chat","profile + events","TF-IDF / weighted rating / tools","mixed"]
  ];
  ["Khối","Input","Scoring / phương pháp","Fallback / default"].forEach((h,i)=>text(s,h,[58,270,480,940][i],170,[190,190,430,270][i],40,14,C.white,true,"center"));
  shape(s,"rect",58,165,1160,50,C.forest,"none");
  rows.forEach((r,ri)=>{const y=220+ri*65; if(ri%2===0)shape(s,"rect",58,y,1160,62,C.white,"none"); const xs=[58,270,480,940],ws=[190,190,430,270];r.forEach((v,i)=>text(s,v,xs[i]+8,y+5,ws[i]-16,52,12,i===0?C.forest:C.muted,i===0));}); footer(s,17);
  notes(s,"Nguồn: audit/05_RECOMMENDATION_AUDIT.md; refined/03_RECOMMENDATION_TECHNICAL_SPEC_VI.md.");
}

// 18 Formulas
{
  const s=pres.slides.add();bg(s,C.white);title(s,"Phụ lục B · Công thức scoring",18);
  card(s,58,170,545,130,"BM25 IDF","IDF(t) = ln(1 + (N − df + 0,5) / (df + 0,5))\nk1 = 1,5 · b = 0,75",C.forest);
  card(s,630,170,545,130,"RRF","(1 − α)/(k + ranklex) + α/(k + ranksem)\nk = 60 · code default α = 0,5",C.gold);
  card(s,58,330,545,130,"TF-IDF + Cosine","IDF = ln((1 + N)/(1 + df)) + 1\ncos(q,d) = q·d / (||q|| × ||d||)",C.sage);
  card(s,630,330,545,130,"IMDb Weighted Rating","WR = v/(v+m) × R + m/(v+m) × C\nm = 21 · C = 4,889",C.red);
  text(s,"Jaccard xuất hiện ở graph similarity, cart benefit overlap và label matching. Không gộp ba pipeline.",140,520,1000,50,16,C.forest,true,"center");
  label(s,"α = 0,6 chỉ thuộc mô tả benchmark; effective runtime chưa xác minh",315,595,650,C.white,C.red); footer(s,18);
  notes(s,"Nguồn: recommendation_service/hybrid_search.py; ContentBasedRecommender.php; PersonalizedDealRanker.php; audit/05_RECOMMENDATION_AUDIT.md.");
}

// 19 KG
{
  const s=pres.slides.add();bg(s);title(s,"Phụ lục C · Knowledge Graph",19);
  const center=[640,350]; const ents=[ [640,180,"Product"],[340,240,"Ingredient"],[940,240,"Category"],[300,470,"SkinType"],[980,470,"Concern"],[640,540,"Benefit"] ];
  ents.forEach((e,i)=>{shape(s,"ellipse",e[0]-75,e[1]-38,150,76,i===0?C.forest:i===5?C.gold:C.white,C.sage);text(s,e[2],e[0]-65,e[1]-25,130,50,16,i===0?C.white:C.forest,true,"center");if(i>0)arrow(s,center[0],center[1],e[0],e[1],C.gold);});
  text(s,"CONTAINS · IN_CATEGORY · SUITABLE_FOR · TARGETS · HAS_BENEFIT · HELPS · CONFLICTS_WITH · SIMILAR_TO",140,620,1000,35,13,C.muted,true,"center"); footer(s,19);
  notes(s,"Nguồn: docs/neo4j/schema.md; audit/08_DATABASE_DESIGN.md.");
}

// 20 intents/tools
{
  const s=pres.slides.add();bg(s,C.white);title(s,"Phụ lục D · Intent và Commerce Tools",20);
  text(s,"10 intent",58,160,480,35,20,C.forest,true);text(s,"Tối đa 11 tools theo scope",650,160,520,35,20,C.forest,true);
  const intents=["ADVISE","PRODUCT_INFO","KNOWLEDGE","BUY","CART","ORDER_STATUS","STORE_SUPPORT","SKIN_SURVEY","SMALLTALK","OUT_OF_SCOPE"];
  intents.forEach((v,i)=>label(s,v,58+(i%2)*235,215+Math.floor(i/2)*58,210,C.forest,i%3===0?C.sage:C.ivory));
  const tools=["search_products","get_product","compare_products","check_conflicts","view_cart","add_to_cart","remove_from_cart","get_checkout_defaults","prepare_order_draft","reorder_from_order","get_order_status"];
  tools.forEach((v,i)=>text(s,`${String(i+1).padStart(2,"0")}  ${v}`,650,210+i*37,500,32,13,i===8?C.red:C.muted,i===8));
  text(s,"Legacy Chatbot có 4 tools riêng",58,535,450,35,15,C.gold,true); footer(s,20);
  notes(s,"Nguồn: agent_graph/router.py; agent_graph/tools.py; chatbot_service/agent.py.");
}

// 21 sequence
{
  const s=pres.slides.add();bg(s);title(s,"Phụ lục E · Trình tự đặt hàng qua chatbot",21);
  const actors=[[70,"Khách hàng"],[285,"PHP UI/BFF"],[500,"Agent v2"],[715,"Scoped tools"],[930,"Draft/OTP/Order"]];
  actors.forEach((a,i)=>{shape(s,"roundRect",a[0],170,175,55,i===4?C.gold:i===2?C.forest:C.white,C.sage,"rounded-xl");text(s,a[1],a[0]+8,180,159,35,14,i===2?C.white:C.forest,true,"center");shape(s,"line",a[0]+87,225,1,330,"none",C.sage);});
  const msgs=[[158,260,285,"Yêu cầu mua"],[460,315,500,"message + context"],[675,370,715,"HMAC + scope"],[890,425,930,"prepare_order_draft"],[158,500,930,"Xác nhận + OTP"]];
  msgs.forEach(m=>{arrow(s,m[0],m[1],m[2],m[1],m[1]===500?C.red:C.gold);text(s,m[3],m[0]+8,m[1]-28,Math.max(130,m[2]-m[0]-16),24,11,C.muted,true,"center");});
  text(s,"Agent không tạo đơn thật. PHP kiểm tra OTP, ownership, tồn kho và thực hiện mutation.",200,585,880,48,17,C.forest,true,"center"); footer(s,21);
  notes(s,"Nguồn: agent_graph/prompts.py; ChatAgentInternalController.php; ChatAgentController.php. Sơ đồ nguồn: diagrams/chat-order-sequence.drawio.");
}

// 22 Live arch
{
  const s=pres.slides.add();bg(s,C.white);title(s,"Phụ lục F · Kiến trúc LiveKit",22);
  const n=[[70,210,180,70,"Host Studio",C.forest,C.white],[70,430,180,70,"Viewer",C.sage,C.forest],[360,300,180,90,"LiveKit Room",C.gold,C.forest],[690,190,210,70,"PHP LiveController",C.forest,C.white],[690,420,210,70,"MongoDB / Session",C.ivory,C.forest],[990,300,190,90,"Recording / Replay",C.sage,C.forest]];
  n.forEach(x=>{shape(s,"roundRect",x[0],x[1],x[2],x[3],x[5],C.sage,"rounded-xl");text(s,x[4],x[0]+10,x[1]+10,x[2]-20,x[3]-20,16,x[6],true,"center");});
  [[250,245,360,345],[360,455,250,465],[540,345,690,225],[540,345,690,455],[900,225,990,345],[900,455,990,345]].forEach(a=>arrow(s,...a,C.gold));
  text(s,"Media realtime",270,245,160,24,11,C.muted,true,"center");text(s,"Token · chat · pin · cart · voucher",550,260,400,28,13,C.forest,true,"center");text(s,"Egress / upload",930,255,180,24,11,C.muted,true,"center");
  label(s,"Host/Admin/Staff có quyền quản trị; viewer dùng quyền hạn chế",315,575,650,C.white,C.forest); footer(s,22);
  notes(s,"Nguồn: LiveController.php; PhienLive.php; LiveKitEgressService.php; backend/public/index.php routes.");
}

// 23 AI pipeline
{
  const s=pres.slides.add();bg(s);title(s,"Phụ lục G · AI Idol và Human-in-the-loop",23);
  const steps=["Intent","Resolver","Campaign","Script","Review","Approval","TTS","Avatar","FFmpeg","Schedule","Broadcast"];
  steps.forEach((v,i)=>{const x=55+(i%6)*195,y=190+Math.floor(i/6)*170;shape(s,"roundRect",x,y,160,70,i===4||i===5?C.gold:i>5?C.sage:C.white,C.sage,"rounded-xl");text(s,v,x+10,y+12,140,45,15,C.forest,true,"center");if(i%6<5&&i<10)arrow(s,x+160,y+35,x+195,y+35,C.gold);});
  text(s,"Manual campaign",55,520,200,30,16,C.forest,true);text(s,"Chờ người dùng duyệt câu chữ trước khi sinh media",270,515,700,40,15,C.muted);
  text(s,"Auto / product video",55,570,200,30,16,C.gold,true);text(s,"Chỉ auto-approve theo policy cấu hình; auto publish mặc định false",270,565,780,40,15,C.muted);
  label(s,"Failure handling: checkpoint · retry/backoff · WAITING_LLM · repair exhausted",240,625,800,C.white,C.red); footer(s,23);
  notes(s,"Nguồn: ai-idol-service/config.py; core/pipeline.py; tasks.py; engines/broadcast_engine.py. Sơ đồ nguồn: diagrams/ai-idol-pipeline.drawio.");
}

// 24 benchmark
{
  const s=pres.slides.add();bg(s,C.white);title(s,"Phụ lục H · Benchmark và giới hạn",24);
  text(s,"Faithfulness và Hit@5 quy đổi sang %",58,160,540,26,13,C.muted,false,"center");
  const bench=[["Semantic",19.2,0],["Hybrid",32.4,20],["Rerank",32.3,23.3]];
  bench.forEach((b,i)=>{const x=95+i*165;baseBars(s,x,b[1],b[2],b[0]);});
  card(s,650,180,520,110,"RAGAS","30 query × 3 cấu hình. Chỉ 43/90 có judge score. Silver labels và single judge.",C.red);
  card(s,650,315,520,110,"Latency","Mean retrieval: 0,07 s · 0,15 s · 8,55 s. Rerank tăng chất lượng nhưng vượt ngân sách tương tác.",C.gold);
  card(s,650,450,520,110,"Không kết luận quá phạm vi","Không gọi đây là overall recommendation accuracy hoặc production SLA.",C.forest);
  footer(s,24);
  notes(s,"Nguồn: ai-service-flask/report/ragas-benchmark/run-20261116-full/summary.md.");
}

// 25 test plan
{
  const s=pres.slides.add();bg(s);title(s,"Phụ lục I · Kiểm thử trước bảo vệ",25);
  const groups=[
    ["Có thể chạy an toàn","Auth read-only · recommendation fallback · UI responsive · ownership probes"],
    ["Cần môi trường riêng","Checkout · stock · voucher · payment callback · order transitions · idempotency"],
    ["Cần tài khoản thử nghiệm","Admin/staff permissions · chat order confirm · livestream host/viewer"],
    ["Có chi phí hoặc side effect","Paid LLM eval · render avatar · RTMP broadcast · email OTP thật · DB mutation"]
  ];
  groups.forEach((g,i)=>{const y=170+i*105;shape(s,"roundRect",58,y,250,78,[C.sage,C.gold,C.forest,C.red][i],"none","rounded-xl");text(s,g[0],70,y+12,226,52,15,i>1?C.white:C.forest,true,"center");text(s,g[1],340,y,830,78,15,C.muted,i===3);});
  text(s,"Chỉ lập kế hoạch trong audit. Không tự chạy test gây thay đổi dữ liệu hoặc chi phí.",220,610,840,38,15,C.forest,true,"center"); footer(s,25);
  notes(s,"Nguồn: yêu cầu Phase 02; audit/04_ECOMMERCE_AUDIT.md; audit/18_OPEN_QUESTIONS.md.");
}

// 26 unresolved
{
  const s=pres.slides.add();bg(s,C.forest);title(s,"Phụ lục J · Các điểm cần chốt",26,true);
  const qs=["Tên đề tài và phạm vi chính thức với GVHD","Hai thành viên chia thời lượng trình bày","Commit/profile đóng băng cho demo","RRF alpha runtime: 0,5 hay 0,6","Payment/Live/RTMP nào dùng sandbox","Template IUH và quy định trích dẫn chính thức"];
  qs.forEach((q,i)=>{const col=i%2,row=Math.floor(i/2),x=60+col*600,y=175+row*130;shape(s,"roundRect",x,y,550,100,C.white,"none","rounded-xl");text(s,String(i+1).padStart(2,"0"),x+20,y+18,45,30,12,C.gold,true);text(s,q,x+78,y+16,440,65,17,C.forest,true);});
  text(s,"Các điểm chưa chốt được giữ nguyên để tránh biến giả định thành kết luận.",230,600,820,40,16,C.sage,true,"center"); footer(s,26,true);
  notes(s,"Nguồn: audit/18_OPEN_QUESTIONS.md.");
}

// Export previews and deck
for (const [i, slide] of pres.slides.items.entries()) {
  const png = await pres.export({ slide, format: "png", scale: 1 });
  await fs.writeFile(path.join(PREVIEW, `slide-${String(i+1).padStart(2,"0")}.png`), new Uint8Array(await png.arrayBuffer()));
}
const montage = await pres.export({ format: "webp", montage: true });
await fs.writeFile(path.join(PREVIEW, "deck-montage.webp"), new Uint8Array(await montage.arrayBuffer()));
const pptx = await PresentationFile.exportPptx(pres);
await pptx.save(path.join(OUT, "SkinSyntaxVN_KhoaLuan_Defense_V1.pptx"));
console.log(`slides=${pres.slides.items.length}`);
console.log(path.join(OUT, "SkinSyntaxVN_KhoaLuan_Defense_V1.pptx"));
