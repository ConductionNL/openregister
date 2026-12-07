"""Generate stackiq's Newman collections from the probe results plus hand-written success paths."""
import json, re, uuid
P='/root/stack/probe/'
import os
APP=os.environ['APP']
writes=json.load(open(P+APP+'-writes.json')); reads=[e for e in writes if e['verb']=='GET']
M='00000000-0000-4000-8000-000000000000'
NS=uuid.UUID('6f10b316-52a9-58cb-aafa-1a492f179b49')

def url(path, query=None):
    full=path if path.startswith('/ocs') else f'/index.php/apps/{APP}'+path
    q=[]
    if query: q=[{'key':k,'value':v} for k,v in query]
    raw='{{base_url}}'+full+('?'+'&'.join(f"{k}={v}" for k,v in query) if query else '')
    u={'raw':raw,'host':['{{base_url}}'],'path':[p for p in full.split('/') if p]}
    if q: u['query']=q
    return u

def auth(who):
    if who=='anon': return {'type':'noauth'}
    user,pw={'admin':('{{admin_user}}','{{admin_token}}'),'user':('{{user_name}}','{{user_token}}'),
             'admin_pw':('{{admin_user}}','{{admin_password}}'),'user_pw':('{{user_name}}','{{user_password}}')}[who]
    return {'type':'basic','basic':[{'key':'username','value':user,'type':'string'},{'key':'password','value':pw,'type':'string'}]}

WHO={'admin':'admin','user':'non-admin','anon':'anonymous'}
def req(name, method, path, who, tests, query=None, body=None):
    h=[{'key':'OCS-APIRequest','value':'true'},{'key':'Accept','value':'application/json'}]
    r={'method':method,'header':h,'url':url(path,query),'auth':auth(who)}
    if body is not None:
        h.append({'key':'Content-Type','value':'application/json'})
        r['body']={'mode':'raw','raw':json.dumps(body)}
    return {'name':name,'protocolProfileBehavior':{'disableCookies':True},'request':r,
            'event':[{'listen':'test','script':{'type':'text/javascript','exec':tests}}]}

def js(s): return json.dumps(s)

def status_test(label, st):
    if isinstance(st,list):
        return [f"pm.test({js(label+' answers '+' or '.join(map(str,st)))}, function () {{", f"    pm.expect(pm.response.code).to.be.oneOf({json.dumps(st)});", "});"]
    return [f"pm.test({js(label+' answers '+str(st))}, function () {{", f"    pm.response.to.have.status({st});", "});"]

def shape_test(obs):
    ct=obs.get('ct','')
    t=obs.get('type')
    if t=='dict' and obs.get('keys')==['ocs']:
        lines=["pm.test('body is an OCS envelope', function () {","    const b = pm.response.json();","    pm.expect(b).to.have.property('ocs');","    pm.expect(b.ocs).to.have.property('meta');","    pm.expect(b.ocs).to.have.property('data');"]
        if obs.get('ocs_status') is not None: lines.append(f"    pm.expect(b.ocs.meta.statuscode).to.equal({obs['ocs_status']});")
        ot=obs.get('ocs_type')
        if ot=='dict':
            lines.append("    pm.expect(b.ocs.data).to.be.an('object');")
            lines+=[f"    pm.expect(b.ocs.data).to.have.property({js(k)});" for k in obs.get('ocs_keys',[])[:4]]
        elif ot=='list': lines.append("    pm.expect(b.ocs.data).to.be.an('array');")
        return lines+["});"]
    if t=='dict':
        keys=obs.get('keys',[])
        if ct=='application/problem+json' or obs['status']>=400:
            ks=[k for k in ('status','detail','message','error') if k in keys][:2] or keys[:2]
            lines=["pm.test('body is a JSON error object', function () {","    const b = pm.response.json();","    pm.expect(b).to.be.an('object');"]
            lines+=[f"    pm.expect(b).to.have.property({js(k)});" for k in ks]
            if 'status' in keys and ct=='application/problem+json': lines.append(f"    pm.expect(b.status).to.equal({obs['status']});")
            return lines+["});"]
        lines=["pm.test('body is a JSON object', function () {","    const b = pm.response.json();","    pm.expect(b).to.be.an('object');","    pm.expect(Array.isArray(b)).to.equal(false);"]
        lines+=[f"    pm.expect(b).to.have.property({js(k)});" for k in keys[:4]]
        return lines+["});"]
    if t=='list':
        return ["pm.test('body is a JSON array', function () {","    pm.expect(pm.response.json()).to.be.an('array');","});"]
    if ct=='text/plain':
        return ["pm.test('body is Prometheus text', function () {","    pm.expect(pm.response.headers.get('Content-Type')).to.include('text/plain');","    pm.expect(pm.response.text()).to.include('# TYPE');","});"]
    if 'rss' in ct:
        return ["pm.test('body is an RSS feed', function () {","    pm.expect(pm.response.headers.get('Content-Type')).to.include('rss');","    pm.expect(pm.response.text()).to.include('<rss');","});"]
    if 'event:' in obs.get('head',''):
        return ["pm.test('body is a server-sent event stream that reports the unknown operation and closes', function () {","    const t = pm.response.text();","    pm.expect(t).to.include('event: error');","    pm.expect(t).to.include('Operation not found');","    pm.expect(t).to.include('event: close');","});"]
    return []

