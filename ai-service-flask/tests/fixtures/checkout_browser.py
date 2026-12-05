"""Loopback-only browser fixture: real agent graph/routes, fake stores/PHP/OTP/orders."""
from __future__ import annotations

import copy
import os
import time

import dotenv

dotenv.load_dotenv = lambda *_args, **_kwargs: False
for key in ("MONGO_URI", "NEO4J_URI", "NEO4J_PASSWORD", "REDIS_URL", "OPENAI_API_KEY", "GOOGLE_API_KEY", "GOOGLE_API_KEYS", "GROQ_API_KEY", "ZHIPU_API_KEY", "OPENROUTER_API_KEY", "TAVILY_API_KEY"):
    os.environ[key] = ""

from flask import Flask, jsonify, request
from werkzeug.serving import make_server
from agent_graph import audit, config, routes
from agent_graph.auth import AgentClaims
from agent_graph.graph import build_graph
from agent_graph.php_client import PhpError
from agent_graph.state import ConvState

app = Flask("checkout-browser-fixture")
config.INTERNAL_SECRET = "fixture-internal"
config.TOKEN_SECRET = "fixture-token"
audit.record = lambda *_args, **_kwargs: None
claims = AgentClaims("fixture", "history@example.test", "A", ("chat", "draft:create"), 2_000_000_000, "fixture-jti")
routes.identity_from_request = lambda _request: claims
old_id, new_id = "a" * 32, "b" * 32
name, phone, address = "Người Mẫu", "0900000000", "12 Đường Mẫu, TP.HCM"
start = "thanh toán tất cả sản phẩm trong giỏ hàng"
question = "Bạn vui lòng cung cấp thêm tên người nhận và số điện thoại để hoàn thiện đơn nháp nhé."
failure = "Mình gặp sự cố khi xử lý yêu cầu. Bạn thử lại giúp mình nhé."
cart = [{"id": "p1", "name": "Sản phẩm mẫu", "qty": 2, "unit_price": 100000}]
data = {}


def reset():
    messages = [{"role": role, "content": text} for role, text in [
        ("user", start), ("assistant", "Bạn nhập địa chỉ nhé?"), ("user", address),
        ("assistant", "Chọn thanh toán: COD hay VNPay?"), ("user", "COD"),
        ("assistant", "Đã chuẩn bị đơn nháp."),
    ]]
    messages[-1]["agent_ui"] = {"kind": "draft_card", "payload": {"draft_id": old_id}}
    for _ in range(6):
        messages.extend([{"role": "user", "content": "COD"}, {"role": "assistant", "content": question}])
    messages.extend([{"role": "user", "content": name + " và " + phone}, {"role": "assistant", "content": failure}])
    data.clear()
    data.update(messages=messages, initial_count=len(messages), prepared=0, model_calls=0, otp_requests=0, orders=0,
                state=ConvState(open_draft_id=old_id, open_draft_deadline=1, open_draft_qty={"p1": 9}))


class Store:
    def load(self, _sid):
        return copy.deepcopy(data["state"])

    def save(self, _sid, state, **_kwargs):
        assert phone not in str(vars(state)) and address not in str(vars(state))
        data["state"] = copy.deepcopy(state)


class Php:
    def call(self, route, payload=None):
        assert route in ("internal_agent_checkout_defaults", "internal_agent_draft")
        if route == "internal_agent_checkout_defaults":
            return {"receiver": {}, "missing": ["ten_nguoi_nhan", "sdt_nguoi_nhan"], "methods": ["cod", "vnpay"]}
        if "draft_id" in payload:
            if payload["draft_id"] == old_id:
                raise PhpError(404, "Not found")
            return {"ok": True, "card": data["card"]}
        assert payload["new_address"] == {"ten_nguoi_nhan": name, "sdt_nguoi_nhan": phone, "dia_chi_giao_hang": address}
        assert payload["replaces"] is None and not payload.get("qty") and payload["payment_method"] == "cod"
        data["prepared"] += 1
        now = int(time.time())
        data["card"] = {"draft_id": new_id, "server_now": now, "expires_at": now + 600,
                        "items": cart, "receiver": {"name": name, "phone": phone, "address": address},
                        "subtotal": 200000, "shipping": 30000, "total": 230000, "payment_method": "cod"}
        return {"ok": True, "card": data["card"]}


class NoModel:
    def invoke(self, *_args):
        data["model_calls"] += 1
        raise AssertionError("Checkout must not use a provider")


def save(_id, _email, user_text, assistant_text, _products=None, _conflicts=None, agent_ui=None):
    pair = [{"role": "user", "content": user_text}, {"role": "assistant", "content": assistant_text}]
    if agent_ui:
        pair[-1]["agent_ui"] = agent_ui
    data["messages"].extend(pair)


reset()
graph = build_graph(NoModel(), lambda _tools: NoModel(), lambda *_args: {})
routes._get_graph = lambda: graph
routes._get_state_store = lambda: Store()
routes.PhpClient = lambda *_args: Php()
routes._conversation_helpers = lambda: (lambda *_args: "A", save, lambda conv, email: {"messages": data["messages"]} if conv == "A" and email == claims.em else None)
app.register_blueprint(routes.agent_bp)


@app.route("/fixture/<action>", methods=["GET", "POST"])
def fixture(action):
    if action == "reset":
        reset()
    elif action == "messages":
        return jsonify(ok=True, conversation={"messages": data["messages"]})
    elif action == "draft":
        def status(draft_id):
            if draft_id != new_id or "card" not in data:
                return {"error": "Not found"}
            if data["orders"]:
                return {"ok": True, "status": "created", "receipt": {"status": "created", "draft_id": new_id, "order_id": 123, "total": 230000, "tracking_url": "index.php?r=hoso#tab-orders"}}
            return {"ok": True, "card": data["card"]}
        if request.args.get("ids"):
            return jsonify(ok=True, results={value: status(value) for value in request.args["ids"].split(",")})
        if request.args.get("id") != new_id or "card" not in data:
            return jsonify(error="Not found"), 404
        if data["orders"]:
            return jsonify(status(new_id))
        return jsonify(ok=True, card=data["card"])
    elif action == "otp":
        assert data["prepared"] == 1
        data["otp_requests"] += 1
        return jsonify(ok=True, email_masked="h***@example.test", expires_in=300, resend_in=60)
    elif action == "confirm":
        assert data["otp_requests"] == 1 and data["orders"] == 0 and request.json.get("otp") == "123456"
        data["orders"] += 1
        return jsonify(ok=True, status="created", order_id=123, cart_count=0,
                       receipt={"status": "created", "draft_id": new_id, "order_id": 123, "total": 230000}, next={"type": "view_order"})
    return jsonify(prepared=data["prepared"], model_calls=data["model_calls"], otp_requests=data["otp_requests"], orders=data["orders"],
                   persisted=data["messages"][-2]["content"] == name + " và " + phone,
                   has_reference=data["messages"][-1].get("agent_ui", {}).get("payload", {}).get("draft_id") == new_id)


if __name__ == "__main__":
    server = make_server("127.0.0.1", 0, app, threaded=True)
    print("FIXTURE_PORT=" + str(server.server_port), flush=True)
    server.serve_forever()
