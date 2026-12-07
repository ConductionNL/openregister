import json,re,sys,os,glob
app=sys.argv[1]; routes=json.load(open(sys.argv[2])); cpath=sys.argv[3] if len(sys.argv)>3 else 'tests/integration'
appid=os.path.basename(os.path.abspath(app)) if len(sys.argv)<5 else sys.argv[4]
def rx(r):
    url=r['url']; req=r.get('req') or {}
    def rep(m):
        n=m.group(1); return '(?P<%s>%s)'%(n, req.get(n,'[^/]+'))
    return re.compile('^'+re.sub(r'\{(\w+)\}',rep,url.rstrip('/') or '/')+'/?$')
for r in routes: r['_rx']=rx(r)
def items(c):
    for i in c.get('item',[]):
        if 'item' in i: yield from items(i)
        elif 'request' in i: yield i
def urlof(req):
    u=req.get('url'); 
    if isinstance(u,dict): u=u.get('raw') or '/'+'/'.join(u.get('path',[]))
    return u or ''
hit_any=set(); hit_ci=set(); unmatched=[]
for f in glob.glob(app+'/**/*.postman_collection.json',recursive=True):
    if '/node_modules/' in f or '/vendor/' in f: continue
    c=json.load(open(f)); desc=c.get('info',{}).get('description','') or ''
    if isinstance(desc,dict): desc=desc.get('content','')
    ci=os.path.relpath(f,app).startswith(cpath) and '@newman exclude' not in desc
    for it in items(c):
        req=it['request']; verb=(req.get('method') or 'GET').upper(); u=urlof(req)
        u=re.sub(r'^\{\{[^}]+\}\}','',u); u=re.sub(r'^https?://[^/]+','',u); u=u.split('?')[0].split('#')[0]
        u=u.replace('/index.php','',1)
        m=re.match(r'^/apps/'+appid+r'(/.*)?$',u)
        if not m: continue
        p=m.group(1) or '/'
        p=re.sub(r'^/api/v1(/|$)','/api/',p)
        p=re.sub(r'\{\{[^}]+\}\}','x1',p)
        p=re.sub(r':(\w+)','x1',p)
        found=None
        for r in routes:
            if r['verb'].upper()==verb and r['_rx'].match(p.rstrip('/') or '/'):
                found=r; break
        if not found: unmatched.append((verb,p,os.path.relpath(f,app))); continue
        hit_any.add(found['name']+' '+found['verb']+' '+found['url'])
        if ci: hit_ci.add(found['name']+' '+found['verb']+' '+found['url'])
api=[r for r in routes if os.environ.get('ALL') or r['url'].startswith('/api')]
k=lambda r:r['name']+' '+r['verb']+' '+r['url']
print(json.dumps({'routes':len(routes),'api':len(api),'api_hit_any':len([r for r in api if k(r) in hit_any]),'api_hit_ci':len([r for r in api if k(r) in hit_ci]),'unmatched':len(unmatched)}))
if '-v' in sys.argv:
    for r in api:
        if k(r) not in hit_ci: print('MISS',k(r))
    for u in unmatched[:40]: print('UNMATCHED',u)
