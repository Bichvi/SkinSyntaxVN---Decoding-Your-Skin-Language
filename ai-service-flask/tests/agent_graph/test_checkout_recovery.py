"""Draft-only checkout remains usable when the language-model provider is unavailable."""
from __future__ import annotations

import pytest
from langchain_core.messages import AIMessage, HumanMessage

from agent_graph import audit
from agent_graph.auth import AgentClaims
from agent_graph.graph import build_graph, run_turn
from agent_graph.state import ConvState
from agent_graph.tools import ToolContext
from fakes import FakeGraphTools, FakePhp

START = "thanh toán tất cả sản phẩm trong giỏ hàng cho tui"
ADDRESS = "12 Đường Thử Nghiệm, phường Mẫu, TP.HCM"
PAYMENT_QUESTION = "Bạn muốn thanh toán bằng hình thức nào: COD, VNPay hay chuyển khoản QR?"


@pytest.fixture(autouse=True)
def no_audit_io(monkeypatch):
    monkeypatch.setattr(audit, "record", lambda *_args, **_kwargs: None)


def history(*turns):
    return [HumanMessage(content=text) if index % 2 == 0 else AIMessage(content=text) for index, text in enumerate(turns)]


def context(*, guest=False, scopes=("chat", "draft:create"), php=None):
    return ToolContext(
        claims=None if guest else AgentClaims("fixture", "checkout@example.test", "sid", scopes, 2_000_000_000, "jti"),
        php=php or FakePhp({
            "internal_agent_checkout_defaults": {"receiver": {"ten_nguoi_nhan": "N***", "sdt_nguoi_nhan": "09xx xxx 123", "dia_chi_giao_hang": "…, Mẫu"}, "missing": [], "methods": ["cod", "vnpay"]},
            "internal_agent_draft": {"ok": True, "card": {"draft_id": "fixture-draft", "expires_at": 2_000_000_000}},
        }),
        cart_snapshot=[{"id": "p1", "name": "Sản phẩm mẫu", "qty": 2, "unit_price": 100000}],
        emit=lambda *_args: None, state=ConvState(), graph_tools=FakeGraphTools(),
        text_search=lambda _request: {"sections": []},
    )


def run(message, *, turns=None, ctx=None):
    ctx = ctx or context()
    class NoRouter:
        def invoke(self, *_args):
            pytest.fail("Explicit checkout must not need a model provider")
    graph = build_graph(NoRouter(), lambda _tools: pytest.fail("Checkout must not need agent LLM"), lambda *_args: pytest.fail("No legacy checkout"))
    events = list(run_turn(graph, message=message, ctx=ctx, history=turns or [], recent_turns=[], legacy_payload={}))
    assert events[-1][0] == "done"
    assert not any(name == "error" for name, _ in events)
    assert all("confirm" not in route for route, _ in ctx.php.calls)
    return ctx, events, "".join(payload["text"] for name, payload in events if name == "token")


def test_explicit_whole_cart_checkout_asks_address_without_provider():
    ctx, events, text = run(START)
    assert "địa chỉ" in text.lower()
    assert not any(route == "internal_agent_draft" for route, _ in ctx.php.calls)
    assert ctx.state.pending == "checkout_collecting"


def test_saved_address_choice_asks_supported_payment_without_provider():
    ctx, _, text = run("địa chỉ nhà tui", turns=history(START, "Bạn muốn giao tới địa chỉ nào?"))
    assert "COD" in text and "VNPay" in text
    assert "QR" not in text
    assert not any(route == "internal_agent_draft" for route, _ in ctx.php.calls)


def test_cod_after_explicit_custom_address_creates_only_a_draft():
    ctx, events, text = run("COD", turns=history(START, "Bạn muốn giao tới địa chỉ nào?", "địa chỉ nhà tui", "Bạn cung cấp địa chỉ chi tiết nhé", ADDRESS, PAYMENT_QUESTION))
    calls = [payload for route, payload in ctx.php.calls if route == "internal_agent_draft"]
    assert len(calls) == 1
    assert calls[0]["scope"] == "whole_cart" and calls[0]["payment_method"] == "cod"
    assert calls[0]["address_choice"] == "new"
    assert calls[0]["new_address"] == {"dia_chi_giao_hang": ADDRESS}
    assert calls[0]["cart_snapshot"] == ctx.cart_snapshot
    assert any(name == "ui" and payload["kind"] == "draft_card" for name, payload in events)
    assert ctx.state.open_draft_id == "fixture-draft"
    assert "nháp" in text and "đặt hàng thành công" not in text


