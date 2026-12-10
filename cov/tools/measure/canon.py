import json,re,sys
r=json.load(open(sys.argv[1])); seen={}; 
for x in r:
    u=re.sub(r'/api/v1(/|$)',r'/api\1',x['url']); u=u.rstrip('/') or '/'
    k=(x['verb'].upper(),u)
    if k in seen: continue
    x=dict(x); x['url']=u; seen[k]=x
json.dump(list(seen.values()),open(sys.argv[2],'w'))
