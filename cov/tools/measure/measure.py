import json,re,os,sys,glob,subprocess,collections
ROOT=os.environ.get('COV_MEASURE_ROOT') or os.path.expanduser('~/sig-lanes/cov-measure'); L=ROOT+'/dotgithub/hydra-gates/scripts/lib'
BR={a:'main' for a in ['openregister','thematiq','launchpad','opencatalogi','integriq','filinq','stackiq','larpinq','dossiq','pipelinq','shillinq','learniq','portaliq','decidiq','buildiq','keepiq','hermiq','humaniq','versioniq','planninq']}
APPS=sorted(['openregister','thematiq','launchpad','opencatalogi','integriq','filinq','stackiq','larpinq','dossiq','pipelinq','shillinq','learniq','portaliq','decidiq','buildiq','keepiq','hermiq','humaniq','versioniq','planninq'])
APIRX=re.compile(r'/api(/|$)')
def appid(d):
    s=open(d+'/appinfo/info.xml').read(); return re.search(r'<id>([^<]+)</id>',s).group(1).strip()
def phpunit(d):
    r={}
    bl=d+'/.coverage-baseline'
    r['coverage_baseline_line_pct']=float(open(bl).read().strip().split()[0]) if os.path.exists(bl) else None
    lib=[f for f in glob.glob(d+'/lib/**/*.php',recursive=True)]
    tests=[f for f in glob.glob(d+'/tests/**/*.php',recursive=True) if '/vendor/' not in f]
    tcl=[f for f in tests if f.endswith('Test.php')]
    idents=set()
    for f in tests:
        try: idents.update(re.findall(r'[A-Za-z_][A-Za-z0-9_]*',open(f,errors='ignore').read()))
        except Exception: pass
    tnames={os.path.basename(f)[:-4] for f in tcl}
    unref=[f for f in lib if os.path.basename(f)[:-4] not in idents]
    nodd=[f for f in lib if os.path.basename(f)[:-4]+'Test' not in tnames]
    loc=0
    for f in lib:
        loc+=sum(1 for l in open(f,errors='ignore') if l.strip())
    tops=collections.Counter(os.path.relpath(f,d+'/lib').split('/')[0] for f in unref)
    r.update(lib_php_files=len(lib),test_classes=len(tcl),lib_unreferenced_by_any_test=len(unref),lib_without_dedicated_XTest=len(nodd),
      unreferenced_top_dirs=[[k,v] for k,v in tops.most_common(5)],lib_loc=loc)
    b=r['coverage_baseline_line_pct']; r['est_uncovered_loc']=round(loc*(100-b)/100) if b is not None else None
    return r
def attr_routes(d):
    out=[]
    for f in glob.glob(d+'/lib/**/*.php',recursive=True):
        s=open(f,errors='ignore').read()
        m=re.search(r'namespace\s+[^;]+;',s)
        cn=os.path.basename(f)[:-4]
        for mm in re.finditer(r"#\[(?:ApiRoute|FrontpageRoute)\(\s*verb:\s*'(\w+)'\s*,\s*url:\s*'([^']+)'",s):
            ctl=re.sub(r'Controller$','',cn); ctl=ctl[0].lower()+ctl[1:]
            out.append({'name':ctl+'#x','url':mm.group(2),'verb':mm.group(1),'req':{}})
    return out
def items(c):
    for i in c.get('item',[]):
        if 'item' in i: yield from items(i)
        elif 'request' in i: yield i
def urlof(req):
    u=req.get('url')
    if isinstance(u,dict): u=u.get('raw') or '/'+'/'.join(u.get('path',[]))
    return u or ''
