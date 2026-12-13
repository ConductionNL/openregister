# setbody.py <collection> <sigbody.tsv>: give each request named in column 1 of sigbody.py's output the JSON body of column 2 (cov-newman-d1, 13 Dec 2026). Then run the collection twice and pin the answers with pinctl.py.
import json,sys
p=sys.argv[1]; raw=open(p).read(); c=json.loads(raw)
want={}
for l in open(sys.argv[2]):
    f=l.rstrip('\n').split('\t')
    if len(f)>=2 and f[1].startswith('{'): want[f[0]]=f[1]
def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it
n=0
for it in walk(c['item']):
    if it['name'] in want:
        it['request']['body']={'mode':'raw','raw':want[it['name']]}; n+=1
indent=2 if raw.startswith('{\n  "') else '\t'
open(p,'w').write(json.dumps(c,indent=indent,ensure_ascii=False)+('\n' if raw.endswith('\n') else ''))
print('bodies set',n,'of',len(want))
