"""Tiny mail catcher for a test sandbox.

SMTP on 127.0.0.1:1025 keeps every message in memory. HTTP on 127.0.0.1:8025
answers the two Mailpit API calls the e2e specs use:
  GET /api/v1/search?query=to:"addr"  -> {"messages": [{"ID": ...}, ...]} newest first
  GET /api/v1/message/<ID>            -> {"ID", "To", "Subject", "Text", "HTML", "Attachments"}
"""
import asyncio
import email
import email.policy
import json
import re
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

MESSAGES = []
LOCK = threading.Lock()


def store(raw: bytes, rcpts):
    msg = email.message_from_bytes(raw, policy=email.policy.default)
    text, html, attachments = '', '', []
    for part in msg.walk():
        if part.is_multipart():
            continue
        if part.get_filename():
            attachments.append({'FileName': part.get_filename(), 'ContentType': part.get_content_type(),
                                'Size': len(part.get_payload(decode=True) or b'')})
            continue
        ctype = part.get_content_type()
        try:
            body = part.get_content()
        except Exception:  # noqa: BLE001 - a broken part is skipped
            continue
        if ctype == 'text/plain':
            text += str(body)
        elif ctype == 'text/html':
            html += str(body)
    to = [str(a) for a in (msg.get_all('To') or [])] + list(rcpts)
    with LOCK:
        mid = str(len(MESSAGES) + 1)
        MESSAGES.append({'ID': mid, 'To': to, 'Subject': str(msg.get('Subject', '')), 'Text': text, 'HTML': html, 'Attachments': attachments})


async def smtp(reader, writer):
    writer.write(b'220 catcher ESMTP\r\n')
    await writer.drain()
    rcpts, buf, in_data = [], [], False
    while True:
        line = await reader.readline()
        if not line:
            break
        if in_data:
            if line in (b'.\r\n', b'.\n'):
                store(b''.join(buf), rcpts)
                rcpts, buf, in_data = [], [], False
                writer.write(b'250 OK queued\r\n')
            else:
                buf.append(line[1:] if line.startswith(b'..') else line)
            await writer.drain()
            continue
        cmd = line.strip()
        up = cmd.upper()
        if up.startswith(b'EHLO'):
            writer.write(b'250-catcher\r\n250 OK\r\n')
        elif up.startswith(b'RCPT TO:'):
            rcpts.append(cmd[8:].decode(errors='ignore').strip(' <>'))
            writer.write(b'250 OK\r\n')
        elif up.startswith(b'DATA'):
            in_data = True
            writer.write(b'354 go ahead\r\n')
        elif up.startswith(b'QUIT'):
            writer.write(b'221 bye\r\n')
            await writer.drain()
            break
        else:
            writer.write(b'250 OK\r\n')
        await writer.drain()
    writer.close()


class Api(BaseHTTPRequestHandler):
    def _json(self, code, data):
        body = json.dumps(data).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):  # noqa: N802 - http.server API
        url = urlparse(self.path)
        with LOCK:
            items = list(MESSAGES)
        if url.path == '/api/v1/search':
            query = parse_qs(url.query).get('query', [''])[0]
            m = re.search(r'to:"?([^"\s]+)"?', query)
            want = m.group(1).lower() if m else ''
            hits = [x for x in reversed(items) if not want or any(want in t.lower() for t in x['To'])]
            return self._json(200, {'messages': [{'ID': x['ID'], 'Subject': x['Subject']} for x in hits]})
        if url.path == '/api/v1/messages':
            return self._json(200, {'messages': [{'ID': x['ID'], 'To': x['To'], 'Subject': x['Subject']} for x in reversed(items)]})
        m = re.fullmatch(r'/api/v1/message/(\d+)', url.path)
        if m:
            for x in items:
                if x['ID'] == m.group(1):
                    return self._json(200, x)
        return self._json(404, {'error': 'not found'})

    def log_message(self, *args):
        pass


async def main():
    threading.Thread(target=ThreadingHTTPServer(('127.0.0.1', 8025), Api).serve_forever, daemon=True).start()
    server = await asyncio.start_server(smtp, '127.0.0.1', 1025)
    async with server:
        await server.serve_forever()


asyncio.run(main())
