const fs = require('fs');
const path = require('path');

const OUT = __dirname;
const VERSION = '32.7.4';

const esc = (value) => String(value)
  .replace(/&/g, '&amp;')
  .replace(/</g, '&lt;')
  .replace(/>/g, '&gt;')
  .replace(/"/g, '&quot;');

const STYLES = {
  title: 'text;html=1;strokeColor=none;fillColor=none;align=center;verticalAlign=middle;fontFamily=Arial;fontSize=24;fontStyle=1;fontColor=#183B2B;',
  note: 'text;html=1;strokeColor=none;fillColor=none;align=left;verticalAlign=middle;fontFamily=Arial;fontSize=11;fontColor=#52645B;',
  boundary: 'rounded=0;whiteSpace=wrap;html=1;strokeWidth=2;strokeColor=#385A4A;fillColor=none;verticalAlign=top;align=left;spacingTop=9;spacingLeft=12;fontFamily=Arial;fontStyle=1;fontSize=17;fontColor=#183B2B;',
  zone: 'rounded=1;arcSize=8;whiteSpace=wrap;html=1;strokeWidth=1;strokeColor=#A8BDB2;dashed=1;dashPattern=4 4;fillColor=#F7FAF8;verticalAlign=top;align=center;spacingTop=8;fontFamily=Arial;fontStyle=1;fontSize=13;fontColor=#385A4A;',
  actor: 'shape=umlActor;verticalLabelPosition=bottom;verticalAlign=top;html=1;whiteSpace=wrap;fontFamily=Arial;fontSize=13;fontStyle=1;fontColor=#183B2B;strokeColor=#183B2B;fillColor=#FFFFFF;',
  usecase: 'ellipse;whiteSpace=wrap;html=1;aspect=fixed;strokeWidth=1.5;strokeColor=#385A4A;fillColor=#EAF3EE;fontFamily=Arial;fontSize=13;fontColor=#183B2B;',
  usecaseAlt: 'ellipse;whiteSpace=wrap;html=1;aspect=fixed;strokeWidth=1.5;strokeColor=#637A70;fillColor=#F3F6F4;fontFamily=Arial;fontSize=13;fontColor=#263A31;',
  usecaseAdmin: 'ellipse;whiteSpace=wrap;html=1;aspect=fixed;strokeWidth=1.5;strokeColor=#5A6045;fillColor=#F3F1E6;fontFamily=Arial;fontSize=13;fontColor=#323623;',
  association: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;endArrow=none;startArrow=none;strokeWidth=1.4;strokeColor=#546E62;',
  include: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;dashed=1;dashPattern=5 5;endArrow=open;endFill=0;strokeWidth=1.2;strokeColor=#6B7C73;fontFamily=Arial;fontSize=11;fontColor=#455A64;',
  extend: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;dashed=1;dashPattern=5 5;endArrow=open;endFill=0;strokeWidth=1.2;strokeColor=#8A6D4B;fontFamily=Arial;fontSize=11;fontColor=#6A5138;',
  generalization: 'edgeStyle=orthogonalEdgeStyle;rounded=0;orthogonalLoop=1;jettySize=auto;html=1;endArrow=block;endFill=0;endSize=14;strokeWidth=1.4;strokeColor=#385A4A;',
};

function diagram(fileName, title, build, page = { width: 1169, height: 827 }) {
  let id = 2;
  const baseCells = [
    '<mxCell id="0"/>',
    '<mxCell id="1" parent="0"/>',
  ];
  const backgroundCells = [];
  const edgeCells = [];
  const foregroundCells = [];
  const refs = {};

  const vertex = (key, value, x, y, w, h, style, parent = '1', layer = 'foreground') => {
    const cellId = String(id++);
    refs[key] = cellId;
    const xml = `<mxCell id="${cellId}" value="${esc(value)}" style="${style}" vertex="1" parent="${parent}"><mxGeometry x="${x}" y="${y}" width="${w}" height="${h}" as="geometry"/></mxCell>`;
    (layer === 'background' ? backgroundCells : foregroundCells).push(xml);
    return cellId;
  };
  const edge = (from, to, kind = 'association', label = '', extra = '', points = []) => {
    const cellId = String(id++);
    const source = refs[from] || from;
    const target = refs[to] || to;
    const pointXml = points.length
      ? `<Array as="points">${points.map(([x, y]) => `<mxPoint x="${x}" y="${y}"/>`).join('')}</Array>`
      : '';
    edgeCells.push(`<mxCell id="${cellId}" value="${esc(label)}" style="${STYLES[kind]}${extra}" edge="1" parent="1" source="${source}" target="${target}"><mxGeometry relative="1" as="geometry">${pointXml}</mxGeometry></mxCell>`);
    return cellId;
  };
  const api = {
    title: (value) => vertex(`title_${id}`, value, 130, 18, page.width - 260, 38, STYLES.title),
    note: (key, value, x, y, w, h = 26) => vertex(key, value, x, y, w, h, STYLES.note),
    boundary: (key, value, x, y, w, h) => vertex(key, value, x, y, w, h, STYLES.boundary, '1', 'background'),
    zone: (key, value, x, y, w, h) => vertex(key, value, x, y, w, h, STYLES.zone, '1', 'background'),
    actor: (key, value, x, y) => vertex(key, value, x, y, 88, 92, STYLES.actor),
    usecase: (key, value, x, y, alt = false, w = 175, h = 58) => vertex(key, value, x, y, w, h, alt ? STYLES.usecaseAlt : STYLES.usecase),
    adminUsecase: (key, value, x, y, w = 175, h = 58) => vertex(key, value, x, y, w, h, STYLES.usecaseAdmin),
    association: (from, to, extra = 'exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;') => edge(from, to, 'association', '', extra),
    include: (from, to, extra = '', points = []) => edge(from, to, 'include', '«include»', extra, points),
    extend: (from, to, extra = '', points = []) => edge(from, to, 'extend', '«extend»', extra, points),
    generalization: (child, parent, extra = 'exitX=0;exitY=0.5;entryX=0;entryY=0.5;') => edge(child, parent, 'generalization', '', extra),
  };

  build(api);
  const cells = [...baseCells, ...backgroundCells, ...edgeCells, ...foregroundCells];
  const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<mxfile host="Electron" modified="2026-11-25T00:00:00.000Z" agent="Codex; draw.io Desktop ${VERSION}" version="${VERSION}" type="device">\n  <diagram id="${esc(fileName)}" name="Page-1">\n    <mxGraphModel dx="1422" dy="794" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="${page.width}" pageHeight="${page.height}" math="0" shadow="0" background="#FFFFFF">\n      <root>\n        ${cells.join('\n        ')}\n      </root>\n    </mxGraphModel>\n  </diagram>\n</mxfile>\n`;
  fs.writeFileSync(path.join(OUT, fileName), xml, 'utf8');
}

diagram('SkinSyntaxVN_UseCase_Overview.drawio', 'Use Case Diagram – SkinSyntaxVN Overview', (d) => {
  d.title('USE CASE DIAGRAM – SKINSYNTAXVN OVERVIEW');
  d.note('scope', 'Phạm vi: website thương mại điện tử mỹ phẩm tích hợp tư vấn và gợi ý sản phẩm', 310, 58, 550);
  d.boundary('sys', 'HỆ THỐNG SKINSYNTAXVN', 150, 95, 870, 675);
  d.zone('z1', 'Trải nghiệm công khai', 185, 145, 245, 565);
  d.zone('z2', 'Khách hàng & mua sắm', 460, 145, 245, 565);
  d.zone('z3', 'Vận hành & quản trị', 735, 145, 245, 565);
  d.actor('guest', 'Guest\n(Khách vãng lai)', 35, 215);
  d.actor('customer', 'Customer\n(Khách hàng)', 35, 570);
  d.actor('staff', 'Staff\n(Nhân viên)', 1055, 245);
  d.actor('admin', 'Administrator\n(Quản trị viên)', 1055, 590);
  d.usecase('browse', 'Xem, tìm kiếm\nvà tra cứu sản phẩm', 220, 205);
  d.usecase('detail', 'Xem chi tiết, nội dung\nvà phiên live', 220, 315, true);
  d.usecase('ai', 'Tư vấn mỹ phẩm\nvà nhận gợi ý', 220, 425);
  d.usecase('auth', 'Đăng ký / Đăng nhập', 220, 535, true);
  d.usecase('account', 'Quản lý tài khoản\nvà hồ sơ làn da', 495, 205);
  d.usecase('cart', 'Quản lý giỏ hàng', 495, 315, true);
  d.usecase('order', 'Đặt hàng, thanh toán\nvà theo dõi đơn', 495, 425);
  d.usecase('engage', 'Yêu thích, voucher,\nđiểm thưởng, đánh giá', 495, 535, true);
  d.adminUsecase('ops', 'Vận hành sản phẩm, đơn,\nđánh giá và hỗ trợ', 770, 255);
  d.adminUsecase('live', 'Quản lý live commerce', 770, 385);
  d.adminUsecase('adminuc', 'Quản trị người dùng,\nkhuyến mãi và dữ liệu', 770, 515);
  d.adminUsecase('report', 'Dashboard và\nbáo cáo thống kê', 770, 625);
  d.association('guest', 'browse'); d.association('guest', 'detail'); d.association('guest', 'ai'); d.association('guest', 'auth');
  d.generalization('customer', 'guest');
  d.association('customer', 'account'); d.association('customer', 'cart'); d.association('customer', 'order'); d.association('customer', 'engage');
  d.association('staff', 'ops', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('staff', 'live', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;');
  d.generalization('admin', 'staff', 'exitX=1;exitY=0.5;entryX=1;entryY=0.5;');
  d.association('admin', 'adminuc', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('admin', 'report', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;');
});

diagram('SkinSyntaxVN_UseCase_Guest_Customer.drawio', 'Use Case – Guest và Customer', (d) => {
  d.title('USE CASE – GUEST VÀ CUSTOMER');
  d.boundary('sys', 'HỆ THỐNG SKINSYNTAXVN', 150, 80, 855, 670);
  d.zone('public', 'Khám phá công khai', 185, 130, 245, 560);
  d.zone('identity', 'Tài khoản', 455, 130, 245, 560);
  d.zone('personal', 'Cá nhân hóa & tương tác', 725, 130, 245, 560);
  d.actor('guest', 'Guest', 35, 225);
  d.actor('customer', 'Customer', 35, 575);
  d.actor('oauth', 'Nhà cung cấp\nOAuth', 1050, 205);
  d.actor('mail', 'Dịch vụ Email', 1050, 510);
  d.usecase('browse', 'Xem danh mục\nvà tìm kiếm', 220, 185);
  d.usecase('detail', 'Xem chi tiết\nsản phẩm', 220, 285, true);
  d.usecase('live', 'Xem phiên live\nvà ưu đãi', 220, 385);
  d.usecase('cart', 'Quản lý giỏ hàng', 220, 485, true);
  d.usecase('register', 'Đăng ký tài khoản', 490, 175);
  d.usecase('login', 'Đăng nhập', 490, 275, true);
  d.usecase('social', 'Đăng nhập mạng xã hội', 490, 375);
  d.usecase('reset', 'Đặt lại mật khẩu', 490, 475, true);
  d.usecase('profile', 'Cập nhật thông tin\nvà địa chỉ giao hàng', 760, 165);
  d.usecase('skin', 'Quản lý hồ sơ làn da', 760, 255, true);
  d.usecase('favorite', 'Quản lý sản phẩm\nyêu thích', 760, 345);
  d.usecase('history', 'Xem lịch sử đơn hàng', 760, 435, true);
  d.usecase('review', 'Đánh giá / hỏi đáp\nsản phẩm', 760, 525);
  d.usecase('support', 'Trao đổi với\nnhân viên hỗ trợ', 760, 615, true);
  d.association('guest', 'browse'); d.association('guest', 'detail'); d.association('guest', 'live'); d.association('guest', 'cart'); d.association('guest', 'register'); d.association('guest', 'login');
  d.generalization('customer', 'guest');
  d.association('customer', 'profile'); d.association('customer', 'skin'); d.association('customer', 'favorite'); d.association('customer', 'history'); d.association('customer', 'review'); d.association('customer', 'support');
  d.extend('social', 'login'); d.extend('reset', 'login');
  d.association('oauth', 'social', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('mail', 'register', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('mail', 'reset', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;');
});

diagram('SkinSyntaxVN_UseCase_Shopping_Order.drawio', 'Use Case – Shopping và Order Management', (d) => {
  d.title('USE CASE – SHOPPING VÀ ORDER MANAGEMENT');
  d.boundary('sys', 'HỆ THỐNG SKINSYNTAXVN', 145, 75, 870, 680);
  d.zone('shopping', 'Giỏ hàng & checkout', 180, 125, 385, 570);
  d.zone('orders', 'Thanh toán & hậu mãi', 600, 125, 380, 570);
  d.actor('guest', 'Guest', 25, 200);
  d.actor('customer', 'Customer', 25, 565);
  d.actor('vnpay', 'VNPAY', 1060, 245);
  d.actor('sepay', 'SePay /\nNgân hàng', 1060, 515);
  d.usecase('add', 'Thêm sản phẩm\nvào giỏ hàng', 220, 175);
  d.usecase('cart', 'Cập nhật / xóa\nsản phẩm trong giỏ', 220, 285, true);
  d.usecase('analyze', 'Phân tích xung đột\nthành phần trong giỏ', 220, 395);
  d.usecase('checkout', 'Chuẩn bị thanh toán', 220, 505, true);
  d.usecase('order', 'Đặt hàng', 645, 175);
  d.usecase('delivery', 'Xác nhận thông tin\nnhận hàng', 645, 275, true);
  d.usecase('voucher', 'Áp dụng voucher\nhoặc điểm thưởng', 785, 375);
  d.usecase('pay', 'Thanh toán trực tuyến', 645, 475, true);
  d.usecase('track', 'Theo dõi lịch sử\nvà trạng thái đơn', 645, 575);
  d.usecase('cancel', 'Hủy đơn hợp lệ', 430, 620, true, 155, 52);
  d.usecase('review', 'Đánh giá sản phẩm\nđã mua', 805, 620, true, 155, 52);
  d.association('guest', 'add'); d.association('guest', 'cart'); d.association('guest', 'analyze'); d.association('guest', 'checkout');
  d.generalization('customer', 'guest'); d.association('customer', 'order'); d.association('customer', 'track');
  d.include('order', 'delivery');
  d.extend('voucher', 'order', 'exitX=1;exitY=0.5;entryX=1;entryY=0.5;', [[930, 340], [930, 230], [835, 230]]);
  d.extend('pay', 'order', 'exitX=0;exitY=0.5;entryX=0;entryY=0.5;', [[610, 504], [610, 204]]);
  d.extend('cancel', 'track'); d.extend('review', 'track');
  d.association('vnpay', 'pay', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('sepay', 'pay', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;');
});

diagram('SkinSyntaxVN_UseCase_AI_Consultation_Recommendation.drawio', 'Use Case – AI Consultation và Recommendation', (d) => {
  d.title('USE CASE – AI CONSULTATION VÀ RECOMMENDATION');
  d.boundary('sys', 'HỆ THỐNG SKINSYNTAXVN', 150, 80, 855, 660);
  d.zone('consult', 'Tư vấn hội thoại', 190, 130, 245, 545);
  d.zone('recommend', 'Gợi ý sản phẩm', 460, 130, 245, 545);
  d.zone('analysis', 'Phân tích chuyên biệt', 730, 130, 240, 545);
  d.actor('guest', 'Guest', 30, 225);
  d.actor('customer', 'Customer', 30, 555);
  d.actor('llm', 'Nhà cung cấp\nLLM / Vision', 1050, 360);
  d.usecase('chat', 'Tư vấn mỹ phẩm\nqua chatbot', 225, 195);
  d.usecase('stream', 'Nhận phản hồi\ntrực tuyến (stream)', 225, 315, true);
  d.usecase('history', 'Quản lý lịch sử\nhội thoại', 225, 435);
  d.usecase('pref', 'Lưu nhu cầu\ntư vấn', 225, 555, true);
  d.usecase('guestrec', 'Nhận gợi ý\ncho khách vãng lai', 495, 195);
  d.usecase('profile', 'Nhận gợi ý theo\nhồ sơ làn da', 495, 315, true);
  d.usecase('routine', 'Gợi ý routine\nchăm sóc da', 495, 435);
  d.usecase('similar', 'Tìm sản phẩm\ntương tự', 495, 555, true);
  d.usecase('cart', 'Phân tích giỏ hàng\nvà xung đột hoạt chất', 765, 215);
  d.usecase('label', 'Phân tích ảnh nhãn\nmỹ phẩm', 765, 355, true);
  d.usecase('explain', 'Giải thích lý do\nphù hợp', 765, 495);
  d.association('guest', 'chat'); d.association('guest', 'guestrec'); d.association('guest', 'routine'); d.association('guest', 'similar'); d.association('guest', 'cart'); d.association('guest', 'label');
  d.generalization('customer', 'guest'); d.association('customer', 'history'); d.association('customer', 'pref'); d.association('customer', 'profile');
  d.extend('stream', 'chat'); d.extend('profile', 'guestrec'); d.extend('explain', 'profile'); d.extend('explain', 'cart'); d.extend('explain', 'label');
  d.association('llm', 'chat', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('llm', 'label', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;'); d.association('llm', 'explain', 'exitX=0;exitY=0.5;entryX=1;entryY=0.5;');
});

diagram('SkinSyntaxVN_UseCase_Staff.drawio', 'Use Case – Staff', (d) => {
  d.title('USE CASE – STAFF');
  d.boundary('sys', 'HỆ THỐNG SKINSYNTAXVN', 150, 80, 855, 650);
  d.zone('catalog', 'Sản phẩm & đơn hàng', 190, 130, 245, 535);
  d.zone('care', 'Chăm sóc khách hàng', 460, 130, 245, 535);
  d.zone('live', 'Live commerce', 730, 130, 240, 535);
  d.actor('staff', 'Staff', 35, 315);
  d.actor('admin', 'Administrator', 35, 570);
  d.usecase('dash', 'Xem dashboard\nvận hành', 225, 185);
  d.usecase('orders', 'Tra cứu và quản lý\nđơn hàng', 225, 295, true);
  d.usecase('status', 'Cập nhật trạng thái\nđơn hàng', 225, 405);
  d.usecase('products', 'Quản lý sản phẩm\nđược phân quyền', 225, 515, true);
  d.usecase('reviews', 'Xem và phản hồi\nđánh giá', 495, 185);
  d.usecase('questions', 'Xem và phản hồi\nhỏi đáp sản phẩm', 495, 315, true);
  d.usecase('chats', 'Tiếp nhận và trả lời\nchat hỗ trợ', 495, 445);
  d.usecase('notif', 'Theo dõi thông báo\nvận hành', 495, 575, true);
  d.usecase('lives', 'Quản lý phiên live', 765, 215);
  d.usecase('pin', 'Ghim sản phẩm /\nưu đãi trong live', 765, 355, true);
  d.usecase('record', 'Quản lý trạng thái\nphát và bản ghi', 765, 495);
  d.association('staff', 'dash'); d.association('staff', 'orders'); d.association('staff', 'products'); d.association('staff', 'reviews'); d.association('staff', 'questions'); d.association('staff', 'chats'); d.association('staff', 'notif'); d.association('staff', 'lives');
  d.generalization('admin', 'staff');
  d.extend('status', 'orders'); d.extend('record', 'lives'); d.extend('pin', 'lives');
});

diagram('SkinSyntaxVN_UseCase_Administrator.drawio', 'Use Case – Administrator', (d) => {
  d.title('USE CASE – ADMINISTRATOR');
  d.boundary('sys', 'HỆ THỐNG SKINSYNTAXVN', 150, 80, 855, 660);
  d.zone('commerce', 'Danh mục & thương mại', 190, 130, 245, 545);
  d.zone('identity', 'Người dùng & nội dung', 460, 130, 245, 545);
  d.zone('ops', 'Dữ liệu, AI & báo cáo', 730, 130, 240, 545);
  d.actor('admin', 'Administrator', 35, 335);
  d.adminUsecase('dash', 'Xem dashboard\nquản trị', 225, 175);
  d.adminUsecase('products', 'Quản lý sản phẩm\nvà tồn kho', 225, 275);
  d.adminUsecase('categories', 'Quản lý danh mục', 225, 375);
  d.adminUsecase('promotions', 'Quản lý voucher\nvà flash sale', 225, 475);
  d.adminUsecase('orders', 'Quản lý đơn hàng\nvà in đơn', 225, 575);
  d.adminUsecase('customers', 'Quản lý khách hàng', 495, 175);
  d.adminUsecase('staff', 'Quản lý nhân viên', 495, 275);
  d.adminUsecase('reviews', 'Kiểm duyệt đánh giá\nvà hỏi đáp', 495, 375);
  d.adminUsecase('feedback', 'Theo dõi phản hồi\ntính năng', 495, 475);
  d.adminUsecase('live', 'Quản lý live commerce', 495, 575);
  d.adminUsecase('tags', 'Quản trị tag, tìm kiếm\nvà lô tồn kho', 765, 195);
  d.adminUsecase('aiidol', 'Quản trị AI Idol\nvà nội dung video', 765, 335);
  d.adminUsecase('reports', 'Xem báo cáo\nvà thống kê', 765, 475);
  d.adminUsecase('payops', 'Đối soát thanh toán\nSePay thủ công', 765, 595);
  ['dash','products','categories','promotions','orders','customers','staff','reviews','feedback','live','tags','aiidol','reports','payops'].forEach((uc) => d.association('admin', uc));
});

console.log('Generated 6 editable draw.io diagrams in ' + OUT);
