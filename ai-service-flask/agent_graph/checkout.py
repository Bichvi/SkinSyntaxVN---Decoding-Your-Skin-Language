"""Explicit whole-cart draft collection using the existing authorized PHP tools."""
from __future__ import annotations

import json
import re
from typing import Any

from .router import fold
from .tools import ToolContext, build_tools

_NEGATIVE = re.compile(r"\b(?:khong|chua|huy|thoi)\b|\bdung (?:dat|mua|thanh toan|chot)\b")
_DEFAULT = re.compile(r"\b(?:dia chi (?:nha|cu|da luu|mac dinh)|dia chi trong tai khoan)\b")
_PAYMENTS = {"cod": "cod", "thanh toan khi nhan hang": "cod", "tra tien khi nhan hang": "cod", "vnpay": "vnpay", "chuyen khoan qr": "bank_transfer_qr", "chuyen khoan": "bank_transfer_qr"}


def _text(value: str) -> str:
    return " ".join(re.sub(r"[^\w\s]", " ", fold(value)).split())


def _whole_cart(value: str) -> bool:
    text = _text(value)
    return bool(
        not _NEGATIVE.search(text) and "đừng" not in value.lower() and not value.rstrip().endswith("?")
        and re.search(r"\b(?:thanh toan|dat|chot|mua)\b", text)
        and re.search(r"\b(?:tat ca|toan bo|ca gio|het gio)\b", text)
        and re.search(r"\bgio(?: hang)?\b", text)
    )


def _payment(value: str) -> str | None:
    text = re.sub(r"\b(?:minh|tui|toi|em|chon|nhe|nha|a|thanh toan bang)\b", " ", _text(value))
    return _PAYMENTS.get(" ".join(text.split()))


def _address(value: str) -> bool:
    text = _text(value)
    return bool(
        len(value) >= 10 and not value.rstrip().endswith("?")
        and re.match(r"^(?:(?:dia chi(?: giao hang| moi)?(?: la)?|giao (?:ve|toi|den)) )?\d+[a-z]?(?: \d+)* ", text)
        and ("," in value or re.search(r"\b(?:phuong|quan|huyen|xa|thanh pho|tp|tinh)\b", text))
    )


def _turns(history: list[Any]) -> list[tuple[str, str]]:
    result = []
    for item in history:
        role = getattr(item, "type", "")
        content = getattr(item, "content", "")
        if role in ("human", "ai") and isinstance(content, str):
            result.append((role, content))
    return result


def _decode(value: Any) -> dict:
    if isinstance(value, dict):
        return value
    text = str(value)
    if text.startswith("<tool_data>") and text.endswith("</tool_data>"):
        text = text[len("<tool_data>"):-len("</tool_data>")]
    try:
        decoded = json.loads(text)
        return decoded if isinstance(decoded, dict) else {}
    except (ValueError, TypeError):
        return {}


