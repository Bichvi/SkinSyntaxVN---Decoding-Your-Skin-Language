"""Explicit whole-cart draft collection using the existing authorized PHP tools."""
from __future__ import annotations

import json
import re
from typing import Any

from .router import fold
from .php_client import PhpError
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


def conversation_checkout_turns(conversation: dict | None) -> list[tuple[str, str]]:
    """Bounded, server-owned context; the model still receives its existing short window."""
    if not isinstance(conversation, dict) or not isinstance(conversation.get("messages"), list):
        return []
    turns = []
    for item in conversation["messages"][-120:]:
        if not isinstance(item, dict) or not isinstance(item.get("content"), str):
            continue
        role = {"user": "human", "assistant": "ai"}.get(item.get("role"))
        if role is None:
            continue
        turns.append((role, item["content"][:2000]))
        reference = item.get("agent_ui")
        if role == "ai" and isinstance(reference, dict) and reference.get("kind") == "draft_card":
            payload = reference.get("payload")
            draft_id = payload.get("draft_id") if isinstance(payload, dict) else None
            if isinstance(draft_id, str) and re.fullmatch(r"[a-f0-9]{32}", draft_id):
                turns.append(("draft", draft_id))
    start = next((i for i in range(len(turns) - 1, -1, -1) if turns[i][0] == "human" and _whole_cart(turns[i][1])), None)
    return turns[start:] if start is not None else []


def _prompt(value: str) -> bool:
    text = _text(value)
    return any(word in text for word in ("dia chi", "nguoi nhan", "dien thoai", "thanh toan")) and (
        "?" in value or any(word in text for word in ("ban muon", "chon ", "nhap ", "cung cap", "cho minh biet"))
    )


def _receiver_fields(value: str, prompt: str) -> dict[str, str]:
    """Accept literal receiver answers, including name + phone in either order."""
    if "?" in value:
        return {}
    fields = {}
    phone = re.search(r"(?<![\w\d])(?:\+?84|0)(?:[ .-]?\d){9}(?!\d)", value)
    asks_name = "ten nguoi nhan" in prompt
    asks_phone = "dien thoai" in prompt
    labelled_name = bool(re.search(r"tên\s+(?:người\s+nhận\s*)?[:：]", value, re.I))
    labelled_phone = bool(re.search(r"(?:số điện thoại|sđt|sdt)\s*[:：]", value, re.I))
    if not (asks_name or asks_phone or labelled_name or labelled_phone):
        return fields
    remainder = value.strip()
    if phone:
        digits = re.sub(r"\D", "", phone.group())
        fields["sdt_nguoi_nhan"] = "0" + digits[2:] if digits.startswith("84") else digits
        remainder = value[:phone.start()] + " " + value[phone.end():]
    if asks_name or labelled_name or (phone and asks_phone):
        name = re.sub(r"(?:tên người nhận|tên|người nhận)\s*[:：]|(?:tên người nhận|tên)\s+là\s+", " ", remainder, flags=re.I)
        if phone:
            name = re.sub(r"(?:số điện thoại|sđt|sdt)\s*[:：]?", " ", name, flags=re.I)
        name = re.sub(r"\bvà\b", " ", name, flags=re.I).strip(" ,;:|-.\n\r\t")
        name = " ".join(name.split())
        normalized_name = _text(name)
        command = "don nhap" in normalized_name or re.match(r"^(?:tui muon|minh muon|toi muon|giup minh|giup tui)\b", normalized_name)
        if not command and normalized_name not in ("ok", "okay", "oke", "dong y", "da", "vang", "nhe") and 2 <= len(name) <= 100 and re.fullmatch(r"[^\W\d_]+(?:[ .'’-][^\W\d_]+)*", name):
            fields["ten_nguoi_nhan"] = name
    return fields


def _cancelled(value: str) -> bool:
    return bool(re.search(r"\b(?:(?:khong|chua|dung) (?:muon )?(?:dat|mua|thanh toan)|huy (?:don|dat hang)|thoi (?:khong|dung))\b", _text(value)))


