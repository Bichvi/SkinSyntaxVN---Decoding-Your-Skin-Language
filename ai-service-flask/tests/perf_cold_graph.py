"""Local read-only A/B query experiments; never changes repository queries/schema."""
import hashlib,json,os,time
from urllib.parse import urlsplit
from neo4j import READ_ACCESS,Query
from search_service.ops_health import _neo4j_driver,neo4j_memory
from home_service.repository import SKIN_CANDIDATES,CONCERN_CANDIDATES,MAIN_RANK,GENERIC_ROLES
from home_service.config import CANDIDATE_LIMIT
from tests.perf_goiy_graph import compact_plan

def gc_stats(session):
 return [dict(name=row['name'],**{key: row['attributes'].get(key,{}).get('value') for key in ['CollectionCount','CollectionTime']}) for row in session.run("CALL dbms.queryJmx('java.lang:type=GarbageCollector,name=*')")]

def main():
 if os.getenv('SS_GOIY_GRAPH_AUDIT')!='1' or urlsplit(os.getenv('NEO4J_URI','')).hostname not in ('neo4j','skinsyntax-neo4j'):
  raise RuntimeError('Explicit existing local graph audit required')
 queries={
  'skin': (SKIN_CANDIDATES,SKIN_CANDIDATES.replace('WHERE coalesce(p.in_stock', 'USING INDEX st:SkinType(key)\nWHERE coalesce(p.in_stock',1)),
  'concern': (CONCERN_CANDIDATES,CONCERN_CANDIDATES.replace('[(p)-[r:CONTAINS]->(i:Ingredient)-[:HELPS]->(c)', '[(c)<-[:HELPS]-(i:Ingredient)<-[r:CONTAINS]-(p)'))}
 out={'local_only':True,'rounds':[]}
 driver=_neo4j_driver()
 try:
  with driver.session(default_access_mode=READ_ACCESS) as session:
   out['memory_before']=neo4j_memory(session)
   out['gc_before']=gc_stats(session)
   for n in range(10):
    for name,(old,new) in queries.items():
     for variant in (['before','experiment'] if n%2==0 else ['experiment','before']):
      params=dict(skin_type='da_dau',concerns=['mun'],concern='mun',main_rank=MAIN_RANK,generic_roles=GENERIC_ROLES,limit=CANDIDATE_LIMIT)
      start=time.perf_counter()
      result=session.run(Query('PROFILE '+(old if variant=='before' else new),timeout=10),**params)
      records=[dict(x) for x in result];summary=result.consume()
      out['rounds'].append(dict(round=n,name=name,variant=variant,ms=(time.perf_counter()-start)*1000,rows=len(records),hash=hashlib.sha256(json.dumps(records,sort_keys=True,ensure_ascii=False).encode()).hexdigest(),plan=compact_plan(summary.profile)))
   out['memory_after']=neo4j_memory(session)
   out['gc_after']=gc_stats(session)
 finally:driver.close()
 print(json.dumps(out,default=str))

if __name__=='__main__':main()
