from live_syna.llm import GEMINI_MODELS, GROQ_MODELS, LlmPool, build_clients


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
    assert build_clients("", ()) == []


def test_build_clients_order():
    clients = build_clients("g", ("k1", "k2"))
    assert len(clients) == 2 + 2 * 3
    names = [getattr(c, "model_name", None) or getattr(c, "model") for c in clients]
    assert names[:2] == list(GROQ_MODELS)
    expected = list(GEMINI_MODELS) * 2
    assert all(n.endswith(m) for n, m in zip(names[2:], expected))
    keys = [c.google_api_key.get_secret_value() for c in clients[2:]]
    assert keys == ["k1"] * 3 + ["k2"] * 3
