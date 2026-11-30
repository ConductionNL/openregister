#!/usr/bin/env python3
"""Rename every board in a design-system checkout to its English name (screens-src/board-aliases.json).
Run from the repo root. Moves files with git mv, then rewrites references by rule:
  R1 <app>/<Old>            ids (any text file in scope)
  R2 Old.dc.html, Old.html, Old.webp, Old.json, <school>-Old   file names and school keys
  R3 "Old" as a JSON key or list item / board value       structural JSON only
  R4 compound names (two or more capitals, e.g. DqZaakTaken) as a whole word, outside i18n catalogues
Single-word names (Kop, Zoeken) are never rewritten as plain words: they are Dutch on the boards."""
import json, os, re, subprocess, sys, pathlib

m = json.load(open('screens-src/board-aliases.json'))['boards']
idx = json.load(open('preview/screens/screens.json'))
SCHOOLS = ['wilgenboom', 'vaartveld', 'esdoornveen', 'warmtepompacademie']
apps = sorted({b['id'].rsplit('/', 1)[0] for b in idx['boards'].values()} | {s['id'] for s in idx['sets']}, key=len, reverse=True)
compound = {o: n for o, n in m.items() if len(re.findall(r'[A-Z]', o)) >= 2}
alt = '|'.join(sorted(map(re.escape, m), key=len, reverse=True))
calt = '|'.join(sorted(map(re.escape, compound), key=len, reverse=True))
NB = r'(?<![A-Za-z0-9])'
NA = r'(?![A-Za-z0-9])'
r1 = re.compile(NB + '(' + '|'.join(map(re.escape, apps)) + ')/(' + alt + ')' + NA)
r2 = re.compile(NB + '(' + alt + r')(?=\.(?:dc\.html|html|webp|json)\b)')
r2s = re.compile(NB + '(' + '|'.join(SCHOOLS) + ')-(' + alt + ')' + NA)
r3k = re.compile(r'"(' + alt + r')"(\s*:)')
r3l = re.compile(r'([\[,]\s*)"(' + alt + r')"(?=\s*[,\]])')
r3v = re.compile(r'("(?:board|stateOf)"\s*:\s*)"(' + alt + r')"')
r3i = re.compile(r'(imports )(' + alt + ')' + NA)
r4 = re.compile(NB + '(' + calt + ')' + NA)
r5 = re.compile(r'(<dc-import name=")(' + alt + ')"')


def sub(s, structural, words):
    s = r1.sub(lambda x: x.group(1) + '/' + m[x.group(2)], s)
    s = r2s.sub(lambda x: x.group(1) + '-' + m[x.group(2)], s)
    s = r2.sub(lambda x: m[x.group(1)], s)
    s = r5.sub(lambda x: x.group(1) + m[x.group(2)] + '"', s)
    if structural:
        s = r3k.sub(lambda x: '"' + m[x.group(1)] + '"' + x.group(2), s)
        s = r3l.sub(lambda x: x.group(1) + '"' + m[x.group(2)] + '"', s)
        s = r3v.sub(lambda x: x.group(1) + '"' + m[x.group(2)] + '"', s)
        s = r3i.sub(lambda x: x.group(1) + m[x.group(2)], s)
    if words:
        s = r4.sub(lambda x: compound[x.group(1)], s)
    return s


def git(*a):
    subprocess.run(['git', *a], check=True)


# 1. move files
moves = []
for f in subprocess.run(['git', 'ls-files', 'screens-src', 'preview/screens'], capture_output=True, text=True).stdout.split('\n'):
    p = pathlib.PurePosixPath(f)
    name = p.name
    for ext in ('.dc.html', '.html', '.webp', '.json'):
        if name.endswith(ext):
            stem = name[:-len(ext)]
            school = None
            for sc in SCHOOLS:
                if stem.startswith(sc + '-'):
                    school, stem = sc, stem[len(sc) + 1:]
            if stem in m and (ext == '.dc.html' or str(p.parent).startswith(('preview/screens/boards', 'preview/screens/thumbs', 'preview/screens/i18n/en'))):
                new = (school + '-' if school else '') + m[stem] + ext
                moves.append((f, str(p.parent / new)))
            break
for a, b in moves:
    git('mv', a, b)
print('moved', len(moves))

# 2. rewrite references
STRUCT = {'preview/screens/screens.json', 'preview/screens/app-components.json', 'preview/screens/build-status.json',
          'preview/screens/i18n/en/index.json', 'scripts/screens/heights.json'}
SKIP = {'screens-src/board-aliases.json', 'preview/screens/board-aliases.json', 'preview/screens/aliases.js',
        'scripts/screens/aliases.py', 'scripts/screens/test_aliases.py', 'scripts/screens/compdiff/aliases.test.mjs'}
changed = 0
for f in subprocess.run(['git', 'ls-files'], capture_output=True, text=True).stdout.split('\n'):
    if not f or f in SKIP or f.startswith(('audit/', 'node_modules')):
        continue
    if not f.endswith(('.html', '.json', '.js', '.mjs', '.py', '.md', '.tsv', '.sh', '.jsx')):
        continue
    catalogue = f.startswith('preview/screens/i18n/') and f != 'preview/screens/i18n/en/index.json'
    if catalogue or f == 'screens-src/i18n/glossary.json':
        continue
    in_scope = f.startswith(('screens-src/', 'preview/screens/', 'scripts/screens/')) or f in (
        'preview/index.html', 'preview/i18n.nl.json', 'preview/openproject/index.html')
    if not in_scope:
        continue
    s = open(f, encoding='utf-8').read()
    structural = f in STRUCT or (f.startswith('screens-src/') and f.endswith('.json'))
    t = sub(s, structural, True)
    if t != s:
        open(f, 'w', encoding='utf-8').write(t)
        changed += 1
print('rewrote', changed, 'files')