# Route files are committed on the state branch (cov/routes/<app>.routes.json) so they cannot be lost again
# (the 10 Dec ones lived in an untracked out/ folder). Missing, or REGEN_ROUTES=1 / --regen-routes: regenerate
# from the clone (routes2.php for appinfo/routes.php, plus #[ApiRoute]/#[FrontpageRoute] attribute routes),
# deduplicated on (verb, url with /api/v1 folded into /api), first declaration wins (router order) and keeps its declared url.
ROUTES_DIR=os.environ.get('COV_ROUTES_DIR') or os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)),'..','..','routes'))
REGEN='--regen-routes' in sys.argv or os.environ.get('REGEN_ROUTES')=='1'
def gen_routes(d):
    raw=[]
    if os.path.exists(d+'/appinfo/routes.php'):
        p=subprocess.run(['php',os.path.join(os.path.dirname(os.path.abspath(__file__)),'routes2.php'),d],capture_output=True,text=True,
            env=dict(os.environ,OR_DIR=os.environ.get('OR_DIR',ROOT+'/openregister')))
        if p.returncode!=0: raise SystemExit('routes2.php failed for %s: %s'%(d,p.stderr[-500:]))
        raw=json.loads(p.stdout)
    raw+=attr_routes(d)
    routes=[]; seen=set()
    for x in raw:
        u=re.sub(r'/api/v1(/|$)',r'/api\1',x['url']).rstrip('/') or '/'
        if (x['verb'].upper(),u) in seen: continue
        # keep the declared url: a route declared only as /api/v1/X is not served as /api/X, so folding it
        # would make a request to /api/v1/X miss it (or hit a catch-all instead)
        seen.add((x['verb'].upper(),u)); x['url']=x['url'].rstrip('/') or '/'; routes.append(x)
    return routes
def load_routes(d,app):
    rj=os.path.join(ROUTES_DIR,'%s.routes.json'%app)
    if os.path.exists(rj) and not REGEN: return json.load(open(rj))
    routes=gen_routes(d); os.makedirs(ROUTES_DIR,exist_ok=True)
    json.dump(routes,open(rj,'w'),indent=0,sort_keys=True); open(rj,'a').write('\n')
    return routes
def newman(d,id_,app):
    routes=load_routes(d,app)
    def rx(r):
        req=r.get('req') or {}
        if isinstance(req,list): req={}
        def rep(m):
            n=m.group(1); return '(?P<%s>%s)'%(n,req.get(n,'[^/]+'))
        # literal parts are escaped: a route such as /api/odata/$metadata must not read '$' as the end of the path
        u=r['url'].rstrip('/') or '/'
        try: return re.compile('^'+''.join(rep(m) if m.group(1) else re.escape(m.group(2)) for m in re.finditer(r'\{(\w+)\}|([^{]+|\{)',u))+'/?$')
        except re.error: return re.compile('^'+re.sub(r'\{(\w+)\}','[^/]+',re.escape(r['url']).replace('\\{','{').replace('\\}','}'))+'$')
    for r in routes: r['_rx']=rx(r)
    k=lambda r:r['name']+' '+r['verb']+' '+r['url']
    hit_any=set(); hit_ci=set()
    cp=None
    try:
        rep=json.loads(subprocess.run([sys.executable,L+'/check_newman_reach.py',d,'--mode','report'],capture_output=True,text=True).stdout)
    except Exception: rep={'collections':[],'totals':{},'newman_enabled':None,'collection_path':None}
    cpath=rep.get('collection_path') or 'tests/integration'
    reqs=collections.Counter(); ncoll=0; nci=0; nreq_ci=0; scaffold=0
    for f in glob.glob(d+'/**/*.postman_collection.json',recursive=True):
        if '/node_modules/' in f or '/vendor/' in f: continue
        try: c=json.load(open(f))
        except Exception: continue
        ncoll+=1
        desc=c.get('info',{}).get('description','') or ''
        if isinstance(desc,dict): desc=desc.get('content','')
        ci=os.path.relpath(f,d).startswith(cpath) and '@newman exclude' not in desc and bool(rep.get('newman_enabled'))
        # collections CI runs: enabled + under configured path + not excluded
        ci_run=ci
        its=list(items(c)); 
        if ci_run: nci+=1; nreq_ci+=len(its)
        if its and all('status.php' in urlof(i['request']) for i in its): scaffold+=1
        cvars={v.get('key'):str(v.get('value','')) for v in c.get('variable',[]) if isinstance(v,dict)}
        for it in its:
            req=it['request']; verb=(req.get('method') or 'GET').upper(); u=urlof(req); reqs['total']+=1
            u=re.sub(r'^\{\{[^}]+\}\}','',u); u=re.sub(r'^https?://[^/]+','',u); u=u.split('?')[0].split('#')[0].replace('/index.php','',1)
            u=re.sub(r'^/ocs/v[12]\.php(?=/apps/)','',u)  # an #[ApiRoute] is served under /ocs/v2.php/apps/<id>/...
            m=re.match(r'^/apps/'+re.escape(id_)+r'(/.*)?$',u)
            if not m:
                if re.match(r'^/apps/openregister',u): reqs['to_openregister']+=1
                elif re.match(r'^/apps/[^/]+',u): reqs['to_other_app']+=1
                else: reqs['non_app (status.php, ocs, dav, other)']+=1
                continue
            reqs['to_own_app']+=1
            p=m.group(1) or '/'
            p=re.sub(r':(\w+)','x1',p)
            # a request to /api/v1/X matches a route declared as /api/v1/X, or the /api/X route it is an alias of
            # a {{var}} with a declared value is that value (the reach collections' made-up uuid must not
            # count for a \d+ route the router never sends it to); one filled at run time (empty value,
            # set by a setup step) may be any id, so try a word and a number
            variants=[[re.sub(r'\{\{([^}]+)\}\}',lambda m:cvars.get(m.group(1)) or f,pp) for f in ('x1','1')] for pp in dict.fromkeys([p,re.sub(r'/api/v1(/|$)',r'/api\1',p)])]
            # the raw path first (a route declared under /api/v1), then its alias; within one, routes in router order
            found=next((r for cands in variants for r in routes if r['verb'].upper()==verb and any(r['_rx'].match(q.rstrip('/') or '/') for q in cands)),None)
            if not found: reqs['own_app_unmatched_route']+=1; continue
            hit_any.add(k(found))
            if ci_run: hit_ci.add(k(found))
    api=[r for r in routes if APIRX.search(r['url'])]
    miss=collections.Counter(r['name'].split('#')[0] for r in api if k(r) not in hit_ci)
    return {'routes_total':len(routes),'routes_api':len(api),'api_routes_hit_any_collection':len([r for r in api if k(r) in hit_any]),
      'api_routes_hit_ci_run_collection':len([r for r in api if k(r) in hit_ci]),'all_routes_hit_any':len([r for r in routes if k(r) in hit_any]),
      'requests':dict(reqs),'newman_enabled':rep.get('newman_enabled'),'collection_path':cpath,'collections':ncoll,'collections_run_in_ci':nci,
      'requests_in_ci_run_collections':nreq_ci,'scaffold_only_collections':scaffold,'top_uncovered_api_controllers':[[a,b] for a,b in miss.most_common(6)],
      '_miss_all':[[a,b] for a,b in miss.most_common()],'_miss_routes':sorted(r['verb']+' '+r['url']+' '+r['name'] for r in api if k(r) not in hit_ci)}
