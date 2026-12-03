from graph_sync.preflight import inspect_schema
from neo4j import READ_ACCESS

class Result:
    def __init__(self, data): self.rows=data
    def data(self): return self.rows
    def single(self): return self.rows[0]

class Driver:
    def __init__(self, duplicate=0, indexes=None):
        self.duplicate=duplicate; self.indexes=indexes or []; self.queries=[]
    def session(self, **kwargs):
        assert kwargs['default_access_mode']==READ_ACCESS
        return self
    def __enter__(self): return self
    def __exit__(self,*_): pass
    def run(self, query):
        text=str(query);self.queries.append(text)
        assert text.startswith(('SHOW ', 'MATCH '))
        if text.startswith('SHOW CONSTRAINTS'):return Result([])
        if text.startswith('SHOW INDEXES'):return Result(self.indexes)
        return Result([dict(nodes=12,missing=1,duplicate_groups=self.duplicate)])

def test_preflight_never_mutates_and_unique_allows_missing_keys():
    driver=Driver(); result=inspect_schema(driver)
    assert len(driver.queries)==9 and result['read_only']
    assert result['duplicate_free'] and result['indexes_online']
    assert len(result['entities'])==7
    assert len(result['missing_schema'])==10

def test_duplicates_and_failed_indexes_are_reported():
    result=inspect_schema(Driver(1,[dict(name='x',type='RANGE',labelsOrTypes=['Product'],properties=['id'],state='FAILED')]))
    assert not result['duplicate_free'] and not result['indexes_online']

def test_if_not_exists_name_collision_is_not_mistaken_for_safe_schema():
    result=inspect_schema(Driver(indexes=[dict(name='product_active',type='RANGE',labelsOrTypes=['Product'],properties=['name'],state='ONLINE')]))
    assert result['name_conflicts']==['product_active']

def test_equivalent_schema_with_another_name_is_reported():
    result=inspect_schema(Driver(indexes=[dict(name='legacy_active',type='RANGE',labelsOrTypes=['Product'],properties=['active'],state='ONLINE')]))
    assert 'product_active' not in result['missing_schema']
    assert result['equivalent_schema']==[{'expected':'product_active','existing':['legacy_active']}]
