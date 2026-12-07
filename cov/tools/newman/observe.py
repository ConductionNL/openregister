import json,sys
obs={}
for f in sys.argv[2:]:
    d=json.load(open(f))
    for e in d['run']['executions']:
        n=e['item']['name']; r=e.get('response') or {}
        code=r.get('code'); 
        buf=bytes((r.get('stream') or {}).get('data') or [])
        txt=buf.decode('utf8','replace')
        try:
            b=json.loads(txt); shape={'type':'object','keys':sorted(b.keys())} if isinstance(b,dict) else {'type':'array'} if isinstance(b,list) else {'type':'scalar'}
        except Exception: shape={'type':'text' if txt.strip() else 'empty'}
        ms=r.get('responseTime')
        prev=obs.get(n)
        if prev and prev['code']!=code:
            prev['codes']=sorted(set(prev.get('codes',[prev['code']])+[code]))
            if not set(prev['codes'])<= {prev['code'],429} and not (429 in prev['codes']): prev['flaky']=True
            if code!=429 and prev['code']==429: prev['code']=code; prev['shape']=shape
            continue
        if prev and prev.get('shape',{}).get('keys') and shape.get('keys'):
            shape['keys']=sorted(set(prev['shape']['keys'])&set(shape['keys']))
        obs[n]={'code':code,'shape':shape,'ms':max(ms or 0,(prev or {}).get('ms',0)),'snippet':txt[:160]}
json.dump(obs,open(sys.argv[1],'w'),indent=1)
from collections import Counter
print(Counter(v['code'] for v in obs.values())); print('flaky',[k for k,v in obs.items() if v.get('flaky')])
