"""Separate full-retrieval experiment using frozen parameters and one scoring pass.
Offline Python retrieval scope; this is NOT HTTP/LLM end-to-end latency.
Run one process per corpus arm. --cold-method runs one fresh-process request only.
"""
from time import perf_counter
PROCESS_START=perf_counter()
import argparse
import contextvars
import csv
import json
import os
import platform
import random
import sys
import traceback
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timezone
from importlib.metadata import version
from pathlib import Path
HERE=Path(__file__).resolve().parent
ATLAS=HERE.parent
STUDY=ATLAS.parent
REPO=STUDY.parents[1]
sys.path[:0]=[str(ATLAS/"tools"),str(STUDY/"scripts"),str(REPO/"ai-service-flask")]
from common import read_json,read_csv,sha
from rerank_once import ScoreOnce
import benchmark

CALLS=contextvars.ContextVar("cross_encoder_call_sizes")

class PerRequestTrace:
    def __init__(self,backend):
        self.backend=backend
    def score(self,pairs):
        CALLS.get().append(len(pairs))
        return self.backend.score(pairs)

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out",type=Path,required=True)
    parser.add_argument("--cache",type=Path,required=True)
    parser.add_argument("--arm",choices=("full","no_test","has_full_inci","no_test_has_full_inci"),default="full")
    parser.add_argument("--cold-method",choices=("E1","E2","E3_once"))
    parser.add_argument("--load",action="store_true",help="Also measure fixed batch throughput with 1/2/4 workers, three repetitions.")
    args=parser.parse_args()
    args.out.mkdir(parents=True,exist_ok=False)
    manifest={"status":"STARTED","started_utc":datetime.now(timezone.utc).isoformat(),
              "scope":"offline_full_retrieval_not_HTTP_or_LLM","arm":args.arm,
              "seed":20261201,"repeats":3,"hyperparameter_tuning":False,
              "latency_boundary":"embed query through top10 serialization, one 20-pair CE call for E3_once",
              "cold_scope":"fresh process plus model loading/index build; OS file caches not flushed",
              "threading":"shared read-only models and index across workers; batch-closed load, not arrival-rate controlled",
              "command":sys.argv,"python":platform.python_version(),"os":platform.platform(),
              "script_sha256":sha(Path(__file__)),"errors":[]}
    def save():
        (args.out/"manifest.json").write_text(json.dumps(manifest,indent=2,ensure_ascii=False)+"\n",encoding="utf-8")
    save()
    try:
        frozen=read_json(ATLAS/"results/raw/atlas-20261115/manifest.json")
        for name,h in frozen["hashes"].items():
            if sha(REPO/name)!=h:
                raise ValueError("Baseline source/config hash mismatch: "+name)
        benchmark.CONFIG=frozen["config"].copy()
        benchmark.CSV_SOURCE=ATLAS/"catalog.csv"
        benchmark.ROOT=ATLAS
        config=benchmark.CONFIG
        seed=manifest["seed"]
        if os.environ.get("PYTHONHASHSEED")!=str(seed):
            raise ValueError("Launch with PYTHONHASHSEED=20261201; setting it after startup is insufficient")
        os.environ.update(SENTENCE_TRANSFORMERS_HOME=str(args.cache.resolve()),
                          HF_HUB_OFFLINE="1",TRANSFORMERS_OFFLINE="1")
        from huggingface_hub import snapshot_download
        for name,key in ((frozen["embedding"],"embedding_revision"),(frozen["reranker"],"reranker_revision")):
            snapshot_download(name,revision=config[key],cache_dir=str(args.cache),local_files_only=True)
        import torch
        import numpy as np
        random.seed(seed);np.random.seed(seed);torch.manual_seed(seed)
        torch.set_num_threads(config["cpu_threads"])
        torch.set_num_interop_threads(1)
        manifest["config"]=config
        manifest["packages"]={p:version(p) for p in ("torch","sentence-transformers","chromadb","numpy","transformers","langchain-community","langchain-classic","langchain-huggingface")}
        manifest["input_hashes"]={str(p.relative_to(REPO)):sha(p) for p in (
            ATLAS/"catalog.csv",STUDY/"atlas_san_pham.json",ATLAS/"evaluation_questions.csv",ATLAS/"configs/benchmark.json")}
        docs,_=benchmark.corpus()
        raw=read_json(STUDY/"atlas_san_pham.json")
        flags={"product_"+r["ma_san_pham"]["$numberLong"] for r in raw if r.get("test_dataset")}
        missing={"product_"+r["ma_san_pham"] for r in read_csv(ATLAS/"catalog.csv") if not r["thanh_phan_day_du"].strip()}
        if args.arm in ("no_test","no_test_has_full_inci"): docs=[d for d in docs if d["id"] not in flags]
        if args.arm in ("has_full_inci","no_test_has_full_inci"): docs=[d for d in docs if d["id"] not in missing]
        config["expected_documents"]=len(docs)
        manifest["documents"]=len(docs)
        t=perf_counter()
        emb,ce,embname,cename=benchmark.offline_models()
        manifest["model_load_s"]=perf_counter()-t
        t=perf_counter()
        engine=benchmark.Retrieval(docs,emb,ce)
        manifest["index_build_s"]=perf_counter()-t
        engine.reranker=ScoreOnce(PerRequestTrace(ce))
        manifest["embedding"]=embname;manifest["reranker"]=cename
        questions=read_csv(ATLAS/"evaluation_questions.csv")
        rng=random.Random(seed)
        methods=("E1","E2","E3_once")
        def request(q,method,repeat,phase,queued_at=None,workers=1):
            start=perf_counter()
            calls=[]
            token=CALLS.set(calls)
            stages={}
            row=dict(question_id=q["question_id"],method=method,repeat=repeat,phase=phase,
                     workers=workers,corpus_arm=args.arm,error=None)
            try:
                ranking,candidates=engine.search(q["question"],"E3" if method=="E3_once" else method,stages)
                if method=="E3_once" and calls!=[20]:
                    raise ValueError("One call on exactly 20 pairs required; observed "+str(calls))
                row.update(ranking=ranking,candidate_ids=candidates,score_calls=calls)
            except Exception as e:
                row.update(error=f"{type(e).__name__}: {e}",ranking=[],candidate_ids=[],score_calls=calls)
            finally: CALLS.reset(token)
            row.update(service_ms=(perf_counter()-start)*1000,**stages)
            row["latency_ms"]=row["service_ms"]
            row["response_ms"]=(perf_counter()-(queued_at if queued_at is not None else start))*1000
            return row
        save()
        with (args.out/"observations.jsonl").open("x",encoding="utf-8") as f:
            def emit(row):
                f.write(json.dumps(row,ensure_ascii=False,allow_nan=False)+"\n");f.flush()
                if row["error"]: manifest["errors"].append(row["error"])
            if args.cold_method:
                row=request(questions[0],args.cold_method,1,"fresh_process_first_request")
                row["process_to_first_result_ms"]=(perf_counter()-PROCESS_START)*1000
                emit(row)
            else:
                for m in methods:
                    for text in ("sữa rửa mặt","kem dưỡng","serum"):
                        row=request(dict(question_id="WARMUP",question=text),m,0,"warmup")
                        emit(row)
                        if row["error"]: raise RuntimeError(row["error"])
                for repeat in (1,2,3):
                    schedule=[(q,m) for q in questions for m in methods];rng.shuffle(schedule)
                    for sequence,(q,m) in enumerate(schedule,1):
                        row=request(q,m,repeat,"sequential");row["sequence"]=sequence;emit(row)
                        if sequence%30==0: print(args.arm,repeat,sequence,"/150",flush=True)
                if args.load:
                    batches=[]
                    for repeat in (1,2,3):
                        blocks=[(m,w) for m in methods for w in (1,2,4)];rng.shuffle(blocks)
                        for m,workers in blocks:
                            schedule=questions.copy();rng.shuffle(schedule)
                            t=perf_counter();completed=0;failed=0
                            with ThreadPoolExecutor(max_workers=workers) as executor:
                                futures=[executor.submit(request,q,m,repeat,"batch_load",perf_counter(),workers) for q in schedule]
                                for future in as_completed(futures):
                                    row=future.result();emit(row)
                                    completed+=not bool(row["error"]);failed+=bool(row["error"])
                            elapsed=perf_counter()-t
                            batches.append(dict(method=m,workers=workers,repeat=repeat,requests=len(schedule),
                                                completed=completed,errors=failed,wall_s=elapsed,successful_qps=completed/elapsed))
                            print("load",m,workers,repeat,completed,flush=True)
                    (args.out/"throughput.json").write_text(json.dumps(batches,indent=2)+"\n")
        manifest["status"]="MEASURED" if not manifest["errors"] else "FAILED_REQUESTS"
        manifest["finished_utc"]=datetime.now(timezone.utc).isoformat()
        save()
        return 0 if not manifest["errors"] else 1
    except Exception:
        manifest["status"]="BLOCKED"
        manifest["failure"]=traceback.format_exc()
        save()
        print(manifest["failure"],file=sys.stderr)
        return 2

if __name__=="__main__":
    raise SystemExit(main())

