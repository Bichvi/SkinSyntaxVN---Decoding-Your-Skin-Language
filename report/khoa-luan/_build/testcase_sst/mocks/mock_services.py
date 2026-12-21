# Dich vu ngoai gia lap CUC BO cho ban chay lai testcase (xem mocks/README.md).
# HTTPS 443: verify.twilio.com, accounts.google.com, oauth2.googleapis.com, www.googleapis.com
# HTTP 9000: quan tri mock (doc ma SMS, doi che do, chon email Google)
import base64, hashlib, json, os, random, ssl, subprocess, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs, urlencode

CERTS = '/certs'
GOOGLE_CLIENT_ID = os.environ.get('MOCK_GOOGLE_CLIENT_ID', 'rt-client-id.apps.googleusercontent.com')
GOOGLE_CLIENT_SECRET = os.environ.get('MOCK_GOOGLE_CLIENT_SECRET', 'rt-client-secret')
KID = 'rt-kid-1'
LOCK = threading.Lock()
STATE = {
    'sms_mode': 'normal',          # normal | down
    'verifications': {},           # to -> {code, created, attempts, status, expired}
    'sms_log': [],
    'google_email': 'kh.rtb@example.com',
    'codes': {},                   # google auth code -> {nonce, email, challenge, redirect}
    'google_log': [],
}
def b64u(b): return base64.urlsafe_b64encode(b).rstrip(b'=').decode()

def sign_rs256(data: bytes) -> bytes:
    return subprocess.run(['openssl', 'dgst', '-sha256', '-sign', CERTS + '/jwt.key'], input=data, capture_output=True, check=True).stdout

def make_id_token(email, nonce):
    now = int(time.time())
    h = b64u(json.dumps({'alg': 'RS256', 'kid': KID, 'typ': 'JWT'}).encode())
    c = b64u(json.dumps({'iss': 'https://accounts.google.com', 'aud': GOOGLE_CLIENT_ID, 'azp': GOOGLE_CLIENT_ID,
        'sub': 'rt' + hashlib.sha1(email.encode()).hexdigest()[:20], 'email': email, 'email_verified': True,
        'nonce': nonce, 'iat': now, 'exp': now + 3600, 'name': email.split('@')[0]}).encode())
    return h + '.' + c + '.' + b64u(sign_rs256((h + '.' + c).encode()))

