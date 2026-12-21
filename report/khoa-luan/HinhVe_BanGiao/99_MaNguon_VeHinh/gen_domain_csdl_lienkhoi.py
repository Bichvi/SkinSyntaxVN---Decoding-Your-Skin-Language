# -*- coding: utf-8 -*-
"""Vẽ lại các sơ đồ domain/CSDL phân rã bị rời khối (da, cskh) thành một khối liền, gọn.
Khác gen_domain_csdl.py ở hai điểm: (1) giữ cả quan hệ giữa hai thực thể ngoài nhóm đang hiện trên hình
(ví dụ HoaDon thuộc KhachHang) để các cụm nối được với nhau; (2) sắp lại vị trí để bớt khoảng trống.
Không ghi đè hình cũ. Chạy: python gen_domain_csdl_lienkhoi.py <thư_mục_ra>"""
import os
import sys

import gen_domain_csdl as G
import dm_data as D

LAYOUT = {
    # label_scan_events không có khóa tới khách hàng (chỉ lưu user_hash) nên cụm quét nhãn
    # vẫn là cụm riêng; đặt cạnh nhau cho gọn thay vì kéo dài xuống dưới.
    "da": [["*khach_hang", "skin_profiles", "*san_pham"], [None, "skin_profile_history", "label_scan_events"]],
    "cskh": [["*nguoidung", "*khach_hang", "*san_pham", "*nhan_vien"],
             ["feature_feedback", "danh_gia_san_pham", "hoi_dap_san_pham", "lich_su_chat"],
             ["thong_bao", "*hoa_don", "*chi_tiet_hoa_don", None]],
}


def decomp(mode, g):
    d = G.Diagram(mode, True, "", "")
    for r, L in enumerate(LAYOUT[g]):
        for k, c in enumerate(L):
            if c:
                d.add(c.lstrip("*"), r, k, c.startswith("*"))
    inside = set(next(M for x, _, M in D.GROUPS if x == g))
    assert inside <= set(d.pos), (g, inside - set(d.pos))
    rels = [x for x in D.REL if x[0] in d.pos and x[2] in d.pos]
    d.layout(rels)
    return d


if __name__ == "__main__":
    idx = {g: i for i, (g, _, _) in enumerate(D.GROUPS, 1)}
    for mode, pre in (("domain", "SoDo_Domain"), ("csdl", "SoDo_CSDL")):
        for g in LAYOUT:
            G.save(decomp(mode, g), f"{pre}_{idx[g]:02d}_{g}_lienkhoi", f"{idx[g]:02d} {G.GNAME[g]}")
    print("xong", sorted(os.listdir(G.OUT)))
