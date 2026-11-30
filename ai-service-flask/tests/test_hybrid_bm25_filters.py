from chatbot_service.hybrid_search import (
    BM25Search,
    HybridSearchPipeline,
    ReciprocalRankFusion,
    _metadata_matches,
)

SERUM = "Serum / Tinh Chất"
HAIR = "Serum / Dầu Dưỡng Tóc"


def test_eq_and_plain_value():
    m = {"loai_san_pham": SERUM}
    assert _metadata_matches(m, {"loai_san_pham": {"$eq": SERUM}})
    assert _metadata_matches(m, {"loai_san_pham": SERUM})
    assert not _metadata_matches(m, {"loai_san_pham": {"$eq": HAIR}})
    assert _metadata_matches(m, {"loai_san_pham": {"$ne": HAIR}})


def test_and_or():
    m = {"a": 1, "b": 2}
    assert _metadata_matches(m, {"$and": [{"a": {"$eq": 1}}, {"b": 2}]})
    assert not _metadata_matches(m, {"$and": [{"a": 1}, {"b": 3}]})
    assert _metadata_matches(m, {"$or": [{"a": 9}, {"b": 2}]})
    assert not _metadata_matches(m, {"$or": [{"a": 9}, {"b": 9}]})


def test_in_nin():
    m = {"loai_da": "Da dầu"}
    assert _metadata_matches(m, {"loai_da": {"$in": ["Da dầu", "Da khô"]}})
    assert not _metadata_matches(m, {"loai_da": {"$in": ["Da khô"]}})
    assert _metadata_matches(m, {"loai_da": {"$nin": ["Da khô"]}})
    assert not _metadata_matches(m, {"loai_da": {"$nin": ["Da dầu"]}})


def test_numeric_ranges():
    m = {"gia_ban": 200000}
    assert _metadata_matches(m, {"gia_ban": {"$lte": 200000}})
    assert _metadata_matches(m, {"gia_ban": {"$gte": 100000, "$lt": 300000}})
    assert not _metadata_matches(m, {"gia_ban": {"$gt": 200000}})


def test_missing_key_false():
    assert not _metadata_matches({}, {"a": {"$eq": 1}})
    assert not _metadata_matches({}, {"a": {"$ne": 1}})
    assert not _metadata_matches({}, {"a": {"$nin": [1]}})


def test_unknown_operator_false():
    assert not _metadata_matches({"a": 1}, {"a": {"$regex": "x"}})
    assert not _metadata_matches({"a": 1}, {"$nor": [{"a": 1}]})


def test_type_mismatch_false():
    assert not _metadata_matches({"gia_ban": "abc"}, {"gia_ban": {"$lte": 5}})
    assert not _metadata_matches({"a": 1}, {"a": {"$in": 5}})


def _pipeline(monkeypatch):
    docs = [
        {"id": "product_1", "content": "serum cấp ẩm", "metadata": {"loai_san_pham": SERUM}},
        {"id": "product_2", "content": "serum sáng da", "metadata": {"loai_san_pham": SERUM}},
        {"id": "product_3", "content": "serum mọc tóc", "metadata": {"loai_san_pham": HAIR}},
    ]
    p = object.__new__(HybridSearchPipeline)
    p.vectorstore = None
    p.bm25_index = BM25Search(docs)
    p.rrf = ReciprocalRankFusion(k=60.0, alpha=0.5)
    p.reranker = None
    monkeypatch.setattr(p, "_semantic_search_with_ids", lambda *a, **k: [])
    return p


def test_search_filters_lexical_only_docs(monkeypatch):
    p = _pipeline(monkeypatch)
    res, metrics = p.search(
        "serum", k_total=10, top_n=10,
        filters={"loai_san_pham": {"$eq": SERUM}}, use_reranker=False,
    )
    assert {d.doc_id for d in res} == {"product_1", "product_2"}
    assert metrics["lexical_results"] == 2


def test_search_without_filters_unchanged(monkeypatch):
    p = _pipeline(monkeypatch)
    res, metrics = p.search("serum", k_total=10, top_n=10, filters=None, use_reranker=False)
    assert {d.doc_id for d in res} == {"product_1", "product_2", "product_3"}
    assert metrics["lexical_results"] == 3