def try_checkout(ctx: ToolContext, message: str, history: list[Any]) -> bool:
    """Handle only a new, explicit whole-cart checkout; leave draft edits and ambiguous intent to the agent."""
    if ctx.state.open_draft_id:
        return False
    turns = _turns(history)
    start = next((i for i in range(len(turns) - 1, -1, -1) if turns[i][0] == "human" and _whole_cart(turns[i][1])), None)
    fresh = _whole_cart(message)
    if not fresh and start is None:
        return False
    turns = [] if fresh else turns[start:]
    prompt = _text(next((value for role, value in reversed(turns) if role == "ai"), ""))
    current = _text(message)
    # Never turn an unrelated question, cancellation, subset/quantity change, or a payment explanation into a purchase.
    collecting_prompt = any(word in prompt for word in ("dia chi", "nguoi nhan", "dien thoai", "thanh toan", "su co", "gian doan"))
    answer = _payment(message) or _DEFAULT.search(current) or _address(message)
    name_reply = "ten nguoi nhan" in prompt and 2 <= len(message.strip()) <= 100 and not message.rstrip().endswith("?")
    phone_reply = bool(re.fullmatch(r"[+\d\s().-]{8,20}", message.strip()))
    if not fresh and (not collecting_prompt or not (answer or name_reply or phone_reply) or _NEGATIVE.search(current) or "đừng" in message.lower()):
        return False

    def reply(text: str) -> bool:
        ctx.state.pending = "checkout_collecting"
        ctx.emit("token", {"text": text})
        return True

    if ctx.claims is None or not ctx.claims.has("draft:create"):
        ctx.emit("ui", {"kind": "login_required", "payload": {}})
        return reply("Bạn cần đăng nhập bằng tài khoản khách hàng để chuẩn bị đơn nháp nhé.")
    if not ctx.cart_snapshot:
        return reply("Giỏ hàng của bạn đang trống. Bạn thêm sản phẩm vào giỏ trước nhé.")

    tools = {tool.name: tool for tool in build_tools(ctx)}
    defaults = _decode(tools["get_checkout_defaults"].invoke({}))
    if defaults.get("error"):
        return reply(str(defaults.get("message") or "Chưa đọc được thông tin giao hàng. Bạn thử lại giúp mình nhé."))

    choice = None
    given: dict[str, str] = {}
    payment = None
    preceding = ""
    for role, value in [*turns, ("human", message)]:
        if role == "ai":
            preceding = _text(value)
            continue
        normalized = _text(value)
        if _DEFAULT.search(normalized):
            choice = "default"
            given = {}
        elif _address(value):
            choice = "new"
            given["dia_chi_giao_hang"] = value.strip()
        elif "dien thoai" in preceding and re.fullmatch(r"[+\d\s().-]{8,20}", value.strip()):
            given["sdt_nguoi_nhan"] = value.strip()
        elif "ten nguoi nhan" in preceding and not _whole_cart(value) and not _payment(value) and not re.fullmatch(r"[+\d\s().-]{8,20}", value.strip()):
            given["ten_nguoi_nhan"] = value.strip()
        payment = _payment(value) or payment
        preceding = ""

    missing = [field for field in defaults.get("missing", []) if field not in given]
    if choice is None:
        return reply("Bạn muốn dùng địa chỉ đã lưu trong tài khoản hay nhập địa chỉ giao hàng mới?")
    if missing:
        questions = {"ten_nguoi_nhan": "Bạn cho mình biết tên người nhận hàng nhé.", "sdt_nguoi_nhan": "Bạn cho mình biết số điện thoại người nhận nhé.", "dia_chi_giao_hang": "Bạn nhập địa chỉ giao hàng đầy đủ giúp mình nhé (số nhà, đường, phường/xã, tỉnh/thành)."}
        return reply(questions.get(missing[0], "Bạn bổ sung thông tin người nhận giúp mình nhé."))
    methods = defaults.get("methods") or ["cod", "vnpay"]
    if payment is None or payment not in methods:
        labels = {"cod": "COD (thanh toán khi nhận hàng)", "vnpay": "VNPay", "bank_transfer_qr": "chuyển khoản QR"}
        return reply("Bạn muốn thanh toán bằng hình thức nào: " + ", ".join(labels[m] for m in methods if m in labels) + "?")

    payload = {"scope": "whole_cart", "payment_method": payment, "address_choice": "new" if given else choice}
    if given:
        payload["new_address"] = given
    result = _decode(tools["prepare_order_draft"].invoke(payload))
    if result.get("error") or not isinstance(result.get("card"), dict):
        return reply(str(result.get("message") or "Chưa chuẩn bị được đơn nháp. Bạn kiểm tra lại thông tin giao hàng giúp mình nhé."))
    ctx.emit("token", {"text": "Mình đã chuẩn bị đơn nháp. Bạn kiểm tra sản phẩm, địa chỉ, tổng tiền và bấm “Xác nhận đặt hàng” trên thẻ khi đã đúng nhé."})
    return True
