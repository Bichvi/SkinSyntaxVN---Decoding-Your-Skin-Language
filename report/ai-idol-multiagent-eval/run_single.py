"""Phase 2: arm A_single. One LLMProvider call per product with the production single-agent prompts.

Runs inside the ai-idol-service container (cwd /app, eval dir mounted at /eval).
Resumable: only items without raw/<pid>/A_single.md are processed.
"""
from __future__ import annotations

import argparse
import json
import os
import sys
import time
from pathlib import Path

sys.path.insert(0, "/app")
sys.path.insert(0, str(Path(__file__).resolve().parent))

from evalkit import pending_items  # noqa: E402
from providers.llm_provider import LLMProvider, LLMRateLimited  # noqa: E402

ARM = "A_single"
HERE = Path(__file__).resolve().parent
RAW = HERE / "raw"
MAX_ATTEMPTS = 4  # first try + 3 retries


def _is_rate_error(exc: Exception) -> bool:
    text = str(exc).lower()
    return isinstance(exc, LLMRateLimited) or any(k in text for k in ("429", "rate", "connection", "timeout", "timed out"))


def _strip_fence(text: str) -> str:
    text = (text or "").strip()
    if text.startswith("```") and text.endswith("```"):
        text = text.strip("`").removeprefix("text").strip()
    return text


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--limit", type=int, default=0)
    ap.add_argument("--sleep", type=float, default=float(os.getenv("EVAL_SLEEP_SECONDS", "20")))
    args = ap.parse_args()

    data = json.loads((HERE / "inputs.json").read_text(encoding="utf-8"))
    items = {str(it["pid"]): it for it in data["items"]}
    todo = pending_items(list(items), ARM, RAW)
    if args.limit > 0:
        todo = todo[: args.limit]
    model = os.getenv("AI_IDOL_GROQ_MODEL", "")
    llm = LLMProvider()
    print(f"[A_single] pending={len(todo)} model={model}", flush=True)

    for idx, pid in enumerate(todo, 1):
        sp = items[pid]["single_prompts"]
        out_dir = RAW / pid
        out_dir.mkdir(parents=True, exist_ok=True)
        meta = {"pid": pid, "arm": ARM, "model": model, "gen_seconds": None, "llm_calls": 1, "error": None}
        script = None
        for attempt in range(1, MAX_ATTEMPTS + 1):
            t0 = time.monotonic()
            try:
                script = _strip_fence(llm.invoke(sp["system"], sp["user"]))
                meta["gen_seconds"] = round(time.monotonic() - t0, 2)
                if len(script) < 80:
                    raise RuntimeError("empty or too-short script")
                meta["error"] = None
                break
            except Exception as exc:  # noqa: BLE001
                script = None
                meta["error"] = f"{type(exc).__name__}: {str(exc)[:200]}"
                if _is_rate_error(exc) and attempt < MAX_ATTEMPTS:
                    wait = max(float(getattr(exc, "retry_after_seconds", 0) or 0), 60.0)
                    print(f"[A_single] {idx}/{len(todo)} pid={pid} rate-limited, wait {wait:.0f}s (attempt {attempt})", flush=True)
                    time.sleep(wait)
                    continue
                break
        if script and not meta["error"]:
            (out_dir / f"{ARM}.md").write_text(script, encoding="utf-8")
        (out_dir / f"{ARM}.json").write_text(json.dumps(meta, ensure_ascii=False, indent=2), encoding="utf-8")
        print(f"[A_single] {idx}/{len(todo)} pid={pid} ok={meta['error'] is None} "
              f"gen_seconds={meta['gen_seconds']} error={meta['error']}", flush=True)
        if idx < len(todo):
            time.sleep(args.sleep)
    return 0


if __name__ == "__main__":
    sys.exit(main())