@pytest.mark.parametrize("payment,expected", [("COD", "cod"), ("VNPay", "vnpay")])
def test_payment_reply_uses_server_default_without_copying_masked_fields(payment, expected):
    ctx, _, _ = run(payment, turns=history(START, "Chọn địa chỉ nhé", "dùng địa chỉ đã lưu", PAYMENT_QUESTION))
    payload = next(payload for route, payload in ctx.php.calls if route == "internal_agent_draft")
    assert payload["address_choice"] == "default" and payload["payment_method"] == expected
    assert not payload.get("new_address")


def test_backend_stock_validation_is_shown_and_never_claims_a_draft():
    php = context().php
    php.responses["internal_agent_draft"] = {"error": "out_of_stock", "message": "Sản phẩm không đủ hàng."}
    ctx, events, text = run("COD", turns=history(START, "Chọn địa chỉ", "địa chỉ đã lưu", PAYMENT_QUESTION), ctx=context(php=php))
    assert "không đủ hàng" in text
    assert not any(name == "ui" and payload["kind"] == "draft_card" for name, payload in events)


@pytest.mark.parametrize("guest,scopes", [(True, ()), (False, ("chat",))])
def test_guest_or_missing_scope_cannot_make_a_draft(guest, scopes):
    ctx, events, _ = run(START, ctx=context(guest=guest, scopes=scopes))
    assert not ctx.php.calls
    assert any(name == "ui" and payload["kind"] == "login_required" for name, payload in events)


def test_empty_cart_has_no_draft_or_provider_call():
    ctx = context(); ctx.cart_snapshot = []
    _, _, text = run(START, ctx=ctx)
    assert "trống" in text and not ctx.php.calls


@pytest.mark.parametrize("message,turns", [
    ("COD", []),
    ("COD là gì?", history(START, PAYMENT_QUESTION)),
    ("không đặt nữa", history(START, PAYMENT_QUESTION)),
    ("đừng đặt cả giỏ hàng", []),
    ("chỉ đặt 1 sản phẩm thôi", history(START, PAYMENT_QUESTION)),
    ("kem dưỡng 239 có tốt không?", history(START, "Bạn nhập địa chỉ nhé")),
])
def test_unrelated_or_ambiguous_requests_do_not_enter_checkout(message, turns):
    from agent_graph.checkout import try_checkout
    ctx = context()
    assert try_checkout(ctx, message, turns) is False
    assert not ctx.php.calls


def test_malformed_draft_read_is_never_silently_replaced():
    from agent_graph.checkout import try_checkout
    ctx = context(); ctx.state.open_draft_id = "already-open"
    assert try_checkout(ctx, "COD", history(START, PAYMENT_QUESTION)) is True
    assert ctx.php.calls == [("internal_agent_draft", {"draft_id": "already-open"})]
    assert ctx.state.open_draft_id == "already-open"


def test_missing_receiver_fields_are_collected_before_draft():
    ctx = context()
    ctx.php.responses["internal_agent_checkout_defaults"]["missing"] = ["ten_nguoi_nhan", "sdt_nguoi_nhan"]
    turns = history(START, "Bạn nhập địa chỉ nhé", ADDRESS, "Bạn cho mình biết tên người nhận hàng nhé.", "Người Nhận Mẫu", "Bạn cho mình biết số điện thoại người nhận nhé.", "0900000000", PAYMENT_QUESTION)
    ctx, _, _ = run("COD", ctx=ctx, turns=turns)
    payload = next(payload for route, payload in ctx.php.calls if route == "internal_agent_draft")
    assert payload["new_address"] == {"dia_chi_giao_hang": ADDRESS, "ten_nguoi_nhan": "Người Nhận Mẫu", "sdt_nguoi_nhan": "0900000000"}


