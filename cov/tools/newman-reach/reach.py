import json,re,glob,sys,common
app=sys.argv[1]; d=sys.argv[2]
rs=common.routes()
pats=[(x['verb'],re.compile('^'+re.sub(r'\\\{\w+\\\}','[^/]+',re.escape(x['url']))+'$'),x['verb']+' '+x['url']) for x in rs]
hit=set()
def walk(items):
    for it in items:
        if 'item' in it: walk(it['item']); continue
        rq=it.get('request',{}); u=rq.get('url'); raw=u['raw'] if isinstance(u,dict) else u
        if not raw: continue
        p=re.sub(r'^\{\{\w+\}\}','',raw).split('?')[0]
        p=re.sub(r'^(/index\.php)?/apps/'+app,'',p)
        p=re.sub(r'\{\{\w+\}\}','X',p)
        for v,rx,k in pats:
            if v==rq.get('method','GET') and rx.match(p): hit.add(k)
for f in glob.glob(d+'/*.postman_collection.json'):
    walk(json.load(open(f))['item'])
print(len(hit),'of',len(rs))
