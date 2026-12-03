"""Package the revision without caches, production data writes or original overwrites."""
import hashlib
import json
import subprocess
import zipfile
from pathlib import Path
HERE=Path(__file__).resolve().parent
ATLAS=HERE.parent
RESEARCH=HERE.parents[2]
REPO=RESEARCH.parent
target=RESEARCH/"SSRC_REVIEWER_C_REVISION_20261201.zip"
entries=[]
for p in HERE.rglob("*"):
    if not p.is_file(): continue
    relative=p.relative_to(HERE)
    if any(part in {"model_cache","__pycache__",".pytest_cache"} for part in relative.parts): continue
    if p.name.startswith("build_probe") or "SSRC_REVISED_ENGLISH_DRAFT" in p.name: continue
    if p.suffix in {".aux",".out",".xdv",".synctex"}: continue
    entries.append((p,HERE.name+"/"+relative.as_posix()))
for name in ("Phieu_Ngoc_Day_Du.xlsx","Phieu_Vi_Day_Du.xlsx","Bang_chung_Atlas_2853.csv","PHAN_LOAI_50_CAU.csv","HUONG_DAN_CHAM_DAY_DU.md"):
    entries.append((ATLAS/"annotation"/name,HERE.name+"/issued_forms/"+name))
for p in (ATLAS/"results/raw/atlas-20261115").iterdir():
    if p.is_file(): entries.append((p,HERE.name+"/frozen_reference/atlas-20261115/"+p.name))
for name in ("manifest.json","observations.jsonl","summary.json"):
    p=ATLAS/"results/followup/atlas-20261115-e3-once-replay-v1"/name
    entries.append((p,HERE.name+"/frozen_reference/e3_fixed_candidate_replay/"+name))
original=RESEARCH/"SSRC2026_Ngoc_Vi_Retrieval_Evaluation (1).pdf"
entries.append((original,HERE.name+"/frozen_reference/"+original.name))
for folder in (ATLAS/"tools",ATLAS.parent/"scripts"):
    for p in folder.glob("*.py"):
        entries.append((p,HERE.name+"/frozen_code/"+p.relative_to(REPO).as_posix()))
for name in ("ai-service-flask/chatbot_service/hybrid_search.py","ai-service-flask/shared/model_config.py"):
    entries.append((REPO/name,HERE.name+"/frozen_code/"+name))
record=[]
for p,name in sorted(entries,key=lambda e:e[1]):
    record.append(dict(member=name,bytes=p.stat().st_size,sha256=hashlib.sha256(p.read_bytes()).hexdigest()))
with zipfile.ZipFile(target,"x",compression=zipfile.ZIP_DEFLATED,compresslevel=6) as z:
    for p,name in entries: z.write(p,name)
    z.writestr(HERE.name+"/BUNDLE_CONTENTS.json",json.dumps(dict(
        files=record,requires="Existing official source dataset and repository dependencies; model caches are excluded",
        human_verified=False,submission_ready=False),indent=2)+"\n")
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None
    for r in record:
        assert hashlib.sha256(z.read(r["member"])).hexdigest()==r["sha256"]
summary=dict(zip=str(target),bytes=target.stat().st_size,members=len(record)+1,
             sha256=hashlib.sha256(target.read_bytes()).hexdigest(),
             crc_and_member_hashes_verified=True,models_excluded=True,human_verified=False,submission_ready=False)
(HERE/"qa/bundle_verification.json").write_text(json.dumps(summary,indent=2)+"\n")
print(json.dumps(summary,indent=2))

