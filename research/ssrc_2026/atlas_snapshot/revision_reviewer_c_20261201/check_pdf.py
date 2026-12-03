"""Local paper/PDF checks; retain raw logs and mark unresolved gates."""
import json
import os
import subprocess
import sys
from pathlib import Path
from pypdf import PdfReader
HERE=Path(__file__).resolve().parent
(HERE/"qa").mkdir(exist_ok=True)
pdf=HERE/"SSRC_REVISED_ENGLISH.pdf"
r=PdfReader(pdf)
text="\n".join(p.extract_text() for p in r.pages)
summary=dict(pages=len(r.pages),page_sizes=[[float(p.mediabox.width),float(p.mediabox.height)] for p in r.pages],
             text_characters_per_page=[len(p.extract_text()) for p in r.pages],
             title_present="Evaluating the Trade-off Between Retrieval Quality" in text,
             ngoc_email_present="lamngoc562004@gmail.com" in text,
             vi_email_present="vubi8266@gmail.com" in text,
             contains_unresolved_reference="??" in text,
             human_verified=False,submission_ready=False)
(HERE/"qa/pdf_text.txt").write_text(text,encoding="utf-8")
(HERE/"qa/pdf_checks.json").write_text(json.dumps(summary,indent=2)+"\n")
result=subprocess.run(["pdftoppm","-r","110","-png",str(pdf),str(HERE/"qa/page")],capture_output=True,text=True)
(HERE/"qa/render_console.log").write_text(result.stdout+result.stderr,encoding="utf-8")
assert result.returncode==0 and summary["pages"]==4 and summary["title_present"]
assert not summary["contains_unresolved_reference"]
print(json.dumps(summary,indent=2))

