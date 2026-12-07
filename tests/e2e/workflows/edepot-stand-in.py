#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V.
# SPDX-License-Identifier: EUPL-1.2
"""A local e-Depot stand-in for archival-transfer-hardening.seed.sh.

It answers OpenRegister's REST transport the way an e-Depot ingest endpoint
does: GET is the connection probe, POST takes the SIP package as a multipart
upload, keeps a copy under the received folder and accepts every object whose
uuid appears in the package (file names and XML), with an ingest reference per
object. Nothing leaves the machine.

    python3 edepot-stand-in.py <port> <received-dir>
"""
import io
import json
import os
import re
import sys
import uuid
import zipfile
from email.parser import BytesParser
from email.policy import HTTP
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

UUID = re.compile(rb"[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}")
PORT = int(sys.argv[1])
RECEIVED = sys.argv[2]
os.makedirs(RECEIVED, exist_ok=True)


def uuids_in(package: bytes) -> list:
    found = set()
    with zipfile.ZipFile(io.BytesIO(package)) as archive:
        for name in archive.namelist():
            found.update(UUID.findall(name.encode()))
            if name.endswith(".xml") or name.endswith(".json"):
                found.update(UUID.findall(archive.read(name)))
    return sorted(u.decode() for u in found)


class Handler(BaseHTTPRequestHandler):
    def _answer(self, status, body):
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        self._answer(200, {"status": "ok"})

    def do_POST(self):
        length = int(self.headers.get("Content-Length", "0"))
        raw = b"Content-Type: " + self.headers.get("Content-Type", "").encode() + b"\r\n\r\n" + self.rfile.read(length)
        message = BytesParser(policy=HTTP).parsebytes(raw)
        part = next((p for p in message.iter_parts() if p.get_filename()), None) if message.is_multipart() else None
        if part is None:
            self._answer(400, {"error": "no package"})
            return
        package = part.get_payload(decode=True)
        reference = "EDEPOT-" + uuid.uuid4().hex[:12].upper()
        with open(os.path.join(RECEIVED, reference + "-" + os.path.basename(part.get_filename())), "wb") as out:
            out.write(package)
        objects = [{"uuid": u, "accepted": True, "reference": reference + "/" + u[:8]} for u in uuids_in(package)]
        self._answer(201, {"reference": reference, "objects": objects})

    def log_message(self, *args):
        sys.stderr.write("stand-in: " + (args[0] % args[1:]) + "\n")


ThreadingHTTPServer(("127.0.0.1", PORT), Handler).serve_forever()
