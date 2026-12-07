import re, json, sys, time, requests
APP=__import__('os').environ['APP']
s=open(f'/home/user/{APP}/appinfo/routes.php').read()
rs=re.findall(r"\[\s*'name'\s*=>\s*'([^']+)'\s*,\s*'url'\s*=>\s*'([^']+)'\s*,\s*'verb'\s*=>\s*'([A-Z]+)'",s)
B=f'http://localhost:8080/index.php/apps/{APP}'
MISSING='00000000-0000-4000-8000-000000000000'
SUB={'resource':'catalogussen','register':'newman-missing-register','source':'newman-missing-source','sourceSlug':'newman-missing-source','subjectType':'newman-missing-type','productSlug':'newman-missing-product','channel':'newman-missing-channel','deployment':'newman-missing-deployment','registrationType':'newman-missing-type','authorizationType':'newman-missing-type','shortToken':'NewmanMissing','_path':'newman-missing-path','peppolId':'newman-missing-peppol','lineItemId':'newman-missing-line','organisation':'newman-missing-organisation','group':'newman-missing-group','report':'newman-missing-report','provider':'newman-missing-provider','channelToken':'NewmanMissingToken','fileId':'999999999','uid':'newman-missing-uid','name':'newman-missing-name','slot':'newman-missing-slot','path':'newman-missing-path','year':'2099','quarter':'9','type':'newman-missing-type','gateway':'newman-missing-gateway','action':'newman-missing-action','code':'newman-missing-code','accountNumber':'NEWMAN-MISSING','invoiceNumber':'NEWMAN-MISSING','appId':'newman-missing-app','version':'0.0.0','from':'0.0.1','to':'0.0.2','index':'999','token':'newman-missing-token','slug':'newman-missing-item','key':'newman-missing-key','templateName':'newman-missing-template','fileName':'newman-missing.xml','schema':'newman-missing-schema','objectType':'module','actionId':'newman-missing-action','operationId':'newman-missing-operation','userId':'newman-missing-user'}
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
        r=requests.request(m,B+u,headers={**H,**({'Content-Type':'application/json'} if body is not None else {})},auth=auth,data=json.dumps(body) if body is not None else None,timeout=20,allow_redirects=False)
    except Exception as e:
        return {'err':str(e)[:100]}
    ct=r.headers.get('content-type','')
    out={'status':r.status_code,'ct':ct.split(';')[0],'ms':int((time.time()-t)*1000),'len':len(r.content)}
    try:
        j=r.json(); out['type']=type(j).__name__
        if isinstance(j,dict): out['keys']=list(j)[:12]
        if isinstance(j,list): out['n']=len(j)
    except Exception: out['head']=r.text[:80]
    return out
res=[]
mode=sys.argv[1]
for n,u,v in rs:
    if u in ('/','/{path}'): continue
    p=fill(u); hasid=bool(re.search(r'\{(id|uuid|\w+Id|\w+Uuid)\}',u))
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
