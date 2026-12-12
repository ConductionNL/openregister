import json,sys,re
BODY = re.compile(r'json\(\)|\.text\(\)|to\.have\.property|to\.include|jsonBody|responseBody|headers\.get')
def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it
coll=json.load(open(sys.argv[1])); items=list(walk(coll['item']))
ex=json.load(open(sys.argv[2]))['run']['executions']
for i,(it,e) in enumerate(zip(items,ex)):
    src='\n'.join(l for ev in it.get('event',[]) if ev.get('listen')=='test' for l in (ev['script'].get('exec') or []))
    if BODY.search(src): continue
    r=e.get('response') or {}
    body=bytes((r.get('stream') or {}).get('data') or []).decode('utf-8','replace')
    req=e['request']; url='/'.join(req['url'].get('path',[]))
    print(f"{i:4} {r.get('code')} {req['method']:6} {url[:70]:70} | {it['name'][:50]} | {body[:90]!r}")
