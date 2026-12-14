"""Environment-driven settings for live-syna-service."""

from __future__ import annotations

import os
from dataclasses import dataclass
from typing import Mapping

DEFAULT_BUDGET_S = 12.0


def _clean(env: Mapping[str, str], name: str) -> str:
    return str(env.get(name, "") or "").strip()


def _budget(raw: str) -> float:
    try:
        value = float(raw)
    except ValueError:
        return DEFAULT_BUDGET_S
    return value if value > 0 else DEFAULT_BUDGET_S


def _split_keys(raw: str) -> tuple[str, ...]:
    keys: list[str] = []
    for part in raw.split(","):
        part = part.strip()
        if part and part not in keys:
            keys.append(part)
    return tuple(keys)


@dataclass(frozen=True)
class Settings:
    service_token: str
    groq_api_keys: tuple[str, ...]
    google_api_keys: tuple[str, ...]
    llm_budget_s: float

    @classmethod
    def from_env(cls, env: Mapping[str, str] | None = None) -> "Settings":
        env = os.environ if env is None else env
        return cls(
            service_token=_clean(env, "LIVE_SYNA_SERVICE_TOKEN"),
            groq_api_keys=_split_keys(_clean(env, "LIVE_SYNA_GROQ_API_KEY")),
            google_api_keys=_split_keys(_clean(env, "LIVE_SYNA_GOOGLE_API_KEYS")),
            llm_budget_s=_budget(_clean(env, "LIVE_SYNA_LLM_BUDGET_S")),
        )
