"""Phân tích 64 dòng phản hồi do người dùng cung cấp, không tạo dữ liệu giả.

Chạy python tao_bao_cao.py để vẽ; chạy bằng Python bundled với --docx để tạo Word.
"""
import csv
import json
import math
from pathlib import Path
import sys
import re
from collections import Counter
from decimal import Decimal, ROUND_HALF_UP

HERE = Path(__file__).resolve().parent
with (HERE / 'du_lieu_64.tsv').open(encoding='utf-8-sig', newline='') as source:
    source_rows = list(csv.reader(source, delimiter='\t'))
SOURCE_HEADER = source_rows[0]
SOURCE_CODES = [(re.search(r'\[([BC]\d+)\.', h) or re.match(r'([AD]\d)\.', h)).group(1) for h in SOURCE_HEADER]
RECORDS = [dict(zip(SOURCE_CODES, row)) for row in source_rows[1:] if any(v.strip() for v in row)]
assert len(RECORDS) == 64 and all(len(row) == 25 for row in source_rows[1:] if any(v.strip() for v in row))
assert len({tuple(row.items()) for row in RECORDS}) == 64
DATA = {'N': len(RECORDS), 'profiles': {}, 'counts': {}}
for code in ['A1','A2','A3','A4']:
    DATA['profiles'][code] = dict(Counter(row[code] for row in RECORDS))
for code in [f'B{i}' for i in range(1,16)]+[f'C{i}' for i in range(1,4)]:
    values = Counter(row[code] for row in RECORDS)
    assert all(re.match(r'^[1-5] - ', v) or v == 'Chưa trải nghiệm' for v in values), (code, values)
    DATA['counts'][code] = [sum(n for value,n in values.items() if value.startswith(str(k)+' - ')) for k in range(1,6)]+[values['Chưa trải nghiệm']]
LABELS = {
    'B1': 'Tìm sản phẩm mong muốn', 'B2': 'Thu hẹp lựa chọn bằng bộ lọc',
    'B3': 'Cung cấp nhu cầu qua khảo sát da', 'B4': 'Gợi ý phù hợp hồ sơ da',
    'B5': 'Có cơ sở lựa chọn nhờ lý do gợi ý', 'B6': 'Câu trả lời chatbot hữu ích',
    'B7': 'Tự tra cứu qua chatbot', 'B8': 'Nhận biết lưu ý kết hợp thành phần',
    'B9': 'Tra cứu thành phần từ ảnh', 'B10': 'Tiếp cận thông tin qua video Syna',
    'B11': 'Tìm hiểu sản phẩm qua livestream', 'B12': 'Đăng ký và xác thực OTP thuận tiện',
    'B13': 'Đặt hàng thuận tiện', 'B14': 'Lựa chọn mỹ phẩm dễ dàng hơn',
    'B15': 'Sẵn sàng tiếp tục sử dụng', 'C1': 'Giao diện tổng thể',
    'C2': 'Tốc độ phản hồi chatbot', 'C3': 'Hài lòng tổng thể'
}
CAPTIONS = [
    'Hình 4.26. Cơ cấu nhóm đối tượng tham gia khảo sát',
    'Hình 4.27. Điểm đồng ý trung bình về lợi ích sử dụng SkinSyntaxVN',
    'Hình 4.28. Phân bố mức độ đồng ý về các chức năng của SkinSyntaxVN',
    'Hình 4.29. Mức độ hài lòng tổng thể về SkinSyntaxVN',
    'Hình 4.30. So sánh đánh giá về SkinSyntaxVN theo nhóm đối tượng'
]
FILES = ['Hinh_4.26_Co_cau_doi_tuong', 'Hinh_4.27_Diem_dong_y_trung_binh',
         'Hinh_4.28_Phan_bo_muc_dong_y', 'Hinh_4.29_Hai_long_tong_the',
         'Hinh_4.30_So_sanh_theo_nhom']


def vn(value, places=2):
    return format(Decimal(str(value)).quantize(Decimal(10)**-places, rounding=ROUND_HALF_UP),f'.{places}f').replace('.', ',')


