"""One-shot LLM answer grounded in the live session's products."""

from __future__ import annotations

import concurrent.futures as _cf
import json
import logging
import os
import re
import time
from typing import Callable

from .prompt import build_prompt

logger = logging.getLogger("live_syna_service")

_THINK_RE = re.compile(r"<think>.*?</think>", re.DOTALL)
_FENCE_RE = re.compile(r"```(?:json)?\s*(.*?)```", re.DOTALL | re.IGNORECASE)


def _default_budget() -> float:
    try:
        return float(os.getenv("LIVE_SYNA_LLM_BUDGET_S", "12"))
    except ValueError:
        return 12.0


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


def _default_llm_provider() -> list:
    from chatbot_service import chatbot_flask  # lazy: heavy import with side effects

    now = time.time()
    return [l for l in chatbot_flask.get_llms() if chatbot_flask._get_llm_cooldown(l) <= now]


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


def _mark_cooldown(llm) -> None:
    try:
        from chatbot_service import chatbot_flask

        chatbot_flask._set_llm_cooldown(llm)
    except Exception:  # pragma: no cover - best effort
        pass


class LiveSynaService:
    def __init__(self, llm_provider: Callable[[], list] | None = None, budget_s: float | None = None):
        self._provider = llm_provider or _default_llm_provider
        self._budget_s = budget_s

    def answer(self, question: str, products: list[dict]) -> dict:
        started = time.time()
        budget = self._budget_s if self._budget_s is not None else _default_budget()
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
                    _mark_cooldown(llm)
                logger.warning("live syna llm failed: %s", type(exc).__name__)
        return {"ok": False, "reason": "invalid_output" if got_text else "llm_unavailable"}


_default_service: LiveSynaService | None = None


def get_default_service() -> LiveSynaService:
    global _default_service
    if _default_service is None:
        _default_service = LiveSynaService()
    return _default_service
