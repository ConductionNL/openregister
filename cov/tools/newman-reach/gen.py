import common,json,re,sys,uuid,collections,os
APPID=os.environ.get('APPID','pipelinq')
BV,UV,PV=os.environ.get('VARS','baseUrl,username,password').split(',')
OUTDIR=os.environ.get('OUTDIR','tests/newman')
Title=APPID[0].upper()+APPID[1:]
SKIP_ADMIN_P={ # admin writes with side effects on a shared instance (settings, imports, runs, exports, secrets)
 'settings#create','settings#update','settings#reimport','setup#saveConfig','contactSyncSettings#run','emailSync#trigger',
 'prospectSettings#update','bookingLink#revoke','reporting#updateSla','posCustomerSettings#update','cashShift#open',
 'forecastSettings#update','fullExport#start','weeklyReview#generate','brpAdmin#save','brpAdmin#rotateWebhookSecret',
 'store#saveSettings','contactSyncSettings#update','cti#updateConfig','messagingAdmin#saveServiceAccount',
 'mailIntakeAdmin#saveAccounts','backgroundServiceAccount#save','portalAdmin#saveConfig','portalAdmin#saveServiceAccount',
 'emailSync#saveSettings','store#publish','kccWerkplek#setAvailabilityAction','ticketAssign#assignOldest','settings#updateUserSettings'}
SKIP_USER_P={'bookingLink#revoke','emailSync#trigger','settings#updateUserSettings','ticketAssign#assignOldest','kccWerkplek#setAvailabilityAction'}
SKIP_ADMIN_L={'settings#load','settings#create','settings#update','settings#reimport','setup#saveConfig'}
SKIP_ADMIN=SKIP_ADMIN_P if APPID=='pipelinq' else SKIP_ADMIN_L|set(filter(None,os.environ.get('SKIP_ADMIN','').split(',')))
SKIP_USER=SKIP_USER_P if APPID=='pipelinq' else set(filter(None,os.environ.get('SKIP_USER','').split(',')))
attrs=common.method_attrs()
def snake2camel(n):
    c,m=n.split('#'); return re.sub(r'_(\w)',lambda x:x.group(1).upper(),c)+'#'+m
def A(r): return attrs.get(r['name']) or attrs.get(snake2camel(r['name'])) or set()
probe={}
for f in ('GET','W'):
    probe.update(json.load(open(f'/tmp/claude-0/sp/probe-'+('' if APPID=='pipelinq' else APPID+'-')+f+'.json')))
probe2={}
for f in ('GET','W'):
    try: probe2.update(json.load(open(f'/tmp/claude-0/sp/probe2-'+('' if APPID=='pipelinq' else APPID+'-')+f+'.json')))
    except FileNotFoundError: pass
def pmurl(path):
    raw='{{'+BV+'}}/index.php/apps/'+APPID+common.templ(path)
    segs=['index.php','apps',APPID]+[s for s in common.templ(path).split('/') if s]
    return {'raw':raw,'host':['{{'+BV+'}}'],'path':segs}
AUTH={'admin':{'type':'basic','basic':[{'key':'username','value':'{{'+UV+'}}','type':'string'},{'key':'password','value':'{{admin_token}}','type':'string'}]},
      'user':{'type':'basic','basic':[{'key':'username','value':'{{reach_user}}','type':'string'},{'key':'password','value':'{{user_token}}','type':'string'}]},
      'anon':{'type':'noauth'}}
