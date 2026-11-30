"""Freeze the candidate questions and catalog-backed reference evidence before retrieval."""
import argparse
import csv
import re
from benchmark import CSV_SOURCE, ROOT, read_csv

# Each scoped question targets the listed catalog record(s). For INCI, check exact
# terms and retain the catalog excerpt. Broad and missing-evidence cases stay unjudged.
SCOPED = [
 ("INCI", "Bảng INCI của sữa rửa mặt CeraVe sạch sâu bản 473 ml có ghi niacinamide không?", "1", "thanh_phan_day_du", "Niacinamide"),
 ("INCI", "Klairs toner không mùi 180 ml có ghi Sodium Hyaluronate trong thành phần không?", "4", "thanh_phan_day_du", "Sodium Hyaluronate"),
 ("INCI", "Kiểm tra panthenol ở sữa rửa mặt Cetaphil dịu lành 500 ml phiên bản mới.", "6", "thanh_phan_day_du", "Panthenol"),
 ("INCI", "Kem chống nắng nâng tông kiềm dầu La Roche-Posay phổ rộng 50 ml có Octocrylene chứ?", "10", "thanh_phan_day_du", "Octocrylene"),
 ("INCI", "Kem chống nắng Skin1004 SPF 50+ cho da nhạy cảm loại 50 ml ghi tỷ lệ chiết xuất rau má bao nhiêu?", "13", "thanh_phan_day_du", "Centella Asiatica Extract (35.8%)"),
 ("INCI", "Anessa sữa chống nắng dưỡng da kiềm dầu 60 ml bản mới có liệt kê zinc oxide?", "16", "thanh_phan_day_du", "Zinc Oxide"),
 ("INCI", "Trong serum xịt nấm truffle trắng d'Alba căng bóng 100 ml, có ghi dầu quả bơ bằng tên INCI nào?", "22", "thanh_phan_day_du", "Persea Gratissima (Avocado) Oil"),
 ("INCI", "Serum giảm thâm nám và dưỡng sáng của La Roche-Posay 30 ml có niacinamide theo danh mục không?", "23", "thanh_phan_day_du", "Niacinamide"),
 ("INCI", "Gel rửa mặt Eucerin cho da nhờn mụn bản 200 ml có axit salicylic trong bảng thành phần không?", "728", "thanh_phan_day_du", "Salicylic Acid"),
 ("INCI", "Mặt nạ Foodaholic Hyaluronic Acid cấp ẩm đa tầng 23 ml ghi Retinyl Palmitate bao nhiêu ppm?", "2359", "thanh_phan_day_du", "Retinyl Palmitate (1,000ppm)"),
 ("INCI", "Tìm thành phần Panthenol trong combo ba hộp mặt nạ Colorkey B5 dưỡng ẩm đàn hồi.", "6087", "thanh_phan_day_du", "Panthenol"),
 ("INCI", "Sữa rửa mặt vàng 24K Bio-essence ngăn ngừa lão hóa 100 g có niacinamide không?", "1660", "thanh_phan_day_du", "Niacinamide"),
 ("Đặc điểm", "Hộp quà Sunplay chống nắng toàn thân trong danh mục có bao nhiêu món?", "5388", "dung_tich", ""),
 ("Đặc điểm", "Combo Garnier tẩy trang loại 400 ml và 50 ml dành cho da dầu mụn được ghi bao nhiêu món?", "4456", "dung_tich", ""),
 ("Đặc điểm", "Bộ Gookin tràm trà phục hồi, dịu da nhạy cảm loại 30 ml có bao nhiêu miếng?", "3990", "dung_tich", ""),
 ("Đặc điểm", "Combo 3 gel rửa mặt La Roche-Posay cho da dầu nhạy cảm, mỗi lọ 50 ml, tổng dung tích ghi thế nào?", "18", "dung_tich", ""),
 ("Đặc điểm", "Bộ Cocoon ghép nước cân bằng sen Hậu Giang với tẩy trang bí đao ghi dung tích của hai chai bao nhiêu?", "3", "dung_tich", ""),
 ("Đặc điểm", "Nước tẩy trang L'Oréal tươi mát cho da dầu và hỗn hợp 400 ml ghi nơi sản xuất ở đâu?", "7", "noi_san_xuat", ""),
 ("Đặc điểm", "Danh mục phân loại kem dưỡng phục hồi đa công dụng La Roche-Posay 40 ml vào nhóm sản phẩm gì?", "12", "loai_san_pham", ""),
 ("Loại da", "Bioderma nước tẩy trang bản dành cho da nhạy cảm chai 500 ml được gắn loại da nào trong catalog?", "5", "loai_da", ""),
 ("Loại da", "Combo Cocoon gồm tẩy trang bí đao 500 ml và gel rửa mặt bí đao 310 ml được gắn nhãn dùng cho da nào?", "9", "loai_da", ""),
 ("Loại da", "Catalog ghi loại da nào cho nước tẩy trang La Roche-Posay 400 ml dù tên sản phẩm nhắc da nhạy cảm?", "25", "loai_da", ""),
 ("Diễn đạt khác", "toi tim thanh phan zinc pca cua sua rua mat lrp cho da dau nhay cam chai 400 ml", "21", "thanh_phan_day_du", "Zinc Pca"),
 ("Diễn đạt khác", "Chai tẩy trang Bioderma 500ml cho da đổ dầu với hỗn hợp, bên dữ liệu ghi làm ở nước nào vậy?", "14", "noi_san_xuat", ""),
 ("Diễn đạt khác", "Sữa chống nắng Anessa bản cho bé với da dễ kích ứng 60ml (mới) có ghi Titanium Dioxide không?", "20", "thanh_phan_day_du", "Titanium Dioxide"),
 ("Diễn đạt khác", "Combo 2 chai tẩy trang bí đao giảm nhờn, mỗi chai nửa lít của Cocoon, nước sản xuất ghi gì?", "2", "noi_san_xuat", ""),
 ("So sánh", "So sánh dung tích hai bản CeraVe rửa mặt sạch sâu da thường đến da dầu 236 ml và 473 ml theo từng SKU.", "11,1", "dung_tich", ""),
 ("So sánh", "So sánh nhãn loại da của Bioderma tẩy trang 500 ml bản da nhạy cảm với bản da dầu và hỗn hợp.", "5,14", "loai_da", ""),
 ("Nhiều tài liệu", "Đối chiếu xem cả hai cỡ 40 ml và 100 ml của kem dưỡng phục hồi đa công dụng La Roche-Posay có liệt kê Panthenol không.", "12,17", "thanh_phan_day_du", "Panthenol"),
 ("Nhiều tài liệu", "Đối chiếu Zinc Oxide theo từng bảng INCI của Anessa 60 ml dạng sữa bản mới kiềm dầu và bản mới cho da nhạy cảm và trẻ em.", "16,20", "thanh_phan_day_du", "Zinc Oxide"),
]
OPEN = [
 ("INCI mở", "Tìm hai serum dưỡng sáng có ghi niacinamide trong bảng thành phần."),
 ("INCI mở", "Có gel rửa mặt nào cho da dầu mà danh mục ghi Salicylic Acid không?"),
 ("INCI mở", "Tìm kem chống nắng dành cho mặt có cả titanium dioxide và zinc oxide."),
 ("Công dụng", "Mình muốn xem mặt nạ cấp ẩm dạng giấy, có sản phẩm nào ghi công dụng làm dịu không?"),
 ("Công dụng", "Gợi ý một serum mô tả có tác dụng giảm vẻ xỉn màu."),
 ("Loại da mở", "Tìm nước tẩy trang có nhãn phù hợp da nhạy cảm, chai ít nhất 400 ml."),
 ("Loại da mở", "Có sữa rửa mặt dành cho da khô, dung tích trên 200 ml không?"),
 ("Loại da mở", "Tìm kem hoặc gel dưỡng mặt được ghi phù hợp với da dầu."),
 ("So sánh mở", "Tìm hai dạng chống nắng của cùng một hãng để đối chiếu loại sản phẩm và dung tích."),
 ("So sánh mở", "So sánh tẩy trang Cocoon dòng bí đao với dòng hoa hồng về loại da nếu danh mục có ghi."),
 ("Nhiều tài liệu mở", "Cần một gel rửa mặt và một kem chống nắng đều có nhãn phù hợp da nhạy cảm."),
 ("Nhiều tài liệu mở", "Tìm serum có niacinamide và một kem dưỡng có panthenol, ghi rõ hai nguồn."),
 ("Nhiều tài liệu mở", "Tìm một sản phẩm tẩy trang và một sản phẩm rửa mặt của Cocoon, đối chiếu dung tích trên mỗi tài liệu."),
 ("Diễn đạt khác mở", "da bong dau, co nuoc lau lop trang diem nao hop da dau ko?"),
 ("Diễn đạt khác mở", "Loại dưỡng chống nắng bôi mặt nào trên catalog được mô tả là đỡ bóng nhờn?"),
 ("Thiếu nguồn dự kiến", "Lô sản xuất của chai Klairs không mùi 180 ml đang bán hôm nay là số mấy?"),
 ("Thiếu nguồn dự kiến", "Kho còn bao nhiêu chai tẩy trang Bioderma cho da nhạy cảm 500 ml ở thời điểm này?"),
 ("Thiếu nguồn dự kiến", "Ngày kiểm nghiệm vi sinh của lô Cetaphil dịu lành 500 ml đang bán là ngày nào?"),
 ("Thiếu nguồn dự kiến", "Đơn vị kiểm nghiệm độc lập nào xác thực hàm lượng truffle của đúng lô serum d'Alba 100 ml đang bán?"),
 ("Thiếu nguồn dự kiến", "Tìm mã hồ sơ thử nghiệm công khai cho sản phẩm giả định Nuvixa Derma QX-909 71 ml."),
]