def _scope_change(value: str) -> bool:
    return bool(re.search(r"\b(?:chi (?:muon )?(?:dat|mua) (?:\d{1,2}\b|mot|san pham|mon|chai|tuyp)|dat lai don|doi so luong|bo san pham)\b", _text(value)))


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
    """Collect and resume explicit whole-cart drafts without a model dependency."""
    turns = ctx.checkout_turns or _turns(history)
    start = next((i for i in range(len(turns) - 1, -1, -1) if turns[i][0] == "human" and _whole_cart(turns[i][1])), None)
    fresh = _whole_cart(message)
    if not fresh and start is None:
        return False
    turns = [] if fresh else turns[start:]
    if any(role == "human" and _cancelled(value) for role, value in turns[1:]):
        return False
    if _scope_change(message) or any(role == "human" and _scope_change(value) for role, value in turns[1:]):
        return False
    prompt = _text(next((value for role, value in reversed(turns) if role == "ai" and _prompt(value)), ""))
    current = _text(message)
    # Never turn an unrelated question, cancellation, subset/quantity change, or a payment explanation into a purchase.
    renew = bool(re.fullmatch(r"(?:(?:(?:minh|tui|toi) (?:muon )?)?(?:tao|chuan bi|lap) lai(?: don nhap)?(?: (?:giup|cho) (?:minh|tui|toi))?(?: nhe)?|tiep tuc dat hang)", current))
    collecting_prompt = bool(prompt) or any(role == "draft" for role, _ in turns)
    answer = _payment(message) or _DEFAULT.search(current) or _address(message) or _receiver_fields(message, prompt) or renew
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

    last_reference = next((value for role, value in reversed(turns) if role == "draft"), None)
    draft_id = ctx.state.open_draft_id or last_reference
    active_card = None
    if draft_id and not fresh:
        try:
            if ctx.php is None:
                raise PhpError(0, "PHP unavailable")
            result = ctx.php.call("internal_agent_draft", {"draft_id": draft_id})
            receipt = result.get("receipt")
            if result.get("status") == "created" and isinstance(receipt, dict) and receipt.get("order_id"):
                ctx.state.pending = None
                ctx.state.open_draft_id = None
                ctx.state.open_draft_qty = None
                ctx.state.open_draft_deadline = None
                ctx.emit("ui", {"kind": "order_created", "payload": receipt})
                ctx.emit("token", {"text": f"Đã tạo thành công đơn hàng #{receipt['order_id']}. Bạn có thể theo dõi đơn hàng bằng nút bên dưới."})
                return True
            active_card = result.get("card")
            if not isinstance(active_card, dict) or active_card.get("draft_id") != draft_id:
                return reply("Chưa đọc được đơn nháp. Bạn thử lại giúp mình nhé.")
            ctx.state.open_draft_id = draft_id
        except PhpError as exc:
            if exc.status not in (404, 410):
                return reply("Chưa đọc được đơn nháp. Bạn thử lại giúp mình nhé.")
            ctx.state.open_draft_id = None
            ctx.state.open_draft_qty = None
            ctx.state.open_draft_deadline = None

    choice = None
    given: dict[str, str] = {}
    payment = None
    preceding = ""
    changed_after_draft = False
    seen_draft = False
    for role, value in [*turns, ("human", message)]:
        if role == "draft":
            seen_draft = value == draft_id
            changed_after_draft = False
            continue
        if role == "ai":
            if _prompt(value):
                preceding = _text(value)
            continue
        normalized = _text(value)
        fields = _receiver_fields(value, preceding)
        if _DEFAULT.search(normalized):
            choice = "default"
            given = {}
            changed_after_draft |= seen_draft
        elif _address(value):
            choice = "new"
            given["dia_chi_giao_hang"] = value.strip()
            changed_after_draft |= seen_draft
        elif fields and not _whole_cart(value) and not _payment(value):
            given.update(fields)
            changed_after_draft |= seen_draft
        payment = _payment(value) or payment

    if active_card and seen_draft and not changed_after_draft and not renew and payment == active_card.get("payment_method"):
        ctx.emit("ui", {"kind": "draft_card", "payload": active_card})
        ctx.emit("token", {"text": "Đơn nháp vẫn còn hiệu lực. Bạn kiểm tra thông tin trên thẻ và bấm “Xác nhận đặt hàng” khi đã đúng nhé."})
        return True

    tools = {tool.name: tool for tool in build_tools(ctx)}
    defaults = _decode(tools["get_checkout_defaults"].invoke({}))
    if defaults.get("error"):
        return reply(str(defaults.get("message") or "Chưa đọc được thông tin giao hàng. Bạn thử lại giúp mình nhé."))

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