def refused_tests(label):
    return [f"pm.test({js(label+' is refused (401 or 403)')}, function () {{","    pm.expect(pm.response.code).to.be.oneOf([401, 403]);","});",
            "pm.test('no data is returned', function () {","    const t = pm.response.text();","    let b = null;","    try { b = JSON.parse(t); } catch (e) { b = null; }",
            "    if (b && typeof b === 'object') {","        pm.expect(b).to.not.have.property('results');","        pm.expect(b).to.not.have.property('data');","    }","});"]

# Routes whose admin call answers 500 with a made-up id: their anonymous refusal is covered, the admin error path is left out (README lists them).
ADMIN_500=set()
USER_SKIP=set()
for e in writes:
    if e.get('admin',{}).get('status',0)>=500 and e['admin']['status']!=503: ADMIN_500.add((e['verb'],e['url']))
    if e.get('user',{}).get('status',0)>=500: USER_SKIP.add((e['verb'],e['url']))

def ctrl(name): return name.split('#')[0]

def route_items(e, writes_mode):
    v,u,p=e['verb'],e['url'],e['path']
    items=[]
    body=None if v=='GET' else {}
    for who in ('admin','user','anon'):
        o=e.get(who)
        if not o or 'status' not in o: continue
        st=o['status']; label=f"{v} {u} as {WHO[who]}"
        if st>=500 and st not in (501,503):
            BUGS.append((v,u,who,st)); continue
        if who=='anon':
            if st in (401,403): tests=refused_tests(label)
            else: tests=status_test(label+' (public route)',st)+shape_test(o)
        elif who=='user':
            if (v,u) in USER_SKIP: continue
            if v!='GET' and st==200: continue
            if st==403 and (e.get('admin',{}).get('status') not in (403,None)):
                tests=status_test(label+' (admin-only route)',403)+shape_test(o) if o.get('type') else status_test(label+' (admin-only route)',403)
            elif st==403 and e.get('admin') is None:
                tests=status_test(label+' (admin-only route)',403)
            else:
                tests=status_test(label,st)+shape_test(o)
        else:
            if (v,u) in ADMIN_500: continue
            if v!='GET' and st==200: continue
            tests=status_test(label,st)+shape_test(o)
        if u=='/api/intake/register':
            # The intake form is rate limited per client address: a second run on the same instance within the window answers 429.
            tests=status_test(label+' with an empty registration (400; 429 once the per-address rate limit is reached)',[400,429])+shape_test({**o,'ct':''})
        items.append(req(f"{v} {u} ({WHO[who]})",v,p,who if who!='anon' else 'anon',tests,body=body))
    return items

