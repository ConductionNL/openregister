import os,common,json,sys,requests,concurrent.futures as cf,time
B='http://localhost:8080'
def apppw(u,p):
    r=requests.get(B+'/ocs/v2.php/core/getapppassword?format=json',auth=(u,p),headers={'OCS-APIRequest':'true'})
    return r.json()['ocs']['data']['apppassword']
AT=apppw('admin','admin'); UT=apppw('newman-reach-user','Newman-Reach-User-2026!')
H={'OCS-APIRequest':'true','Accept':'application/json'}
def shape(r):
    ct=r.headers.get('Content-Type','')
    d={'status':r.status_code,'ct':ct.split(';')[0],'ms':int(r.elapsed.total_seconds()*1000)}
    if 'json' in ct:
        try:
            b=r.json()
            if isinstance(b,dict): d['kind']='object'; d['keys']=sorted(b.keys())[:12]
            elif isinstance(b,list): d['kind']='array'; d['len']=len(b)
            else: d['kind']=type(b).__name__
        except Exception: d['kind']='badjson'
    d['snip']=r.text[:160]
    return d
def call(route,who):
    url=B+'/index.php/apps/'+os.environ.get('APPID','pipelinq')+common.concrete(route['url'])
    auth={'admin':('admin',AT),'user':('newman-reach-user',UT),'anon':None}[who]
    kw={'headers':dict(H),'auth':auth,'timeout':60}
    if route['verb']!='GET':
        kw['headers']['Content-Type']='application/json'; kw['data']='{}'
    try:
        r=requests.request(route['verb'],url,**kw)
        return shape(r)
    except Exception as e: return {'status':-1,'err':str(e)}
only=sys.argv[1] if len(sys.argv)>1 else 'GET'
rs=[x for x in common.routes() if (x['verb']=='GET')==(only=='GET')]
res={}
def job(x):
    k=x['verb']+' '+x['url']
    return k,{w:call(x,w) for w in ('anon','user','admin')}
with cf.ThreadPoolExecutor(6) as ex:
    for k,v in ex.map(job,rs): res[k]=v
json.dump(res,open(f'/tmp/claude-0/sp/probe-'+os.environ.get('APPID','pipelinq')+f'-{only}.json','w'),indent=1)
import collections
print(collections.Counter((v['anon']['status'],v['user']['status'],v['admin']['status']) for v in res.values()).most_common(30))
