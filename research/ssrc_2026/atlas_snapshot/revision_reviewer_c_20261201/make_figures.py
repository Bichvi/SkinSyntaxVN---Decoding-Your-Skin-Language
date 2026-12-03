"""Build descriptive figures and summaries; no relevance judgments are generated."""
import csv
import json
import sys
from collections import defaultdict
from pathlib import Path
from statistics import mean
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import read_csv, read_json, sha, observations
OUT=HERE/"analysis"
FIG=HERE/"figures"
FIG.mkdir(exist_ok=True)
pool=read_csv(OUT/"pool_depth_and_leave_one_system_out.csv")
summary=[]
for depth in (1,5,10):
    rows=[r for r in pool if int(r["depth"])==depth]
    summary.append(dict(depth=depth,union_pairs=sum(int(r["union_pairs"]) for r in rows if r["method"]=="E1"),
                        **{m+"_unique_pairs":sum(int(r["unique_contribution"]) for r in rows if r["method"]==m) for m in ("E1","E2","E3")}))
(OUT/"pool_summary.json").write_text(json.dumps(summary,indent=2)+"\n")
lexical=read_csv(OUT/"lexical_sensitivity_rankings.csv")
lookup=defaultdict(list)
for r in lexical:
    lookup[r["arm"],r["question_id"]].append(r["doc_id"])
changes=[]
for arm in ("no_test","has_full_inci","no_test_has_full_inci"):
    overlaps=[]
    for q in sorted(q for a,q in lookup if a=="full"):
        a,b=lookup["full",q][:10],lookup[arm,q][:10]
        overlaps.append(len(set(a)&set(b))/10)
    changes.append(dict(arm=arm,queries=50,mean_top10_overlap=mean(overlaps),
                        changed_top10_queries=sum(lookup["full",q][:10]!=lookup[arm,q][:10] for a,q in lookup if a=="full"),
                        scope="lexical_component_only"))
(OUT/"lexical_sensitivity_summary.json").write_text(json.dumps(changes,indent=2)+"\n")
exposure=read_csv(OUT/"sensitivity_rank_exposure.csv")
exposure_summary=[]
for arm in ("no_test","has_full_inci","no_test_has_full_inci"):
    for m in ("E1","E2","E3"):
        rows=[r for r in exposure if r["arm"]==arm and r["method"]==m and r["k"]=="5"]
        exposure_summary.append(dict(arm=arm,method=m,removed_slots=sum(int(r["removed_slots"]) for r in rows),total_slots=250,
                                     affected_queries=sum(int(r["removed_slots"])>0 for r in rows)))
(OUT/"exposure_summary.json").write_text(json.dumps(exposure_summary,indent=2)+"\n")
plt.rcParams.update({"font.family":"DejaVu Sans","font.size":9,"pdf.fonttype":42,"ps.fonttype":42})
fig,ax=plt.subplots(figsize=(6.6,2.45),layout="constrained")
for m,c in zip(("E1","E2","E3"),("#28618c","#b77b20","#a54c50")):
    vals=sorted(r["latency_ms"] for r in observations() if r["method"]==m)
    ax.step(vals,[(i+1)/len(vals) for i in range(len(vals))],where="post",label=m,color=c)
ax.set(xscale="log",xlabel="Historical retrieval latency (ms, logarithmic scale)",ylabel="Cumulative fraction",ylim=(0,1.02))
ax.grid(alpha=.2);ax.legend(loc="lower right")
fig.savefig(FIG/"historical_latency.pdf");fig.savefig(FIG/"historical_latency.png",dpi=180);plt.close(fig)
fig,axs=plt.subplots(1,2,figsize=(6.6,2.55),layout="constrained")
axs[0].bar([str(r["depth"]) for r in summary],[r["union_pairs"] for r in summary],color="#28618c")
axs[0].set(xlabel="Pooling depth per method",ylabel="Distinct query-SKU pairs")
last=summary[-1]
axs[1].bar(["E1","E2","E3"],[last[m+"_unique_pairs"] for m in ("E1","E2","E3")],color=["#28618c","#b77b20","#a54c50"])
axs[1].set(xlabel="Method omitted from depth-10 pool",ylabel="Pairs lost from pool")
for ax in axs: ax.spines[["top","right"]].set_visible(False);ax.grid(axis="y",alpha=.15)
fig.savefig(FIG/"pool_coverage.pdf");fig.savefig(FIG/"pool_coverage.png",dpi=180);plt.close(fig)
replay=HERE.parent/"results/followup/atlas-20261115-e3-once-replay-v1"
manifest=read_json(replay/"manifest.json")
base=HERE.parent/"results/raw/atlas-20261115"
assert all(sha(base/name)==h for name,h in manifest["input_raw_sha256"].items())
old={(r["question_id"],r["repeat"]):r for r in observations() if r["method"]=="E3"}
with (replay/"observations.jsonl").open(encoding="utf-8") as f: replay_rows=[json.loads(l) for l in f]
details=[]
for r in replay_rows:
    baseline=old[r["question_id"],r["repeat"]]
    # Inspect exact schema without assuming shared replay score semantics.
    current=r.get("ranking",r.get("reranked",[]))
    details.append(dict(question_id=r["question_id"],repeat=r["repeat"],
                        same_order=[d["doc_id"] for d in current]==[d["doc_id"] for d in baseline["ranking"]]))
(OUT/"replay_reaudit.json").write_text(json.dumps(dict(observations=len(replay_rows),
    same_order=sum(r["same_order"] for r in details),schema_keys=list(replay_rows[0]),
    raw_sha256=sha(replay/"observations.jsonl"),scope="fixed_candidate_rerank_only; never primary latency"),indent=2)+"\n")
print(json.dumps(dict(pool=summary,lexical=changes,exposure=exposure_summary),indent=2))

