"""get_hybrid_pipeline phải nạp BM25 từ Chroma (trước đây BM25 rỗng -> RRF chỉ còn vector)."""
import os
import sys

import pytest

_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
for _p in (_ROOT, os.path.join(_ROOT, "chatbot_service")):
    if _p not in sys.path:
        sys.path.insert(0, _p)


class _FakePipeline:
    def __init__(self, vectorstore, bm25_index, alpha):
        self.vectorstore = vectorstore
        self.bm25_index = bm25_index
        self.alpha = alpha


def _patch(monkeypatch, cf, vs):
    monkeypatch.setattr(cf, "_vectorstore", None)
    monkeypatch.setattr(cf, "_hybrid_pipeline", None)
    monkeypatch.setattr(cf, "_build_vectorstore", lambda: vs)
    monkeypatch.setattr(cf, "HybridSearchPipeline", _FakePipeline)


def test_hybrid_pipeline_populates_bm25_from_chroma(monkeypatch):
    cf = pytest.importorskip("chatbot_service.chatbot_flask")

    class Collection:
        def get(self, include=None):
            return {
                "ids": ["p1", "p2"],
                "documents": ["serum vitamin c", "kem chống nắng"],
                "metadatas": [{}, {}],
            }

    vs = type("VS", (), {"_collection": Collection()})()
    _patch(monkeypatch, cf, vs)

    pipeline = cf.get_hybrid_pipeline()
    assert pipeline.alpha == 0.5
    assert len(pipeline.bm25_index.documents) == 2
    results = pipeline.bm25_index.search("vitamin c")
    assert results and results[0][0] == "p1"


def test_hybrid_pipeline_bm25_empty_when_collection_fails(monkeypatch):
    cf = pytest.importorskip("chatbot_service.chatbot_flask")

    class Collection:
        def get(self, include=None):
            raise RuntimeError("chroma down")

    vs = type("VS", (), {"_collection": Collection()})()
    _patch(monkeypatch, cf, vs)

    pipeline = cf.get_hybrid_pipeline()
    assert pipeline.bm25_index.documents == []
    assert pipeline.bm25_index.search("vitamin c") == []
