"""Final local verification; writes checks and logs, never study grades or raw data."""
import csv
import hashlib
import json
import math
import re
import subprocess
import sys
from pathlib import Path
from pypdf import PdfReader
HERE=Path(__file__).resolve().parent
ATLAS=HERE.parent
REPO=ATLAS.parents[2]
sys.path.insert(0,str(ATLAS/"tools"))
from common import read_json,read_csv,sha
from review_sheet import read_review_sheet
QA=HERE/"qa"
checks=[]
def check(name,ok,detail=""):
    checks.append(dict(check=name,pass_=bool(ok),detail=detail))
    if not ok: raise AssertionError(name+": "+detail)
expected=read_json(ATLAS/"audit/audit_evidence.json")
for name,h in expected["raw_sha256"].items():
    check("frozen_raw_"+name,sha(ATLAS/"results/raw/atlas-20261115"/name)==h)
check("official_export",sha(ATLAS.parent/"atlas_san_pham.json")==expected["source_export_sha256"])
check("official_catalog",sha(ATLAS/"catalog.csv")==expected["catalog_sha256"])
baseline=read_json(ATLAS/"results/raw/atlas-20261115/manifest.json")
for name,h in baseline["hashes"].items(): check("frozen_source_"+name,sha(REPO/name)==h)
original=REPO/"research/SSRC2026_Ngoc_Vi_Retrieval_Evaluation (1).pdf"
check("original_English_PDF_unchanged",sha(original)=="e37e6d0432d881e743c4e927d78c44ecb617490ec82461732ec8001716ae5c3b")
catalog={"product_"+r["ma_san_pham"] for r in read_csv(ATLAS/"catalog.csv")}
run_counts={}
total=warm=measured=0
for run in ("full_once","no_test","has_full_inci","no_test_has_full_inci","load_full","cold_E1","cold_E2","cold_E3_once"):
    folder=HERE/"runs"/run
    meta=read_json(folder/"manifest.json")
    check(run+"_measured",meta["status"]=="MEASURED")
    with (folder/"observations.jsonl").open(encoding="utf-8") as f: rows=[json.loads(line) for line in f]
    check(run+"_no_errors",not any(r["error"] for r in rows))
    script=HERE/("supplementary_once.py" if meta.get("mode") else "benchmark_full_once.py")
    check(run+"_source_sha",sha(script)==meta["script_sha256"])
    excluded=set(meta.get("excluded_documents",[]))
    for r in rows:
        ids=[d["doc_id"] for d in r["ranking"]]
        check_ids=(len(ids)==len(set(ids))==10 and len(r["candidate_ids"])==20
                   and set(ids)<=set(r["candidate_ids"])<=catalog-excluded)
        if not check_ids: raise AssertionError("Invalid/excluded ranking "+run)
        if r["score_calls"]!=([20] if r["method"]=="E3_once" else []): raise AssertionError("Redundant/missing scoring "+run)
        for d in r["ranking"]:
            for field in ("distance","bm25_score","rrf_score","rerank_score"):
                if d.get(field) is not None and not math.isfinite(d[field]): raise AssertionError("Nonfinite score")
    warmups=sum(r["phase"]=="warmup" for r in rows)
    total+=len(rows);warm+=warmups;measured+=len(rows)-warmups
    run_counts[run]=dict(raw=len(rows),warmups=warmups,measured=len(rows)-warmups,errors=0)
check("new_run_counts",(total,warm,measured)==(1398,45,1353),str((total,warm,measured)))
for who in ("Ngoc","Vi"):
    rows=read_review_sheet(ATLAS/"annotation"/f"Phieu_{who}_Day_Du.xlsx")
    check(who+"_ungraded",len(rows)==728 and not any(r["grade"] for _,r in rows))
    extra=read_csv(HERE/"human_supplement"/f"Supplement_{who}.csv")
    check(who+"_supplement_ungraded",len(extra)==6 and not any(r["grade"] for r in extra))
for folder in ("human_intake","human_intake_extended"):
    a=read_json(HERE/folder/"agreement.json")
    check(folder+"_no_fake_kappa",a["n_paired"]==0 and a["linear_weighted_kappa"] is None)
