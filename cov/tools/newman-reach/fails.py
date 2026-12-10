import json,sys
for k in sys.argv[1:]:
    d=json.load(open(k)); r=d['run']
    print(k, 'requests',r['stats']['requests'],'assertions',r['stats']['assertions'],'failures',len(r['failures']))
    seen=set()
    for f in r['failures']:
        n=f['source']['name']
        if n in seen: continue
        seen.add(n); print('  ',n,'|',f['error']['message'][:110])
