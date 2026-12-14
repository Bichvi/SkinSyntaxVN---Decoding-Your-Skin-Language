import ast
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parents[1]
AI_SERVICE = ROOT.parent / "ai-service-flask"
FORBIDDEN = ("chatbot_service", "search_service")


def _ai_service_top_level_names() -> set[str]:
    names = set(FORBIDDEN)
    for entry in AI_SERVICE.iterdir():
        if entry.is_dir() and (entry / "__init__.py").exists():
            names.add(entry.name)
        elif entry.is_file() and entry.suffix == ".py":
            names.add(entry.stem)
    return names


def _imported_modules(path: Path) -> list[str]:
    tree = ast.parse(path.read_text(encoding="utf-8"), filename=str(path))
    modules = []
    for node in ast.walk(tree):
        if isinstance(node, ast.Import):
            modules.extend(a.name for a in node.names)
        elif isinstance(node, ast.ImportFrom) and node.module and node.level == 0:
            modules.append(node.module)
    return modules


def _own_python_files():
    for path in ROOT.rglob("*.py"):
        if any(part in (".venv", "__pycache__") for part in path.parts):
            continue
        yield path


def test_no_import_from_ai_service_flask():
    for path in _own_python_files():
        for name in _imported_modules(path):
            assert name.split(".")[0] not in FORBIDDEN, f"{path}: imports {name}"


def test_no_import_of_any_ai_service_flask_top_level_module():
    if not AI_SERVICE.is_dir():
        pytest.skip("ai-service-flask folder is not present")
    forbidden = _ai_service_top_level_names()
    # Names that are also our own modules or the standard library are not a leak.
    own = {p.stem for p in ROOT.glob("*.py")} | {p.name for p in ROOT.iterdir() if p.is_dir()}
    forbidden -= own
    for path in _own_python_files():
        for name in _imported_modules(path):
            assert name.split(".")[0] not in forbidden, f"{path}: imports {name}"
