"""Reconstruct expected full-evidence packets in memory and compare issued files."""
import contextlib
import io
import json
import sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE.parent/"tools"))
from common import FORMS,ATLAS,read_csv,observations,pool
from prepare_full_evidence import source_products,reviewers
from verify_full_packets import verify_workbook,verify_catalog
products=source_products()
questions={q["question_id"]:q["question"] for q in read_csv(ATLAS/"evaluation_questions.csv")}
expected={(qid,doc.removeprefix("product_")) for qid,ids in pool(observations()).items() for doc in ids}
packets=reviewers(expected,questions,products)
output=io.StringIO()
with contextlib.redirect_stdout(output):
    for packet in packets: verify_workbook(FORMS/packet["file"],packet)
    verify_catalog(FORMS/"Bang_chung_Atlas_2853.csv")
(HERE/"analysis/full_evidence_verification.log").write_text(output.getvalue(),encoding="utf-8")
print(output.getvalue())

