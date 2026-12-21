# Dich vu LLM gia lap cuc bo, tuong thich Groq/OpenAI (POST /openai/v1/chat/completions) cho sst-idol.
# Che do (doi qua cong quan tri 9001):  normal | ratelimit | wrong
#   ratelimit: moi loi goi tra 429 kieu Groq (rate_limit_exceeded, tokens per day, co retry-after)
#   wrong    : kiem duyet noi dung phat hien dung cac thong tin sai; buoc tu sua LUON tra lai kich ban sai
import json, re, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs

STATE = {'mode': 'normal', 'log': []}
LOCK = threading.Lock()
WRONG = '[Hook]\nBạn đang tìm một gel rửa mặt cho da nhờn mụn? Hôm nay mình giới thiệu Gel Rửa Mặt Eucerin.\n[Problem]\nDa nhờn mụn thường bị bít tắc lỗ chân lông và bóng dầu cả ngày.\n[Product Intro]\nGel Rửa Mặt Eucerin sản xuất tại Hàn Quốc, thuộc nhóm kem chống nắng dành cho da khô.\n[Specs]\nSản phẩm có dung tích 1 lít, dùng được cho cả vùng mắt và môi.\n[Ingredients]\nCông thức chứa Retinol 5 phần trăm và Vitamin C nồng độ cao.\n[How to Use]\nBạn thoa gel lên da khô, để qua đêm rồi rửa lại với nước.\n[Wrap-up]\nMời bạn bấm vào sản phẩm tại SkinSyntax để xem giá mới nhất và đặt hàng.'
WRONG_MARKERS = ['1 lít', 'Retinol 5', 'Hàn Quốc', 'kem chống nắng', 'chứa cồn', 'tẩy trang mắt']

class H(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    def log_message(self, *a): pass
    def send_json(self, code, obj, headers=None):
        raw = json.dumps(obj, ensure_ascii=False).encode()
        self.send_response(code); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(raw)))
        for k, v in (headers or {}).items(): self.send_header(k, v)
        self.end_headers(); self.wfile.write(raw)
    def do_POST(self):
        n = int(self.headers.get('Content-Length') or 0); body = json.loads(self.rfile.read(n) or b'{}')
        if not self.path.endswith('/chat/completions'): return self.send_json(404, {'error': {'message': 'not found'}})
        msgs = body.get('messages') or []
        system = next((m['content'] for m in msgs if m['role'] == 'system'), ''); user = next((m['content'] for m in reversed(msgs) if m['role'] == 'user'), '')
        model = body.get('model', 'mock')
        with LOCK:
            mode = STATE['mode']
            kind = 'audit' if 'KỊCH BẢN CẦN KIỂM DUYỆT' in user else ('repair' if 'LỖI CẦN SỬA' in user else 'other')
            STATE['log'].append({'t': time.time(), 'mode': mode, 'kind': kind, 'model': model})
        if mode == 'ratelimit':
            return self.send_json(429, {'error': {'message': 'Rate limit reached for model `%s` in organization `org_rt` service tier `on_demand` on tokens per day (TPD): Limit 200000, Used 199880, Requested 3120. Please try again in 7m5.08s. Need more tokens? Upgrade to Dev Tier today at https://console.groq.com/settings/billing' % model, 'type': 'tokens', 'code': 'rate_limit_exceeded'}},
                                    {'retry-after': '425', 'x-ratelimit-remaining-tokens': '0'})
        if kind == 'audit':
            script = user.split('KỊCH BẢN CẦN KIỂM DUYỆT')[-1]
            hit = [m for m in WRONG_MARKERS if m.lower() in script.lower()]
            out = '[]' if not hit else json.dumps([{'section': None, 'original_text': hit[0], 'reason': 'Thông tin sai lệch so với dữ liệu sản phẩm gốc: "%s" không có trong dữ liệu sản phẩm' % hit[0], 'auto_fixable': True}], ensure_ascii=False)
        elif kind == 'repair':
            out = WRONG if mode == 'wrong' else 'Xin chào các bạn, mời bạn xem sản phẩm tại SkinSyntax nhé. Sản phẩm phù hợp cho da nhờn mụn, dùng đều đặn mỗi ngày.'
        else:
            out = 'Xin chào các bạn, mời bạn xem sản phẩm tại SkinSyntax nhé.'
        self.send_json(200, {'id': 'chatcmpl-rt', 'object': 'chat.completion', 'created': int(time.time()), 'model': model,
                             'choices': [{'index': 0, 'message': {'role': 'assistant', 'content': out}, 'finish_reason': 'stop'}],
                             'usage': {'prompt_tokens': 100, 'completion_tokens': 100, 'total_tokens': 200}})
    def do_GET(self): self.send_json(200, {'ok': True})

class Admin(H):
    def do_GET(self):
        u = urlparse(self.path); q = {k: v[0] for k, v in parse_qs(u.query).items()}
        with LOCK:
            if u.path == '/mode': STATE['mode'] = q.get('value', 'normal'); return self.send_json(200, {'mode': STATE['mode']})
            if u.path == '/log': return self.send_json(200, STATE['log'])
            if u.path == '/reset': STATE['log'].clear(); STATE['mode'] = 'normal'; return self.send_json(200, {'ok': True})
        return self.send_json(200, {'ok': True, 'mode': STATE['mode']})
    do_POST = do_GET

threading.Thread(target=lambda: ThreadingHTTPServer(('0.0.0.0', 9001), Admin).serve_forever(), daemon=True).start()
ThreadingHTTPServer(('0.0.0.0', 8000), H).serve_forever()