def test_repository_reference_is_allowlisted():
    from chatbot_service.conversation_repository import draft_reference
    assert draft_reference({"kind": "draft_card", "payload": {"draft_id": "a" * 32, "receiver": "private", "csrf": "private"}}) == {"kind": "draft_card", "payload": {"draft_id": "a" * 32}}
    for value in (None, [], {"kind": "draft_card", "payload": []}, {"kind": "draft_card", "payload": {"draft_id": "bad"}}):
        assert draft_reference(value) is None


RECEIVER_QUESTION = "Bạn vui lòng cung cấp thêm tên người nhận và số điện thoại để mình hoàn thiện đơn nháp nhé."
FAILURE = "Mình gặp sự cố khi xử lý yêu cầu. Bạn thử lại giúp mình nhé."


@pytest.mark.parametrize("answer", ["Người Mẫu và 0900000000", "Tên người nhận: Người Mẫu, số điện thoại: 0900000000", "0900000000 - Người Mẫu"])
def test_combined_receiver_reply_prepares_draft_without_provider(answer):
    ctx = context()
    ctx.php.responses["internal_agent_checkout_defaults"]["missing"] = ["ten_nguoi_nhan", "sdt_nguoi_nhan"]
    _, _, _ = run(answer, ctx=ctx, turns=history(START, "Bạn nhập địa chỉ nhé", ADDRESS, PAYMENT_QUESTION, "COD", RECEIVER_QUESTION))
    payload = next(p for route, p in ctx.php.calls if route == "internal_agent_draft" and p.get("scope"))
    assert payload["new_address"] == {"dia_chi_giao_hang": ADDRESS, "ten_nguoi_nhan": "Người Mẫu", "sdt_nguoi_nhan": "0900000000"}
    assert payload["payment_method"] == "cod"


def test_long_checkout_and_retry_keeps_receiver_question_without_expanding_model_history():
    ctx = context()
    full = history(START, "Bạn nhập địa chỉ nhé", ADDRESS, PAYMENT_QUESTION, "COD", RECEIVER_QUESTION,
                   *(["Người Mẫu và 0900000000", FAILURE] * 6))
    ctx.checkout_turns = [(m.type, m.content) for m in full]
    run("Người Mẫu và 0900000000", ctx=ctx, turns=full[-10:])
    payload = next(p for route, p in ctx.php.calls if route == "internal_agent_draft" and p.get("scope"))
    assert payload["new_address"]["dia_chi_giao_hang"] == ADDRESS
    assert payload["new_address"]["ten_nguoi_nhan"] == "Người Mẫu"
    assert payload["new_address"]["sdt_nguoi_nhan"] == "0900000000"


class ResumeDraftPhp(FakePhp):
    def __init__(self, read_result):
        super().__init__(context().php.responses)
        self.read_result = read_result

    def call(self, route, payload=None):
        if route == "internal_agent_draft" and payload and "draft_id" in payload and "scope" not in payload:
            self.calls.append((route, payload))
            if isinstance(self.read_result, Exception):
                raise self.read_result
            return self.read_result
        return super().call(route, payload)


def test_completed_draft_restores_order_and_never_prepares_another():
    receipt = {'status': 'created', 'draft_id': 'completed-draft', 'order_id': 701, 'tracking_url': 'index.php?r=hoso#tab-orders'}
    ctx = context(php=ResumeDraftPhp({'ok': True, 'status': 'created', 'receipt': receipt}))
    ctx.state = ConvState(open_draft_id='completed-draft', open_draft_qty={'p1': 2}, open_draft_deadline=1)
    _, events, _ = run('Người Mẫu và 0900000000', ctx=ctx, turns=history(START, RECEIVER_QUESTION))
    assert any(kind == 'ui' and value.get('kind') == 'order_created' for kind, value in events)
    assert 'Đã tạo thành công đơn hàng #701' in ''.join(value.get('text', '') for kind, value in events if kind == 'token')
    assert not any(payload.get('scope') for route, payload in ctx.php.calls if route == 'internal_agent_draft')
    assert ctx.state.open_draft_id is None