WHO={'admin':'admin','user':'a non-admin user','anon':'anonymous'}
def js(s): return json.dumps(s)
def tests(r,who,obs,alt,throttled=False):
    st=obs['status']; sts=sorted({st}|({alt['status']} if alt else set())|({429} if throttled else set()))
    L=[]; label=f"{r['verb']} {r['url']} as {WHO[who]}"
    if who=='anon' and set(sts)<= {401,403,429} and st!=429:
        L+= [f"pm.test({js(label+' is refused (401/403)')}, function () {{","    pm.expect(pm.response.code).to.be.oneOf("+js(sts if throttled else [401,403])+");","});",
             "pm.test('the refusal returns no data', function () {",
             "    let b = null; try { b = pm.response.json(); } catch (e) { return; }",
             "    pm.expect(Array.isArray(b)).to.equal(false);",
             "    if (b && typeof b === 'object') { pm.expect(b).to.not.have.property('results'); }",
             "});"]
        return L
    if len(sts)==1: L+=[f"pm.test({js(label+' answers '+str(st))}, function () {{",f"    pm.response.to.have.status({st});","});"]
    else: L+=[f"pm.test({js(label+' answers one of '+', '.join(map(str,sts)))}, function () {{",f"    pm.expect(pm.response.code).to.be.oneOf({js(sts)});","});"]
    if who=='user' and st==403:
        L+=["pm.test('the refusal returns no data', function () {","    let b = null; try { b = pm.response.json(); } catch (e) { return; }","    pm.expect(Array.isArray(b)).to.equal(false);","    if (b && typeof b === 'object') { pm.expect(b).to.not.have.property('results'); }","});"]
        return L
    same_shape = alt is None or (alt.get('kind')==obs.get('kind') and alt.get('ct')==obs.get('ct'))
    if obs.get('ct')=='application/json' and same_shape and len(sts)==1:
        k=obs.get('kind')
        if k=='object':
            keys=obs.get('keys',[])
            if alt: keys=[x for x in keys if x in alt.get('keys',[])]
            L+=["pm.test('body is a JSON object with its fields', function () {","    const b = pm.response.json();","    pm.expect(b).to.be.an('object');","    pm.expect(Array.isArray(b)).to.equal(false);"]
            L+=[f"    pm.expect(b).to.have.property({js(x)});" for x in keys[:8]]+["});"]
        elif k=='array':
            L+=["pm.test('body is a JSON array', function () {","    pm.expect(pm.response.json()).to.be.an('array');","});"]
    elif obs.get('ct')=='text/html' and st>=400:
        L+=["pm.test('the refusal is not a JSON data answer', function () {","    pm.expect(pm.response.headers.get('Content-Type') || '').to.not.include('application/json');","});"]
    return L
def item(r,who,obs,alt,throttled=False):
    req={'method':r['verb'],'header':[{'key':'OCS-APIRequest','value':'true'},{'key':'Accept','value':'application/json'}],'url':pmurl(r['url']),'auth':AUTH[who]}
    if r['verb']!='GET':
        req['header'].append({'key':'Content-Type','value':'application/json'}); req['body']={'mode':'raw','raw':'{}'}
    return {'name':f"{r['verb']} {r['url']} ({ {'admin':'admin','user':'non-admin','anon':'anonymous'}[who]})",'protocolProfileBehavior':{'disableCookies':True},
            'request':req,'event':[{'listen':'test','script':{'type':'text/javascript','exec':tests(r,who,obs,alt,throttled)}}]}
def setup_items(kind):
    def ocs(name,method,path,auth,body,exec_):
        it={'name':name,'protocolProfileBehavior':{'disableCookies':True},'event':[{'listen':'test','script':{'type':'text/javascript','exec':exec_}}],
            'request':{'method':method,'header':[{'key':'OCS-APIRequest','value':'true'},{'key':'Accept','value':'application/json'}],
                       'url':{'raw':'{{'+BV+'}}'+path+'?format=json','host':['{{'+BV+'}}'],'path':[s for s in path.split('/') if s],'query':[{'key':'format','value':'json'}]},'auth':auth}}
        if body is not None:
            it['request']['header'].append({'key':'Content-Type','value':'application/json'}); it['request']['body']={'mode':'raw','raw':body}
        return it
    basic=lambda u,p:{'type':'basic','basic':[{'key':'username','value':u,'type':'string'},{'key':'password','value':p,'type':'string'}]}
    s=[ocs('create the non-admin test user','POST','/ocs/v2.php/cloud/users',basic('{{'+UV+'}}','{{'+PV+'}}'),'{"userid": "{{reach_user}}", "password": "{{reach_password}}"}',
        ["pm.test('the non-admin user exists (created now or by an earlier run)', function () {","    pm.expect(pm.response.code).to.be.oneOf([200, 400]);","    pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);","});"]),
       ocs('app password for the admin','GET','/ocs/v2.php/core/getapppassword',basic('{{'+UV+'}}','{{'+PV+'}}'),None,
        ["pm.test('an app password is issued for the admin', function () {","    pm.response.to.have.status(200);","    const pw = pm.response.json().ocs.data.apppassword;","    pm.expect(pw).to.be.a('string').and.not.empty;","    pm.collectionVariables.set('admin_token', pw);","});"]),
       ocs('app password for the non-admin user','GET','/ocs/v2.php/core/getapppassword',basic('{{reach_user}}','{{reach_password}}'),None,
        ["pm.test('an app password is issued for the non-admin user', function () {","    pm.response.to.have.status(200);","    const pw = pm.response.json().ocs.data.apppassword;","    pm.expect(pw).to.be.a('string').and.not.empty;","    pm.collectionVariables.set('user_token', pw);","});"]),
       ocs('the non-admin user is really not an admin','GET','/ocs/v2.php/cloud/user',basic('{{reach_user}}','{{user_token}}'),None,
        ["pm.test('the non-admin identity is who the refusals are tested with', function () {","    pm.response.to.have.status(200);","    pm.expect(pm.response.json().ocs.data.id).to.equal(pm.collectionVariables.get('reach_user') || pm.variables.get('reach_user'));","});"]),
    ]
    t=[ocs('revoke the app password of the admin','DELETE','/ocs/v2.php/core/apppassword',basic('{{'+UV+'}}','{{admin_token}}'),None,["pm.test('the app password is revoked', function () {","    pm.response.to.have.status(200);","});"]),
       ocs('revoke the app password of the non-admin user','DELETE','/ocs/v2.php/core/apppassword',basic('{{reach_user}}','{{user_token}}'),None,["pm.test('the app password is revoked', function () {","    pm.response.to.have.status(200);","});"])]
    return s,t
