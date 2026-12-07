import re, json, sys, time, requests
APP=__import__('os').environ['APP']
import glob
rs=[]
for f in sorted(glob.glob(f'/home/user/{APP}/lib/Controller/*.php')):
    src=open(f).read(); cn=f.split('/')[-1].replace('Controller.php','')
    cn=cn[0].lower()+cn[1:]
    for m in re.finditer(r"#\[(Api|Frontpage)Route\((.*?)\)\]",src,re.S):
        a=m.group(2); v=re.search(r"verb:\s*'(\w+)'",a).group(1); u=re.search(r"url:\s*'([^']+)'",a).group(1)
        rs.append((cn+('#ocs' if m.group(1)=='Api' else '#page'),('/ocs/v2.php/apps/'+APP if m.group(1)=='Api' else '')+u,v))
B0='http://localhost:8080'
MISSING='00000000-0000-4000-8000-000000000000'
SUB={'appId':'newman-missing-app','id':'999999999','version':'0.0.0','from':'0.0.1','to':'0.0.2','index':'999','token':'newman-missing-token','slug':'newman-missing-item','key':'newman-missing-key','templateName':'newman-missing-template','fileName':'newman-missing.xml','schema':'newman-missing-schema','objectType':'module','actionId':'newman-missing-action','operationId':'newman-missing-operation','userId':'newman-missing-user'}
def fill(u):
    return re.sub(r'\{(\w+)\}', lambda m: SUB.get(m.group(1), MISSING), u)
toks=json.load(open('/root/stack/probe/tokens.json'))
H={'OCS-APIRequest':'true','Accept':'application/json'}
def call(m,u,who,body=None):
    auth=None
    if who=='admin': auth=('admin',toks['admin'])
    if who=='user': auth=('newman-reach-user',toks['user'])
    t=time.time()
    try:
        r=requests.request(m,(B0 if u.startswith('/ocs') else B0+f'/index.php/apps/{APP}')+u,headers={**H,**({'Content-Type':'application/json'} if body is not None else {})},auth=auth,data=json.dumps(body) if body is not None else None,timeout=20,allow_redirects=False)
    except Exception as e:
        return {'err':str(e)[:100]}
    ct=r.headers.get('content-type','')
    out={'status':r.status_code,'ct':ct.split(';')[0],'ms':int((time.time()-t)*1000),'len':len(r.content)}
    try:
        j=r.json(); out['type']=type(j).__name__
        if isinstance(j,dict): out['keys']=list(j)[:12]
        if isinstance(j,dict) and 'ocs' in j:
            dd=j['ocs'].get('data'); out['ocs_status']=j['ocs'].get('meta',{}).get('statuscode'); out['ocs_type']=type(dd).__name__
            if isinstance(dd,dict): out['ocs_keys']=list(dd)[:12]
        if isinstance(j,list): out['n']=len(j)
    except Exception: out['head']=r.text[:80]
    return out
res=[]
mode=sys.argv[1]
for n,u,v in rs:
    if u in ('/','/{path}'): continue
    p=fill(u); hasid='{' in u
    e={'name':n,'url':u,'verb':v,'path':p}
    if v=='GET':
        e['admin']=call(v,p,'admin'); e['anon']=call(v,p,'anon'); e['user']=call(v,p,'user')
    else:
        e['anon']=call(v,p,'anon',{})
        if mode=='writes' and hasid:
            e['admin']=call(v,p,'admin',{}); e['admin2']=call(v,p,'admin',{}); e['user']=call(v,p,'user',{})
        elif mode=='writes':
            e['user']=call(v,p,'user',{})
    res.append(e); print(v,u,{k:(e[k].get('status'),e[k].get('ms')) for k in ('admin','anon','user') if k in e},flush=True)
json.dump(res,open(f'/root/stack/probe/{APP}-{mode}.json','w'),indent=1)
