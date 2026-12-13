# pinctl.py <collection> <report1.json> <report2.json>: rewrite the tests of the requests named in $TARGETS to pin the controller answer (status, keys, message, error) recorded in every report (cov-newman-d1, 13 Dec 2026). Use after giving the request a body with every required parameter (sigbody.py).
import json,sys,os
p=sys.argv[1]; raw=open(p).read(); c=json.loads(raw)
rec={}
for f in sys.argv[2:]:
    r=json.load(open(f))
    for e in r['run']['executions']:
        b=bytes(e['response'].get('stream',{}).get('data',[])).decode(errors='replace')
        try: j=json.loads(b)
        except Exception: j=None
        rec.setdefault(e['item']['name'],[]).append((e['response']['code'],j))
names=[l.strip() for l in open('os.environ.get("TARGETS","targets.txt")')]
def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it
n=0
for it in walk(c['item']):
    nm=it['name']
    if nm not in names: continue
    rs=rec[nm]; codes={x[0] for x in rs}
    assert len(codes)==1 and all(isinstance(x[1],dict) for x in rs), (nm,rs)
    code=rs[0][0]; j=rs[0][1]
    keys=sorted(set.intersection(*[set(x[1]) for x in rs]))
    msgs={x[1].get('message') for x in rs}
    lines=[f'// Recorded on NC34 + PG16 + OpenRegister main with a body that carries every required parameter,',
           f'// so the controller runs (an empty body is refused by the framework with a bare 400 first).',
           f'pm.test("{nm} answers {code}", function () {{', f'    pm.response.to.have.status({code});','});',
           'pm.test("the answer is the controller\'s JSON, with the recorded keys", function () {',
           '    const b = pm.response.json();', "    pm.expect(b).to.be.an('object');",
           f'    pm.expect(Object.keys(b)).to.include.members({json.dumps(keys)});']
    if len(msgs)==1 and list(msgs)[0]:
        lines.append(f'    pm.expect(b.message).to.eql({json.dumps(list(msgs)[0])});')
    if j.get('error') is not None and len({x[1].get('error') for x in rs})==1:
        lines.append(f'    pm.expect(b.error).to.eql({json.dumps(j["error"])});')
    if j.get('status') is not None:
        lines.append(f'    pm.expect(b.status).to.eql({json.dumps(j["status"])});')
    if 'recipients' in j:
        lines += ["    pm.expect(b.recipients).to.be.an('array');", "    b.recipients.forEach(function (r) { pm.expect(r.userId).to.be.a('string'); pm.expect(r).to.not.have.property('privateKey'); });"]
    lines.append('});')
    for e in it['event']:
        if e['listen']=='test': e['script']['exec']=lines
    n+=1
indent=2 if raw.startswith('{\n  "') else '\t'
open(p,'w').write(json.dumps(c,indent=indent,ensure_ascii=False)+('\n' if raw.endswith('\n') else ''))
print('pinned',n)
