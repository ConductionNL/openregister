# Adds the @uses a strict-coverage-metadata run reports missing. Usage: phpunit -c phpunit.xml > log; awk "/risky tests:/{f=1} f" log > risky.txt; python3 adduses.py risky.txt <app-root>. Repeat until Risky: 0. Test namespace prefix is hard-coded to OCA\Dossiq\Tests; change it per app. (cov-unit-2, 7 Dec 2026)
import re,sys,collections,os
risky,root=sys.argv[1],sys.argv[2]
prefix=sys.argv[3] if len(sys.argv)>3 else ''
t=open(risky,errors='replace').read()
ents=re.split(r'\n\d+\) ',t)[1:]
need=collections.defaultdict(set)
for e in ents:
  if 'not listed as code to be covered or used' not in e: continue
  cls=e.split('\n')[0].split('::')[0]
  for l in e.split('\n')[2:]:
    m=re.match(r'- (\S+)',l)
    if m and 'anonymous' not in l: need[cls].add(m.group(1).split('::')[0])
done=skipped=0
for cls,miss in sorted(need.items()):
  rel=cls.replace('OCA\\Dossiq\\Tests\\','').replace('\\','/')+'.php'
  path=os.path.join(root,'tests',rel)
  if not rel.startswith(prefix): continue
  if not os.path.exists(path): print('NOFILE',cls); skipped+=1; continue
  s=open(path).read()
  short=cls.split('\\')[-1]
  m=re.search(r'^((?:#\[[^\n]*\]\n)*)((?:final |abstract )?class '+short+r'\b)',s,re.M)
  if not m: print('NOCLASS',path); skipped+=1; continue
  attr = bool(re.search(r'#\[(\\?PHPUnit\\Framework\\Attributes\\)?(CoversClass|UsesClass|CoversNothing|CoversFunction)\b',s))
  miss=sorted(miss)
  if attr:
    ins=''.join(f'#[\\PHPUnit\\Framework\\Attributes\\UsesClass(\\{c}::class)]\n' for c in miss)
    s=s[:m.start(2)]+ins+s[m.start(2):]
  else:
    before=s[:m.start(1)]
    dm=re.search(r'(/\*\*(?:(?!\*/).)*?)(\n\s*\*/\s*\n)$',before,re.S)
    if not dm: print('NODOC',path); skipped+=1; continue
    ins=''.join(f'\n * @uses \\{c}' for c in miss)
    s=before[:dm.end(1)]+ins+before[dm.end(1):]+s[m.start(1):]
  open(path,'w').write(s); done+=1
print('edited',done,'skipped',skipped)