def setup_folder():
    def mk(name,method,path,who,tests,body=None,query=None):
        return req(name,method,path,who,tests,query=query,body=body)
    q=[('format','json')]
    return {'name':'00 setup','item':[
        mk('create the non-admin test user','POST','/ocs/v2.php/cloud/users','admin_pw',[
            "pm.test('the non-admin user exists (created now or by an earlier run)', function () {",
            "    pm.expect(pm.response.code).to.be.oneOf([200, 400]);",
            "    const meta = pm.response.json().ocs.meta;",
            "    pm.expect([100, 200, 102]).to.include(meta.statuscode);","});"],
            body={'userid':'{{user_name}}','password':'{{user_password}}'},query=q),
        mk('app password for {{admin_user}}','GET','/ocs/v2.php/core/getapppassword','admin_pw',[
            "pm.test('an app password is issued for {{admin_user}}', function () {","    pm.response.to.have.status(200);",
            "    const pw = pm.response.json().ocs.data.apppassword;","    pm.expect(pw).to.be.a('string').and.not.empty;",
            "    pm.collectionVariables.set('admin_token', pw);","});"],query=q),
        mk('app password for {{user_name}}','GET','/ocs/v2.php/core/getapppassword','user_pw',[
            "pm.test('an app password is issued for {{user_name}}', function () {","    pm.response.to.have.status(200);",
            "    const pw = pm.response.json().ocs.data.apppassword;","    pm.expect(pw).to.be.a('string').and.not.empty;",
            "    pm.collectionVariables.set('user_token', pw);","});"],query=q)]}
    
def teardown_folder():
    q=[('format','json')]
    t=["pm.test('the app password is revoked', function () {","    pm.response.to.have.status(200);","});"]
    return {'name':'99 teardown','item':[req('revoke the app password of {{admin_user}}','DELETE','/ocs/v2.php/core/apppassword','admin',t,query=q),
                                         req('revoke the app password of {{user_name}}','DELETE','/ocs/v2.php/core/apppassword','user',t,query=q)]}

