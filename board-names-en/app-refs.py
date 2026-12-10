#!/usr/bin/env python3
"""Rewrite old Dutch board names to their English names in an app repo (run from the app root).
Whole-word, compound board names only (e.g. VqInstellingen, DqZaakTaken), never single words.
Usage: python3 ~/q/board-names-en/app-refs.py   (then review git diff: runtime identifiers must not change)"""
import json, re, subprocess, os
m = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'BOARD-ALIASES.json')))
b = m['boards']
names = sorted([k for k in b if re.match(r'^[A-Z][a-z]?[A-Z]\w+', k)], key=len, reverse=True)
pat = re.compile(r'(?<![A-Za-z0-9_])(' + '|'.join(map(re.escape, names)) + r')(?![A-Za-z0-9_])')
tot = 0
for f in subprocess.run(['git', 'ls-files'], capture_output=True, text=True).stdout.split('\n'):
    if not f or f.startswith(('node_modules/', 'vendor/')):
        continue
    try:
        s = open(f, encoding='utf-8').read()
    except Exception:
        continue
    n, c = pat.subn(lambda mo: b[mo.group(1)], s)
    if c:
        open(f, 'w', encoding='utf-8').write(n); tot += c; print(c, f)
print('total', tot)
