"""Fetch pinned public model weights/config only; never remote Python code."""
import json
import os
from pathlib import Path
from datetime import datetime, timezone
from huggingface_hub import snapshot_download
HERE=Path(__file__).resolve().parent
manifest=json.loads((HERE.parent/"results/raw/atlas-20261115/manifest.json").read_text())
cache=HERE.parents[5]/".ssrc-models"
records=[]
for name,key in ((manifest["embedding"],"embedding_revision"),(manifest["reranker"],"reranker_revision")):
    revision=manifest["config"][key]
    print("Downloading pinned weights:",name,revision,flush=True)
    try:
        result=snapshot_download(name,revision=revision,cache_dir=str(cache),
            allow_patterns=["*.json","*.safetensors","sentencepiece.bpe.model"],max_workers=2)
        records.append(dict(model=name,revision=revision,path=result,status="DOWNLOADED",
                            timestamp_utc=datetime.now(timezone.utc).isoformat()))
    except Exception as exc:
        records.append(dict(model=name,revision=revision,status="FAILED",error=f"{type(exc).__name__}: {exc}"))
    (HERE/"analysis/model_download.json").write_text(json.dumps(records,indent=2)+"\n")
    print(records[-1]["status"],flush=True)

