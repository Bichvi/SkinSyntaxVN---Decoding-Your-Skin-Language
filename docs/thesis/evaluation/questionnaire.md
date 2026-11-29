# Bộ câu hỏi Likert và mã câu hỏi

Nguồn thực thi: `backend/app/services/SurveyService.php`. Thay đổi nội dung hoặc ý nghĩa câu hỏi phải tăng `template_version`; không tái sử dụng question ID cho tiêu chí khác.

## Recommendation — `recommendation-v2`, role Customer

| Mã | Tiêu chí | Nhận định |
| --- | --- | --- |
| REC_EASE | Tính dễ sử dụng | Tôi dễ dàng thực hiện các bước để nhận gợi ý sản phẩm. |
| REC_RELEVANCE | Mức độ phù hợp | Các sản phẩm được gợi ý phù hợp với nhu cầu chăm sóc da của tôi. |
| REC_EXPLANATION | Chất lượng giải thích | Phần giải thích giúp tôi hiểu vì sao sản phẩm được gợi ý. |
| REC_SPEED | Thời gian phản hồi | Kết quả gợi ý được hiển thị trong thời gian hợp lý. |
| REC_SATISFACTION | Hài lòng tổng thể | Nhìn chung, tôi hài lòng với trải nghiệm gợi ý sản phẩm. |

## Customer account — `customer-account-v2`, role Customer

| Mã | Tiêu chí | Nhận định |
| --- | --- | --- |
| CUS_EASE | Tính dễ sử dụng | Tôi dễ dàng tìm thấy thông tin cần thiết trong khu vực tài khoản. |
| CUS_INFO | Chất lượng thông tin | Thông tin đơn hàng, hồ sơ và quyền lợi được trình bày rõ ràng. |
| CUS_USEFUL | Mức độ hữu ích | Khu vực tài khoản hỗ trợ tốt việc quản lý hoạt động mua sắm của tôi. |
| CUS_SATISFACTION | Hài lòng tổng thể | Nhìn chung, tôi hài lòng với khu vực tài khoản. |
| CUS_CONTINUE | Ý định tiếp tục sử dụng | Tôi có ý định tiếp tục sử dụng khu vực tài khoản khi mua sắm trên SkinSyntaxVN. |

## Staff workspace — `staff-workspace-v2`, role Staff

| Mã | Tiêu chí | Nhận định |
| --- | --- | --- |
| STF_EASE | Tính dễ sử dụng | Tôi dễ dàng thực hiện các tác vụ được giao trên khu vực làm việc. |
| STF_INFO | Chất lượng thông tin | Thông tin cần xử lý được trình bày rõ ràng. |
| STF_EFFICIENCY | Hiệu quả nghiệp vụ | Công cụ giúp tôi hoàn thành công việc hiệu quả hơn. |
| STF_SPEED | Thời gian phản hồi | Các thao tác nghiệp vụ phản hồi trong thời gian hợp lý. |
| STF_SATISFACTION | Hài lòng tổng thể | Nhìn chung, tôi hài lòng với công cụ làm việc dành cho nhân viên. |

## Admin workspace — `admin-workspace-v2`, role Admin

| Mã | Tiêu chí | Nhận định |
| --- | --- | --- |
| ADM_EASE | Tính dễ sử dụng | Tôi dễ dàng tìm và sử dụng các chức năng quản trị cần thiết. |
| ADM_INFO | Chất lượng thông tin | Thông tin vận hành trên trang quản trị được trình bày rõ ràng. |
| ADM_USEFUL | Mức độ hữu ích | Các công cụ quản trị đáp ứng nhu cầu theo dõi và điều hành hệ thống. |
| ADM_EFFICIENCY | Hiệu quả nghiệp vụ | Trang quản trị giúp tôi hoàn thành tác vụ vận hành hiệu quả hơn. |
| ADM_SATISFACTION | Hài lòng tổng thể | Nhìn chung, tôi hài lòng với trải nghiệm quản trị SkinSyntaxVN. |

## Tư vấn SYNA · `syna-chat-v2`

| Mã | Nhận định |
| --- | --- |
| SYNA_EASE | Tôi dễ dàng gửi câu hỏi cho SYNA. |
| SYNA_USEFUL | Câu trả lời của SYNA hữu ích với tôi. |
| SYNA_RELEVANCE | Câu trả lời của SYNA phù hợp với nhu cầu tư vấn của tôi. |
| SYNA_SPEED | SYNA phản hồi trong thời gian hợp lý. |
| SYNA_SATISFACTION | Nhìn chung, tôi hài lòng với trải nghiệm tư vấn của SYNA. |

## Thang đo chung

| Giá trị | Nhãn |
| ---: | --- |
| 1 | Hoàn toàn không đồng ý |
| 2 | Không đồng ý |
| 3 | Trung lập |
| 4 | Đồng ý |
| 5 | Hoàn toàn đồng ý |
