import json, sys, glob, os, re
MARK='cookie jar: a non-admin request must not ride the admin session'
def walk(items, inh):
    for it in items:
        a = it.get('auth', inh)
        if 'item' in it:
            yield from walk(it['item'], a)
        elif 'request' in it:
            r = it['request']; ra = r.get('auth', a) if isinstance(r, dict) else a
            url = r.get('url') if isinstance(r, dict) else r
            if isinstance(url, dict): url = url.get('raw', '')
            yield it.get('name',''), ra, url or ''
def user(a):
    if not a: return None
    if a.get('type') == 'basic':
        for p in a.get('basic', []):
            if p.get('key') == 'username': return str(p.get('value'))
        return ''
    return a.get('type')
for app in sys.argv[1:]:
    tot = 0; rows=[]
    for f in glob.glob(f'{app}/tests/**/*.json', recursive=True):
        try: src=open(f).read(); d=json.loads(src)
        except Exception: continue
        if not isinstance(d, dict) or 'item' not in d or 'info' not in d: continue
        if MARK in src: continue
        reqs = list(walk(d['item'], d.get('auth')))
        adminseen=False; risky=0
        for n,a,u in reqs:
            us=user(a)
            isadmin = us is not None and re.search(r'admin', us or '', re.I) and (a or {}).get('type')=='basic'
            if isadmin: adminseen=True; continue
            if adminseen and (us is not None) and ('Base' not in u.split('}}')[0] or 'baseUrl' in u.split('}}')[0]):
                # non-admin basic or noauth via baseUrl after admin calls
                if us != 'inherit': risky+=1
        if risky: rows.append((risky, os.path.relpath(f, app))); tot+=risky
    print(app, tot); [print('   ',r,f) for r,f in sorted(rows, reverse=True)[:6]]