def save(path, rows):
    with path.open("x", newline="", encoding="utf-8-sig") as handle:
        writer = csv.DictWriter(handle, fieldnames=list(rows[0]))
        writer.writeheader()
        writer.writerows(rows)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out-dir", type=__import__("pathlib").Path, default=ROOT)
    args = parser.parse_args()
    source = {row["ma_san_pham"]: row for row in read_csv(CSV_SOURCE)}
    questions, judgments = [], []
    for ix, (group, question, *spec) in enumerate(SCOPED + OPEN, 1):
        qid = f"Q{ix:03}"
        answers, doc_ids, evidence = [], [], []
        status = "candidate_unjudged"
        if spec:
            status = "candidate_catalog_rule"
            ids, key, needle = spec
            for product_id in ids.split(","):
                row = source[product_id]
                data = row[key]
                if data.strip().casefold() in {"", "unknown", "nan", "n/a"}:
                    raise ValueError(f"Missing evidence for {qid} {product_id} {key}")
                value = data
                if needle:
                    match = re.search(r"(?<!\w)" + re.escape(needle) + r"(?!\w)", data, re.IGNORECASE)
                    if not match:
                        raise ValueError(f"{qid}: absent term {needle}")
                    value = match.group()
                doc_id = f"product_{product_id}"
                locator = f"database/data_clean_final.csv#ma_san_pham={product_id}:{key}"
                evidence.append(locator)
                doc_ids.append(doc_id)
                answers.append(f"{doc_id}: {value}")
                judgments.append(dict(question_id=qid, doc_id=doc_id, candidate_grade=1,
                                      evidence_source=locator, evidence_value=value,
                                      product_name=row["ten_san_pham"], status=status,
                                      reviewer_1="", grade_1="", reviewer_2="", grade_2="",
                                      adjudicated_grade="", reviewer_notes=""))
        questions.append(dict(question_id=qid, question=question, group=group,
                              candidate_doc_ids="|".join(doc_ids), reference_answer=" | ".join(answers),
                              evidence_source=" | ".join(evidence), label_status=status,
                              reviewer_answerability="", reviewer_complete_qrels="", reviewer_notes=""))
    args.out_dir.mkdir(parents=True, exist_ok=True)
    save(args.out_dir / "evaluation_questions.csv", questions)
    save(args.out_dir / "relevance_judgments.csv", judgments)
    print(f"{len(questions)} questions, {len(judgments)} positive candidates")


if __name__ == "__main__":
    main()
