"""Offline comparison using the repository's BM25, RRF and reranker."""
import argparse
import csv
import hashlib
import json
import logging
import os
import platform
import random
import sys
from collections import Counter
from datetime import datetime, timezone
from importlib.metadata import version
from pathlib import Path
from time import perf_counter, process_time

ROOT = Path(__file__).resolve().parents[1]
REPO = ROOT.parents[1]
CONFIG = json.loads((ROOT / "configs/benchmark.json").read_text(encoding="utf-8"))
METHODS = ("E1", "E2", "E3")
FIELDS = {
    "ten_san_pham": "Tên sản phẩm", "loai_san_pham": "Loại sản phẩm",
    "thuong_hieu": "Thương hiệu", "xuat_xu_thuong_hieu": "Xuất xứ thương hiệu",
    "noi_san_xuat": "Nơi sản xuất", "dung_tich": "Dung tích",
    "loai_da": "Loại da phù hợp", "mo_ta": "Mô tả",
    "thanh_phan_chinh": "Thành phần chính", "thanh_phan_day_du": "Thành phần đầy đủ",
}
CSV_SOURCE = REPO / "database/data_clean_final.csv"


def read_csv(path):
    with path.open(encoding="utf-8-sig", newline="") as handle:
        return list(csv.DictReader(handle))


def sha(path):
    with path.open('rb') as handle:
        return hashlib.file_digest(handle, 'sha256').hexdigest()