def playwright(d,app):
    p=subprocess.run([sys.executable,L+'/check_e2e_coverage.py',d,'--mode','report'],capture_output=True,text=True)
    j=json.loads(p.stdout); t=j['totals']
    specs=collections.Counter(u['spec'] for u in j['uncovered'])
    thin=collections.Counter(u['spec'] for u in j['covered_thinly'])
    return {'scenarios':t['scenarios'],'covered':t['covered'],'excluded':t['excluded'],'uncovered':t['uncovered'],'covered_thinly':t['covered_thinly'],
      'pct_of_all':round(100*t['covered']/t['scenarios'],1) if t['scenarios'] else 0,'pct_of_non_excluded_tool':j['coverage_pct'],'pct_strong_tool':j['coverage_pct_strong'],
      'spec_files':len(glob.glob(d+'/openspec/specs/*/spec.md')),'top_uncovered_specs':[[a,b] for a,b in specs.most_common(5)],
      '_uncov_specs':[[a,b] for a,b in specs.most_common()],'_thin_specs':[[a,b] for a,b in thin.most_common()]}
if __name__=='__main__':
    res=[]
    os.makedirs(ROOT+'/out',exist_ok=True)
    for a in ([x for x in sys.argv[1:] if not x.startswith('--')] or APPS):
        d=ROOT+'/'+a; id_=appid(d)
        sha=subprocess.run(['git','-C',d,'rev-parse','--short','HEAD'],capture_output=True,text=True).stdout.strip()
        res.append({'app':a,'id':id_,'phpunit':phpunit(d),'newman':newman(d,id_,a),'playwright':playwright(d,a),'branch':BR.get(a,'main'),'sha':sha})
        print(a,res[-1]['phpunit']['lib_php_files'],res[-1]['newman']['routes_api'],res[-1]['newman']['api_routes_hit_ci_run_collection'],res[-1]['playwright']['covered'],flush=True)
    json.dump(res,open(ROOT+'/out/measure.json','w'),indent=1)
