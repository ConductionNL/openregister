#!/usr/bin/env python3
# Companion to app-refs.py: the UNPREFIXED compound boards (MijnZaken, FormulierVelden, ActieBewerken ...) app-refs.py leaves out.
# Whole-word, case-sensitive, l10n/ excluded. Dry run prints counts; pass any argument to write. Review git diff after.
import json, re, subprocess, sys, collections
b = json.load(open(__import__('os').path.join(__import__('os').path.dirname(__import__('os').path.abspath(__file__)),'..','BOARD-ALIASES.json')))['boards']
names = sorted([k for k in b if re.match(r'^[A-Z][a-z]+[A-Z]\w*', k) and not re.match(r'^[A-Z][a-z]?[A-Z]\w+', k)], key=len, reverse=True)
pat = re.compile(r'(?<![A-Za-z0-9_\-./])(' + '|'.join(map(re.escape, names)) + r')(?![A-Za-z0-9_\-])')
write = len(sys.argv) > 1
per = collections.Counter(); hits = collections.Counter()
for f in subprocess.run(['git','ls-files'],capture_output=True,text=True).stdout.split('\n'):
    if not f or f.startswith(('node_modules/','vendor/','l10n/')): continue
    try: s = open(f,encoding='utf-8').read()
    except Exception: continue
    for mo in pat.finditer(s): per[f.split('/')[0]]+=1; hits[mo.group(1)]+=1
    if write:
        n,c = pat.subn(lambda mo: b[mo.group(1)], s)
        if c: open(f,'w',encoding='utf-8').write(n)
print(per); print(hits.most_common(80))