def json_file(path, data):
    path.write_text(json.dumps(data, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")


def corpus():
    raw = read_csv(CSV_SOURCE)
    documents = []
    missing = Counter()
    for row in raw:
        product_id = row["ma_san_pham"].strip()
        if not product_id.isdecimal() or not row["ten_san_pham"].strip():
            raise ValueError(f"Invalid product ID/name: {product_id!r}")
        for key in FIELDS:
            missing[key] += row[key].strip().casefold() in {"", "nan", "unknown", "none", "n/a", "null"}
        content = " \n ".join(f"{label}: {row[key]}" for key, label in FIELDS.items())
        metadata = {key: row[key] for key in list(FIELDS)[:-1]}
        metadata["link_hinh_anh"] = row["link_hinh_anh"].split(" | ")[0]
        metadata["gia_ban"] = float(row["gia_ban"] or 0)
        for key in ("mo_ta", "thanh_phan_chinh"):
            metadata[key] = metadata[key][:1000]
        documents.append(dict(id=f"product_{product_id}", content=content, metadata=metadata))
    lengths = sorted(len(doc["content"]) for doc in documents)
    ids = {doc["id"] for doc in documents}
    if len(documents) != CONFIG["expected_documents"] or len(ids) != len(documents):
        raise ValueError("Unexpected corpus length or duplicate IDs")
    return documents, dict(
        documents=len(documents), source_csv_sha256=sha(CSV_SOURCE),
        exact_duplicate_content=len(documents) - len({doc["content"] for doc in documents}),
        duplicate_normalized_names=len(raw) - len({" ".join(d["ten_san_pham"].casefold().split()) for d in raw}),
        duplicate_ids=len(documents) - len(ids),
        missing_placeholder_counts=dict(missing),
        length_chars=dict(min=lengths[0], median=lengths[len(lengths)//2], max=lengths[-1]),
        unique_categories=len({row["loai_san_pham"] for row in raw}),
        unique_brands=len({row["thuong_hieu"] for row in raw}),
        categories=dict(Counter(row["loai_san_pham"] for row in raw).most_common(15)),
    )


def offline_models():
    from huggingface_hub import snapshot_download
    from langchain_huggingface import HuggingFaceEmbeddings
    from langchain_community.cross_encoders import HuggingFaceCrossEncoder
    from shared.model_config import (
        EMBEDDING_MODEL, RERANKER_MODEL, EMBEDDING_MODEL_KWARGS,
        EMBEDDING_ENCODE_KWARGS, RERANKER_MODEL_KWARGS,
    )

    cache = os.environ["SENTENCE_TRANSFORMERS_HOME"]
    embedding = snapshot_download(EMBEDDING_MODEL, revision=CONFIG["embedding_revision"],
                                  cache_dir=cache, local_files_only=True)
    cross_encoder = snapshot_download(RERANKER_MODEL, revision=CONFIG["reranker_revision"],
                                      cache_dir=cache, local_files_only=True)
    return (HuggingFaceEmbeddings(model_name=embedding, model_kwargs=EMBEDDING_MODEL_KWARGS,
                                  encode_kwargs=EMBEDDING_ENCODE_KWARGS),
            HuggingFaceCrossEncoder(model_name=cross_encoder, model_kwargs=RERANKER_MODEL_KWARGS),
            EMBEDDING_MODEL, RERANKER_MODEL)


class Retrieval:
    def __init__(self, documents, embedding, cross_encoder):
        import chromadb
        from chromadb.config import Settings
        from chatbot_service.hybrid_search import (
            BM25Search, CrossEncoderReranker, LangChainCrossEncoderReranker,
            ReciprocalRankFusion,
        )
        if CrossEncoderReranker is None:
            raise RuntimeError("No CrossEncoderReranker compressor in this image")
        self.embedding = embedding
        self.documents = {doc["id"]: doc for doc in documents}
        client = chromadb.EphemeralClient(Settings(anonymized_telemetry=False))
        self.collection = client.create_collection(
            "ssrc_products", embedding_function=None,
            configuration={"hnsw": {"space": "l2", "num_threads": CONFIG["cpu_threads"]}},
        )
        for start in range(0, len(documents), 256):
            batch = documents[start:start + 256]
            texts = [doc["content"] for doc in batch]
            self.collection.add(ids=[d["id"] for d in batch], documents=texts,
                                metadatas=[d["metadata"] for d in batch],
                                embeddings=embedding.embed_documents(texts))
        if self.collection.count() != len(documents):
            raise RuntimeError("Incomplete Chroma index")
        self.bm25 = BM25Search(documents)
        self.rrf = ReciprocalRankFusion(k=CONFIG["rrf_constant"], alpha=CONFIG["rrf_alpha"])
        # Inject the locally pinned model while keeping the repository's rerank method.
        self.reranker = LangChainCrossEncoderReranker.__new__(LangChainCrossEncoderReranker)
        self.reranker._cross_encoder = cross_encoder

    def search(self, query, method, timing):
        from chatbot_service.hybrid_search import RankedDocument
        k = CONFIG["k_retriever"]
        top_k = CONFIG["top_k"]
        start = perf_counter()
        vector = self.embedding.embed_query(query)
        timing["embed_ms"] = (perf_counter() - start) * 1000
        start = perf_counter()
        hits = self.collection.query(query_embeddings=[vector], n_results=k, include=["distances"])
        dense = sorted(zip(hits["ids"][0], hits["distances"][0]), key=lambda x: (x[1], x[0]))
        if len(dense) != k:
            raise RuntimeError("Incomplete dense candidates")
        timing["dense_ms"] = (perf_counter() - start) * 1000
        if method == "E1":
            ids = [doc_id for doc_id, _ in dense]
            return [dict(doc_id=doc_id, distance=float(distance)) for doc_id, distance in dense[:top_k]], ids

        start = perf_counter()
        lexical = self.bm25.search(query, k=k)
        timing["bm25_ms"] = (perf_counter() - start) * 1000
        start = perf_counter()
        distances = dict(dense)
        ids = distances.keys() | dict(lexical).keys()
        mapping = {doc_id: RankedDocument(doc_id, self.documents[doc_id]["content"],
                                          self.documents[doc_id]["metadata"]) for doc_id in ids}
        semantic = [(doc_id, max(0.0, 1.0 - dist)) for doc_id, dist in dense]
        fused = self.rrf.fuse(semantic, lexical, mapping)
        fused.sort(key=lambda doc: (-doc.rrf_score, doc.doc_id))
        candidates = fused[:CONFIG["k_reranker"]]
        timing["rrf_ms"] = (perf_counter() - start) * 1000
        if method == "E3":
            start = perf_counter()
            final = self.reranker.rerank(query, candidates, top_n=top_k)
            timing["rerank_ms"] = (perf_counter() - start) * 1000
            if len(final) != top_k or any(doc.rerank_score is None for doc in final):
                raise RuntimeError("CrossEncoder failed or used RRF fallback")
        else:
            final = candidates[:top_k]
        return [dict(doc_id=d.doc_id, distance=distances.get(d.doc_id),
                     bm25_score=d.bm25_score, rrf_score=d.rrf_score,
                     rerank_score=d.rerank_score) for d in final], [d.doc_id for d in candidates]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", required=True)
    args = parser.parse_args()
    if not args.run_id.replace("-", "").isalnum():
        parser.error("run-id must contain letters, numbers or hyphens")
    target = ROOT / "results/raw" / args.run_id
    target.mkdir(parents=True, exist_ok=False)
    started = datetime.now(timezone.utc).isoformat()
    sys.path.insert(0, str(REPO / "ai-service-flask"))
    import resource
    import torch

    torch.set_num_threads(CONFIG["cpu_threads"])
    torch.set_num_interop_threads(1)
    torch.manual_seed(CONFIG["seed"])
    rng = random.Random(CONFIG["seed"])
    questions = read_csv(ROOT / "evaluation_questions.csv")
    if not questions or len({q["question_id"] for q in questions}) != len(questions):
        raise ValueError("Missing questions or duplicate IDs")
    documents, stats = corpus()
    json_file(target / "corpus.json", stats)
    start = perf_counter()
    embedding, cross_encoder, embedding_name, cross_encoder_name = offline_models()
    model_load_s = perf_counter() - start
    start = perf_counter()
    engine = Retrieval(documents, embedding, cross_encoder)
    index_build_s = perf_counter() - start
    manifest = dict(
        started_utc=started, finished_utc=None, command=sys.argv, config=CONFIG,
        env={k: os.environ.get(k) for k in ("PYTHONHASHSEED", "OMP_NUM_THREADS",
             "HF_HUB_OFFLINE", "TRANSFORMERS_OFFLINE")},
        git_commit=os.getenv("SSRC_GIT_COMMIT"), image=os.getenv("SSRC_DOCKER_IMAGE"),
        os=platform.platform(), python=platform.python_version(),
        python_packages={p: version(p) for p in (
            "torch", "sentence-transformers", "chromadb", "numpy", "transformers",
            "huggingface-hub", "langchain-core", "langchain-community",
            "langchain-classic", "langchain-huggingface",
        )},
        hashes={str(p.relative_to(REPO)): sha(p) for p in (
            ROOT / "evaluation_questions.csv", ROOT / "configs/benchmark.json",
            Path(__file__).resolve(), REPO / "ai-service-flask/chatbot_service/hybrid_search.py",
            REPO / "ai-service-flask/shared/model_config.py",
        )},
        embedding=embedding_name, reranker=cross_encoder_name,
        model_load_s=model_load_s, index_build_s=index_build_s, questions=len(questions),
    )
    json_file(target / "manifest.json", manifest)
    for method in METHODS:
        for query in ("sữa rửa mặt", "kem dưỡng", "serum"):
            engine.search(query, method, {})
    failures = 0
    with (target / "observations.jsonl").open("w", encoding="utf-8") as handle:
        for repeat in range(1, CONFIG["repeats"] + 1):
            schedule = [(q, method) for q in questions for method in METHODS]
            rng.shuffle(schedule)
            for sequence, (q, method) in enumerate(schedule, 1):
                timing = {}
                row = dict(repeat=repeat, sequence=sequence, method=method, question_id=q["question_id"])
                start, cpu_start = perf_counter(), process_time()
                try:
                    ranking, candidates = engine.search(q["question"], method, timing)
                    row.update(ranking=ranking, candidate_ids=candidates, error=None)
                except Exception as exc:
                    failures += 1
                    logging.exception("Query failed %s %s", q["question_id"], method)
                    row.update(ranking=[], candidate_ids=[], error=f"{type(exc).__name__}: {exc}")
                row.update(latency_ms=(perf_counter() - start) * 1000,
                           cpu_ms=(process_time() - cpu_start) * 1000, **timing)
                handle.write(json.dumps(row, ensure_ascii=False) + "\n")
                handle.flush()
                if sequence % 30 == 0:
                    print(f"Repeat {repeat}: {sequence}/{len(schedule)}, errors={failures}", flush=True)
    manifest.update(finished_utc=datetime.now(timezone.utc).isoformat(),
                    errors=failures, peak_process_rss_kib=resource.getrusage(resource.RUSAGE_SELF).ru_maxrss)
    json_file(target / "manifest.json", manifest)
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