def statistics():
    assert all(sum(v.values()) == 64 for v in DATA['profiles'].values())
    rows = {}
    for code, counts in DATA['counts'].items():
        assert len(counts) == 6 and sum(counts) == 64, (code, counts)
        assert all(isinstance(c, int) and c >= 0 for c in counts)
        n = sum(counts[:5])
        mean = sum(k * counts[k-1] for k in range(1, 6)) / n
        std = math.sqrt(sum(counts[k-1] * (k - mean)**2 for k in range(1, 6)) / (n-1))
        rows[code] = dict(code=code, label=LABELS[code], n=n, chua_trai_nghiem=counts[5],
                          mean=mean, std=std, ci95=1.96*std/math.sqrt(n), muc_4_5=counts[3]+counts[4],
                          ty_le_4_5=100*(counts[3]+counts[4])/n,
                          **{f'muc_{k}':counts[k-1] for k in range(1, 6)})
    return rows


def group_statistics():
    rows=[]
    for code in ['C1','C2','C3','B14','B15']:
        for group in ['Khách hàng','Nhân viên cửa hàng mỹ phẩm','Chủ cửa hàng mỹ phẩm']:
            values=[int(row[code][0]) for row in RECORDS if row['A1']==group and re.match(r'^[1-5] - ',row[code])]
            rows.append(dict(code=code,group=group,n=len(values),mean=sum(values)/len(values)))
    return rows


