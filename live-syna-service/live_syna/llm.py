"""LLM client construction and a cooldown-aware pool (no network at build time)."""

from __future__ import annotations

import logging
import threading
import time
from typing import Callable, Sequence

logger = logging.getLogger("live_syna")

GROQ_BASE_URL = "https://api.groq.com/openai/v1"
GROQ_MODELS = ("openai/gpt-oss-120b", "openai/gpt-oss-20b")
GEMINI_MODELS = ("gemini-flash-latest", "gemini-flash-lite-latest", "gemini-2.5-flash")
COOLDOWN_S = 300


def build_clients(groq_api_keys: Sequence[str], google_api_keys: Sequence[str]) -> list:
    clients: list = []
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
