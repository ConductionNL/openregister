import re,glob,collections,sys
W=6
occ=collections.defaultdict(list)
files=glob.glob('src/**/*.vue',recursive=True)
for f in files:
    t=open(f,encoding='utf8').read()
    for m in re.finditer(r'<(template|script|style)\b[^>]*>(.*?)</\1>\s*(?=<(?:template|script|style)\b|\Z)',t,re.S):
        lines=[l.strip() for l in m.group(2).split('\n')]
        lines=[(i,l) for i,l in enumerate(lines) if l and not l.startswith(('//','/*','*','<!--'))]
        for k in range(len(lines)-W+1):
            key='\n'.join(l for _,l in lines[k:k+W])
            occ[key].append((f,m.start()+k))
cnt=collections.Counter(); pairs=collections.Counter()
for key,v in occ.items():
    if len(v)>1:
        for f,_ in v[1:]: cnt[f]+=1
        pairs[tuple(sorted(set(f for f,_ in v)))[:3]]+=len(v)-1
print(sum(cnt.values()))
for f,c in cnt.most_common(25): print(c,f)
print()
for p,c in pairs.most_common(15): print(c,p)