def content(st):
    introduction = [
        'Nhóm thực hiện khảo sát từ ngày 15/11/2026 đến ngày 07/12/2026 nhằm đánh giá trải nghiệm, mức độ hài lòng và lợi ích sử dụng SkinSyntaxVN sau khi dùng thử website khoảng 10 đến 15 phút. Khảo sát ghi nhận 64 phản hồi, gồm 39 khách hàng, 16 nhân viên cửa hàng mỹ phẩm và 9 chủ cửa hàng mỹ phẩm. Người tham gia trải nghiệm luồng mua sắm và hỗ trợ lựa chọn sản phẩm, gồm đăng ký tài khoản bằng OTP, thực hiện khảo sát da, xem gợi ý và lý do gợi ý, search và filter, hỏi chatbot Syna, kiểm tra cảnh báo thành phần trong giỏ hàng, đặt thử đơn COD và xem video hoặc livestream khi có. Việc phân nhóm theo đối tượng không đồng nghĩa với đánh giá riêng các nghiệp vụ quản trị của nhân viên và chủ cửa hàng.',
        'Bảng hỏi trên Google Forms gồm thông tin người tham gia (A1 đến A4), 15 nhận định về lợi ích sử dụng với thang đồng ý từ 1 đến 5 (B1 đến B15), ba tiêu chí với thang hài lòng từ 1 đến 5 (C1 đến C3) và ba câu hỏi mở (D1 đến D3). Lựa chọn “Chưa trải nghiệm” được loại khỏi phép tính điểm và tỷ lệ đánh giá tích cực; mỗi tiêu chí có số phản hồi hợp lệ n riêng. Tỷ lệ tích cực tương ứng với mức 4 hoặc 5 trên n của tiêu chí. Dữ liệu được tổng hợp và trực quan hóa bằng Python với pandas, seaborn và matplotlib.',
        'Kết quả được trình bày theo cơ cấu mẫu, mức độ đồng ý về các chức năng, mức hài lòng tổng thể và so sánh mô tả giữa các nhóm đối tượng. Các phản hồi mở được tổng hợp để làm rõ lợi ích được ghi nhận và những điểm cần cải thiện. Các so sánh trong mục này chưa được sử dụng để suy rộng cho toàn bộ người dùng.'
    ]
    comments = [
        'Hình 4.26 cho thấy khách hàng chiếm 60,9% mẫu khảo sát, nhân viên cửa hàng mỹ phẩm chiếm 25,0% và chủ cửa hàng mỹ phẩm chiếm 14,1%. Về độ tuổi, nhóm 18 đến 22 tuổi chiếm 59,4%, nhóm 23 đến 30 tuổi chiếm 28,1% và nhóm trên 30 tuổi chiếm 12,5%. Có 31,3% người tham gia mua mỹ phẩm online hằng tháng và 48,4% mua vài tháng một lần. Mẫu khảo sát vì vậy phản ánh chủ yếu trải nghiệm của người trẻ, đồng thời có ý kiến từ những người làm việc trong lĩnh vực bán lẻ mỹ phẩm.',
        f'Hình 4.27 cho thấy nhận định về cảnh báo thành phần trong giỏ hàng (B8) đạt điểm đồng ý trung bình cao nhất, {vn(st["B8"]["mean"])}/5 (n = 64), tiếp theo là điểm phù hợp và lý do gợi ý (B5), {vn(st["B5"]["mean"])}/5 (n = 64). Gợi ý phù hợp hồ sơ da (B4) đạt {vn(st["B4"]["mean"])}/5, trong khi tính hữu ích của câu trả lời chatbot (B6) đạt {vn(st["B6"]["mean"])}/5, đều có n = 64. Kết quả cho thấy người tham gia ghi nhận rõ giá trị của các chức năng cung cấp thêm cơ sở lựa chọn và lưu ý khi kết hợp sản phẩm. Đọc thành phần từ ảnh (B9) có điểm thấp nhất trong nhóm B, đạt {vn(st["B9"]["mean"])}/5 (n = 47), gợi ý cần tiếp tục cải thiện trải nghiệm chức năng này.',
        f'Hình 4.28 thể hiện {vn(st["B8"]["ty_le_4_5"],1)}% người trả lời đồng ý hoặc rất đồng ý rằng cảnh báo giúp nhận biết thành phần cần lưu ý khi kết hợp sản phẩm (58/64 người). Tỷ lệ này đối với lý do gợi ý (B5) là {vn(st["B5"]["ty_le_4_5"],1)}% (57/64), khảo sát da (B3) là {vn(st["B3"]["ty_le_4_5"],1)}% (56/64) và câu trả lời chatbot hữu ích (B6) là {vn(st["B6"]["ty_le_4_5"],1)}% (55/64). Đối với khả năng tự tra cứu qua chatbot (B7), 40/54 người đánh giá tích cực, tương ứng {vn(st["B7"]["ty_le_4_5"],1)}%, cho thấy chức năng này có thể hỗ trợ khách hàng chủ động tìm hiểu thông tin. Ngược lại, đọc thành phần từ ảnh đạt {vn(st["B9"]["ty_le_4_5"],1)}% (25/47), phù hợp với góp ý hiển thị về việc ảnh nhãn mờ có thể khiến hệ thống bỏ sót thông tin. Đây là đánh giá cảm nhận, không phải phép đo độ chính xác nhận diện hay độ an toàn chuyên môn.',
        f'Hình 4.29 cho thấy 32 người hài lòng và 25 người rất hài lòng với SkinSyntaxVN, tương ứng tổng cộng {vn(st["C3"]["ty_le_4_5"],1)}% mẫu khảo sát (57/64 người). Sáu người đánh giá bình thường và một người không hài lòng; không ghi nhận lựa chọn rất không hài lòng ở tiêu chí tổng thể. Điểm hài lòng tổng thể đạt {vn(st["C3"]["mean"])}/5 (n = 64). Kết quả phản ánh mức tiếp nhận tích cực của nhóm dùng thử đối với trải nghiệm tích hợp giữa tìm hiểu sản phẩm, tư vấn và mua sắm trên website.',
        'Hình 4.30 cho thấy điểm hài lòng tổng thể (C3) lần lượt đạt 4,28/5 ở khách hàng (n = 39), 4,00/5 ở nhân viên (n = 16) và 4,67/5 ở chủ cửa hàng (n = 9). Riêng tốc độ chatbot (C2), nhóm nhân viên đánh giá 3,19/5, thấp hơn nhóm khách hàng (4,23/5) và chủ cửa hàng (4,22/5). Trong khi đó, ý định tiếp tục sử dụng (B15) được cả ba nhóm đánh giá trên 4/5, lần lượt là 4,23; 4,50 và 4,33 điểm. Những chênh lệch này chỉ mô tả mẫu khảo sát, chưa được kiểm định về ý nghĩa thống kê; nhóm chủ cửa hàng có dưới 10 người ở từng tiêu chí nên kết quả chỉ mang tính tham khảo.'
    ]
    ending = [
        f'Xét giá trị sử dụng chung, nhận định hệ thống giúp lựa chọn mỹ phẩm dễ dàng hơn (B14) đạt {vn(st["B14"]["mean"])}/5, với {vn(st["B14"]["ty_le_4_5"],1)}% đánh giá tích cực (41/49 người). Ý định tiếp tục sử dụng (B15) đạt {vn(st["B15"]["mean"])}/5, với {vn(st["B15"]["ty_le_4_5"],1)}% đánh giá tích cực (55/64). Ở tiêu chí tốc độ chatbot (C2), điểm hài lòng đạt {vn(st["C2"]["mean"])}/5 và tỷ lệ tích cực là 75,0% (48/64). Riêng giao diện tổng thể (C1) đạt {vn(st["C1"]["mean"])}/5 trên 47 người đánh giá; có 17 người chọn “Chưa trải nghiệm”, vì vậy kết quả tiêu chí này cần được xem xét thận trọng.',
        'Ở câu hỏi mở D1, có 15 phản hồi nhắc đến sự hỗ trợ của chatbot, 12 phản hồi về cảnh báo thành phần, 11 phản hồi về quét nhãn thành phần và 9 phản hồi về lý do gợi ý. Các ý kiến cho thấy người tham gia chú ý đến khả năng tìm hiểu thông tin và có thêm cơ sở khi lựa chọn sản phẩm. Ở D2, các khó khăn được nêu gồm đọc thiếu thành phần khi ảnh nhãn mờ (16 phản hồi), thiếu đánh giá từ người mua trước (15), chatbot phản hồi chậm với câu hỏi dài (14) và chưa có livestream đang phát khi trải nghiệm (14). Ở D3, người tham gia đề xuất tăng khung giờ livestream (20 phản hồi), bổ sung hướng dẫn chăm sóc da cho người mới (16), thêm so sánh sản phẩm (14) và cải thiện tốc độ chatbot (13). Các phản hồi này cung cấp định hướng cải thiện cụ thể cho các phiên bản tiếp theo.',
        'Nhìn chung, kết quả cho thấy SkinSyntaxVN được nhóm người dùng thử đánh giá tích cực, nổi bật ở cảnh báo thành phần, giải thích gợi ý và hỗ trợ tra cứu thông tin. Những chức năng này bổ sung thông tin để khách hàng cân nhắc lựa chọn mỹ phẩm; đối với cửa hàng, kết quả gợi mở khả năng hỗ trợ cung cấp thông tin và tư vấn ban đầu. Tuy nhiên, bảng hỏi hiện chưa đo trực tiếp hiệu quả công việc của nhân viên hoặc chủ cửa hàng, nên chưa đủ cơ sở kết luận hệ thống giảm khối lượng công việc, tiết kiệm chi phí hay tăng doanh thu.',
        'Khảo sát còn hạn chế do quy mô 64 người, thời gian trải nghiệm ngắn và mức độ sử dụng các chức năng chưa đồng đều. Có 17 người chưa trải nghiệm đọc thành phần từ ảnh, 14 người chưa xem video Syna và 11 người chưa tương tác livestream; điểm số của các chức năng này chỉ phản ánh nhóm đã đánh giá. Mẫu có tỷ trọng lớn ở độ tuổi 18 đến 22 và chưa có căn cứ khẳng định tính đại diện cho toàn bộ người mua mỹ phẩm online. Kết quả phản ánh cảm nhận chủ quan sau dùng thử; cần khảo sát thêm với mẫu lớn hơn và tình huống vận hành thực tế để đánh giá hiệu quả lâu dài.'
    ]
    return dict(introduction=introduction, comments=comments, ending=ending)