def test_expired_reference_is_checked_then_rebuilt_with_explicit_receiver():
    from agent_graph.php_client import PhpError
    ctx = context(php=ResumeDraftPhp(PhpError(404, "Not found")))
    ctx.state = ConvState(open_draft_id="expired-draft", open_draft_deadline=1, open_draft_qty={"p1": 9})
    run("Người Mẫu và 0900000000", ctx=ctx, turns=history(START, "Nhập địa chỉ", ADDRESS, PAYMENT_QUESTION, "COD", RECEIVER_QUESTION))
    reads = [p for route, p in ctx.php.calls if route == "internal_agent_draft" and "draft_id" in p]
    drafts = [p for route, p in ctx.php.calls if route == "internal_agent_draft" and p.get("scope")]
    assert reads == [{"draft_id": "expired-draft"}]
    assert len(drafts) == 1 and drafts[0]["replaces"] is None
    assert not drafts[0].get("qty") and drafts[0]["cart_snapshot"] == ctx.cart_snapshot
    assert drafts[0]["new_address"]["sdt_nguoi_nhan"] == "0900000000"
    assert ctx.state.open_draft_id == "fixture-draft"


def test_active_card_is_reused_without_extending_expiry_or_creating_another_draft():
    card = {"draft_id": "active-draft", "server_now": 100, "expires_at": 200, "payment_method": "cod", "items": [{"id": "p1", "qty": 2}]}
    ctx = context(php=ResumeDraftPhp({"ok": True, "card": card}))
    ctx.state.open_draft_id = "active-draft"
    ctx.checkout_turns = [(m.type, m.content) for m in history(START, "Chọn địa chỉ", "địa chỉ đã lưu", PAYMENT_QUESTION)] + [("draft", "active-draft")]
    _, events, _ = run("COD", ctx=ctx, turns=history(START, "Chọn địa chỉ", "địa chỉ đã lưu", PAYMENT_QUESTION))
    assert ctx.php.calls == [("internal_agent_draft", {"draft_id": "active-draft"})]
    assert next(p["payload"] for e, p in events if e == "ui" and p.get("kind") == "draft_card") == card


@pytest.mark.parametrize("status", [403, 503])
def test_draft_read_denial_or_outage_never_clears_reference_or_creates_a_new_draft(status):
    from agent_graph.php_client import PhpError
    ctx = context(php=ResumeDraftPhp(PhpError(status, "Unavailable")))
    ctx.state.open_draft_id = "protected-draft"
    run("COD", ctx=ctx, turns=history(START, "Chọn địa chỉ", "địa chỉ đã lưu", PAYMENT_QUESTION))
    assert ctx.state.open_draft_id == "protected-draft"
    assert ctx.php.calls == [("internal_agent_draft", {"draft_id": "protected-draft"})]


def test_cancelled_whole_cart_context_does_not_restart_on_a_later_cod():
    from agent_graph.checkout import try_checkout
    ctx = context()
    assert try_checkout(ctx, "COD", history(START, PAYMENT_QUESTION, "không đặt nữa", "Đã dừng chuẩn bị đơn.")) is False
    assert not ctx.php.calls


def test_server_context_keeps_only_latest_checkout_and_valid_assistant_references():
    from agent_graph.checkout import conversation_checkout_turns
    ref = {"kind": "draft_card", "payload": {"draft_id": "a" * 32, "receiver": "never-copy"}}
    result = conversation_checkout_turns({"messages": [
        {"role": "user", "content": START},
        {"role": "assistant", "content": "old"},
        {"role": "user", "content": START, "agent_ui": ref},
        {"role": "assistant", "content": "prepared", "agent_ui": ref},
    ]})
    assert result == [("human", START), ("ai", "prepared"), ("draft", "a" * 32)]
    assert "never-copy" not in str(result)
    assert conversation_checkout_turns({"messages": [{"role": "user", "content": START}] + [{"role": "assistant", "content": "later"}] * 120}) == []


