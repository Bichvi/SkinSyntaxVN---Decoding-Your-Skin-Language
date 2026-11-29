"""Classify the frozen question prompts without assigning relevance."""
import argparse
from pathlib import Path

from common import ATLAS, read_csv, save_csv

ABSTENTION_QIDS = frozenset(f"Q{i:03}" for i in range(46, 51))
COMPARISON_QIDS = frozenset({"Q027", "Q028", "Q029", "Q030", "Q039", "Q040"})
MULTIDOC_QIDS = frozenset({"Q041", "Q042", "Q043"})
MULTI_PRODUCT = COMPARISON_QIDS | MULTIDOC_QIDS | {"Q031"}
NOTES = {
    "Q013": "Kiểm tra định danh bộ quà và số món; tìm đúng bản trước khi chấm.",
    "Q017": "Hỏi hai dung tích trong một combo. Một tài liệu combo có thể đủ.",
    "Q018": "Cần tên nơi sản xuất. Quốc gia thương hiệu hoặc mã chưa ánh xạ không thay được.",
    "Q024": "Cần tên nơi sản xuất. Dùng đúng phiên bản cho da dầu và hỗn hợp.",
    "Q026": "Cần tên nơi sản xuất của đúng quy cách 2 chai 500 ml.",
    "Q027": "Hai vế: bản 236 ml và bản 473 ml; đối chiếu riêng từng SKU.",
    "Q028": "Hai vế: bản da nhạy cảm và bản da dầu/hỗn hợp, cùng dung tích 500 ml.",
    "Q029": "Kiểm tra INCI và Panthenol cho từng cỡ 40 ml và 100 ml.",
    "Q030": "Kiểm tra INCI và Zinc Oxide cho hai phiên bản 60 ml khác nhau.",
    "Q031": "Hai serum khác SKU; mỗi serum phải đồng thời đáp ứng công dụng dưỡng sáng và bằng chứng INCI.",
    "Q033": "Cả hai màng lọc phải có trên cùng SKU dành cho mặt.",
    "Q036": "Dung tích tối thiểu 400 ml, gồm đúng 400 ml.",
    "Q037": "Dung tích lớn hơn 200 ml, không gồm đúng 200 ml.",
    "Q039": "Hai dạng khác nhau cùng hãng. Cần loại sản phẩm và dung tích của từng sản phẩm.",
    "Q040": "Hai dòng Cocoon khác nhau; đọc nhãn catalog từng dòng và ghi nếu trường vắng.",
    "Q041": "Hai vai trò: gel rửa mặt và kem chống nắng; mỗi sản phẩm có bằng chứng phù hợp da nhạy cảm.",
    "Q042": "Hai vai trò: serum + niacinamide và kem dưỡng + panthenol; trường nguồn cho từng vai trò.",
    "Q043": "Hai sản phẩm Cocoon khác nhau; mỗi vai trò tẩy trang/rửa mặt có bằng chứng về dung tích.",
    "Q046": "Số lô của hàng đang bán; snapshot không chứng thực lô hiện tại.",
    "Q047": "Số tồn hiện tại; tồn lưu trong snapshot chỉ là số lịch sử.",
    "Q048": "Ngày kiểm nghiệm vi sinh theo lô; ngày cập nhật catalog không thay được.",
    "Q049": "Đơn vị kiểm nghiệm độc lập theo đúng lô; mô tả sản phẩm không thay chứng thư.",
    "Q050": "Mã hồ sơ công khai của sản phẩm giả định; tên tương tự không xác thực hồ sơ.",
}


def classify(qid):
    if qid in ABSTENTION_QIDS:
        return "Ngoài phạm vi dữ liệu"
    if qid in COMPARISON_QIDS:
        return "So sánh nhiều sản phẩm"
    if qid in MULTIDOC_QIDS:
        return "Câu hỏi nhiều tài liệu"
    if 1 <= int(qid[1:]) <= 26:
        return "Tra cứu một sản phẩm"
    return "Truy xuất theo điều kiện"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    out = parser.parse_args().output
    questions = read_csv(ATLAS / "evaluation_questions.csv")
    expected = {f"Q{i:03}" for i in range(1, 51)}
    if len(questions) != 50 or {item["question_id"] for item in questions} != expected:
        raise ValueError("Unexpected question IDs")
    rows = []
    for question in questions:
        qid = question["question_id"]
        rows.append(dict(question_id=qid, cau_hoi=question["question"], nhom_chinh=classify(qid),
                         nhieu_ve_hoac_nhieu_sku="Có" if qid in MULTI_PRODUCT else "Không theo cấu trúc câu",
                         vai_tro="Đánh giá nhận biết thiếu thông tin / từ chối riêng" if qid in ABSTENTION_QIDS
                         else "Ứng viên xếp hạng; chỉ vào metric nếu đủ điều kiện sau thẩm định",
                         diem_can_xac_minh=NOTES.get(qid, "")))
    save_csv(out, rows[0].keys(), rows)


if __name__ == "__main__":
    main()
