from pathlib import Path
import pytest
from graph_sync.migrate import apply_schema, _default_dir

@pytest.mark.parametrize('uri,environment,apply,confirm', [
    ('neo4j+s://production.example:7687', 'local', False, ''),
    ('bolt://localhost:7687', '', False, ''),
    ('bolt://localhost:7687', 'local', True, ''),
    ('bolt://localhost:7687', 'local', True, 'wrong'),
])
def test_unsafe_target_or_unconfirmed_apply_never_connects(monkeypatch, tmp_path, uri, environment, apply, confirm):
    from graph_sync import migrate
    monkeypatch.setenv('NEO4J_URI', uri)
    def forbidden(*args, **kwargs):
        pytest.fail('Driver must not be created before target/confirmation validation')
    monkeypatch.setattr(migrate.GraphDatabase, 'driver', forbidden)
    with pytest.raises(RuntimeError):
        migrate.run(tmp_path, environment=environment, apply=apply, confirm=confirm)

def test_default_is_readonly_preflight(monkeypatch, tmp_path, capsys):
    from graph_sync import migrate, preflight
    class ReadDriver(Driver):
        def verify_connectivity(self): pass
    driver = ReadDriver()
    monkeypatch.setenv('NEO4J_URI', 'bolt://localhost:7687')
    monkeypatch.setenv('NEO4J_PASSWORD', 'fixture')
    monkeypatch.setattr(migrate.GraphDatabase, 'driver', lambda *a, **kw: driver)
    monkeypatch.setattr(preflight, 'inspect_schema', lambda _: {'duplicate_free': True, 'indexes_online': True, 'name_conflicts': []})
    assert migrate.run(tmp_path, environment='local') == 0
    assert not driver.statements
    assert 'dry-run' in capsys.readouterr().out

class Driver:
    def __init__(self): self.statements = []
    def session(self): return self
    def __enter__(self): return self
    def __exit__(self, *_): pass
    def run(self, statement): self.statements.append(statement); return self
    def consume(self): pass

def test_schema_is_idempotent_and_waits_for_indexes(tmp_path):
    (tmp_path / '001.cypher').write_text('// schema\nCREATE INDEX x IF NOT EXISTS FOR (n:Product) ON (n.id);')
    driver = Driver()
    assert apply_schema(driver, tmp_path) == 1
    assert apply_schema(driver, tmp_path) == 1
    assert driver.statements[-1] == 'CALL db.awaitIndexes(60)'
    assert all('IF NOT EXISTS' in x or x.startswith('CALL db.awaitIndexes') for x in driver.statements)

def test_missing_packaged_schema_is_an_error(tmp_path):
    driver = Driver()
    with pytest.raises(FileNotFoundError): apply_schema(driver, tmp_path)
    assert not driver.statements

def test_explicit_schema_path(monkeypatch, tmp_path):
    monkeypatch.setenv('NEO4J_MIGRATIONS_DIR', str(tmp_path))
    assert _default_dir() == tmp_path
