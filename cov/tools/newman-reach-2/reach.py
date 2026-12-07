import json,re,sys,glob
app=sys.argv[1]; root=sys.argv[2]; files=sys.argv[3:]
s=open(root+'/appinfo/routes.php').read()
rs=re.findall(r"\[\s*'name'\s*=>\s*'([^']+)'\s*,\s*'url'\s*=>\s*'([^']+)'\s*,\s*'verb'\s*=>\s*'([A-Z]+)'",s)
api=[(v,u) for n,u,v in rs if u.startswith('/api')]
reqs=set()
def walk(items):
    for i in items:
        if 'item' in i: walk(i['item'])
        else:
            r=i['request']; raw=r['url']['raw'] if isinstance(r['url'],dict) else r['url']
            p=re.sub(r'^\{\{\w+\}\}','',raw.split('?')[0])
            p=re.sub(r'^/index\.php','',p)
            pre=f'/apps/{app}'
            if p.startswith(pre): reqs.add((r['method'],p[len(pre):]))
for f in files: walk(json.load(open(f))['item'])
hit=set()
for v,u in api:
    rx='^'+re.sub(r'\\\{\w+\\\}','[^/]+',re.escape(u))+'$'
    if any(m==v and re.match(rx,p) for m,p in reqs): hit.add((v,u))
print(f'api routes {len(api)} hit {len(hit)}')
for x in api:
    if x not in hit: print('  miss',*x)