@pytest.mark.parametrize("renew_message", ["chuẩn bị lại đơn nháp", "tạo lại", "tạo lại đơn nháp giúp tui", "tui muốn tạo lại đơn nháp"])
def test_expired_reference_can_be_renewed_explicitly_from_owned_history(renew_message):
    from agent_graph.php_client import PhpError
    ctx = context(php=ResumeDraftPhp(PhpError(410, "Expired")))
    ctx.checkout_turns = [(m.type, m.content) for m in history(START, "Nhập địa chỉ", ADDRESS, PAYMENT_QUESTION, "COD", "Đã chuẩn bị đơn nháp")]
    ctx.checkout_turns.append(("draft", "a" * 32))
    run(renew_message, ctx=ctx)
    drafts = [p for route, p in ctx.php.calls if route == "internal_agent_draft" and p.get("scope")]
    assert len(drafts) == 1 and drafts[0]["payment_method"] == "cod"
    assert drafts[0]["new_address"]["dia_chi_giao_hang"] == ADDRESS
    assert not drafts[0]["new_address"].get("ten_nguoi_nhan")


def test_phone_only_answer_does_not_become_receiver_name():
    ctx = context()
    ctx.php.responses["internal_agent_checkout_defaults"]["missing"] = ["ten_nguoi_nhan", "sdt_nguoi_nhan"]
    _, _, text = run("0900000000", ctx=ctx, turns=history(START, "Bạn nhập địa chỉ nhé", ADDRESS, PAYMENT_QUESTION, "COD", RECEIVER_QUESTION))
    assert "tên người nhận" in text and not any(p.get("scope") for route, p in ctx.php.calls if route == "internal_agent_draft")


def test_explicit_receiver_change_after_active_card_revalidates_through_existing_tool():
    card = {"draft_id": "active-draft", "server_now": 100, "expires_at": 200, "payment_method": "cod"}
    ctx = context(php=ResumeDraftPhp({"ok": True, "card": card}))
    ctx.state.open_draft_id = "active-draft"
    ctx.checkout_turns = [(m.type, m.content) for m in history(START, "Chọn địa chỉ", "địa chỉ đã lưu", PAYMENT_QUESTION, "COD", "Đã chuẩn bị đơn nháp")]
    ctx.checkout_turns += [("draft", "active-draft"), ("ai", RECEIVER_QUESTION)]
    run("Người Mới và 0911111111", ctx=ctx)
    payload = next(p for route, p in ctx.php.calls if route == "internal_agent_draft" and p.get("scope"))
    assert payload["replaces"] == "active-draft" and payload["new_address"] == {"ten_nguoi_nhan": "Người Mới", "sdt_nguoi_nhan": "0911111111"}


def test_receiver_name_is_not_mistaken_for_a_subset_purchase_intent():
    ctx = context()
    turns = history(START, "Bạn nhập địa chỉ nhé", ADDRESS, RECEIVER_QUESTION, "Nguyễn Chí Đạt và 0900000000", PAYMENT_QUESTION)
    run("COD", ctx=ctx, turns=turns)
    payload = next(p for route, p in ctx.php.calls if route == "internal_agent_draft" and p.get("scope"))
    assert payload["new_address"]["ten_nguoi_nhan"] == "Nguyễn Chí Đạt"


@pytest.mark.parametrize("changed_before", [True, False])
def test_subset_change_is_not_treated_as_a_name_answer_or_whole_cart_checkout(changed_before):
    from agent_graph.checkout import try_checkout
    turns = history(START, "Nhập địa chỉ", ADDRESS, RECEIVER_QUESTION)
    if changed_before:
        turns += history("chỉ đặt 1 sản phẩm thôi", PAYMENT_QUESTION)
    ctx = context()
    assert try_checkout(ctx, "COD" if changed_before else "chỉ đặt 1 sản phẩm thôi", turns) is False
    assert not ctx.php.calls


def test_acknowledgement_is_not_saved_as_a_receiver_name():
    ctx = context()
    ctx.php.responses["internal_agent_checkout_defaults"]["missing"] = ["ten_nguoi_nhan"]
    _, _, text = run("ok", ctx=ctx, turns=history(START, "Nhập địa chỉ", ADDRESS, PAYMENT_QUESTION, "COD", RECEIVER_QUESTION))
    assert "tên người nhận" in text and not any(p.get("scope") for route, p in ctx.php.calls if route == "internal_agent_draft")
