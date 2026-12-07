import json,re,sys,os
app=sys.argv[1]; routes=json.load(open(sys.argv[2]))
def ctrl_file(name):
    c,m=name.split('#')
    if c.startswith('OCA\\'): return None,m
    cls=c[0].upper()+c[1:]
    cls=re.sub(r'_(\w)',lambda x:x.group(1).upper(),cls)
    return os.path.join(app,'lib/Controller',cls+'Controller.php'),m
cache={}
def attrs(f,m):
    if f not in cache: cache[f]=open(f).read() if f and os.path.exists(f) else None
    s=cache[f]
    if s is None: return None
    mm=re.search(r'public\s+function\s+'+re.escape(m)+r'\s*\(',s)
    if not mm: return None
    # look back to previous method end
    pre=s[:mm.start()]
    cut=max(pre.rfind('}'),pre.rfind('{'))
    block=pre[cut:]
    return {'public':bool(re.search(r'PublicPage',block)),'noadmin':bool(re.search(r'NoAdminRequired',block)),'adminsetting':bool(re.search(r'AuthorizedAdminSetting',block)),'nocsrf':bool(re.search(r'NoCSRFRequired',block))}
out=[]
for r in routes:
    if r['url'].startswith('/api/v1'): continue
    f,m=ctrl_file(r['name'])
    a=attrs(f,m)
    r['auth']=a
    out.append(r)
json.dump(out,open(sys.argv[3],'w'),indent=1)
api=[r for r in out if r['url'].startswith('/api')]
print(len(out),len(api),'unknown auth:',[r['name'] for r in api if r['auth'] is None])
from collections import Counter
print(Counter(('pub' if r['auth'] and r['auth']['public'] else 'noadm' if r['auth'] and r['auth']['noadmin'] else 'admin') for r in api if r['auth']))