def plots(st):
    import matplotlib
    matplotlib.use('Agg')
    import matplotlib.pyplot as plt
    import numpy as np
    import pandas as pd
    import seaborn as sns
    sns.set_theme(style='whitegrid', font='Times New Roman', font_scale=1.1)
    plt.rcParams.update({'axes.unicode_minus':False, 'savefig.facecolor':'white'})
    colors = ['#be5b57', '#dfa47c', '#e9dfbf', '#95b8a3', '#285b48']

    def save(fig, idx):
        fig.savefig(HERE / (FILES[idx]+'.png'), dpi=300, bbox_inches='tight', pad_inches=.2)
        fig.savefig(HERE / (FILES[idx]+'.svg'), bbox_inches='tight', pad_inches=.2)
        plt.close(fig)

    fig, ax = plt.subplots(figsize=(8.7,4.7))
    counts = {g:DATA['profiles']['A1'][g] for g in ['Khách hàng','Nhân viên cửa hàng mỹ phẩm','Chủ cửa hàng mỹ phẩm']}
    wedges, _, _ = ax.pie(list(counts.values()), startangle=90, counterclock=False,
        colors=['#285b48','#79a28b','#d5b77a'], wedgeprops=dict(width=.47, edgecolor='white',linewidth=2),
        autopct=lambda p:vn(p,1)+'%', pctdistance=.77,
        textprops={'fontsize':13,'color':'white','fontweight':'bold'})
    ax.text(0,0,'64\nngười tham gia',ha='center',va='center',fontsize=15,color='#244637')
    ax.legend(wedges,[f'{name}: {n} người' for name,n in counts.items()],loc='center left',bbox_to_anchor=(1,.5),frameon=False)
    save(fig,0)

    codes = sorted([f'B{i}' for i in range(1,16)],key=lambda c:st[c]['mean'],reverse=True)
    fig, ax = plt.subplots(figsize=(6.5,7.6))
    means=[st[c]['mean'] for c in codes]
    errors=[st[c]['ci95'] for c in codes]
    ax.barh(range(len(codes)),means,xerr=errors,error_kw={'ecolor':'#293e35','capsize':3,'elinewidth':1},color=['#bc9551' if c in ['B14','B15'] else '#39765e' for c in codes],height=.66)
    import textwrap
    ax.set_yticks(range(len(codes)),[textwrap.fill(f'{c}. {LABELS[c]}',32)+f' (n={st[c]["n"]})' for c in codes],fontsize=11)
    ax.invert_yaxis(); ax.set_xlim(0,5); ax.set_xticks(range(6))
    ax.set_xlabel('Điểm đồng ý trung bình (thang 1 đến 5)');ax.grid(axis='y',visible=False)
    for i,m in enumerate(means):ax.text(m+errors[i]+.04,i,vn(m),va='center',fontsize=12)
    fig.text(.02,.005,'Thanh sai số: khoảng 95% xấp xỉ (1,96 × SE). B14, B15: giá trị tổng thể.',fontsize=11)
    save(fig,1)

    codes=[f'B{i}' for i in range(1,14)]
    frame=pd.DataFrame({c:[100*x/st[c]['n'] for x in DATA['counts'][c][:5]] for c in codes}).T
    fig,ax=plt.subplots(figsize=(6.8,7.7));left=np.zeros(len(codes))
    names=['1 - Rất không đồng ý','2 - Không đồng ý','3 - Trung lập','4 - Đồng ý','5 - Rất đồng ý']
    for k in range(5):
        widths=frame[k].to_numpy()
        ax.barh(range(len(codes)),widths,left=left,color=colors[k],label=names[k],edgecolor='white',height=.68)
        for i,w in enumerate(widths):
            if w>=7:ax.text(left[i]+w/2,i,vn(w,1),ha='center',va='center',fontsize=10,color='white' if k in [0,4] else '#222')
        left+=widths
    ax.set_yticks(range(len(codes)),[textwrap.fill(f'{c}. {LABELS[c]}',32)+f' (n={st[c]["n"]})' for c in codes],fontsize=11);ax.invert_yaxis()
    ax.set_xlim(0,100);ax.set_xlabel('Tỷ lệ trên số người đã đánh giá từng chức năng (%)');ax.grid(axis='y',visible=False)
    ax.legend(loc='upper center',bbox_to_anchor=(.5,-.12),ncol=3,frameon=False,fontsize=11)
    save(fig,2)

    fig,ax=plt.subplots(figsize=(8.5,4.9))
    values=DATA['counts']['C3'][:5];used=[k for k,n in enumerate(values) if n]
    wedges,_,autotexts=ax.pie([values[k] for k in used],colors=[colors[k] for k in used],startangle=90,counterclock=False,
        wedgeprops=dict(width=.43,edgecolor='white',linewidth=2),
        autopct=lambda p:vn(p,1)+'%' if p>3 else '',pctdistance=.79,textprops={'fontsize':12})
    for k,text in zip(used,autotexts):
        if k==4:text.set_color('white')
    ax.text(0,0,f'{vn(st["C3"]["mean"])}/5\nn = 64',ha='center',va='center',fontsize=16,color='#244637')
    sat=['Rất không hài lòng','Không hài lòng','Bình thường','Hài lòng','Rất hài lòng']
    ax.legend(wedges,[f'{sat[k]}: {values[k]} người ({vn(100*values[k]/64,1)}%)' for k in used],loc='center left',bbox_to_anchor=(1,.5),frameon=False)
    save(fig,3)

    fig,axes=plt.subplots(1,2,figsize=(9.6,5.5),gridspec_kw={'width_ratios':[1.4,1]})
    groups=['Khách hàng','Nhân viên cửa hàng mỹ phẩm','Chủ cửa hàng mỹ phẩm']
    group_rows=group_statistics()
    for ax,codes,title in zip(axes,[['C1','C2','C3'],['B14','B15']],['(a) Thang hài lòng','(b) Thang đồng ý']):
        x=np.arange(len(codes))
        for gidx,group in enumerate(groups):
            entries=[next(row for row in group_rows if row['group']==group and row['code']==c) for c in codes]
            bars=ax.bar(x+(gidx-1)*.24,[r['mean'] for r in entries],width=.23,color=['#39765e','#7f9da4','#bc9551'][gidx],label=group)
            for bar,row in zip(bars,entries):
                ax.text(bar.get_x()+bar.get_width()/2,bar.get_height()+.06,vn(row['mean'])+'\n'+f'n={row["n"]}',ha='center',va='bottom',fontsize=9)
        ax.set_xticks(x,[textwrap.fill(f'{c}. {LABELS[c]}',18) for c in codes],fontsize=11)
        ax.set_ylim(0,5.65);ax.set_yticks(range(6));ax.set_title(title,fontsize=13);ax.grid(axis='x',visible=False)
    axes[0].set_ylabel('Điểm trung bình (thang 1 đến 5)')
    handles,labels=axes[0].get_legend_handles_labels()
    fig.legend(handles,['Khách hàng','Nhân viên cửa hàng','Chủ cửa hàng'],loc='lower center',ncol=3,frameon=False,fontsize=11)
    fig.subplots_adjust(wspace=.2,bottom=.25)
    save(fig,4)


