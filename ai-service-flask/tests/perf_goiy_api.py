"""Bounded HTTP probes of the existing local graph API; no generative AI calls."""
import hashlib
import json
import os
import time
from pathlib import Path
from urllib.request import Request, urlopen

if os.getenv('SS_GOIY_GRAPH_AUDIT')!='1': raise RuntimeError('Explicit local audit required')
from search_service.config import INTERNAL_TOKEN, INTERNAL_TOKEN_HEADER
ids=json.loads(Path('/tmp/ss-goiy-graph-seeds.json').read_text())
body=json.dumps({'sections':['seen','skin','concern'],'seen_ids':[str(x) for x in ids[:1]],'skin_profile':{'skin_type':'da_dau','concerns':['mun']}}).encode()
headers={'Content-Type':'application/json'}
if INTERNAL_TOKEN: headers[INTERNAL_TOKEN_HEADER]=INTERNAL_TOKEN
rows=[]
for n in range(10):
    started=time.perf_counter()
    with urlopen(Request('http://127.0.0.1:5001/api/home/recommend',body,headers),timeout=5) as response:
        data=json.load(response)
        rows.append({'sample':n,'status':response.status,'ms':round((time.perf_counter()-started)*1000,3),'server_ms':data.get('took_ms'),'degraded':data.get('degraded'),'sections':len(data.get('sections',[])),'result_hash':hashlib.sha256(json.dumps(data.get('sections'),sort_keys=True).encode()).hexdigest()})
print(json.dumps(rows))
