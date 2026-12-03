"""Run supplementary experiments sequentially after the primary run completes.
Every child process writes an exclusive new directory. Never overlaps benchmarks.
"""
import json
import os
import subprocess
import sys
import time
from pathlib import Path
HERE=Path(__file__).resolve().parent
root=HERE.parents[3]
cache=Path("D:/xampp/htdocs/.ssrc-models")
env=dict(os.environ,PYTHONHASHSEED="20261201",OMP_NUM_THREADS="4")
primary=HERE/"runs/full_once/manifest.json"
while True:
    status=json.loads(primary.read_text())["status"]
    if status!="STARTED": break
    time.sleep(5)
if status!="MEASURED":
    raise SystemExit("Primary run incomplete/failed; no supplementary execution")
jobs=[]
for arm in ("no_test","has_full_inci","no_test_has_full_inci"):
    jobs.append((arm,[str(HERE/"supplementary_once.py"),"--mode","sensitivity","--arm",arm]))
jobs.append(("load_full",[str(HERE/"supplementary_once.py"),"--mode","load","--arm","full"]))
for method in ("E1","E2","E3_once"):
    jobs.append(("cold_"+method,[str(HERE/"benchmark_full_once.py"),"--arm","full","--cold-method",method]))
results=[]
for name,cmd in jobs:
    dest=HERE/"runs"/name
    print("START",name,flush=True)
    full=[sys.executable,"-u","-X","utf8",*cmd,"--cache",str(cache),"--out",str(dest)]
    start=time.monotonic()
    result=subprocess.run(full,cwd=root,env=env,capture_output=True,text=True,encoding="utf-8",errors="replace")
    (HERE/"runs"/(name+"_console.log")).write_text(result.stdout+result.stderr,encoding="utf-8")
    results.append(dict(name=name,exit_code=result.returncode,wall_s=time.monotonic()-start,command=full))
    (HERE/"analysis/suite_execution.json").write_text(json.dumps(results,indent=2)+"\n")
    print("END",name,"exit",result.returncode,flush=True)
print("FINISHED",flush=True)