pdf=PdfReader(HERE/"SSRC_REVISED_ENGLISH.pdf")
text="\n".join(p.extract_text() for p in pdf.pages)
check("four_English_pages",len(pdf.pages)==4)
check("no_blank_PDF_pages",all(len(p.extract_text())>1000 for p in pdf.pages))
check("no_unknown_references","??" not in text)
tex=(HERE/"SSRC_REVISED_ENGLISH.tex").read_text(encoding="utf-8")
check("exact_title",r"\title{Evaluating the Trade-off Between Retrieval Quality and Latency in Vietnamese Skincare Product Search}" in tex)
check("authorship_and_emails",all(v in tex for v in ("Lâm Nguyễn Mỹ Ngọc","Vũ Bích Vi","lamngoc562004@gmail.com","vubi8266@gmail.com")))
check("acknowledgment_preserved","The authors thank the Faculty of Information Technology, Industrial University of Ho Chi Minh City, for its support of undergraduate research." in tex)
cited=set(k for block in re.findall(r"\\cite\{([^}]+)\}",tex) for k in block.split(","))
bib=set(re.findall(r"\\bibitem\{([^}]+)\}",tex))
check("all_twelve_references_cited",cited==bib and len(bib)==12)
log=(HERE/"SSRC_REVISED_ENGLISH.log").read_text(encoding="utf-8",errors="replace")
check("no_overfull_boxes","Overfull" not in log)
check("no_missing_glyphs","Missing character" not in log)
trunc=read_json(HERE/"analysis/tokenizer_truncation.json")
check("actual_preprocessor_reconstruction",trunc["exact_preprocessor_matches"]==1000 and trunc["pairs_over_limit"]==1000 and trunc["pairs_with_full_inci_marker_truncated"]==963)
artifact_replay=read_json(HERE/"analysis/published_artifact_replay.json")
check("published_tables_and_snapshot_inputs_reproduced",len(artifact_replay["checks"])==16 and all(r["byte_equal"] and r["semantic_equal"] for r in artifact_replay["checks"]))
for scope,path,pattern in (
    ("baseline_workflow",ATLAS/"tools","test_*.py"),
    ("revision_workflow",HERE,"test_revision.py")):
    r=subprocess.run([sys.executable,"-X","utf8","-m","unittest","discover","-s",str(path),"-p",pattern,"-v"],
                     cwd=REPO,capture_output=True,text=True,encoding="utf-8",errors="replace")
    (QA/(scope+"_tests.log")).write_text(r.stdout+r.stderr,encoding="utf-8")
    check(scope+"_tests",r.returncode==0)
cmd=[sys.executable,"-X","utf8",str(HERE/"score_reviewed_run.py"),
     "--run",str(HERE/"runs/full_once"),"--phase","sequential",
     "--ngoc",str(ATLAS/"annotation/Phieu_Ngoc_Day_Du.xlsx"),"--ngoc",str(HERE/"human_supplement/Supplement_Ngoc.csv"),
     "--vi",str(ATLAS/"annotation/Phieu_Vi_Day_Du.xlsx"),"--vi",str(HERE/"human_supplement/Supplement_Vi.csv"),
     "--decisions",str(HERE/"human_intake_extended/pairs_for_adjudication.csv"),
     "--questions",str(HERE/"human_intake_extended/question_review.csv"),
     "--out",str(HERE/"SHOULD_NOT_EXIST_UNGRADED_METRICS")]
r=subprocess.run(cmd,cwd=REPO,capture_output=True,text=True,encoding="utf-8",errors="replace")
(QA/"expected_ungraded_refusal.log").write_text(r.stdout+r.stderr,encoding="utf-8")
check("blank_reviews_cannot_create_metrics",r.returncode!=0 and not (HERE/"SHOULD_NOT_EXIST_UNGRADED_METRICS").exists()
      and "Both authors must confirm" in r.stderr)
r=subprocess.run(["git","diff","--check","--","research/ssrc_2026/atlas_snapshot/revision_reviewer_c_20261201"],
                 cwd=REPO,capture_output=True,text=True)
check("scoped_git_diff_check",r.returncode==0)
commit=subprocess.run(["git","rev-parse","HEAD"],cwd=REPO,capture_output=True,text=True).stdout.strip()
check("repository_HEAD_unchanged",commit=="f81acd7718f44b235f3784fd75afe89b4a544294")
(QA/"FINAL_VERIFICATION.json").write_text(json.dumps(dict(checks=checks,run_counts=run_counts,
    checks_passed=len(checks),old_baseline_observations=450,new_measurements=measured,new_warmups=warm,
    human_grade_pairs=0,human_verified=False,submission_ready=False,
    limitations=["verbatim review unavailable","English TeX reconstructed from PDF","human judgments absent",
                 "HTTP/LLM and sustained production load not measured","OS caches not flushed"]),indent=2)+"\n")
print(json.dumps(dict(checks_passed=len(checks),new_measurements=measured,warmups=warm,errors=0,tests=13,
                     pdf_pages=len(pdf.pages),human_grades=0,submission_ready=False),indent=2))