def make_docx(payload):
    from docx import Document
    from docx.shared import Cm,Pt,RGBColor
    from docx.enum.text import WD_ALIGN_PARAGRAPH
    from docx.oxml import OxmlElement
    from docx.oxml.ns import qn
    doc=Document();sec=doc.sections[0]
    sec.page_width=Cm(21);sec.page_height=Cm(29.7)
    sec.top_margin=Cm(2);sec.bottom_margin=Cm(2);sec.left_margin=Cm(2.5);sec.right_margin=Cm(2)
    for name in ['Normal','Heading 1','Heading 2','Heading 3','Caption']:
        style=doc.styles[name];style.font.name='Times New Roman';style.font.size=Pt(12)
        style.font.color.rgb=RGBColor(0,0,0)
        fonts=style.element.get_or_add_rPr().rFonts
        for attr in ['asciiTheme','hAnsiTheme','eastAsiaTheme','cstheme']:
            fonts.attrib.pop(qn('w:'+attr),None)
        for attr in ['ascii','hAnsi','eastAsia','cs']:fonts.set(qn('w:'+attr),'Times New Roman')
    normal=doc.styles['Normal'].paragraph_format
    normal.first_line_indent=Cm(1);normal.line_spacing=1.15;normal.space_after=Pt(6)
    heading=doc.add_paragraph('4.6.2  Đánh giá mức độ hài lòng của người dùng','Heading 3')
    heading.paragraph_format.first_line_indent=Cm(0);heading.runs[0].bold=True

    def paragraph(text):
        p=doc.add_paragraph(text);p.alignment=WD_ALIGN_PARAGRAPH.JUSTIFY
        p.paragraph_format.keep_together=True
        return p

    for text in payload['introduction']:paragraph(text)
    for idx,(cap,comment) in enumerate(zip(CAPTIONS,payload['comments'])):
        p=doc.add_paragraph();p.paragraph_format.first_line_indent=Cm(0)
        p.alignment=WD_ALIGN_PARAGRAPH.CENTER;p.paragraph_format.keep_with_next=True
        p.add_run().add_picture(str(HERE/(FILES[idx]+'.png')),width=Cm(16.3))
        p=doc.add_paragraph(cap);p.alignment=WD_ALIGN_PARAGRAPH.CENTER
        p.paragraph_format.first_line_indent=Cm(0);p.paragraph_format.keep_with_next=True
        for r in p.runs:r.italic=True;r.font.size=Pt(11)
        paragraph(comment)
    for text in payload['ending']:paragraph(text)
    footer=sec.footer.paragraphs[0];footer.alignment=WD_ALIGN_PARAGRAPH.CENTER
    field=OxmlElement('w:fldSimple');field.set(qn('w:instr'),'PAGE');footer._p.append(field)
    doc.save(HERE/'Muc_4.6.2_Danh_gia_nguoi_dung.docx')


