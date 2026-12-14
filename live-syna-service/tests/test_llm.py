from live_syna.llm import (GEMINI_MODELS, GROQ_MODELS, LlmPool, build_clients, complete,
                           is_rate_limited, model_name)


def test_pool_cooldown_expires():
    now = [0.0]
    a, b = object(), object()
    pool = LlmPool([a, b], cooldown_s=300, clock=lambda: now[0])
    pool.mark_cooldown(a)
    now[0] = 10
    assert pool.available() == [b]
    now[0] = 301
    assert pool.available() == [a, b]


def test_build_clients_empty_without_keys():
    assert build_clients((), ()) == []


def test_build_clients_order():
    clients = build_clients(("g1", "g2"), ("k1",))
    n_groq = 2 * len(GROQ_MODELS)
    assert len(clients) == n_groq + 1 * len(GEMINI_MODELS)
    names = [getattr(c, "model_name", None) or getattr(c, "model") for c in clients]
    assert names[:n_groq] == list(GROQ_MODELS) * 2
    assert all(n.endswith(m) for n, m in zip(names[n_groq:], GEMINI_MODELS))
    groq_keys = [c.openai_api_key.get_secret_value() for c in clients[:n_groq]]
    assert groq_keys == ["g1"] * 2 + ["g2"] * 2
    keys = [c.google_api_key.get_secret_value() for c in clients[n_groq:]]
    assert keys == ["k1"] * len(GEMINI_MODELS)


def test_gemini_models_skip_slow_model():
    assert GEMINI_MODELS == ("gemini-2.5-flash", "gemini-flash-lite-latest")
    assert "gemini-flash-latest" not in GEMINI_MODELS


class _Resp:
    def __init__(self, content):
        self.content = content


class _Client:
    def __init__(self, content):
        self.content, self.seen = content, None

    def invoke(self, messages):
        self.seen = messages
        return _Resp(self.content)


def test_complete_returns_string_content():
    client = _Client("xin chào")
    assert complete(client, "prompt?") == "xin chào"
    assert client.seen[0].content == "prompt?"


def test_complete_joins_text_blocks():
    client = _Client([{"type": "text", "text": "a"}, "b", {"type": "x"}, {"text": "c"}])
    assert complete(client, "p") == "abc"


def test_complete_unknown_content_is_empty():
    assert complete(_Client(None), "p") == ""


def test_is_rate_limited():
    assert is_rate_limited(Exception("Error code: 429 - too many"))
    assert is_rate_limited(Exception("RESOURCE_EXHAUSTED: slow down"))
    assert is_rate_limited(Exception("You exceeded your current quota"))
    assert not is_rate_limited(RuntimeError("connection reset"))


def test_model_name_reads_either_attribute():
    class A:
        model_name = "m1"

    class B:
        model = "m2"

    assert model_name(A()) == "m1" and model_name(B()) == "m2" and model_name(object()) == "unknown"


def test_build_clients_carry_timeout():
    clients = build_clients(("g1",), ("k1",), timeout_s=7.5)
    assert clients
    for c in clients:
        value = getattr(c, "request_timeout", None) or getattr(c, "timeout", None)
        assert value == 7.5
