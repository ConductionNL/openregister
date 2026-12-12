# cookies.py <newman json report>: count requests NOT made as admin (other basic user, bearer/token, anonymous) that carried a non-empty Cookie header; lists them. cov-newman-d1, 12 Dec 2026.
import json,sys,base64
# Count requests not made as admin (basic user != admin, bearer, or no Authorization) that carried a Cookie header.
r=json.load(open(sys.argv[1]))
leak=[];fails=0;asserts=0
for e in r['run']['executions']:
    req=e.get('request',{}); hs={h['key'].lower():h['value'] for h in req.get('header',[]) if not h.get('disabled')}
    a=hs.get('authorization','');who='anon'
    if a.lower().startswith('basic '):
        try: who=base64.b64decode(a[6:]).decode().split(':')[0]
        except Exception: who='?'
    elif a: who=a.split()[0].lower()
    st=e.get('response',{}).get('code')
    for x in e.get('assertions',[]) or []:
        asserts+=1
        if x.get('error'): fails+=1
    if who!='admin' and hs.get('cookie','').strip() :
        leak.append((e['item']['name'],who,st))
print(f"execs={len(r['run']['executions'])} asserts={asserts} failed={fails} nonadmin_with_cookie={len(leak)}")
for l in leak: print('  LEAK',*l)