def main():
    st=statistics();payload=content(st)
    if '--docx' in sys.argv:
        make_docx(payload);print('Created DOCX');return
    original=json.loads((HERE/'du_lieu_tong_hop_tu_anh.json').read_text(encoding='utf-8'))
    assert all(DATA['counts'][code]==counts for code,counts in original['counts'].items())
    with (HERE/'thong_ke.csv').open('w',encoding='utf-8-sig',newline='') as f:
        writer=csv.DictWriter(f,fieldnames=list(next(iter(st.values()))));writer.writeheader();writer.writerows(st.values())
    group_rows=group_statistics()
    with (HERE/'thong_ke_theo_nhom.csv').open('w',encoding='utf-8-sig',newline='') as f:
        writer=csv.DictWriter(f,fieldnames=list(group_rows[0]));writer.writeheader();writer.writerows(group_rows)
    with (HERE/'tong_hop_cau_hoi_mo.csv').open('w',encoding='utf-8-sig',newline='') as f:
        writer=csv.writer(f);writer.writerow(['ma','noi_dung_nguyen_van','so_phan_hoi'])
        for code in ['D1','D2','D3']:
            for answer,n in Counter(row[code] for row in RECORDS).most_common():writer.writerow([code,answer,n])
    plots(st)
    text=['4.6.2  Đánh giá mức độ hài lòng của người dùng','',*payload['introduction']]
    for cap,comment in zip(CAPTIONS,payload['comments']):text.extend(['',cap,'',comment])
    text.extend(['',*payload['ending']]);(HERE/'Noi_dung_4.6.2.txt').write_text('\n\n'.join(text),encoding='utf-8')
    print('PASS: 4 cơ cấu và 18 tiêu chí đều có tổng 64; chưa trải nghiệm bị loại khỏi n.')
    for row in st.values():print(row['code'],row['n'],vn(row['mean']),vn(row['ty_le_4_5'],1))


if __name__=='__main__':
    main()