FIVE=set()
def build(kind):
    rs=[x for x in common.routes() if (x['verb']=='GET')==(kind=='read')]
    folders=collections.OrderedDict(); stats=collections.Counter()
    for r in rs:
        k=r['verb']+' '+r['url']; p=probe[k]; p2=probe2.get(k,{})
        a=A(r); throttled=bool(a & {'BruteForceProtection','AnonRateLimit','UserRateLimit'})
        ctrl=r['name'].split('#')[0]
        its=[]
        for who in ('anon','user','admin'):
            if throttled and who!='anon': stats['throttled_skip']+=1; continue
            if who=='admin' and r['name'] in SKIP_ADMIN: stats['skip_admin']+=1; continue
            if who=='user' and r['name'] in SKIP_USER: continue
            obs=p[who]
            if obs['status']>=500 and obs['status']!=503 or obs['status']<0: stats['skip5xx']+=1; FIVE.add(k); continue
            its.append(item(r,who,obs,p2.get(who),throttled))
        if its: folders.setdefault(ctrl,[]).extend(its); stats['routes']+=1
    s,t=setup_items(kind)
    title={'read':'read (GET) routes','write':'write (POST, PUT, PATCH, DELETE) routes'}[kind]
    col={'info':{'_postman_id':str(uuid.uuid5(uuid.NAMESPACE_URL,APPID+'-api-reach-'+kind)),'name':f'{Title} API reach: {title}, refusals and error paths',
          'description':f"Every {title.split(' (')[0]} route of "+APPID+"'s own API (appinfo/routes.php, the /api/v1 aliases excluded). Per route: an anonymous call that must be refused (or, for the public and portal routes, its anonymous answer), a non-admin call (refused where the route is admin-only), and the admin call (status and body shape; a made-up id gives the not-found error path, an empty body the missing-fields refusal). Brute-force and rate-limited routes get one anonymous call only. 00 setup creates its own non-admin user and app passwords; 99 teardown revokes them. Needs no demo data. Admin calls left out, with why: "+OUTDIR+"/README.md.",
          'schema':'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
         'variable':[{'key':k,'value':v} for k,v in [(BV,'http://localhost:8080'),(UV,'admin'),(PV,'admin'),('reach_user','newman-reach-user'),('reach_password','Newman-Reach-User-2026!'),('admin_token',''),('user_token','')]+[(k,v) for k,v in common.VALUES.items()]],
         'item':[{'name':'00 setup','item':s}]+[{'name':k,'item':v} for k,v in folders.items()]+[{'name':'99 teardown','item':t}]}
    out=f'/home/user/{APPID}/{OUTDIR}/{APPID}-api-reach-{kind}.postman_collection.json'
    json.dump(col,open(out,'w'),indent='\t',ensure_ascii=False); open(out,'a').write('\n')
    print(kind,dict(stats),sum(len(v) for v in folders.values()),'requests')
build('read'); build('write')
json.dump(sorted(FIVE),open('/tmp/claude-0/sp/five-'+APPID+'.json','w'))
