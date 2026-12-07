import json,re,os
APP='/home/user/'+os.environ.get('APPID','pipelinq')
MISSING_ID='00000000-0000-4000-8000-000000000000'
VARS={'id':'missing_id','token':'missing_token','channelToken':'missing_token','key':'missing_key','index':'missing_index'}
def var_for(p):
    if p.endswith('__num'): return 'missing_number'
    if p in VARS: return VARS[p]
    if p.endswith('Id') or p in ('uuid',): return 'missing_id'
    return 'missing_name'
VALUES={'missing_number':'999999999','missing_id':MISSING_ID,'missing_token':'NewmanMissingToken0000000000000','missing_key':'newman-missing-key','missing_index':'0','missing_name':'newman-missing'}
def routes():
    r=json.load(open('/tmp/claude-0/sp/routes-'+os.environ.get('APPID','pipelinq')+'.json'))
    for x in r:
        if not x['url'].startswith('/'): x['url']='/'+x['url']
        for p,rx in (x.get('req') or {}).items():
            if rx in ('\\d+','[0-9]+'): x['url']=x['url'].replace('{'+p+'}','{'+p+'__num}')
    if os.environ.get('APPID','pipelinq')=='pipelinq':
        return [x for x in r if x['url'].startswith(('/api/','/portal/api/')) and not x['url'].startswith('/api/v1/')]
    return [x for x in r if not x['url'].startswith('/api/v1/') and not x['name'].startswith(('dashboard#','page#')) and x['url']!='/']
def templ(url):  # postman url with vars
    return re.sub(r'\{(\w+)\}',lambda m:'{{'+var_for(m.group(1))+'}}',url)
def concrete(url):
    return re.sub(r'\{(\w+)\}',lambda m:VALUES[var_for(m.group(1))],url)
def method_attrs():
    """controller#method -> set of attribute names"""
    out={}
    d=APP+'/lib/Controller'
    for root,_,fs in os.walk(d):
        for f in fs:
            if not f.endswith('Controller.php'): continue
            src=open(os.path.join(root,f)).read()
            cname=f[:-len('Controller.php')]
            cname=cname[0].lower()+cname[1:]
            classattrs=set(re.findall(r'#\[(\w+)',src.split('class ',1)[0]))
            for m in re.finditer(r'((?:\s*#\[[^\]]*(?:\([^)]*\))?[^\]]*\]\s*)*)\s*public function (\w+)\s*\(',src):
                attrs=set(re.findall(r'#\[(\w+)',m.group(1)))
                # also docblock annotations
                start=max(0,m.start()-1500); pre=src[start:m.start()]
                pre=pre.split('}')[-1]
                attrs|=set(re.findall(r'#\[(\w+)',pre))
                for a in ('NoAdminRequired','PublicPage','NoCSRFRequired'):
                    if '@'+a in pre: attrs.add(a)
                out[cname+'#'+m.group(2)]=attrs|{'class:'+a for a in classattrs}
    return out
