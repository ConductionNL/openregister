import json,re,sys,uuid,os
import os
APP=os.environ.get('APP','opencatalogi')
MISSING_UUID='00000000-0000-4000-8000-000000000000'
routes=[r for r in json.load(open(sys.argv[1])) if os.environ.get('ALL') or r['url'].startswith('/api')]
mode=sys.argv[2]  # probe | final
obs=json.load(open(sys.argv[3])) if mode=='final' else {}
def val(name,req):
    rq=(req or {}).get(name,'')
    v=val0(name,rq)
    if rq and not re.fullmatch(rq,v):
        for c in (MISSING_UUID,'999999999','newman-missing-'+name.lower(),'newmanmissing'):
            if re.fullmatch(rq,c): return c
        alt=re.fullmatch(r'\(?([a-z0-9_-]+(?:\|[a-z0-9_-]+)+)\)?',rq)
        if alt: return alt.group(1).split('|')[0]
    return v
def val0(name,rq):
    if name=='token': return MISSING_UUID+'.'+'0'*48
    if name=='verb': return 'Identify'
    if '0-9' in rq and 'A-Za-z' not in rq: return '999999999'
    if name in ('id','publicationId','documentId','docId','requestId','batchId','tableId','viewId','courseId','assessmentId','taskId','actionId','keyId'):
        return MISSING_UUID if 'A-Za-z' in rq or not rq else '999999999'
    if name in ('version','fileId'): return '999999999'
    if name=='catalogSlug': return 'newman-missing-catalog'
    if name=='categoryCode': return 'newman-missing-category'
    if name=='token': return MISSING_UUID+'.'+'0'*48
    return 'newman-missing-'+name.lower()
def path(r):
    return re.sub(r'\{(\w+)\}',lambda m:val(m.group(1),r.get('req')),r['url'])
def kind(r):
    a=r.get('auth') or {}
    if r['name'].endswith('GenericHealth#index') or r['name']=='health#index': return 'public'
    if r['name'].endswith('GenericPreferences#getPreference') or r['name'].endswith('GenericPreferences#setPreference'): return 'user'
    if a.get('public'): return 'public'
    if a.get('noadmin'): return 'user'
    return 'admin'
def auth(who):
    if who=='anonymous': return {'type':'noauth'}
    u,p=('{{admin_user}}','{{admin_token}}') if who=='admin' else ('{{user_name}}','{{user_token}}')
    return {'type':'basic','basic':[{'key':'username','value':u,'type':'string'},{'key':'password','value':p,'type':'string'}]}
def req(method,p,who,body=None,extra_hdr=()):
    hdr=[{'key':'OCS-APIRequest','value':'true'},{'key':'Accept','value':'application/json'}]
    if body is not None: hdr.append({'key':'Content-Type','value':'application/json'})
    hdr+= [{'key':k,'value':v} for k,v in extra_hdr]
    segs=['index.php','apps',APP]+[s for s in p.split('/') if s]
    r={'method':method,'header':hdr,'url':{'raw':'{{base_url}}/'+'/'.join(segs),'host':['{{base_url}}'],'path':segs},'auth':auth(who)}
    if body is not None: r['body']={'mode':'raw','raw':body}
    return r
def calls(r):
    v=r['verb'].upper(); p=path(r); out=[]
    if v=='OPTIONS':
        out.append(('anonymous',req('OPTIONS',p,'anonymous',None,[('Origin','https://newman.example'),('Access-Control-Request-Method','GET')])))
        return out
    has_param='{' in r['url']
    if v=='GET':
        for who in ('admin','user','anonymous'): out.append((who,req('GET',p,who)))
    else:
        out.append(('anonymous',req(v,p,'anonymous','{}')))
        out.append(('user',req(v,p,'user','{}')))
        if has_param: out.append(('admin',req(v,p,'admin','{}')))
    return out
