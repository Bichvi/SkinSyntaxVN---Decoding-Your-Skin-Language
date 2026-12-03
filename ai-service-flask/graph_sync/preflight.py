"""Read-only checks before manually applying the checked-in Neo4j schema.

Run: python -m graph_sync.preflight. No DDL, migrations or data writes.
An OK result is evidence about this database, not permission to migrate another.
"""
from __future__ import annotations
import json
import os
from neo4j import GraphDatabase, READ_ACCESS, Query

ENTITIES = {'Product':'id', 'Brand':'key', 'Category':'key', 'Ingredient':'key',
            'SkinType':'key', 'Concern':'key', 'Benefit':'key'}
EXPECTED = {name: ('UNIQUENESS', [label], [key]) for name, label, key in (
    ('product_id','Product','id'), ('brand_key','Brand','key'),
    ('category_key','Category','key'), ('ingredient_key','Ingredient','key'),
    ('skintype_key','SkinType','key'), ('concern_key','Concern','key'), ('benefit_key','Benefit','key'))}
EXPECTED_INDEXES = {'product_active': ('RANGE',['Product'],['active']),
                    'product_sold': ('RANGE',['Product'],['sold']),
                    'entity_name': ('FULLTEXT',['Product','Brand','Category','Ingredient'],['name'])}


def inspect_schema(driver):
    report = {'read_only': True, 'entities': {}, 'constraints': [], 'indexes': []}
    with driver.session(default_access_mode=READ_ACCESS) as session:
        report['constraints'] = session.run('SHOW CONSTRAINTS YIELD name,type,labelsOrTypes,properties RETURN name,type,labelsOrTypes,properties').data()
        report['indexes'] = session.run('SHOW INDEXES YIELD name,type,labelsOrTypes,properties,state RETURN name,type,labelsOrTypes,properties,state').data()
        for label, key in ENTITIES.items():
            # Labels/keys come exclusively from the fixed allowlist above.
            row = session.run(Query(f'MATCH (n:{label}) WITH n.{key} AS value, count(*) AS copies RETURN sum(copies) AS nodes, sum(CASE WHEN value IS NULL THEN copies ELSE 0 END) AS missing, sum(CASE WHEN value IS NOT NULL AND copies > 1 THEN 1 ELSE 0 END) AS duplicate_groups', timeout=20)).single()
            report['entities'][label] = dict(row)
    report['duplicate_free'] = all(not r['duplicate_groups'] for r in report['entities'].values())
    report['indexes_online'] = all(r['state']=='ONLINE' for r in report['indexes'])
    report['name_conflicts'] = []
    report['missing_schema'] = []
    report['equivalent_schema'] = []
    for kind, expected in (('constraints', EXPECTED), ('indexes', EXPECTED_INDEXES)):
        for name, spec in expected.items():
            equivalents = [row['name'] for row in report[kind]
                           if row['type']==spec[0] and set(row['labelsOrTypes'])==set(spec[1]) and row['properties']==spec[2]]
            if not equivalents:
                report['missing_schema'].append(name)
            elif name not in equivalents:
                report['equivalent_schema'].append({'expected':name,'existing':equivalents})
        for row in report[kind]:
            spec = expected.get(row['name'])
            if spec and (row['type'] != spec[0] or set(row['labelsOrTypes']) != set(spec[1]) or row['properties'] != spec[2]):
                report['name_conflicts'].append(row['name'])
    report['limitations'] = ['No production connection implied', 'DDL privilege and write-lock duration not tested', 'Fulltext analyzer/options and application key types need operator review', 'Review existing names, schema equivalence and backups before applying']
    return report


def main():
    password = os.getenv('NEO4J_PASSWORD')
    if not password: raise RuntimeError('NEO4J_PASSWORD is required')
    with GraphDatabase.driver(os.getenv('NEO4J_URI','bolt://localhost:7687'), auth=(os.getenv('NEO4J_USER','neo4j'),password)) as driver:
        report = inspect_schema(driver)
    print(json.dumps(report))
    return 0 if report['duplicate_free'] and report['indexes_online'] and not report['name_conflicts'] else 1


if __name__=='__main__':
    raise SystemExit(main())
