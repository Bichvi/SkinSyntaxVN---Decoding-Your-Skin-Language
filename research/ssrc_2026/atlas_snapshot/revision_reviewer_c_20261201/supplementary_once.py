"""Supplementary cold-free sensitivity and finite-batch load experiments.
Starts a fresh process/index; does not call HTTP, Atlas, or any generation service.
"""
import argparse
import contextvars
import json
import os
import random
import sys
import traceback
from concurrent.futures import ThreadPoolExecutor,as_completed
from datetime import datetime,timezone
from importlib.metadata import version
from pathlib import Path
from time import perf_counter
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE))
import benchmark_full_once as harness
from common import read_json,read_csv,sha
from rerank_once import ScoreOnce

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--mode",choices=("sensitivity","load"),required=True)
    p.add_argument("--arm",choices=("full","no_test","has_full_inci","no_test_has_full_inci"),required=True)
    p.add_argument("--out",type=Path,required=True)
    p.add_argument("--cache",type=Path,required=True)
    args=p.parse_args()
    args.out.mkdir(parents=True,exist_ok=False)
    m=dict(status="STARTED",mode=args.mode,arm=args.arm,seed=20261201,
           started_utc=datetime.now(timezone.utc).isoformat(),script_sha256=sha(Path(__file__)),
           harness_sha256=sha(Path(harness.__file__)),scope="offline_full_retrieval_not_HTTP_or_LLM",
           warmups_per_method=3,sensitivity_repetitions=1,load_repetitions=1,
           load_design="finite closed batch, 50 requests, 1/2/4 workers; shared models and index",
           command=sys.argv,errors=[])
    def save():
        (args.out/"manifest.json").write_text(json.dumps(m,ensure_ascii=False,indent=2)+"\n",encoding="utf-8")
    save()
    try:
        if os.environ.get("PYTHONHASHSEED")!="20261201": raise ValueError("Set PYTHONHASHSEED=20261201 before startup")
        frozen=read_json(harness.ATLAS/"results/raw/atlas-20261115/manifest.json")
        for path,digest in frozen["hashes"].items():
            if sha(harness.REPO/path)!=digest: raise ValueError("Frozen input drift: "+path)
        b=harness.benchmark
        b.CONFIG=frozen["config"].copy()
        b.CSV_SOURCE=harness.ATLAS/"catalog.csv"
        os.environ.update(SENTENCE_TRANSFORMERS_HOME=str(args.cache.resolve()),HF_HUB_OFFLINE="1",TRANSFORMERS_OFFLINE="1")
        import torch,numpy as np
        torch.set_num_threads(4);torch.set_num_interop_threads(1);torch.manual_seed(20261201)
        np.random.seed(20261201);random.seed(20261201);rng=random.Random(20261201)
        docs,_=b.corpus()
        raw=read_json(harness.STUDY/"atlas_san_pham.json")
        flagged={"product_"+r["ma_san_pham"]["$numberLong"] for r in raw if r.get("test_dataset")}
        missing={"product_"+r["ma_san_pham"] for r in read_csv(harness.ATLAS/"catalog.csv") if not r["thanh_phan_day_du"].strip()}
        excluded=(flagged if args.arm in {"no_test","no_test_has_full_inci"} else set()) | (missing if args.arm in {"has_full_inci","no_test_has_full_inci"} else set())
        docs=[d for d in docs if d["id"] not in excluded]
        m.update(config=b.CONFIG,documents=len(docs),excluded_documents=sorted(excluded),
                 input_hashes={str(p.relative_to(harness.REPO)):sha(p) for p in (
                     b.CSV_SOURCE,harness.STUDY/"atlas_san_pham.json",harness.ATLAS/"evaluation_questions.csv")},
                 packages={k:version(k) for k in ("torch","sentence-transformers","chromadb","transformers","numpy")})
        t=perf_counter();emb,ce,_,_=b.offline_models();m["model_load_s"]=perf_counter()-t
        t=perf_counter();engine=b.Retrieval(docs,emb,ce);m["index_build_s"]=perf_counter()-t
        engine.reranker=ScoreOnce(harness.PerRequestTrace(ce))
        questions=read_csv(harness.ATLAS/"evaluation_questions.csv")
        methods=("E1","E2","E3_once")
        def request(q,method,phase,workers=1,queued=None):
            start=perf_counter();trace=[];token=harness.CALLS.set(trace);stages={}
            row=dict(question_id=q["question_id"],method=method,phase=phase,workers=workers,repeat=1,error=None)
            try:
                ranks,ids=engine.search(q["question"],"E3" if method=="E3_once" else method,stages)
                if method=="E3_once" and trace!=[20]: raise ValueError("One 20-pair score call required")
                row.update(ranking=ranks,candidate_ids=ids,score_calls=trace)
            except Exception as exc:
                row.update(error=f"{type(exc).__name__}: {exc}",ranking=[],candidate_ids=[],score_calls=trace)
            finally: harness.CALLS.reset(token)
            elapsed=perf_counter()-start
            row.update(latency_ms=elapsed*1000,service_ms=elapsed*1000,
                       response_ms=(perf_counter()-(queued if queued is not None else start))*1000,**stages)
            return row
        save()
        with (args.out/"observations.jsonl").open("x",encoding="utf-8") as f:
            def emit(row):
                f.write(json.dumps(row,ensure_ascii=False,allow_nan=False)+"\n");f.flush()
                if row["error"]: m["errors"].append(row["error"])
            for method in methods:
                for text in ("sữa rửa mặt","kem dưỡng","serum"):
                    row=request(dict(question_id="WARMUP",question=text),method,"warmup")
                    emit(row)
                    if row["error"]: raise RuntimeError(row["error"])
            if args.mode=="sensitivity":
                schedule=[(q,method) for q in questions for method in methods];rng.shuffle(schedule)
                for i,(q,method) in enumerate(schedule,1):
                    emit(request(q,method,"sensitivity"))
                    if i%30==0: print(args.arm,i,"/150",flush=True)
            else:
                blocks=[(method,w) for method in methods for w in (1,2,4)];rng.shuffle(blocks)
                batches=[]
                for method,w in blocks:
                    schedule=questions.copy();rng.shuffle(schedule);start=perf_counter();n_ok=0;n_fail=0
                    with ThreadPoolExecutor(max_workers=w) as executor:
                        futures=[executor.submit(request,q,method,"batch_load",w,perf_counter()) for q in schedule]
                        for future in as_completed(futures):
                            row=future.result();emit(row);n_ok+=not bool(row["error"]);n_fail+=bool(row["error"])
                    wall=perf_counter()-start
                    batches.append(dict(method=method,workers=w,requests=50,completed=n_ok,errors=n_fail,
                                        wall_s=wall,successful_qps=n_ok/wall))
                    (args.out/"throughput.json").write_text(json.dumps(batches,indent=2)+"\n")
                    print("load",method,w,n_ok,"/50",flush=True)
        m["status"]="MEASURED" if not m["errors"] else "FAILED_REQUESTS"
        m["finished_utc"]=datetime.now(timezone.utc).isoformat();save()
        return 0 if not m["errors"] else 1
    except Exception:
        m.update(status="BLOCKED",failure=traceback.format_exc());save()
        print(m["failure"],file=sys.stderr);return 2

if __name__=="__main__":
    raise SystemExit(main())

