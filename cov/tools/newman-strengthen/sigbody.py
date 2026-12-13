# sigbody.py <app_dir> <collection> <names_file> : print "name\tjson body" for each target, built from the controller method's required params
import json,re,sys,glob,os
app,coll,names=sys.argv[1:4]
routes=open(app+'/appinfo/routes.php').read()
R=[]
for m in re.finditer(r"'name'\s*=>\s*'(\w+)#(\w+)',\s*'url'\s*=>\s*'([^']+)',\s*'verb'\s*=>\s*'(\w+)'",routes): R.append(m.groups())
def ctlfile(ctl):
    n=ctl[0].upper()+ctl[1:]+'Controller.php'
    g=glob.glob(app+'/lib/**/'+n,recursive=True); return g[0] if g else None
M='newman-missing-0000'
for nm in [l.strip() for l in open(names) if l.strip()]:
    verb,url=nm.split(' ')[0],nm.split(' ')[1]
    hit=[r for r in R if r[2]==url and r[3]==verb]
    if not hit: print(nm+'\t?route'); continue
    ctl,meth,_,_=hit[0]; f=ctlfile(ctl)
    if not f: print(nm+'\t?ctl'); continue
    s=open(f).read(); m=re.search(r'public function '+meth+r'\s*\(([^)]*)\)',s)
    if not m: print(nm+'\t?meth'); continue
    body={}; pathp=set(re.findall(r'\{(\w+)\}',url))
    for p in [x.strip() for x in m.group(1).split(',') if x.strip()]:
        mm=re.match(r'(\??[\w\\|]+)\s+\$(\w+)(\s*=.*)?',p)
        if not mm: continue
        t,n,d=mm.groups()
        if d or n in pathp or t.startswith('?'): continue
        body[n]={'string':M,'int':1,'bool':False,'array':[],'float':1.0}.get(t,M)
    print(nm+'\t'+json.dumps(body)+'\t'+meth+'('+re.sub(r'\s+',' ',m.group(1)).strip()+')')
