"""Resolve only public model revision metadata. No study data is transmitted."""
import json
import urllib.request
from pathlib import Path
HERE=Path(__file__).resolve().parent
manifest=json.loads((HERE.parent/"results/raw/atlas-20261115/manifest.json").read_text())
result=[]
for name,key in ((manifest["embedding"],"embedding_revision"),(manifest["reranker"],"reranker_revision")):
    revision=manifest["config"][key]
    url="https://huggingface.co/api/models/"+name+"/revision/"+revision
    try:
        with urllib.request.urlopen(url,timeout=25) as response:
            data=json.load(response)
            result.append(dict(model=name,revision=revision,status=response.status,
                               files=[x["rfilename"] for x in data.get("siblings",[])]))
    except Exception as exc:
        result.append(dict(model=name,revision=revision,error=str(exc)))
path=HERE/"analysis/remote_model_revision_preflight.json"
path.write_text(json.dumps(result,indent=2)+"\n",encoding="utf-8")
print(json.dumps(result,indent=2))

