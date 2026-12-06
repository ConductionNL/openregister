#!/usr/bin/env python3
"""A stand-in for Ollama's embedding endpoint, for Newman runs without a model.

POST /api/embed {"model": ..., "input": "text" | ["text", ...]} answers
{"model": ..., "embeddings": [[...384 floats...], ...]}. A vector is a hashed bag of
words, L2-normalised, so texts sharing words score a higher cosine similarity than
texts that share none. Deterministic, standard library only.

    python3 tests/integration/stubs/ollama-embed-stub.py [port, default 11434]
"""
import hashlib
import json
import math
import re
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

DIMENSIONS = 384


def embed(text):
    vector = [0.0] * DIMENSIONS
    for word in re.findall(r"\w+", str(text).lower()):
        digest = hashlib.sha256(word.encode("utf-8")).digest()
        vector[int.from_bytes(digest[:4], "big") % DIMENSIONS] += 1.0
    norm = math.sqrt(sum(v * v for v in vector)) or 1.0
    return [v / norm for v in vector]


class Handler(BaseHTTPRequestHandler):
    def _answer(self, status, body):
        data = json.dumps(body).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        # Ollama's model list, for callers that check the model exists.
        if self.path.rstrip("/") == "/api/tags":
            return self._answer(200, {"models": [{"name": "stub-embed", "model": "stub-embed"}]})
        return self._answer(404, {"error": "not found"})

    def do_POST(self):
        length = int(self.headers.get("Content-Length") or 0)
        try:
            request = json.loads(self.rfile.read(length) or b"{}")
        except ValueError:
            return self._answer(400, {"error": "invalid JSON"})
        if self.path.rstrip("/") == "/api/show":
            # The model card a client reads the embedding length from.
            return self._answer(200, {"model_info": {"general.architecture": "stub", "stub.embedding_length": DIMENSIONS}})
        if self.path.rstrip("/") not in ("/api/embed", "/api/embeddings"):
            return self._answer(404, {"error": "not found"})
        texts = request.get("input", request.get("prompt", ""))
        texts = texts if isinstance(texts, list) else [texts]
        vectors = [embed(t) for t in texts]
        return self._answer(200, {"model": request.get("model", "stub-embed"), "embeddings": vectors, "embedding": vectors[0]})

    def log_message(self, *args):
        pass


if __name__ == "__main__":
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 11434
    ThreadingHTTPServer(("127.0.0.1", port), Handler).serve_forever()