class H(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    def log_message(self, *a): pass
    def _send(self, code, body=None, ctype='application/json', headers=None):
        raw = b'' if body is None else (body if isinstance(body, bytes) else (json.dumps(body, ensure_ascii=False).encode() if not isinstance(body, str) else body.encode()))
        self.send_response(code)
        self.send_header('Content-Type', ctype); self.send_header('Content-Length', str(len(raw)))
        for k, v in (headers or {}).items(): self.send_header(k, v)
        self.end_headers(); self.wfile.write(raw)
    def _body(self):
        n = int(self.headers.get('Content-Length') or 0)
        return self.rfile.read(n).decode() if n else ''
    def do_GET(self): self.route('GET')
    def do_POST(self): self.route('POST')
    def route(self, method):
        host = (self.headers.get('Host') or '').split(':')[0].lower()
        u = urlparse(self.path); q = {k: v[0] for k, v in parse_qs(u.query).items()}
        body = self._body() if method == 'POST' else ''
        with LOCK:
            try:
                if host == 'verify.twilio.com': return self.twilio(method, u.path, body)
                if host == 'accounts.google.com' and u.path.startswith('/o/oauth2/v2/auth'): return self.g_auth(q)
                if host == 'oauth2.googleapis.com' and u.path == '/token': return self.g_token(parse_qs(body))
                if host == 'www.googleapis.com' and u.path == '/oauth2/v1/certs':
                    return self._send(200, {KID: open(CERTS + '/jwt.crt').read()})
                return self._send(404, {'error': 'mock: khong co route ' + host + u.path})
            except Exception as e:
                return self._send(500, {'error': str(e)})
    # ---- Twilio Verify
    def twilio(self, method, path, body):
        f = {k: v[0] for k, v in parse_qs(body).items()}
        STATE['sms_log'].append({'t': time.time(), 'path': path, 'fields': {k: ('***' if k == 'Code' else v) for k, v in f.items()}})
        if STATE['sms_mode'] == 'down':
            return self._send(503, {'code': 20503, 'message': 'Service Unavailable', 'status': 503})
        to = f.get('To', '')
        if path.endswith('/Verifications') and method == 'POST':
            if not f.get('To') or f.get('Channel') != 'sms':
                return self._send(400, {'code': 60200, 'message': 'Invalid parameter', 'status': 400})
            code = '%06d' % random.randint(0, 999999)
            STATE['verifications'][to] = {'code': code, 'created': time.time(), 'attempts': 0, 'expired': False}
            return self._send(201, {'sid': 'VE' + '0' * 32, 'to': to, 'channel': 'sms', 'status': 'pending', 'valid': False, 'lookup': {}, 'date_created': time.strftime('%Y-%m-%dT%H:%M:%SZ')})
        if path.endswith('/VerificationCheck') and method == 'POST':
            v = STATE['verifications'].get(to)
            if not v or v['expired'] or time.time() - v['created'] > 600:
                return self._send(404, {'code': 20404, 'message': 'The requested resource /Services/VA/VerificationCheck was not found', 'status': 404})
            if v['attempts'] >= 5:
                return self._send(429, {'code': 60202, 'message': 'Max check attempts reached', 'status': 429})
            v['attempts'] += 1
            if f.get('Code') == v['code']:
                STATE['verifications'].pop(to, None)
                return self._send(200, {'sid': 'VE' + '0' * 32, 'to': to, 'channel': 'sms', 'status': 'approved', 'valid': True})
            return self._send(200, {'sid': 'VE' + '0' * 32, 'to': to, 'channel': 'sms', 'status': 'pending', 'valid': False})
        return self._send(404, {'code': 20404, 'status': 404})
    # ---- Google
    def g_auth(self, q):
        redirect = q.get('redirect_uri', '')
        STATE['google_log'].append({'t': time.time(), 'auth_query': {k: (v if k in ('client_id', 'redirect_uri', 'scope', 'response_type', 'code_challenge_method', 'prompt') else '***') for k, v in q.items()}})
        if q.get('client_id') != GOOGLE_CLIENT_ID or not redirect or not q.get('state'):
            return self._send(400, '<h1>Error 400: invalid_request (mock)</h1>', 'text/html; charset=utf-8')
        code = 'rtcode' + hashlib.sha1(os.urandom(8)).hexdigest()[:24]
        STATE['codes'][code] = {'nonce': q.get('nonce', ''), 'email': q.get('login_hint') or STATE['google_email'], 'challenge': q.get('code_challenge', ''), 'redirect': redirect}
        sep = '&' if '?' in redirect else '?'
        return self._send(302, None, 'text/html', {'Location': redirect + sep + urlencode({'code': code, 'state': q['state']}), 'Cache-Control': 'no-store'})
    def g_token(self, f):
        f = {k: v[0] for k, v in f.items()}
        c = STATE['codes'].pop(f.get('code', ''), None)
        ok = c and f.get('client_id') == GOOGLE_CLIENT_ID and f.get('client_secret') == GOOGLE_CLIENT_SECRET and f.get('redirect_uri') == c['redirect']
        if ok and c['challenge']:
            v = base64.urlsafe_b64encode(hashlib.sha256(f.get('code_verifier', '').encode()).digest()).rstrip(b'=').decode()
            ok = (v == c['challenge'])
        STATE['google_log'].append({'t': time.time(), 'token_ok': bool(ok)})
        if not ok: return self._send(400, {'error': 'invalid_grant', 'error_description': 'Bad Request'})
        return self._send(200, {'access_token': 'rt-access-' + os.urandom(6).hex(), 'expires_in': 3599, 'scope': 'openid email profile', 'token_type': 'Bearer', 'id_token': make_id_token(c['email'], c['nonce'])})

class Admin(H):
    def route(self, method):
        u = urlparse(self.path); q = {k: v[0] for k, v in parse_qs(u.query).items()}
        self._body()
        with LOCK:
            p = u.path
            if p == '/sms/last':
                v = STATE['verifications'].get(q.get('to', ''))
                return self._send(200, {'code': v['code'] if v else None, 'attempts': v['attempts'] if v else None})
            if p == '/sms/mode': STATE['sms_mode'] = q.get('value', 'normal'); return self._send(200, {'sms_mode': STATE['sms_mode']})
            if p == '/sms/expire':
                v = STATE['verifications'].get(q.get('to', ''))
                if v: v['expired'] = True
                return self._send(200, {'expired': bool(v)})
            if p == '/sms/log': return self._send(200, STATE['sms_log'])
            if p == '/google/email': STATE['google_email'] = q.get('value', STATE['google_email']); return self._send(200, {'email': STATE['google_email']})
            if p == '/google/log': return self._send(200, STATE['google_log'])
            if p == '/reset':
                STATE['verifications'].clear(); STATE['sms_log'].clear(); STATE['sms_mode'] = 'normal'; STATE['google_log'].clear(); return self._send(200, {'ok': True})
            return self._send(200, {'ok': True, 'routes': ['/sms/last?to=', '/sms/mode?value=', '/sms/expire?to=', '/sms/log', '/google/email?value=', '/google/log', '/reset']})

def serve_tls():
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ctx.load_cert_chain(CERTS + '/srv.crt', CERTS + '/srv.key')
    s = ThreadingHTTPServer(('0.0.0.0', 443), H); s.socket = ctx.wrap_socket(s.socket, server_side=True); s.serve_forever()
threading.Thread(target=serve_tls, daemon=True).start()
ThreadingHTTPServer(('0.0.0.0', 9000), Admin).serve_forever()
