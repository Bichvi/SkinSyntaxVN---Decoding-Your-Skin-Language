"""Explicit local schema repair: reject duplicates, never change graph entities."""
import argparse
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--dir', type=Path, default=Path('/tmp/ss-goiy-schema'))
    args = parser.parse_args()
    if os.getenv('SS_GOIY_GRAPH_AUDIT') != '1' or urlsplit(os.getenv('NEO4J_URI', '')).hostname not in ('neo4j', 'skinsyntax-neo4j'):
        raise RuntimeError('Explicit existing local Neo4j only')
    from search_service.ops_health import _neo4j_driver
    from graph_sync.migrate import apply_schema
    driver = _neo4j_driver()
    try:
        with driver.session() as session:
            duplicates = {}
            for label, key in [('Product','id'), ('Brand','key'), ('Category','key'), ('Ingredient','key'), ('SkinType','key'), ('Concern','key'), ('Benefit','key')]:
                duplicates[label] = session.run(f'MATCH (n:{label}) WHERE n.{key} IS NOT NULL WITH n.{key} AS k, count(*) AS c WHERE c > 1 RETURN count(*) AS duplicates').single()['duplicates']
            before = session.run('MATCH (n) RETURN count(n) AS nodes').single()['nodes']
            relationships = session.run('MATCH ()-[r]->() RETURN count(r) AS edges').single()['edges']
        if any(duplicates.values()):
            raise RuntimeError('Duplicate keys: schema repair refused; no entities changed')
        files = apply_schema(driver, args.dir) if args.apply else 0
        with driver.session() as session:
            after = session.run('MATCH (n) RETURN count(n) AS nodes').single()['nodes']
            edges_after = session.run('MATCH ()-[r]->() RETURN count(r) AS edges').single()['edges']
            indexes = session.run('SHOW INDEXES YIELD name,state RETURN name,state').data()
        assert before == after and relationships == edges_after
        print(json.dumps(dict(duplicates=duplicates, files_applied=files, nodes=after, edges=edges_after, entities_unchanged=True, indexes=indexes)))
    finally:
        driver.close()

if __name__ == '__main__':
    main()
