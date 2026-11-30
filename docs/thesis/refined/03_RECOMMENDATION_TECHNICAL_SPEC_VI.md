# Đặc tả kỹ thuật Recommendation System

## 1. Sáu khối recommendation

| Khối / vị trí UI | Bài toán, input | Xử lý và scoring | Lọc nghiệp vụ / output / fallback | LLM, mặc định, bằng chứng |
|---|---|---|---|---|
| Smart Search Recommend / trang tìm kiếm | Query, profile, sự kiện, catalog | Tổng hợp graph 0,35 + semantic 0,30 + popularity 0,20 + personal 0,15; ranker cộng curated/co-purchase khi có | Phạt hết hàng; trả danh sách sản phẩm; nhánh lỗi có thể suy giảm sang nguồn còn lại | Không bắt buộc LLM. Graph mặc định tắt, semantic bật, rerank tắt: `search_service/config.py:38-48`; công thức `ranker.py:102-123`; route `routes.py:74,104` |
| Homepage Graph Recommend / trang chủ | User/profile, seen events, skin/concerns | seen: view/cart/favorite/purchase… trọng số 1/0,8/0,6/0,4/0,2; skin = fit + 0,3×concern_count + 0,1×sold; concern = 0,5×helps + 0,2×skin + 0,3×sold + 0,1×rating/5 | Loại sản phẩm đã xem theo section; lỗi trả `degraded=true`, không ném lỗi ra UI | Không LLM; `home_service/config.py:25`; `service.py:48-86`; route `routes.py:20` |
| Similar Products / trang chi tiết | Product hiện tại, graph neighbors, catalog | `final = base_similarity + 0,15 same_leaf + 0,05 popularity + 0,10 skin - stock_penalty` | candidates 40; default 8, max 20; brand cap 3; min 4 | Không LLM; bật mặc định, cache 3600s: `search_service/config.py:79-88`; `similar.py:90-124`; route `routes.py:132` |
| Smart Cart Analyze / giỏ hàng | IDs trong giỏ, benefit/skin/sold, rule xung đột | Jaccard benefit overlap; gợi ý bổ sung `0,5×benefit + 0,3×sold + 0,2×skin`; co-purchase có thể cộng riêng | tối đa 50 IDs, 3 bước, 4 sản phẩm/bước, 60 candidates; phát hiện conflict/routine gap | Không LLM; cart bật, co-purchase tắt: `config.py:52,91-99`; `cart_analyze.py:227-243`; route `routes.py:169` |
| Routine Hybrid V1 / chatbot, routine endpoint | query, skin profile, catalog/knowledge | BM25 + semantic, RRF; safety filter, routine planner, optional reranker/explanation | timeout request 1,35s; heuristic reranker fallback; trả routine/sản phẩm/giải thích | Retrieval không cần LLM; generation/explanation có thể dùng. `recommendation_service/config.py:13,40-42`; `hybrid_search.py:122-195`; `reranker.py:38-39`; routes `rcm_flask.py:76-81` |
| Popularity, Deal & Chatbot / deal widgets và hội thoại | catalog, rating/count, profile, purchase history, query | TF-IDF/cosine; hybrid profile/behavior; IMDb weighted rating; chatbot gọi search/get/compare | budget/skin/stock filters; fallback deterministic/PHP hoặc provider fallback tùy pipeline | Mixed. `ContentBasedRecommender.php:637-677,920-1012`; `PersonalizedDealRanker.php:23-43,201`; `agent_graph/tools.py:26` |

## 2. Công thức không được gộp

### BM25 và RRF của Hybrid Search

`IDF(t)=ln(1+(N-df(t)+0,5)/(df(t)+0,5))`; score BM25 dùng `k1=1,5`, `b=0,75` (`hybrid_search.py:122-123`). Hợp nhất thứ hạng:

`RRF(d)=(1-alpha)/(k+rank_lex(d)) + alpha/(k+rank_sem(d))`, với `k=60` (`hybrid_search.py:193-195`; `recommendation_service/config.py:40`). Code default `alpha=0,5` (`config.py:41`), trong khi benchmark mô tả config production `alpha=0,6`. Chưa đọc được effective environment nên trạng thái là `CONFLICTING CONFIGURATION`, không chọn một số làm mặc định runtime.

### TF-IDF và Cosine Similarity của PHP recommender

Feature weights: tên 2, brand 1, category 3, skin 3, ingredients 2, description 1 (`ContentBasedRecommender.php:963`). `TF=count/totalTerms`; `IDF=ln((1+N)/(1+df))+1`; vector giữ top 30 term (`:997-1012`). Cosine là `dot/(||q||×||d||)` (`:349`). Purchase history giảm theo `exp(-lambda×delta_t)` với half-life 60 ngày (`:637,659-677`). Đây không phải semantic embedding cosine của Python.

### IMDb Weighted Rating của Deal Ranker

`WR=(v/(v+m))×R + (m/(v+m))×C`, với `m=21`, `C=4,889` (`PersonalizedDealRanker.php:42-43,201`). Sau đó mới phối hợp personal/discount/rating; người có profile dùng 0,50/0,30/0,20, guest dùng 0,60/0,40 (`:23-28`). Không gọi WR là collaborative filtering.

### Jaccard Similarity

Graph sync dùng Jaccard của tập top-15 ingredients rồi cộng các thành phần category/benefit/skin/brand (`ai-service-flask/graph_sync/similarity.py:3-5,37,74-77`). Smart Cart dùng Jaccard benefit overlap (`cart_analyze.py:239-240`). Label catalog matching dùng Jaccard riêng (`label_service/catalog_match.py:18-20,50-53,87-89`). Ba pipeline có mục tiêu khác nhau.

## 3. Các cờ và fallback cần nêu

- Cross-encoder mặc định tắt; khi bật, blend `0,7×existing + 0,3×sigmoid(CE)` và giữ score cũ khi lỗi/budget (`search_service/ranker.py:186`; `config.py:42`).
- CTR boost mặc định tắt, `w_ctr=0,08`, chỉ nên bật sau gate 5.000 impressions và 200 clicks (`search_service/config.py:63-69`).
- Routine recommendation và conflict detection tồn tại ở endpoint riêng và trong cart/chat; không đồng nhất kết quả giữa các entrypoint nếu input/profile khác.
- Không có bằng chứng cho một “accuracy recommendation toàn hệ thống”. Báo cáo RAGAS phải kèm sample size, config và số judge-scored.
