"""Tokenization-only audit of the pinned cross-encoder pair limit; no rescoring."""
import csv
import json
import os
import sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
sys.path[:0]=[str(HERE.parent/"tools"),str(HERE.parent.parent/"scripts")]
from common import read_json,read_csv,sha
import benchmark
from transformers import AutoTokenizer
from sentence_transformers import CrossEncoder
cache=Path("D:/xampp/htdocs/.ssrc-models/models--cross-encoder--mmarco-mMiniLMv2-L12-H384-v1/snapshots/1427fd652930e4ba29e8149678df786c240d8825")
tokenizer=AutoTokenizer.from_pretrained(cache,local_files_only=True)
limit=tokenizer.model_max_length
assert limit==512
benchmark.CONFIG=read_json(HERE.parent/"configs/benchmark.json")
benchmark.CSV_SOURCE=HERE.parent/"catalog.csv"
docs,_=benchmark.corpus()
docs={d["id"]:d["content"] for d in docs}
queries={r["question_id"]:r["question"] for r in read_csv(HERE.parent/"evaluation_questions.csv")}
with (HERE/"runs/full_once/observations.jsonl").open(encoding="utf-8") as f:
    observations=[json.loads(line) for line in f]
rows=[]
model=CrossEncoder(str(cache),device="cpu",local_files_only=True)
assert model.max_seq_length==limit
preprocessor_matches=0
for r in observations:
    if r["phase"]!="sequential" or r["method"]!="E3_once" or r["repeat"]!=1: continue
    query=queries[r["question_id"]]
    actual=model.preprocess([(query,docs[d]) for d in r["candidate_ids"]])["input_ids"].tolist()
    for index,docid in enumerate(r["candidate_ids"]):
        content=docs[docid]
        full=tokenizer(query,content,truncation=False,verbose=False)
        cut=tokenizer(query,content,truncation="longest_first",max_length=limit,return_offsets_mapping=True,verbose=False)
        if actual[index]!=cut["input_ids"]:
            raise ValueError("Tokenization reconstruction does not match actual CrossEncoder preprocessing")
        preprocessor_matches+=1
        extent=max((offset[1] for offset,segment in zip(cut["offset_mapping"],cut.sequence_ids()) if segment==1),default=0)
        marker=content.index("Thành phần đầy đủ:")
        present=bool(content[marker+len("Thành phần đầy đủ:"):].strip())
        rows.append(dict(question_id=r["question_id"],doc_id=docid,full_pair_tokens=len(full["input_ids"]),
                         retained_tokens=len(cut["input_ids"]),over_limit=len(full["input_ids"])>limit,
                         source_full_inci_present=present,inci_field_start=marker,last_visible_doc_character=extent,
                         inci_marker_truncated=present and marker>=extent))
with (HERE/"analysis/tokenizer_truncation.csv").open("w",encoding="utf-8-sig",newline="") as f:
    writer=csv.DictWriter(f,fieldnames=tuple(rows[0]));writer.writeheader();writer.writerows(rows)
summary=dict(scope="tokenization audit verified against actual CrossEncoder preprocessing; 1000 first-repeat E3_once candidate pairs; no inference or accuracy attribution",
             exact_preprocessor_matches=preprocessor_matches,
             pair_limit=limit,truncation_policy="longest_first",pairs=len(rows),
             pairs_over_limit=sum(r["over_limit"] for r in rows),
             pairs_with_source_full_inci=sum(r["source_full_inci_present"] for r in rows),
             pairs_with_full_inci_marker_truncated=sum(r["inci_marker_truncated"] for r in rows),
             tokenizer_config_sha256=sha(cache/"tokenizer_config.json"))
(HERE/"analysis/tokenizer_truncation.json").write_text(json.dumps(summary,indent=2)+"\n")
print(json.dumps(summary,indent=2))

