"""Mock OpenID Connect provider for a sandbox (portaliq OIDC sign-in at a chosen assurance).

    python3 -I mock-oidc.py [port=9400] [acr=substantial]

Issuer http://127.0.0.1:<port>. Discovery, authorize (no login screen: it answers at once with a code), token
(authorization_code, PKCE accepted unchecked), JWKS (one RS256 key made at start). Claims of the id_token come from
the authorize query: login_hint=<sub> (default 'resident-1'), and every query key starting with claim_ becomes a
claim without the prefix (claim_email=klant@example.nl). acr is the second argument unless claim_acr is given.
Portaliq: allow_local_remote_servers true, provider issuer http://127.0.0.1:<port>, clientId any, loaClaim acr,
loaMap {"substantial": "substantial"}. Sandbox only; nothing here is secret or safe.
"""
import base64
import json
import secrets
import sys
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlencode, urlparse

import jwt
from cryptography.hazmat.primitives.asymmetric import rsa

PORT = int(sys.argv[1]) if len(sys.argv) > 1 else 9400
ACR = sys.argv[2] if len(sys.argv) > 2 else 'substantial'
ISSUER = f'http://127.0.0.1:{PORT}'
KEY = rsa.generate_private_key(public_exponent=65537, key_size=2048)
KID = 'mock-1'
CODES = {}


def b64u(n: int) -> str:
    raw = n.to_bytes((n.bit_length() + 7) // 8, 'big')
    return base64.urlsafe_b64encode(raw).rstrip(b'=').decode()


def jwks() -> dict:
    pub = KEY.public_key().public_numbers()
    return {'keys': [{'kty': 'RSA', 'use': 'sig', 'alg': 'RS256', 'kid': KID, 'n': b64u(pub.n), 'e': b64u(pub.e)}]}


class Handler(BaseHTTPRequestHandler):
    def _json(self, body: dict, status: int = 200) -> None:
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self) -> None:  # noqa: N802
        url = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(url.query).items()}
        if url.path == '/.well-known/openid-configuration':
            return self._json({
                'issuer': ISSUER,
                'authorization_endpoint': ISSUER + '/authorize',
                'token_endpoint': ISSUER + '/token',
                'jwks_uri': ISSUER + '/jwks',
                'end_session_endpoint': ISSUER + '/logout',
                'response_types_supported': ['code'],
                'subject_types_supported': ['public'],
                'id_token_signing_alg_values_supported': ['RS256'],
                'code_challenge_methods_supported': ['S256'],
            })
        if url.path == '/jwks':
            return self._json(jwks())
        if url.path == '/authorize':
            claims = {k[6:]: v for k, v in q.items() if k.startswith('claim_')}
            claims.setdefault('acr', ACR)
            code = secrets.token_urlsafe(16)
            CODES[code] = {'sub': q.get('login_hint', 'resident-1'), 'aud': q.get('client_id', ''),
                           'nonce': q.get('nonce', ''), 'claims': claims}
            target = q.get('redirect_uri', '') + ('&' if '?' in q.get('redirect_uri', '') else '?') + urlencode(
                {'code': code, 'state': q.get('state', '')})
            self.send_response(302)
            self.send_header('Location', target)
            self.end_headers()
            return None
        if url.path == '/logout':
            self.send_response(302)
            self.send_header('Location', q.get('post_logout_redirect_uri', '/'))
            self.end_headers()
            return None
        return self._json({'error': 'not_found'}, 404)

    def do_POST(self) -> None:  # noqa: N802
        if urlparse(self.path).path != '/token':
            return self._json({'error': 'not_found'}, 404)
        length = int(self.headers.get('Content-Length') or 0)
        form = {k: v[0] for k, v in parse_qs(self.rfile.read(length).decode()).items()}
        grant = CODES.pop(form.get('code', ''), None)
        if grant is None:
            return self._json({'error': 'invalid_grant'}, 400)
        now = int(time.time())
        aud = grant['aud'] or form.get('client_id', '')
        token = jwt.encode({'iss': ISSUER, 'sub': grant['sub'], 'aud': aud, 'iat': now, 'exp': now + 600,
                            'nonce': grant['nonce'], **grant['claims']}, KEY, algorithm='RS256', headers={'kid': KID})
        return self._json({'access_token': secrets.token_urlsafe(16), 'token_type': 'Bearer', 'expires_in': 600,
                           'id_token': token})

    def log_message(self, *args) -> None:
        sys.stderr.write('mock-oidc ' + (args[0] % args[1:]) + '\n')


if __name__ == '__main__':
    print(f'mock-oidc on {ISSUER} (acr {ACR})', flush=True)
    ThreadingHTTPServer(('127.0.0.1', PORT), Handler).serve_forever()
