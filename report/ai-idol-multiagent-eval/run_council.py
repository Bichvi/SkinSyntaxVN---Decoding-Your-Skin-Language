"""Phase 3: arms B1_writer and B2_council from one Script Council run per product.

Runs inside the ai-idol-agent-service container (cwd /app, eval dir mounted at /eval).
Resumable on B2: only items without raw/<pid>/B2_council.md are processed.
"""
from __future__ import annotations

import argparse
import json
import logging
import os
import re
import sys
import time
from pathlib import Path

sys.path.insert(0, "/app")
sys.path.insert(0, str(Path(__file__).resolve().parent))

import app as agent_app  # noqa: E402  (configures logger, provides _normalize_payload)
import script_council  # noqa: E402
from evalkit import changed_pct, pending_items  # noqa: E402

HERE = Path(__file__).resolve().parent
RAW = HERE / "raw"
MAX_ATTEMPTS = 4

_STEP = re.compile(r"req=(\S+) step=(\d)/2 agent=\S+ .*?duration_ms=(\d+)")
_DONE = re.compile(r"req=(\S+) done total_ms=(\d+) .*?editor_changed_pct=([\d.]+)")


class LogCapture(logging.Handler):
    def __init__(self):
        super().__init__(level=logging.INFO)
        self.by_req: dict[str, dict] = {}

    def emit(self, record):
        try:
            msg = record.getMessage()
        except Exception:
            return
        m = _STEP.search(msg)
        if m:
            key = "writer_ms" if m.group(2) == "1" else "editor_ms"
            self.by_req.setdefault(m.group(1), {})[key] = int(m.group(3))
            return
        m = _DONE.search(msg)
        if m:
            d = self.by_req.setdefault(m.group(1), {})
            d["total_ms"] = int(m.group(2))
            d["editor_changed_pct"] = float(m.group(3))


def _is_rate_error(exc: Exception) -> bool:
    text = str(exc).lower()
    return any(k in text for k in ("429", "rate", "connection", "timeout", "timed out"))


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

    capture = LogCapture()
    logging.getLogger("ai_idol.script_council").addHandler(capture)

    holder: dict = {}
    original_build = script_council.build_script_council

    def spy(payload, on_task_done=None):
        crew, inputs = original_build(payload, on_task_done=on_task_done)
        holder["crew"] = crew
        return crew, inputs

    script_council.build_script_council = spy

    data = json.loads((HERE / "inputs.json").read_text(encoding="utf-8"))
    items = {str(it["pid"]): it for it in data["items"]}
    todo = pending_items(list(items), "B2_council", RAW)
    if args.limit > 0:
        todo = todo[: args.limit]
    model = os.getenv("AI_IDOL_GROQ_MODEL", "")
    print(f"[council] pending={len(todo)} model={model}", flush=True)

    for idx, pid in enumerate(todo, 1):
        out_dir = RAW / pid
        out_dir.mkdir(parents=True, exist_ok=True)
        req = f"eval-{pid}"
        base = {"pid": pid, "model": model, "gen_seconds": None, "llm_calls": 2, "error": None, "request_id": req}
        final = None
        err = None
        gen = None
        payload = agent_app._normalize_payload(items[pid]["council_payload"])
        for attempt in range(1, MAX_ATTEMPTS + 1):
            holder.clear()
            capture.by_req.pop(req, None)
            t0 = time.monotonic()
            try:
                final = script_council.run_script_council(payload, request_id=req)
                gen = round(time.monotonic() - t0, 2)
                err = None
                break
            except Exception as exc:  # noqa: BLE001
                final = None
                err = f"{type(exc).__name__}: {str(exc)[:200]}"
                if _is_rate_error(exc) and attempt < MAX_ATTEMPTS:
                    wait = max(float(getattr(exc, "retry_after_seconds", 0) or 0), 60.0)
                    print(f"[council] {idx}/{len(todo)} pid={pid} rate-limited, wait {wait:.0f}s (attempt {attempt})", flush=True)
                    time.sleep(wait)
                    continue
                break

        timing = capture.by_req.get(req, {})
        extra = {k: timing.get(k) for k in ("writer_ms", "editor_ms", "total_ms", "editor_changed_pct")}
        b1_error = err
        if final and not err:
            draft = None
            try:
                draft = _strip_fence(str(holder["crew"].tasks[0].output.raw or ""))
            except Exception as exc:  # noqa: BLE001
                b1_error = f"draft_unreadable: {type(exc).__name__}"
            if draft:
                if extra.get("editor_changed_pct") is None:
                    extra["editor_changed_pct"] = changed_pct(draft, final)
                (out_dir / "B1_writer.md").write_text(draft, encoding="utf-8")
            elif b1_error is None:
                b1_error = "draft_empty"
            (out_dir / "B2_council.md").write_text(final, encoding="utf-8")
        meta_b2 = {**base, "arm": "B2_council", "gen_seconds": gen, "error": err, **extra}
        meta_b1 = {**base, "arm": "B1_writer", "gen_seconds": gen, "error": b1_error, **extra}
        (out_dir / "B1_writer.json").write_text(json.dumps(meta_b1, ensure_ascii=False, indent=2), encoding="utf-8")
        (out_dir / "B2_council.json").write_text(json.dumps(meta_b2, ensure_ascii=False, indent=2), encoding="utf-8")
        print(f"[council] {idx}/{len(todo)} pid={pid} ok={err is None} gen_seconds={gen} "
              f"writer_ms={extra.get('writer_ms')} editor_ms={extra.get('editor_ms')} "
              f"changed={extra.get('editor_changed_pct')} error={err}", flush=True)
        if idx < len(todo):
            time.sleep(args.sleep)
    return 0


if __name__ == "__main__":
    sys.exit(main())
