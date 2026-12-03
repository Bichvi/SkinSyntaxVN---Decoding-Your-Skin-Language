"""Merge frozen independent base/extension submissions; compute agreement first."""
import argparse
import json
import sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import read_csv,save_csv,sha
from human_review import agreement,grade,keyed,pair,PAIR_COLS,QUESTION_COLS
from review_sheet import read_review_sheet

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--ngoc",type=Path,action="append",required=True)
    p.add_argument("--vi",type=Path,action="append",required=True)
    p.add_argument("--out",type=Path,required=True)
    args=p.parse_args()
    if {f.resolve() for f in args.ngoc}&{f.resolve() for f in args.vi}:
        raise ValueError("Use distinct independent submission files for the two authors")
    queries=keyed(read_csv(HERE.parent/"evaluation_questions.csv"),lambda r:r["question_id"])
    def collect(files):
        data=[]
        for path in files:
            for _,r in read_review_sheet(path):
                if r["question_id"] not in queries: raise ValueError("Unknown query")
                text=r.get("question",r.get("Câu hỏi"))
                if text is not None and text!=queries[r["question_id"]]["question"]: raise ValueError("Edited query")
                data.append(r)
        return {k:(grade(r["grade"],optional=True),r.get("notes","")) for k,r in keyed(data,pair).items()}
    a,b=collect(args.ngoc),collect(args.vi)
    if set(a)!=set(b): raise ValueError("Independent files have different pair universes")
    result=agreement([(a[k][0],b[k][0]) for k in sorted(a)])
    result.update(expected_pairs=len(a),missing_ngoc=sum(v[0] is None for v in a.values()),
                  missing_vi=sum(v[0] is None for v in b.values()),
                  timing="Computed from frozen independent submissions before constructing adjudication template",
                  weighting="linear; agreement weights 1-abs(i-j)/2")
    result["ranking_scope"]=agreement([(a[k][0],b[k][0]) for k in sorted(a) if int(k[0][1:])<46])
    result["abstention_scope"]=agreement([(a[k][0],b[k][0]) for k in sorted(a) if int(k[0][1:])>=46])
    args.out.mkdir(parents=True,exist_ok=False)
    (args.out/"agreement.json").write_text(json.dumps(result,indent=2)+"\n")
    provenance=dict(ngoc={str(f):sha(f) for f in args.ngoc},vi={str(f):sha(f) for f in args.vi})
    (args.out/"independent_submissions.json").write_text(json.dumps(provenance,indent=2)+"\n")
    decisions=[dict(question_id=q,sku=s,ngoc_grade=a[q,s][0],vi_grade=b[q,s][0],
                    ngoc_notes=a[q,s][1],vi_notes=b[q,s][1],
                    adjudicated_grade=a[q,s][0] if a[q,s][0]==b[q,s][0] else None,decision_reason="")
               for q,s in sorted(a)]
    save_csv(args.out/"pairs_for_adjudication.csv",PAIR_COLS,decisions)
    dispositions=[dict(question_id=q,question=r["question"],answerability="",coverage="",cluster_id="",
                       scope_note="",ngoc_confirmed="",vi_confirmed="") for q,r in queries.items()]
    save_csv(args.out/"question_review.csv",QUESTION_COLS,dispositions)
    print(f"Frozen pairs: {len(a)}; actual paired grades: {result['n_paired']}; kappa: {result['linear_weighted_kappa']}")
if __name__=="__main__": main()

