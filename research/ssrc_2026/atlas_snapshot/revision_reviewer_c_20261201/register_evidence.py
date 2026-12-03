"""Prepare claim evidence and a derived experiment report from recorded outputs."""
import csv
import json
import subprocess
import sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import read_json,read_csv,sha
ATLAS=HERE.parent
REPO=ATLAS.parents[2]
rows=[
 ("E01","Official source export",ATLAS.parent/"atlas_san_pham.json","2,853 Atlas SKU; immutable export"),
 ("E02","Normalized corpus",ATLAS/"catalog.csv","one SKU per document; no historical CSV substitution"),
 ("E03","Frozen query set",ATLAS/"evaluation_questions.csv","50 query IDs and text"),
 ("E04","Historical raw observations",ATLAS/"results/raw/atlas-20261115/observations.jsonl","450 observations; original double-score E3"),
 ("E05","Historical manifest",ATLAS/"results/raw/atlas-20261115/manifest.json","seed, pins, package versions, warm-up and timing scope"),
 ("E06","Catalog candidate labels",ATLAS/"relevance_judgments.csv","30 proposed positives on 26 queries; not human ground truth"),
 ("E07","Independent Ngoc full form",ATLAS/"annotation/Phieu_Ngoc_Day_Du.xlsx","728 blank grades; original order unchanged"),
 ("E08","Independent Vi full form",ATLAS/"annotation/Phieu_Vi_Day_Du.xlsx","728 blank grades; different order"),
 ("E09","Source English PDF",REPO/"research/SSRC2026_Ngoc_Vi_Retrieval_Evaluation (1).pdf","four English pages; title/authors/emails/acknowledgment"),
 ("E10","Primary new raw observations",HERE/"runs/full_once/observations.jsonl","450 measured calls plus nine warm-ups; CE once on 20"),
 ("E11","Primary new manifest",HERE/"runs/full_once/manifest.json","Windows run, pinned models, fixed hyperparameters"),
 ("E12","Timing confidence intervals",HERE/"analysis/full_once_latency_ci.csv","50 query blocks; 5,000 draws, seed 20261201"),
 ("E13","Human agreement intake",HERE/"human_intake/agreement.json","0 paired human grades; null kappa"),
 ("E14","Dataset/lexical audit",HERE/"analysis/audit_summary.json","four lexical corpora; 499 score matches"),
 ("E15","Pool composition",HERE/"analysis/pool_summary.json","105/443/728 pairs; counts not relevance"),
 ("E16","Replay re-audit",HERE/"analysis/replay_reaudit.json","150 original orders preserved; component only"),
 ("E17","Cross-encoder preprocessing audit",HERE/"analysis/tokenizer_truncation.json","1000 actual preprocessing matches; 512-token limit; INCI field omitted in audited spans"),
 ("E18","Full retrieval exclusion sensitivity",HERE/"analysis/full_sensitivity_summary.csv","three corpus arms, 50 queries per method, one pass"),
 ("E19","Finite-batch load results",HERE/"analysis/load_throughput.csv","450 calls; one batch per method/worker setting; service and queue time separate"),
 ("E20","Fresh-process startup",HERE/"analysis/cold_start.csv","one request per method; OS caches not flushed; common dual-model initialization"),
 ("E21","Published artifact replay",HERE/"analysis/published_artifact_replay.json","ten tables plus six snapshot inputs byte-identical; historical comparison quarantined"),
 ("E22","Canonical English revision",HERE/"SSRC_REVISED_ENGLISH.tex","reconstructed from English PDF; title/authors preserved; human assessment pending"),
 ("E23","Canonical English PDF",HERE/"SSRC_REVISED_ENGLISH.pdf","four rendered English pages; subject to author approval"),
 ("E24","Frozen prompt classification",ATLAS/"annotation/PHAN_LOAI_50_CAU.csv","50 prompt categories, separate abstention scope; not relevance labels"),
 ("E25","Frozen assessment priority",ATLAS/"submission/UU_TIEN_THAM_DINH_24.csv","24 questions, 350 original pool pairs; prompt-stratified review subset"),
 ("E26","Bibliographic checks",HERE/"analysis/citation_report.json","12 references; one automated timeout, primary-source follow-up recorded separately"),
]
with (HERE/"analysis/evidence_registry.csv").open("w",encoding="utf-8-sig",newline="") as f:
    writer=csv.DictWriter(f,fieldnames=("evidence_id","name","file","sha256","supported_scope","human_verified"))
    writer.writeheader()
    for eid,name,path,claim in rows:
        assert path.exists(),str(path)
        writer.writerow(dict(evidence_id=eid,name=name,file=str(path.relative_to(REPO)),
                             sha256=sha(path),supported_scope=claim,human_verified="no"))
print("Evidence entries:",len(rows))

