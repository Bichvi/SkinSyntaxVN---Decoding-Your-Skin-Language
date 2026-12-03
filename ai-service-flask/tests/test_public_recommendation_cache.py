"""Cache keys never share personalized data and respect catalog generation."""
import sys
from pathlib import Path
from unittest.mock import patch
from concurrent.futures import ThreadPoolExecutor
from threading import Event, Lock
import time
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from recommendation_service.response_cache import ResponseCache

class RedisFixture:
    generation = 1
    def get(self,key): return self.generation

def test_public_key_changes_on_catalog_invalidation():
    redis=RedisFixture()
    with patch("shared.redis_store.get_redis",return_value=redis):
        first=ResponseCache.key({"query_text":"serum"})
        redis.generation=2
        assert ResponseCache.key({"query_text":"serum"}) != first

def test_personal_profile_does_not_enter_either_cache():
    cache=ResponseCache()
    key=cache.key({"email":"fixture@skinsyntax.test","view_history":["7"]})
    assert key == ""
    cache.set(key,{"private":"synthetic"})
    assert cache.get(key) is None
    assert not cache._items

def test_ttl_is_short_even_if_environment_requests_days():
    assert ResponseCache(ttl_seconds=604800).ttl_seconds == 300

def test_simultaneous_public_misses_run_pipeline_once():
    cache=ResponseCache(ttl_seconds=30)
    count=0
    lock=Lock()
    def load():
        nonlocal count
        with lock: count+=1
        time.sleep(0.15)
        return {"products":["synthetic"]}
    with patch("shared.redis_store.get_redis",return_value=None), ThreadPoolExecutor(max_workers=5) as pool:
        results=list(pool.map(lambda _:cache.remember("test-public",load),range(5)))
    assert count==1
    assert all(result[0]=={"products":["synthetic"]} for result in results)
    assert sum(not result[1] for result in results)==1
    cache._executor.shutdown()

def test_stale_response_does_not_wait_for_refresh():
    cache=ResponseCache(ttl_seconds=30)
    started=Event()
    release=Event()
    def refresh():
        started.set()
        assert release.wait(2)
        return {"price":200}
    with patch("shared.redis_store.get_redis",return_value=None):
        cache._store("test-stale",{"data":{"price":100},"fresh_until":time.time()-1},120)
        before=time.monotonic()
        assert cache.remember("test-stale",refresh)==({"price":100},True)
        assert time.monotonic()-before < 0.1
        assert started.wait(1)
        release.set()
        cache._executor.shutdown()
        assert cache.remember("test-stale",lambda: (_ for _ in ()).throw(AssertionError("DB on HIT")))==({"price":200},True)

def test_http_contract_reuses_public_response_but_not_personal_response():
    from recommendation_service.rcm_flask import create_app
    class Pipeline:
        calls=0
        def recommend(self,request):
            self.calls+=1
            class Response:
                def to_dict(self):return {"ok":True,"products":["synthetic"]}
            return Response()
    pipeline=Pipeline()
    app=create_app(pipeline)
    with patch("shared.redis_store.get_redis",return_value=None), app.test_client() as client:
        assert client.post('/api/recommend',json={"query_text":"serum"}).get_json()["ok"]
        assert client.post('/api/recommend',json={"query_text":"serum"}).get_json()["cached"]
        assert pipeline.calls==1
        for _ in range(2):client.post('/api/recommend',json={"user_id":"synthetic"})
        assert pipeline.calls==3
    app.extensions["recommendation_cache"]._executor.shutdown()

def test_error_response_is_not_cached():
    cache=ResponseCache(ttl_seconds=30)
    with patch("shared.redis_store.get_redis",return_value=None):
        assert cache.remember("test-error",lambda:{"ok":False})==({"ok":False},False)
        assert cache.get("test-error") is None
    cache._executor.shutdown()

def test_redis_hit_does_not_initialize_ai_pipeline():
    from recommendation_service.rcm_flask import create_app
    from recommendation_service.schemas import RecommendRequest
    app=create_app()
    cache=app.extensions["recommendation_cache"]
    payload={"query_text":"synthetic public search"}
    with patch("shared.redis_store.get_redis",return_value=None), \
         patch("recommendation_service.rcm_flask.RecommendationPipeline.default",side_effect=AssertionError("AI initialized on HIT")), \
         app.test_client() as client:
        key=cache.key(RecommendRequest.from_payload(payload).model_dump(mode="json"))
        cache._store(key,{"data":{"ok":True},"fresh_until":time.time()+30},150)
        response=client.post('/api/recommend',json=payload)
        assert response.status_code==200 and response.get_json()["cached"]
    cache._executor.shutdown()

if __name__ == "__main__":
    test_public_key_changes_on_catalog_invalidation()
    test_personal_profile_does_not_enter_either_cache()
    test_ttl_is_short_even_if_environment_requests_days()
    test_simultaneous_public_misses_run_pipeline_once()
    test_stale_response_does_not_wait_for_refresh()
    test_http_contract_reuses_public_response_but_not_personal_response()
    test_error_response_is_not_cached()
    test_redis_hit_does_not_initialize_ai_pipeline()
    print("PASS 8 public recommendation cache checks")
    if "--redis" in sys.argv:
        import uuid
        from shared.redis_store import get_redis
        client=get_redis()
        assert client is not None, "Redis integration requires the existing local Redis"
        key="ssperf:recommendation-test:"+uuid.uuid4().hex
        cache=ResponseCache(ttl_seconds=30)
        try:
            cache.set(key,{"public_product":"synthetic"})
            cache._items.clear()
            assert cache.get(key)=={"public_product":"synthetic"}
            assert 0 < client.ttl(key) <= 30
            print("PASS recommendation cache Redis round-trip and bounded TTL")
            client.delete(key)
            cache._items.clear()
            calls=[0]
            def load():
                calls[0]+=1
                time.sleep(0.15)
                return {"price":123}
            # Separate cache instances emulate independently running workers.
            caches=[ResponseCache(ttl_seconds=30) for _ in range(5)]
            with ThreadPoolExecutor(max_workers=5) as pool:
                results=list(pool.map(lambda c:c.remember(key,load),caches))
            assert calls[0]==1 and all(result[0]["price"]==123 for result in results)
            assert client.ttl(key)<=150
            for item in caches:item._executor.shutdown()
            print("PASS five independent Redis-backed cache instances build once")
        finally:
            client.delete(key,key+":lease")
