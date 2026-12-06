"""Recreate official-snapshot tables in temporary files; quarantine historical comparison."""
import contextlib
import csv
import io
import json
import sys
import tempfile
from collections import defaultdict
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path[:0]=[str(HERE.parent/"tools"),str(HERE.parent.parent/"scripts")]
from common import ATLAS,METRICS,RAW,observations,read_csv,read_json,sha
from audit_atlas import verify_tables
import summarize,paper_tables,prepare_atlas
raw=observations()
index={(r["repeat"],r["method"],r["question_id"]):r for r in raw}
grades=defaultdict(dict)
for r in read_csv(ATLAS/"relevance_judgments.csv"):
    grades[r["question_id"]][r["doc_id"]]=int(r["candidate_grade"])
verify_tables(raw,index,grades)
output=io.StringIO()
checks=[]
summarize.ROOT=ATLAS;summarize.CSV_SOURCE=ATLAS/"catalog.csv";paper_tables.ROOT=ATLAS
with tempfile.TemporaryDirectory(prefix="ssrc-revision-tables-") as folder,contextlib.redirect_stdout(output):
    out=Path(folder)/"tables"
    sys.argv=["summarize.py","--run-id","atlas-20261115","--out-dir",str(out)]
    summarize.main()
    sys.argv=["paper_tables.py","--run-id","atlas-20261115","--metrics-dir",str(out),"--output",str(out/"paper_tables.md")]
    paper_tables.main()
    for p in sorted(out.iterdir()):
        original=METRICS/p.name
        byte_equal=sha(p)==sha(original)
        if p.suffix==".csv":
            semantic_equal=read_csv(p)==read_csv(original)
        else:
            semantic_equal=p.read_text(encoding="utf-8").splitlines()==original.read_text(encoding="utf-8").splitlines()
        if not semantic_equal: raise ValueError("Published derived table differs: "+p.name)
        checks.append(dict(file=p.name,byte_equal=byte_equal,semantic_equal=semantic_equal))
    prepare_atlas.ATLAS=Path(folder)/"prepared";prepare_atlas.CATALOG=prepare_atlas.ATLAS/"catalog.csv"
    prepare_atlas.prepare()
    for name in ("catalog.csv","evaluation_questions.csv","relevance_judgments.csv","label_recheck.csv","snapshot_manifest.json","configs/benchmark.json"):
        p=prepare_atlas.ATLAS/name;original=ATLAS/name
        same=(read_csv(p)==read_csv(original)) if p.suffix==".csv" else read_json(p)==read_json(original)
        if not same: raise ValueError("Snapshot preparation differs: "+name)
        checks.append(dict(file="prepared/"+name,byte_equal=sha(p)==sha(original),semantic_equal=same))
report=dict(checks=checks,
            note="Semantic checks distinguish Windows line-ending serialization from changed data; original raw files are hash-verified separately.",
            excluded_artifact=dict(file="matched_historical_comparison.csv",sha256=sha(METRICS/"matched_historical_comparison.csv"),
                status="QUARANTINED_not_used_in_current_results",
                reason="Contains the obsolete historical corpus comparison; no historical CSV values are used in this revision."))
(HERE/"analysis/published_artifact_replay.json").write_text(json.dumps(report,indent=2)+"\n")
(HERE/"analysis/published_artifact_replay.log").write_text(output.getvalue(),encoding="utf-8")
print(json.dumps(dict(replayed_tables=sum(not r["file"].startswith("prepared/") for r in checks),
                      snapshot_inputs=sum(r["file"].startswith("prepared/") for r in checks),
                      semantic_matches=sum(r["semantic_equal"] for r in checks),
                      byte_matches=sum(r["byte_equal"] for r in checks),
                      historical_comparison="quarantined"),indent=2))