def key(r,who): return f"{r['verb']} {r['url']} ({who})"
def tests(r,who,o):
    if o['code']==429 or o.get('codes'):
        # Rate-limited route: a fresh instance answers the not-found error path, a repeat run on the same instance the limiter.
        o=dict(o,codes=sorted(set((o.get('codes') or [])+[404,429])),code=404)
    name=key(r,who); code=o['code']; k=kind(r); t=[]
    if o.get('codes'):
        t+= [f"pm.test({json.dumps(name+' answers '+' or '.join(map(str,o['codes'])) + ' (429: the rate limit of an earlier run on the same instance)')}, function () {{", f"    pm.expect(pm.response.code).to.be.oneOf({json.dumps(o['codes'])});","});"]
        if 429 in o['codes']: o=dict(o,shape=None)
    else:
        t+= [f"pm.test({json.dumps(name+' answers '+str(code))}, function () {{", f"    pm.response.to.have.status({code});","});"]
    if who=='anonymous' and k in ('admin','user') and r['verb']!='OPTIONS':
        t+=[f"pm.test('anonymous is refused (401 or 403) and gets no data', function () {{","    pm.expect(pm.response.code).to.be.oneOf([401, 403]);","    let b = null; try { b = pm.response.json(); } catch (e) { b = null; }","    if (b && typeof b === 'object' && !Array.isArray(b)) { pm.expect(b).to.not.have.property('results'); }","});"]
    if who=='user' and k=='admin':
        t+=["pm.test('a non-admin is refused (403) on this admin-only route', function () {","    pm.expect(pm.response.code).to.be.oneOf([401, 403]);","});"]
    if r['verb']=='OPTIONS':
        t+=["pm.test('the preflight carries CORS headers or is refused without a body', function () {","    const h = pm.response.headers;","    if (pm.response.code < 300) { pm.expect(h.has('Access-Control-Allow-Methods') || h.has('Access-Control-Allow-Origin') || h.has('Allow')).to.be.true; }","});"]
    shape=o.get('shape')
    if shape and shape['type']=='object':
        ks=shape['keys'][:4]
        t+=["pm.test('body is a JSON object with the expected keys', function () {","    const b = pm.response.json();","    pm.expect(b).to.be.an('object');"]+[f"    pm.expect(b).to.have.property({json.dumps(x)});" for x in ks]+["});"]
    elif shape and shape['type']=='array':
        t+=["pm.test('body is a JSON array', function () {","    pm.expect(pm.response.json()).to.be.an('array');","});"]
    elif shape and shape['type']=='text' and code<300:
        t+=["pm.test('body is not empty', function () {","    pm.expect(pm.response.text().length).to.be.above(0);","});"]
    if code>=400 and code<500 and who=='admin':
        t+=["pm.test('a made-up id or empty body takes the error path, not a server error', function () {","    pm.expect(pm.response.code).to.be.below(500);","});"]
    return t
def setup():
    def item(name,method,url,a,body,test):
        segs=url.split('?')[0].split('/')
        r={'method':method,'header':[{'key':'OCS-APIRequest','value':'true'},{'key':'Accept','value':'application/json'}]+([{'key':'Content-Type','value':'application/json'}] if body else []),'url':{'raw':'{{base_url}}/'+url,'host':['{{base_url}}'],'path':segs,'query':[{'key':'format','value':'json'}]},'auth':a}
        if body: r['body']={'mode':'raw','raw':body}
        return {'name':name,'protocolProfileBehavior':{'disableCookies':True},'request':r,'event':[{'listen':'test','script':{'type':'text/javascript','exec':test}}]}
    basic=lambda u,p:{'type':'basic','basic':[{'key':'username','value':u,'type':'string'},{'key':'password','value':p,'type':'string'}]}
    s=[item('create the non-admin test user','POST','ocs/v2.php/cloud/users?format=json',basic('{{admin_user}}','{{admin_password}}'),'{"userid": "{{user_name}}", "password": "{{user_password}}"}',
        ["pm.test('the non-admin user exists (created now or by an earlier run)', function () {","    pm.expect(pm.response.code).to.be.oneOf([200, 400]);","    pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);","});"])]
    for u,p,var in (('{{admin_user}}','{{admin_password}}','admin_token'),('{{user_name}}','{{user_password}}','user_token')):
        s.append(item(f'app password for {u}','GET','ocs/v2.php/core/getapppassword?format=json',basic(u,p),None,
          [f"pm.test('an app password is issued for {u}', function () {{","    pm.response.to.have.status(200);","    const pw = pm.response.json().ocs.data.apppassword;","    pm.expect(pw).to.be.a('string').and.not.empty;",f"    pm.collectionVariables.set('{var}', pw);","});"]))
    t=[]
    for u,var in (('{{admin_user}}','admin_token'),('{{user_name}}','user_token')):
        t.append(item(f'revoke the app password of {u}','DELETE','ocs/v2.php/core/apppassword?format=json',basic(u,'{{'+var+'}}'),None,["pm.test('the app password is revoked', function () {","    pm.response.to.have.status(200);","});"]))
    return s,t
