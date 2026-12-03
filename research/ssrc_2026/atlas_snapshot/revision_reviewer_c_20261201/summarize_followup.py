"""Summarize measured follow-ups; never scores human quality or rewrites baseline."""
import csv
import json
import random
import statistics
import sys
from collections import defaultdict
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE))
from audit_revision import percentile
from common import read_csv,read_json,observations
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
METHODS=("E1","E2","E3_once")
OUT=HERE/"analysis"
FIG=HERE/"figures"

def write(name,rows,fields=None):
    with (OUT/name).open("w",encoding="utf-8-sig",newline="") as f:
        w=csv.DictWriter(f,fieldnames=fields or list(rows[0]));w.writeheader();w.writerows(rows)

def load(name):
    path=HERE/"runs"/name
    if not (path/"manifest.json").exists(): return None
    m=read_json(path/"manifest.json")
    if m["status"]!="MEASURED": return None
    with (path/"observations.jsonl").open(encoding="utf-8") as f: rows=[json.loads(x) for x in f]
    assert not any(r["error"] for r in rows)
    return m,rows

def estimate(vals):
    return {"mean_ms":statistics.mean(vals),"p50_ms":percentile(vals,.5),"p95_ms":percentile(vals,.95)}

def main():
    full=load("full_once")
    if full is None: raise SystemExit("Full run is not MEASURED")
    manifest,allrows=full
    raw=[r for r in allrows if r["phase"]=="sequential"]
    assert len(raw)==450
    qids=sorted({r["question_id"] for r in raw})
    groups=defaultdict(list)
    keyed={}
    for r in raw:
        groups[r["method"],r["question_id"]].append(r["latency_ms"])
        keyed[r["method"],r["question_id"],r["repeat"]]=r
        assert r["score_calls"]==([20] if r["method"]=="E3_once" else [])
    assert len(groups)==150 and all(len(v)==3 for v in groups.values())
    points={m:estimate([r["latency_ms"] for r in raw if r["method"]==m]) for m in METHODS}
    rng=random.Random(20261201);samples={m:defaultdict(list) for m in METHODS}
    deltas=defaultdict(list)
    for _ in range(5000):
        draw=rng.choices(qids,k=50)
        ss={m:estimate([v for q in draw for v in groups[m,q]]) for m in METHODS}
        for m in METHODS:
            for metric,v in ss[m].items(): samples[m][metric].append(v)
        for a,b in (("E2","E1"),("E3_once","E2")): deltas[a+"-"+b].append(ss[a]["mean_ms"]-ss[b]["mean_ms"])
    intervals=[]
    for m in METHODS:
        for k,v in points[m].items():
            intervals.append(dict(method_or_pair=m,metric=k,estimate=v,
                ci95_low=percentile(samples[m][k],.025),ci95_high=percentile(samples[m][k],.975),
                n_queries=50,n_calls=150,bootstrap_seed=20261201,resamples=5000,status="MEASURED_same_session_full_retrieval"))
    for pair,vals in deltas.items():
        a,b=pair.split("-")
        intervals.append(dict(method_or_pair=pair,metric="paired_mean_difference_ms",
            estimate=points[a]["mean_ms"]-points[b]["mean_ms"],
            ci95_low=percentile(vals,.025),ci95_high=percentile(vals,.975),
            n_queries=50,n_calls=300,bootstrap_seed=20261201,resamples=5000,status="MEASURED_same_session_full_retrieval"))
    write("full_once_latency_ci.csv",intervals)
    write("full_once_query_latency.csv",[
        dict(method=m,question_id=q,repeat_1_ms=groups[m,q][0],repeat_2_ms=groups[m,q][1],repeat_3_ms=groups[m,q][2],query_mean_ms=statistics.mean(groups[m,q]))
        for m in METHODS for q in qids])
    old={(r["method"],r["question_id"]):r for r in observations() if r["repeat"]==1}
    oldpool=defaultdict(set)
    for (m,q),r in old.items(): oldpool[q].update(d["doc_id"] for d in r["ranking"])
    comparisons=[]
    for m in METHODS:
        for q in qids:
            base=old["E3" if m=="E3_once" else m,q]
            row=keyed[m,q,1]
            ids=[d["doc_id"] for d in row["ranking"]]
            original=[d["doc_id"] for d in base["ranking"]]
            repeat_ids=[[d["doc_id"] for d in keyed[m,q,r]["ranking"]] for r in (1,2,3)]
            a={d["doc_id"]:d.get("rerank_score") for d in base["ranking"]}
            b={d["doc_id"]:d.get("rerank_score") for d in row["ranking"]}
            differences=[abs(a[d]-b[d]) for d in a.keys()&b.keys() if a[d] is not None and b[d] is not None]
            comparisons.append(dict(method=m,question_id=q,stable_repeats=repeat_ids[0]==repeat_ids[1]==repeat_ids[2],
                same_order_as_historical=ids==original,same_set_as_historical=set(ids)==set(original),
                common_top10=len(set(ids)&set(original)),outside_original_pool=len(set(ids)-oldpool[q]),
                max_common_logit_difference=max(differences,default=None),
                candidate_order_same_as_historical=row["candidate_ids"]==base["candidate_ids"]))
    write("full_once_historical_ranking_comparison.csv",comparisons)
    candmatches=sum(keyed["E2",q,r]["candidate_ids"]==keyed["E3_once",q,r]["candidate_ids"] for q in qids for r in (1,2,3))
    new_pairs={(q,d["doc_id"]) for m in METHODS for q in qids
               for d in keyed[m,q,1]["ranking"] if d["doc_id"] not in oldpool[q]}
    write("new_primary_unjudged_pool_pairs.csv",[
        dict(question_id=q,sku=d.removeprefix("product_"),grade="",status="requires_independent_supplemental_review")
        for q,d in sorted(new_pairs)],fields=("question_id","sku","grade","status"))
    summary=dict(points=points,model_load_s=manifest["model_load_s"],index_build_s=manifest["index_build_s"],
        observations=450,warmups=len(allrows)-450,score_once_confirmed=150,e2_e3_candidate_order_matches=candmatches,
        stable_query_method_orders=sum(r["stable_repeats"] for r in comparisons),
        identical_historical_orders={m:sum(r["same_order_as_historical"] for r in comparisons if r["method"]==m) for m in METHODS},
        outside_original_pool_method_slots=sum(r["outside_original_pool"] for r in comparisons),
        distinct_new_query_sku_pairs=len(new_pairs),
        inference="same-session timings are descriptive; historical session has different software/OS and original double scoring")
    (OUT/"full_once_summary.json").write_text(json.dumps(summary,indent=2)+"\n")
    lines=[]
    for m in METHODS:
        interval=next(r for r in intervals if r["method_or_pair"]==m and r["metric"]=="mean_ms")
        fmt=lambda value: f"{value:.0f}" if abs(value)>=1000 else f"{value:.2f}"
        lines.append(f'{m.replace("_", "-")} & {fmt(points[m]["mean_ms"])} [{fmt(interval["ci95_low"])}, {fmt(interval["ci95_high"])}] & {fmt(points[m]["p50_ms"])} & {fmt(points[m]["p95_ms"])} '+r"\\")
    (HERE/"new_latency_rows.tex").write_text("\n".join(lines)+"\n")
    (HERE/"new_latency_table.tex").write_text(
        r"\begin{tabular}{lrrr}\toprule"+"\n"+
        r"Method & Mean [95\% query CI] & Median & P95\\\midrule"+"\n"+
        "\n".join(lines)+"\n"+r"\bottomrule\end{tabular}"+"\n")
    plt.rcParams.update({"font.size":9,"pdf.fonttype":42,"font.family":"DejaVu Sans"})
    fig,ax=plt.subplots(figsize=(6.6,2.45),layout="constrained")
    for m,c in zip(METHODS,("#28618c","#b77b20","#a54c50")):
        vals=sorted(r["latency_ms"] for r in raw if r["method"]==m)
        ax.step(vals,[(i+1)/len(vals) for i in range(len(vals))],where="post",label=m.replace("_","-"),color=c)
    ax.set(xscale="log",xlabel="Same-session full retrieval latency (ms, logarithmic scale)",
           ylabel="Cumulative fraction",ylim=(0,1.02));ax.legend(loc="lower right");ax.grid(alpha=.2)
    fig.savefig(FIG/"same_session_latency.pdf");fig.savefig(FIG/"same_session_latency.png",dpi=180);plt.close(fig)
    sensitivity=[]
    sensitive_details=[]
    for arm in ("no_test","has_full_inci","no_test_has_full_inci"):
        run=load(arm)
        if run is None: continue
        meta,rows=run
        armkey={(r["method"],r["question_id"]):r for r in rows if r["phase"]=="sensitivity"}
        assert len(armkey)==150
        for m in METHODS:
            detail=[]
            for q in qids:
                a=[d["doc_id"] for d in keyed[m,q,1]["ranking"]]
                b=[d["doc_id"] for d in armkey[m,q]["ranking"]]
                detail.append(dict(arm=arm,method=m,question_id=q,corpus_size=meta["documents"],
                    same_order=a==b,overlap_top10=len(set(a)&set(b))/10,
                    new_outside_original_pool=len(set(b)-oldpool[q])))
            sensitive_details.extend(detail)
            sensitivity.append(dict(arm=arm,method=m,corpus_size=meta["documents"],n_queries=50,
                changed_orders=sum(not r["same_order"] for r in detail),
                mean_top10_overlap=statistics.mean(r["overlap_top10"] for r in detail),
                new_outside_original_pool_pairs=sum(r["new_outside_original_pool"] for r in detail),
                repetitions=1,status="MEASURED_full_retrieval_ranking_only_no_human_quality"))
    if sensitivity:
        write("full_sensitivity_summary.csv",sensitivity);write("full_sensitivity_by_query.csv",sensitive_details)
    run=load("load_full")
    if run is not None:
        meta,rows=run
        through=read_json(HERE/"runs/load_full/throughput.json")
        results=[]
        control={(r["method"],r["question_id"]):r for r in rows if r["phase"]=="batch_load" and r["workers"]==1}
        for batch in through:
            selected=[r for r in rows if r["phase"]=="batch_load" and r["method"]==batch["method"] and r["workers"]==batch["workers"]]
            assert len(selected)==50
            same=sum([d["doc_id"] for d in r["ranking"]]==[d["doc_id"] for d in control[r["method"],r["question_id"]]["ranking"]] for r in selected)
            results.append(dict(batch,same_top10_order_as_worker1=same,
                                service_p50_ms=percentile([r["service_ms"] for r in selected],.5),
                                service_p95_ms=percentile([r["service_ms"] for r in selected],.95),
                                response_p50_ms=percentile([r["response_ms"] for r in selected],.5),
                                response_p95_ms=percentile([r["response_ms"] for r in selected],.95),
                                n_batches=1,scope="finite_50_query_batch_not_production_capacity"))
        write("load_throughput.csv",results)
    cold=[]
    for m in METHODS:
        run=load("cold_"+m)
        if run is None: continue
        meta,rows=run;assert len(rows)==1
        r=rows[0]
        cold.append(dict(method=m,query=r["question_id"],n=1,model_load_s=meta["model_load_s"],
                         index_build_s=meta["index_build_s"],first_query_ms=r["latency_ms"],
                         process_to_first_result_ms=r["process_to_first_result_ms"],
                         scope="fresh_process_OS_caches_not_flushed"))
    if cold: write("cold_start.csv",cold)
    print(json.dumps(summary,indent=2))
    print("Sensitivity arms measured:",len(sensitivity)//3,"Cold methods:",len(cold),"Load:",load("load_full") is not None)

if __name__=="__main__": main()

