"""Research-only CrossEncoder reranker and an offline mechanism check."""
import argparse
import json
import math
import sys

from common import ATLAS, REPO, STUDY, read_json


class ScoreOnce:
    def __init__(self, scorer):
        self.scorer = scorer

    def rerank(self, query, documents, top_n):
        if not documents:
            return []
        scores = [float(score) for score in self.scorer.score(
            [(query, candidate.content) for candidate in documents]
        )]
        if len(scores) != len(documents) or not all(map(math.isfinite, scores)):
            raise ValueError("CrossEncoder did not return one finite score per input pair")
        # Python stable sort preserves incoming RRF order on exact ties.
        chosen = sorted(zip(documents, scores), key=lambda item: item[1], reverse=True)[:top_n]
        for doc, score in chosen:
            doc.rerank_score = score
        return [doc for doc, _ in chosen]


class TraceScores:
    def __init__(self, backend):
        self.backend = backend
        self.calls = []

    def score(self, pairs):
        self.calls.append(len(pairs))
        return self.backend.score(pairs)


def smoke():
    sys.path[:0] = [str(REPO / "ai-service-flask"), str(STUDY / "scripts")]
    import benchmark
    import torch
    from chatbot_service.hybrid_search import LangChainCrossEncoderReranker, RankedDocument
    from langchain_classic.retrievers.document_compressors.cross_encoder import BaseCrossEncoder

    class TracedCrossEncoder(TraceScores, BaseCrossEncoder):
        pass

    benchmark.CONFIG = read_json(ATLAS / "configs/benchmark.json")
    torch.set_num_threads(benchmark.CONFIG["cpu_threads"])
    _, cross_encoder, _, model = benchmark.offline_models()
    words = ("dưỡng ẩm", "cấp nước", "làm sạch", "giữ ẩm", "chống nắng", "son", "mặt nạ",
             "dầu gội", "serum", "nước tẩy trang")
    candidates = [RankedDocument(f"demo_{i:02}", f"Mẫu {i}. Nhãn thử nghiệm: {word}.", {})
                  for i, word in enumerate(words + words)]
    original = LangChainCrossEncoderReranker.__new__(LangChainCrossEncoderReranker)
    original._cross_encoder = TracedCrossEncoder(cross_encoder)
    optimized = ScoreOnce(TraceScores(cross_encoder))
    query = "Tìm mẫu có công dụng cấp nước và dưỡng ẩm"
    legacy_order = original.rerank(query, candidates, top_n=10)
    legacy_scores = [d.rerank_score for d in legacy_order]
    if any(score is None for score in legacy_scores):
        raise ValueError("Original reranker fell back before the mechanism check")
    once_order = optimized.rerank(query, candidates, top_n=10)
    order_equal = [d.doc_id for d in legacy_order] == [d.doc_id for d in once_order]
    max_difference = max(abs(first - d.rerank_score)
                         for first, d in zip(legacy_scores, once_order, strict=True))
    if original._cross_encoder.calls != [20, 10] or optimized.scorer.calls != [20] or not order_equal:
        raise ValueError("The one-query mechanism check failed")
    print(json.dumps(dict(scope="one synthetic query, no study topics or judgments", model=model,
                          e3_calls=original._cross_encoder.calls, score_once_calls=optimized.scorer.calls,
                          same_top_10_order=order_equal, max_abs_score_difference=max_difference), indent=2))


if __name__ == "__main__":
    argparse.ArgumentParser(description=__doc__).parse_args()
    smoke()
