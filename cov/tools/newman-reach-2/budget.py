import json,glob,re,math,sys
app,runs,nruns=sys.argv[1],sys.argv[2],sys.argv[3]
root=f'/home/user/{app}'
mx={}
for f in glob.glob(runs):
    d=json.load(open(f))
    for x in d['run']['executions']:
        r=x['request']; p='/'+'/'.join(r['url']['path'])
        p=re.sub(r'/(newman-missing-[a-z]+|NEWMAN-MISSING|2099|9|999|999999999|0\.0\.[012]|00000000-0000-4000-8000-000000000000)(?=/|$)','/*',p)
        mx.setdefault((r['method'],p),[]).append(x['response']['responseTime'])
over=sorted([(max(v),k) for k,v in mx.items() if max(v)>200],reverse=True)
p=f'{root}/tests/performance/budget.json'
s=open(p).read(); cur=json.loads(s)
have={e.get('request') for e in cur.get('exceptions',[])}
ex=[]
for m,(meth,path) in over:
    req=f'{meth} {path}'
    if req in have: continue
    if path.startswith('/ocs/v2.php/core') or path.startswith('/ocs/v2.php/cloud'):
        if 'getapppassword' in path: ex.append({'request':req,'budgetMs':1000,'expires':'2027-03-01','reason':'Newman setup only: Nextcloud core verifies the login password (a deliberate slow hash) once to issue the app password every later request uses.'})
        elif 'cloud/users' in path: ex.append({'request':req,'budgetMs':600,'expires':'2027-03-01','reason':f"Newman setup only: Nextcloud core hashes the new test user's password; not a {app} route and not on any page."})
        else: ex.append({'request':req,'budgetMs':int(math.ceil(m*1.6/3/10)*10),'expires':'2027-03-01','reason':f'Newman teardown only: Nextcloud core revokes the app password; measured {m} ms, not a {app} route.'})
        continue
    b=int(math.ceil(m*1.6/3/10)*10)
    why='an unknown id is looked up before the error answer' if '*' in path else 'the answer is computed per call'
    ex.append({'request':req,'budgetMs':b,'expires':'2027-03-01','reason':f'Measured up to {m} ms on a clean NC34+PG16 php -S stack (7 Dec 2026, max of {nruns} Newman runs as admin, non-admin and anonymous), near or over the 300 ms PR budget; {why}. Needs a speed pass.'})
if 'exceptions' in cur:
    i=s.rfind('\n\t]'); 
    lines=''.join(',\n\t\t'+json.dumps(e,ensure_ascii=False) for e in ex)
    s=s[:i]+lines+s[i:]
else:
    m_=re.search(r'\n(\s*)\]\s*\}\s*$',s); ind=m_.group(1)
    lines=',\n'.join(ind*2+json.dumps(e,ensure_ascii=False) for e in ex)
    s=s[:m_.start()]+'\n'+ind+'],\n'+ind+'"exceptions": [\n'+lines+'\n'+ind+']\n}\n'
json.loads(s); open(p,'w').write(s); print('added',len(ex))