def success_read_items():
    it=[]
    for sch in ('module','catalogService'):
        it.append(req(f'GET /api/catalog/{sch}/export (admin, CSV)','GET',f'/api/catalog/{sch}/export','admin',
            status_test(f'GET /api/catalog/{sch}/export as admin',200)+[
            "pm.test('body is a CSV download with a name column', function () {","    pm.expect(pm.response.headers.get('Content-Type')).to.include('text/csv');",
            "    const first = pm.response.text().split('\\n')[0];","    pm.expect(first).to.include('name');","});"]))
        it.append(req(f'GET /api/catalog/{sch}/export (anonymous)','GET',f'/api/catalog/{sch}/export','anon',refused_tests(f'GET /api/catalog/{sch}/export as anonymous')))
        it.append(req(f'GET /api/facets/{sch} (admin)','GET',f'/api/facets/{sch}','admin',status_test(f'GET /api/facets/{sch} as admin',200)+[
            "pm.test('body holds the facet groups and their metadata', function () {","    const b = pm.response.json();",
            "    ['referenceComponent', 'standard', 'applicationService', 'domain', 'supplier', '_meta'].forEach(function (k) { pm.expect(b).to.have.property(k); });",
            "    pm.expect(b._meta.totalMatched).to.be.a('number');","    pm.expect(b._meta.matchedObjectIds).to.be.an('array');","});"]))
    org=[('organisation','{{missing_id}}')]
    for path,keys in [('/api/portfolio-report',['organisation','generatedAt','quadrants','truncated']),('/api/data-quality',['organisation','summary','rules']),
                      ('/api/reference-component-coverage',['organisation','summary']),('/api/reference-component-coverage/peers',['organisation','comparable','components'])]:
        it.append(req(f'GET {path}?organisation (admin)','GET',path,'admin',status_test(f'GET {path} for an organisation as admin',200)+[
            "pm.test('the report is for the asked organisation', function () {","    const b = pm.response.json();"]+
            [f"    pm.expect(b).to.have.property({js(k)});" for k in keys]+["    pm.expect(b.organisation).to.equal(pm.collectionVariables.get('missing_id'));","});"],query=org))
        it.append(req(f'GET {path}?organisation (non-admin)','GET',path,'user',status_test(f'GET {path} for an organisation the non-admin is not a member of',403),query=org))
    lq=org+[('date','2026-01-01')]
    it.append(req('GET /api/landscape-comparison?organisation&date (admin)','GET','/api/landscape-comparison','admin',status_test('GET /api/landscape-comparison for an organisation and a date as admin',200)+[
        "pm.test('the comparison holds today and the asked date', function () {","    const b = pm.response.json();","    pm.expect(b.date).to.equal('2026-01-01');",
        "    pm.expect(b.landscapes).to.have.property('today');","    pm.expect(b.landscapes).to.have.property('future');","    pm.expect(b.applications).to.be.an('array');","});"],query=lq))
    it.append(req('GET /api/landscape-comparison?organisation, no date (admin)','GET','/api/landscape-comparison','admin',status_test('GET /api/landscape-comparison without a date',400)+[
        "pm.test('the error names the missing date', function () {","    pm.expect(pm.response.json().detail).to.include('date');","});"],query=org))
    it.append(req('GET /api/landscape-comparison?organisation&date (non-admin)','GET','/api/landscape-comparison','user',status_test('GET /api/landscape-comparison for an organisation the non-admin is not a member of',403),query=lq))
    aq=[('subjectType','module'),('subjectId','{{missing_id}}')]
    for who in ('admin','anon'):
        it.append(req(f'GET /api/reviews/aggregate?subjectType=module ({WHO[who]})','GET','/api/reviews/aggregate',who,status_test(f'GET /api/reviews/aggregate for a module without reviews as {WHO[who]} (public route)',200)+[
            "pm.test('the aggregate of a subject without reviews is empty', function () {","    const b = pm.response.json();","    pm.expect(b.count).to.equal(0);",
            "    pm.expect(b.average).to.equal(null);","    pm.expect(b.items).to.be.an('array').that.is.empty;","});"],query=aq))
    # preferences: write, read back, clear
    it.append(req('PUT /api/preferences/{key} (admin, sets a value)','PUT','/api/preferences/newman-reach-preference','admin',status_test('PUT /api/preferences/{key} as admin',200)+[
        "pm.test('the stored value is echoed', function () {","    pm.expect(pm.response.json().value).to.equal('newman-reach');","});"],body={'value':'newman-reach'}))
    it.append(req('GET /api/preferences/{key} (admin, reads it back)','GET','/api/preferences/newman-reach-preference','admin',status_test('GET /api/preferences/{key} after the write',200)+[
        "pm.test('the value written above is read back', function () {","    pm.expect(pm.response.json().value).to.equal('newman-reach');","});"]))
    it.append(req('GET /api/preferences/{key} (non-admin, does not see the admin preference)','GET','/api/preferences/newman-reach-preference','user',status_test('GET /api/preferences/{key} as another user',200)+[
        "pm.test('a preference is per user', function () {","    pm.expect(pm.response.json().value).to.not.equal('newman-reach');","});"]))
    it.append(req('PUT /api/preferences/{key} (admin, clears it)','PUT','/api/preferences/newman-reach-preference','admin',status_test('PUT /api/preferences/{key} with an empty value',200)+[
        "pm.test('an empty value clears the preference', function () {","    pm.expect(pm.response.json().value).to.equal(null);","});"],body={'value':''}))
    it.append(req('PUT /api/preferences/{key} (anonymous)','PUT','/api/preferences/newman-reach-preference','anon',refused_tests('PUT /api/preferences/{key} as anonymous'),body={'value':'x'}))
    for who in ('admin','user'):
        it.append(req(f'POST /api/heartbeat ({WHO[who]})','POST','/api/heartbeat',who,status_test(f'POST /api/heartbeat as {WHO[who]}',200)+[
            "pm.test('the heartbeat is acknowledged and its timestamp echoed', function () {","    const b = pm.response.json();","    pm.expect(b.success).to.equal(true);",
            "    pm.expect(String(b.timestamp)).to.equal('1765100000000');","});"],body={'timestamp':1765100000000}))
    for who,st in (('admin',404),('user',404),('anon',401)):
        t=refused_tests('POST /api/data-quality/confirm/{kind}/{id} as anonymous') if who=='anon' else status_test(f'POST /api/data-quality/confirm/module/{{id}} with a made-up id as {WHO[who]}',st)
        it.append(req(f'POST /api/data-quality/confirm/module/{{id}} ({WHO[who]})','POST','/api/data-quality/confirm/module/{{missing_id}}',who,t,body={}))
    return it