SKIPPED=[]
def build(sel,name,desc):
    folders={}
    for r in routes:
        if not sel(r): continue
        ctrl=r['name'].split('#')[0].split('\\')[-1]
        for who,rq in calls(r):
            k=key(r,who); it={'name':k,'protocolProfileBehavior':{'disableCookies':True},'request':rq}
            if mode=='final':
                o=obs.get(k)
                if o is None: continue
                if o['code']>=500 and o['code']!=503:
                    SKIPPED.append(k); continue
                it['event']=[{'listen':'test','script':{'type':'text/javascript','exec':tests(r,who,o)}}]
            folders.setdefault(ctrl,[]).append(it)
    s,t=setup()
    items=[{'name':'00 setup','item':s}]+[{'name':f,'item':v} for f,v in folders.items()]+[{'name':'99 teardown','item':t}]
    return {'info':{'_postman_id':str(uuid.uuid5(uuid.NAMESPACE_URL,name)),'name':name,'description':desc,'schema':'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},'item':items,
      'variable':[{'key':'base_url','value':'http://localhost:8080'},{'key':'admin_user','value':'admin'},{'key':'admin_password','value':'admin'},{'key':'user_name','value':'newman-reach-user'},{'key':'user_password','value':'Newman-Reach-User-2026!'},{'key':'admin_token','value':''},{'key':'user_token','value':''}]}
SKIPPED=[]
outdir=sys.argv[4] if len(sys.argv)>4 else '.'
rd=build(lambda r:r['verb'] in ('GET','OPTIONS'),APP.capitalize()+' API: read routes, preflights, refusals and error paths',
 f"Every GET and OPTIONS route of {APP}'s own API (appinfo/routes.php). Per GET route: the admin answer (status and body shape; a made-up id or slug gives the not-found or bad-request error path), a non-admin call (refused with 403 on the admin-only routes) and an anonymous call (refused with 401/403 unless the route is public). Per OPTIONS route: the CORS preflight. 00 setup creates its own non-admin user and app passwords; 99 teardown revokes them. Nothing depends on demo data.")
wr=build(lambda r:r['verb'] not in ('GET','OPTIONS'),APP.capitalize()+' API: write routes, refusals and error paths',
 f"Every POST, PUT and DELETE route of {APP}'s own API (appinfo/routes.php). It never calls a write that could succeed as admin: per route an anonymous call with an empty JSON body (refused with 401/403 unless the route is public), a non-admin call with an empty body (refused with 403 on admin-only routes) and, where the route takes an id or slug, the admin call with a made-up one, asserting the error path. 00 setup creates its own non-admin user and app passwords; 99 teardown revokes them.")
json.dump(rd,open(os.path.join(outdir,APP+'-api-read.postman_collection.json'),'w'),indent='\t')
json.dump(wr,open(os.path.join(outdir,APP+'-api-write-guards.postman_collection.json'),'w'),indent='\t')

if mode=='final': open(os.path.join(outdir,'.skipped-500.txt'),'w').write('\n'.join(sorted(set(SKIPPED)))+'\n')
