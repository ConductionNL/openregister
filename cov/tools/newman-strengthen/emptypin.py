# emptypin.py <collection> <report1> <report2>: after strengthen+splice, add an empty-body assert to
# Content-Type-only pins whose recorded body was empty in every run. Text edit, keeps formatting.
import json,sys,re
col,reps=sys.argv[1],sys.argv[2:]
def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it
empty={}
for rp in reps:
    for e in json.load(open(rp))['run']['executions']:
        n=e['item']['name']; b=bytes(e.get('response',{}).get('stream',{}).get('data',[]))
        empty[n]=empty.get(n,True) and len(b)==0
c=json.load(open(col))
flags=[]
for it in walk(c['item']):
    src='\n'.join(l for ev in it.get('event',[]) if ev.get('listen')=='test' for l in ev['script'].get('exec') or [])
    k=src.count("split(';')[0].trim().toLowerCase()).to.eql(\\\"text/html\\\")") + src.count("split(';')[0].trim().toLowerCase()).to.eql(\"text/html\")")
    flags += [empty.get(it['name'],False)]*k
txt=open(col).read()
pat=re.compile(r'(\n([ \t]*)"    pm\.expect\(\(pm\.response\.headers\.get\(\'Content-Type\'\) \|\| \'\'\)\.split\(\';\'\)\[0\]\.trim\(\)\.toLowerCase\(\)\)\.to\.eql\(\\"text/html\\"\);",)')
ms=list(pat.finditer(txt)); assert len(ms)==len(flags),(len(ms),len(flags))
out=[];last=0;n=0
for m,f in zip(ms,flags):
    out.append(txt[last:m.end()]); last=m.end()
    if f: out.append('\n'+m.group(2)+'"    pm.expect(pm.response.text(), \'an empty body, no page or trace\').to.eql(\'\');",'); n+=1
out.append(txt[last:]); open(col,'w').write(''.join(out)); print(col,n,'empty-body pins')
