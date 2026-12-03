"""Real local Redis + Neo4j, actual Flask route, no LLM/provider calls or catalog writes."""
import concurrent.futures
import json
import os
import threading
import time
import uuid
from pathlib import Path
from urllib.parse import urlsplit

def main():
    if os.getenv('SS_GOIY_GRAPH_AUDIT') != '1' or urlsplit(os.getenv('NEO4J_URI','')).hostname not in ('neo4j','skinsyntax-neo4j'):
        raise RuntimeError('Explicit local audit required')
    from flask import Flask
    from home_service import routes
    from home_service.repository import HomeGraphRepository
    from home_service.service import HomeRecommendService, RedisCandidateCache
    from search_service.ops_health import _neo4j_driver
    from search_service.config import INTERNAL_TOKEN, INTERNAL_TOKEN_HEADER
    from shared.redis_store import get_redis
    driver = _neo4j_driver(); redis = get_redis()
    prefix = 'ss-goiy-graph-cache:' + uuid.uuid4().hex + ':'
    queries = []; mutex = threading.Lock()
    class Repo(HomeGraphRepository):
        def _run(self, cypher, **params):
            start = time.perf_counter()
            result = super()._run(cypher, **params)
            with mutex: queries.append({'ms':round((time.perf_counter()-start)*1000,3),'rows':len(result)})
            return result
    class Cache(RedisCandidateCache):
        def __init__(self):
            super().__init__();self.counts={'hits':0,'misses':0};original=self._swr.remember
            def measured(key,load):
                data,hit=original(key,load)
                with mutex:self.counts['hits' if hit else 'misses']+=1
                return data,hit
            self._swr.remember=measured
        def versioned_key(self, key): return prefix + super().versioned_key(key)
    cache = Cache(); repo = Repo(driver,timeout_s=2)
    svc = HomeRecommendService(lambda:repo,cache)
    routes.get_default_service = lambda:svc
    app = Flask('local-graph-audit');app.register_blueprint(routes.home_bp)
    from neo4j import READ_ACCESS
    with driver.session(default_access_mode=READ_ACCESS) as session:
        ids = [row['id'] for row in session.run('MATCH (p:Product {active:true}) RETURN p.id AS id ORDER BY p.id LIMIT 1')]
    if not ids: raise RuntimeError('Existing local graph catalog required')
    payload = {'sections':['seen','skin','concern'],'seen_ids':[str(x) for x in ids[:1]], 'skin_profile':{'skin_type':'da_dau','concerns':['mun']}}
    headers = {INTERNAL_TOKEN_HEADER:INTERNAL_TOKEN} if INTERNAL_TOKEN else {}
    def call(_=0):
        started=time.perf_counter()
        with app.test_client() as client:
            response=client.post('/api/home/recommend',json=payload,headers=headers); data=response.get_json()
        if response.status_code!=200 or data.get('degraded'):
            from home_service.schemas import validate_home_request
            import traceback
            try: svc._compute(repo, validate_home_request(payload))
            except Exception as exc:
                frames=[{'function':f.name,'line':f.lineno,'file':Path(f.filename).name} for f in traceback.extract_tb(exc.__traceback__)]
                raise RuntimeError(json.dumps({'error_class':type(exc).__name__,'frames':frames})) from None
            raise RuntimeError(json.dumps({'status':response.status_code,'degraded':data.get('degraded'),'error':data.get('error'),'field':data.get('field')}))
        return {'ms':round((time.perf_counter()-started)*1000,3),'sections':len(data['sections'])}
    out = {}
    try:
        start=len(queries);out['cold']=call();out['cold']['cypher_count']=len(queries)-start
        start=len(queries);out['warm']=[call() for _ in range(10)];out['warm_cypher_count']=len(queries)-start
        independent = Cache(); original_svc = svc
        svc = HomeRecommendService(lambda:repo,independent)
        start=len(queries);out['independent_redis_hit']=call();out['independent_redis_hit']['cypher_count']=len(queries)-start
        independent._swr._executor.shutdown(wait=True);svc=original_svc
        # Force only this audit namespace stale, retain its original raw candidate values.
        for key in redis.scan_iter(match='home:raw:v2:'+prefix+'*'):
            raw=redis.get(key);entry=json.loads(raw);entry['fresh_until']=0;redis.setex(key,120,json.dumps(entry))
        cache._swr._items.clear();start=len(queries)
        out['stale']=call();out['stale_queries_on_return']=len(queries)-start
        deadline=time.monotonic()+5
        while cache._swr._flights and time.monotonic()<deadline: time.sleep(.02)
        out['background_refresh_completed']=not cache._swr._flights
        # New version in an owned namespace: 25 concurrent calls share each raw producer.
        original=cache.versioned_key;cache.versioned_key=lambda key:original(key)+':changed'
        start=len(queries)
        with concurrent.futures.ThreadPoolExecutor(max_workers=25) as pool: out['concurrent']=list(pool.map(call,range(25)))
        out['concurrent_cypher_count']=len(queries)-start
        out['cache_counts']=cache.counts;out['independent_redis_counts']=independent.counts
        out['queries']=queries
        print(json.dumps(out))
    finally:
        cache._swr._executor.shutdown(wait=True)
        keys=list(redis.scan_iter(match='home:raw:v2:'+prefix+'*'))
        if keys: redis.delete(*keys)
        driver.close()

if __name__=='__main__': main()
