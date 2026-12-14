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