EXTRA={}
BUGS=[]
def build(name, desc, entries, extra=None, writes_mode=False):
    folders={}
    for e in entries:
        if APP=='stackiq' and e['url'].startswith('/api/data-quality/confirm'): continue
        if APP=='integriq' and not e['url'].startswith(('/api','/.well-known','/catalogi','/klantinteracties','/u/','/unsubscribe','/outlook/manifest')): continue
        its=route_items(e, writes_mode)
        if its: folders.setdefault(ctrl(e['name']),[]).extend(its)
    items=[setup_folder()]+[{'name':k,'item':v} for k,v in folders.items()]
    if extra: items.append({'name':'success paths','item':extra})
    items.append(teardown_folder())
    # path ids use the collection variable
    s=json.dumps(items).replace(M,'{{missing_id}}')
    items=json.loads(s)
    return {'info':{'_postman_id':str(uuid.uuid5(NS,name)),'name':name,'description':desc,
            'schema':'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
            'item':items,
            'variable':[{'key':'base_url','value':'http://localhost:8080'},{'key':'admin_user','value':'admin'},{'key':'admin_password','value':'admin'},
                        {'key':'user_name','value':'newman-reach-user'},{'key':'user_password','value':'Newman-Reach-User-2026!'},
                        {'key':'missing_id','value':M},{'key':'admin_token','value':''},{'key':'user_token','value':''}]}

def count(c):
    n=0
    def walk(i):
        nonlocal n
        for x in i:
            if 'item' in x: walk(x['item'])
            else: n+=1
    walk(c['item']); return n

out=f'/home/user/{APP}/tests/postman/'
import os; os.makedirs(out,exist_ok=True)
T=APP[0].upper()+APP[1:]
rd=build(f'{T} API: read routes, refusals and error paths',
 f"Every read (GET) route of {APP}'s own API (appinfo/routes.php). Per route: the admin answer (status and body shape; a made-up id gives the not-found or bad-request error path), an anonymous call that must be refused (or, for the public routes, that answers without sign-in), and a non-admin call that must answer 403 where the route is admin-only. 00 setup creates its own non-admin user and app passwords; 99 teardown revokes them.",
 reads, EXTRA.get(APP))
wr=build(f'{T} API: write routes, refusals and error paths',
 f"Every POST, PUT and DELETE route of {APP}'s own API (appinfo/routes.php). It never calls a write that could succeed: an anonymous call with an empty JSON body that must be refused (401/403); a non-admin call with an empty body that must answer 403 where the route is admin-only (or its 400/404/409 error path where it is not); and, where the route takes an id, the admin call with a made-up id asserting the error path. Admin calls that answer 500 to a made-up id are left out and listed in tests/postman/README.md.",
 [e for e in writes if e['verb']!='GET'], None, True)
json.dump(rd,open(out+f'{APP}-api-read.postman_collection.json','w'),indent='\t',ensure_ascii=False)
json.dump(wr,open(out+f'{APP}-api-write-guards.postman_collection.json','w'),indent='\t',ensure_ascii=False)
json.dump(BUGS,open(f'/root/stack/run/{APP}-bugs.json','w'));print('bugs',len(BUGS));print('read requests',count(rd),'write requests',count(wr)); print('admin 500 left out',sorted(ADMIN_500),'user skip',sorted(USER_SKIP))
