import pytest

from config import Settings


def test_settings_strip_and_split():
    s = Settings.from_env({"LIVE_SYNA_SERVICE_TOKEN": " tok\r", "LIVE_SYNA_GROQ_API_KEY": " g ",
                           "LIVE_SYNA_GOOGLE_API_KEYS": "a, b,,a ,\r", "LIVE_SYNA_LLM_BUDGET_S": "8"})
    assert (s.service_token, s.groq_api_key, s.google_api_keys, s.llm_budget_s) == ("tok", "g", ("a", "b"), 8.0)


def test_settings_ignores_chatbot_keys():
    s = Settings.from_env({"GROQ_API_KEY": "x", "GOOGLE_API_KEY": "y", "GOOGLE_API_KEYS": "z", "SEARCH_INTERNAL_TOKEN": "t"})
    assert (s.service_token, s.groq_api_key, s.google_api_keys) == ("", "", ())


@pytest.mark.parametrize("raw", ["", "abc", "0", "-3"])
def test_budget_falls_back_to_12(raw):
    assert Settings.from_env({"LIVE_SYNA_LLM_BUDGET_S": raw}).llm_budget_s == 12.0
