"""Summarize saved measurements without dropping failures or mixing cache states."""
import collections,json,math,sys

def percentiles(values):
 values=sorted(values)
 return {name:round(values[math.ceil(q*len(values))-1],2) for name,q in [('p50',.5),('p95',.95)]} if values else {}

def summarize(rows):
 groups=collections.defaultdict(list)
 for row in rows:groups[(row['route'],row['variant'],row['state'])].append(row)
 out=[]
 for (route,variant,state),members in groups.items():
  traces=[r['server'] for r in members if r.get('server')]
  cache_hits=sum(t['cache']['hits'] for t in traces);cache_misses=sum(t['cache']['misses'] for t in traces)
  spans=collections.defaultdict(list)
  for trace in traces:
   for span in trace['spans']:spans[span['name']].append(span['ms'])
  out.append(dict(route=route,variant=variant,state=state,n=len(members),status_counts=dict(collections.Counter(r['response']['status'] for r in members)),ttfb_ms=percentiles([r['response']['ttfb_ms'] for r in members]),html_complete_ms=percentiles([r['response']['total_ms'] for r in members]),response_ms=percentiles([t['response_ms'] for t in traces]),mongo_ms=percentiles([t['mongo_ms'] for t in traces]),mongo_commands=percentiles([t['mongo_count'] for t in traces]),cache=dict(hits=cache_hits,misses=cache_misses,hit_ratio=round(100*cache_hits/max(1,cache_hits+cache_misses),2)),blocked_writes=sum(t['blocked_mongo_writes'] for t in traces),spans={key:percentiles(vals) for key,vals in spans.items() if not key.startswith('cache.')}))
 pairs=collections.defaultdict(dict)
 for row in rows:pairs[(row['route'],row['round'],'cold' if row['state']=='metadata-primed' else row['state'])][row['variant']]=row.get('facts_hash')
 mismatches=[dict(route=k[0],round=k[1],state=k[2]) for k,v in pairs.items() if not v.get('before') or v.get('before')!=v.get('after')]
 non_read=[dict(route=r['route'],variant=r['variant'],command=c['command'],collection=c.get('collection')) for r in rows for c in (r.get('server') or {}).get('mongo',[]) if c['command'] not in ('find','getMore','aggregate','count','distinct','listIndexes','listCollections')]
 return dict(percentile_method='nearest-rank; n=10 makes p95 the observed maximum',groups=out,rendered_facts_comparisons=len(pairs),rendered_facts_mismatches=mismatches,observed_non_read_commands=non_read)

if __name__=='__main__':
 print(json.dumps(summarize(json.load(open(sys.argv[1],encoding='utf-8-sig'))),ensure_ascii=False,indent=2))
