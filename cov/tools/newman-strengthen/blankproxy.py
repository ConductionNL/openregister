# Forward to :8080, replace every response body with '{}' (JSON) keeping status + headers.
import http.server, urllib.request, sys
class H(http.server.BaseHTTPRequestHandler):
    def _go(self):
        n=int(self.headers.get('Content-Length') or 0); data=self.rfile.read(n) if n else None
        req=urllib.request.Request('http://localhost:8080'+self.path,data=data,method=self.command)
        for k,v in self.headers.items():
            if k.lower() not in ('host','content-length'): req.add_header(k,v)
        try: r=urllib.request.urlopen(req)
        except urllib.error.HTTPError as e: r=e
        r.read(); body=b'{}'
        self.send_response(r.status if hasattr(r,'status') else r.code)
        for k,v in r.headers.items():
            if k.lower() not in ('content-length','transfer-encoding','connection','content-encoding'): self.send_header(k,v)
        self.send_header('Content-Length',str(len(body))); self.end_headers(); self.wfile.write(body)
    do_GET=do_POST=do_PUT=do_PATCH=do_DELETE=do_OPTIONS=do_HEAD=_go
    def log_message(self,*a): pass
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
urllib.request.install_opener(urllib.request.build_opener(NoRedirect))
http.server.ThreadingHTTPServer(('127.0.0.1',8081),H).serve_forever()
