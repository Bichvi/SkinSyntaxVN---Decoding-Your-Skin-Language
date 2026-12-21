"""Read document sources without executing the report builders."""
import ast
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[4]
BUILD = ROOT / 'report/khoa-luan/_build'
OUT = Path(__file__).resolve().parent
specs = []
for node in ast.walk(ast.parse((BUILD / 'parts/uc_specs.py').read_text(encoding='utf-8'))):
    if isinstance(node, ast.Call) and isinstance(node.func, ast.Name) and node.func.id == '_uc':
        specs.append([ast.literal_eval(arg) for arg in node.args])
cases = []
tree = ast.parse((BUILD / 'parts/testcases.py').read_text(encoding='utf-8'))
constants = {'NO': 'Chưa chạy'}
for node in tree.body:
    if isinstance(node, ast.Assign) and isinstance(node.value, ast.Constant):
        for target in node.targets:
            if isinstance(target, ast.Name):
                constants[target.id] = node.value.value
for node in ast.walk(tree):
    if isinstance(node, ast.Call) and isinstance(node.func, ast.Name) and node.func.id == '_tc':
        values = []
        for record in node.args[2].elts:
            values.append([constants[item.id] if isinstance(item, ast.Name) else ast.literal_eval(item) for item in record.elts])
        cases.append([ast.literal_eval(node.args[0]), ast.literal_eval(node.args[1]), values])
canonical = None
tree = ast.parse((BUILD / 'content_ch3.py').read_text(encoding='utf-8'))
for node in ast.walk(tree):
    if isinstance(node, ast.Call) and isinstance(node.func, ast.Name) and node.func.id == 'T':
        if isinstance(node.args[0], ast.Constant) and 'Bảng 3.2 Danh sách use case' in node.args[0].value:
            canonical = ast.literal_eval(node.args[2])
assert canonical and len(canonical) == 46
(OUT / 'source_data.json').write_text(json.dumps({'canonical': canonical, 'specs': specs, 'cases': cases}, ensure_ascii=False, indent=2), encoding='utf-8')
print(f'Extracted {len(canonical)} use cases, {len(specs)} existing specifications, {sum(len(c[2]) for c in cases)} existing test scenarios')
