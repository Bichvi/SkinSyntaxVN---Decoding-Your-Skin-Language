"""Inventory supplied archives and manuscript candidates without extraction."""
import hashlib
import io
import json
import subprocess
import zipfile
from pathlib import Path
from pypdf import PdfReader
HERE=Path(__file__).resolve().parent
RESEARCH=HERE.parents[2]
records=[]
for path in sorted(RESEARCH.glob("*")):
    if path.suffix.lower() not in {".zip",".rar",".pdf"}: continue
    record=dict(path=str(path),bytes=path.stat().st_size,
                sha256=hashlib.sha256(path.read_bytes()).hexdigest())
    if path.suffix.lower()==".zip":
        with zipfile.ZipFile(path) as z:
            record["manuscript_members"]=[]
            for item in z.infolist():
                if item.filename.endswith(".tex"):
                    text=z.read(item).decode("utf-8",errors="replace")
                    record["manuscript_members"].append(dict(member=item.filename,
                        has_requested_title="Evaluating the Trade-off Between Retrieval Quality and Latency in Vietnamese Skincare Product Search" in text,
                        has_vietnamese_title="Đánh giá sự đánh đổi" in text))
                if item.filename.endswith(".pdf") and ("main" in item.filename.lower() or "submission" in item.filename.lower()):
                    pdf=PdfReader(io.BytesIO(z.read(item)))
                    record["manuscript_members"].append(dict(member=item.filename,pages=len(pdf.pages),
                        first_page_excerpt=pdf.pages[0].extract_text()[:180]))
    elif path.suffix.lower()==".pdf":
        pdf=PdfReader(path)
        record.update(pages=len(pdf.pages),first_page_excerpt=pdf.pages[0].extract_text()[:180])
    else:
        result=subprocess.run(["tar","-tf",str(path)],capture_output=True,text=True,encoding="utf-8",errors="replace")
        record["tar_exit_code"]=result.returncode
        record["manuscript_members"]=[x for x in result.stdout.splitlines() if x.endswith((".tex",".eml",".msg")) or "Retrieval" in x or "Reviewer" in x]
    records.append(record)
(HERE/"analysis/submission_search_inventory.json").write_text(json.dumps(records,ensure_ascii=False,indent=2)+"\n",encoding="utf-8")
print(json.dumps(records,ensure_ascii=False,indent=2))

