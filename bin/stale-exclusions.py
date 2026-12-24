# Drop scenario-level `@e2e exclude` lines that gate-19 flags ("a RUNNING test cites it") where a test carries its own
# per-test `@e2e <spec>::<slug>` anchor (after the file's first test()). Header-only citations and requirement-level
# exclusions are listed/left alone. Usage: python3 bin/stale-exclusions.py <app checkout on feature/test-coverage>
# (cc-7, 23 Dec 2026; cc-1 allowed the "- @e2e exclude" list-item form). Check `git diff` only removes @e2e exclude lines and that uncovered stays equal.
import re,collections,sys,subprocess,importlib.util,os,glob
G='/opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py'
sp=importlib.util.spec_from_file_location('g',G); g=importlib.util.module_from_spec(sp); sp.loader.exec_module(g)
os.chdir(sys.argv[1])
out=subprocess.run(['python3',G,'.'],capture_output=True,text=True).stdout+subprocess.run(['python3',G,'.'],capture_output=True,text=True).stderr
keys=sorted(set(re.findall(r'WARN (\S+::\S+) .*cites it',out)))
files=[f for f in glob.glob('tests/e2e/**/*',recursive=True) if re.search(r'\.(spec|test)\.(ts|js|mjs)$',f)]
src={f:open(f).read().split('\n') for f in files}
ok=[];hdr=[]
for k in keys:
    s=k.split('::')[1]; good=False
    for f,L in src.items():
        ft=next((i for i,l in enumerate(L) if re.match(r'\s*test(\.\w+)?\(',l)),10**9)
        for i,l in enumerate(L):
            if s in l and re.search(r'@e2e',l) and i>ft: good=True
    (ok if good else hdr).append(k)
want=collections.defaultdict(set)
for k in ok: a,b=k.split('::'); want[a].add(b)
tot=0
for spn,ks in want.items():
    f=f'openspec/specs/{spn}/spec.md'; L=open(f).read().split('\n'); o=[]; cur=None; i=0; n=0
    while i<len(L):
        l=L[i]
        if re.match(r'#{2,4} ',l): cur=slug=g._slugify(l.split(':',1)[1].strip()) if l.startswith('#### Scenario:') else None
        if cur in ks and re.match(r'\s*(-\s*)?(<!--\s*)?@e2e exclude',l):
            n+=1; i+=1
            if i<len(L) and L[i]=='' and o and o[-1]=='': i+=1
            continue
        o.append(l); i+=1
    open(f,'w').write('\n'.join(o)); tot+=n
    if n!=len(ks): print('MISMATCH',spn,n,len(ks))
print('warn',len(keys),'removed',tot,'header-only',len(hdr))
for k in hdr: print('  HDR',k)
