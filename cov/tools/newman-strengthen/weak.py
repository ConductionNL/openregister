import json,sys,glob,re,os
def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it
for app in sys.argv[1:]:
    for f in sorted(glob.glob(app+'/tests/postman/*.postman_collection.json')+glob.glob(app+'/tests/integration/*.postman_collection.json')+glob.glob(app+'/tests/newman/*.postman_collection.json')):
        try: c=json.load(open(f))
        except Exception: continue
        n=weak=none=0
        for r in walk(c.get('item',[])):
            n+=1
            src='\n'.join(l for e in r.get('event',[]) if e.get('listen')=='test' for l in (e['script'].get('exec') or []))
            if not src.strip(): none+=1; continue
            body = re.search(r'json\(\)|\.text\(\)|to\.have\.property|to\.include|jsonBody|responseBody', src)
            if not body: weak+=1
        print(f"{n:5} {weak:5} {none:5}  {f}")
