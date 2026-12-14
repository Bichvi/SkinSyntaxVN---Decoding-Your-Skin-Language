"""LLM gateway: client factory, cooldown-aware pool, and the provider-specific call helpers."""

from __future__ import annotations

import logging
import threading
import time
from typing import Callable, Sequence

logger = logging.getLogger("live_syna")

GROQ_BASE_URL = "https://api.groq.com/openai/v1"
GROQ_MODELS = ("openai/gpt-oss-120b", "openai/gpt-oss-20b")
GEMINI_MODELS = ("gemini-2.5-flash", "gemini-flash-lite-latest")
COOLDOWN_S = 300


def build_clients(groq_api_keys: Sequence[str], google_api_keys: Sequence[str],
                  timeout_s: float | None = None) -> list:
    clients: list = []
    timeout_kwargs = {"timeout": timeout_s} if timeout_s else {}
    if groq_api_keys:
        try:
            from langchain_openai import ChatOpenAI

            for key in groq_api_keys:
                for model in GROQ_MODELS:
                    try:
                        clients.append(ChatOpenAI(
                            openai_api_key=key,
                            openai_api_base=GROQ_BASE_URL,
                            model_name=model,
                            temperature=0,
                            max_tokens=4096,
                            max_retries=0,
                            **timeout_kwargs,
                        ))
                    except Exception as exc:
                        logger.warning("live syna groq client skipped: %s", type(exc).__name__)
        except Exception as exc:
            logger.warning("live syna groq provider unavailable: %s", type(exc).__name__)
    if google_api_keys:
        try:
            from langchain_google_genai import ChatGoogleGenerativeAI, HarmBlockThreshold, HarmCategory

            safety = {category: HarmBlockThreshold.BLOCK_NONE for category in (
                HarmCategory.HARM_CATEGORY_HATE_SPEECH,
                HarmCategory.HARM_CATEGORY_HARASSMENT,
                HarmCategory.HARM_CATEGORY_SEXUALLY_EXPLICIT,
                HarmCategory.HARM_CATEGORY_DANGEROUS_CONTENT,
            )}
            for key in google_api_keys:
                for model in GEMINI_MODELS:
                    try:
                        clients.append(ChatGoogleGenerativeAI(
                            model=model,
                            temperature=0,
                            max_tokens=4096,
                            max_retries=0,
                            google_api_key=key,
                            safety_settings=safety,
                            **timeout_kwargs,
                        ))
                    except Exception as exc:
                        logger.warning("live syna gemini client skipped: %s", type(exc).__name__)
        except Exception as exc:
            logger.warning("live syna gemini provider unavailable: %s", type(exc).__name__)
    return clients


class LlmPool:
    def __init__(self, clients: list, cooldown_s: float = COOLDOWN_S,
                 clock: Callable[[], float] = time.time):
        self._clients = list(clients)
        self._cooldown_s = cooldown_s
        self._clock = clock
        self._until: dict[int, float] = {}
        self._lock = threading.Lock()

    def available(self) -> list:
        now = self._clock()
        with self._lock:
            return [c for c in self._clients if self._until.get(id(c), 0.0) <= now]

    def mark_cooldown(self, client) -> None:
        with self._lock:
            self._until[id(client)] = self._clock() + self._cooldown_s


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


def complete(client, prompt: str) -> str:
    """Send one prompt to a client and return the plain text of its reply."""
    from langchain_core.messages import HumanMessage

    return _content_text(client.invoke([HumanMessage(content=prompt)]))


def is_rate_limited(exc: BaseException) -> bool:
    low = str(exc).lower()
    return "429" in low or "resource_exhausted" in low or "quota" in low


def model_name(client) -> str:
    return str(getattr(client, "model_name", None) or getattr(client, "model", None) or "unknown")


def error_summary(exc: BaseException) -> str:
    """Exception class plus an integer HTTP status when exposed; never the message text."""
    status = getattr(exc, "status_code", None)
    if not isinstance(status, int) or isinstance(status, bool):
        status = getattr(exc, "code", None)
    name = type(exc).__name__
    return f"{name} status={status}" if isinstance(status, int) and not isinstance(status, bool) else name
