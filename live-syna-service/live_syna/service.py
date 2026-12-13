"""One-shot LLM answer grounded in the live session's products."""

from __future__ import annotations

import concurrent.futures as _cf
import json
import logging
import re
import time
from typing import Callable

from .prompt import build_prompt

logger = logging.getLogger("live_syna")

_THINK_RE = re.compile(r"<think>.*?</think>", re.DOTALL)
_FENCE_RE = re.compile(r"```(?:json)?\s*(.*?)```", re.DOTALL | re.IGNORECASE)


def parse_output(text: str) -> dict | None:
    if not isinstance(text, str):
        return None
    text = _THINK_RE.sub("", text).strip()
    candidates = []
    fence = _FENCE_RE.search(text)
    if fence:
        candidates.append(fence.group(1).strip())
    candidates.append(text)
    start, end = text.find("{"), text.rfind("}")
    if start != -1 and end > start:
        candidates.append(text[start:end + 1])
    for cand in candidates:
        try:
            data = json.loads(cand)
        except (ValueError, TypeError):
            continue
        if not isinstance(data, dict):
            continue
        answer = data.get("answer")
        if not isinstance(answer, str) or not answer.strip():
            continue
        ids = data.get("product_ids")
        if not isinstance(ids, list):
            ids = []
        return {"answer": answer.strip(), "product_ids": [str(i) for i in ids if i not in (None, "")]}
    return None


def _content_text(response) -> str:
    content = getattr(response, "content", response)
    if isinstance(content, str):
        return content
    if isinstance(content, list):
        parts = []
        for block in content:
            if isinstance(block, str):
                parts.append(block)
            elif isinstance(block, dict) and isinstance(block.get("text"), str):
                parts.append(block["text"])
        return "".join(parts)
    return ""


class LiveSynaService:
    def __init__(self, llm_provider: Callable[[], list], budget_s: float,
                 on_rate_limit: Callable[[object], None] | None = None):
        self._provider = llm_provider
        self._budget_s = budget_s
        self._on_rate_limit = on_rate_limit

    def answer(self, question: str, products: list[dict]) -> dict:
        started = time.time()
        budget = self._budget_s
        deadline = started + budget
        prompt = build_prompt(question, products)
        try:
            from langchain_core.messages import HumanMessage

            messages = [HumanMessage(content=prompt)]
        except Exception:  # langchain absent (tests with fake LLMs)
            messages = [prompt]
        try:
            llms = list(self._provider() or [])
        except Exception as exc:
            logger.error("live syna llm provider failed: %s", type(exc).__name__)
            return {"ok": False, "reason": "llm_unavailable"}

        got_text = False
        for llm in llms:
            remaining = deadline - time.time()
            if remaining <= 0:
                break
            executor = _cf.ThreadPoolExecutor(max_workers=1)
            try:
                future = executor.submit(llm.invoke, messages)
                try:
                    response = future.result(timeout=remaining)
                except _cf.TimeoutError:
                    logger.warning("live syna llm timeout")
                    break
                finally:
                    executor.shutdown(wait=False)
                text = _THINK_RE.sub("", _content_text(response)).strip()
                if not text:
                    continue
                got_text = True
                parsed = parse_output(text)
                if parsed:
                    return {"ok": True, "answer": parsed["answer"], "product_ids": parsed["product_ids"],
                            "took_ms": int((time.time() - started) * 1000)}
                break  # one successful call only; output unusable
            except Exception as exc:
                low = str(exc).lower()
                if "429" in low or "resource_exhausted" in low or "quota" in low:
                    if self._on_rate_limit:
                        try:
                            self._on_rate_limit(llm)
                        except Exception as cb_exc:
                            logger.error("live syna rate-limit callback failed: %s", type(cb_exc).__name__)
                logger.warning("live syna llm failed: %s", type(exc).__name__)
        return {"ok": False, "reason": "invalid_output" if got_text else "llm_unavailable"}

