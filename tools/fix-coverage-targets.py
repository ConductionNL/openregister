#!/usr/bin/env python3
"""Rewrite PHPUnit coverage attributes that PHPUnit 13 rejects.

Usage: fixcov.py <repo root> [--skip <file with paths>] [--write]
Prints one line per change; with --write rewrites the test files.
"""
import os
import re
import sys

ROOT = sys.argv[1]
WRITE = '--write' in sys.argv
SKIP = set()
if '--skip' in sys.argv:
    SKIP = {l.strip() for l in open(sys.argv[sys.argv.index('--skip') + 1]) if l.strip()}

PREFIX = 'OCA\\OpenRegister\\'
ATTR = re.compile(r'^(\s*)#\[(\\?PHPUnit\\Framework\\Attributes\\)?(CoversClass|UsesClass|CoversTrait|UsesTrait)\((\\?[A-Za-z_][\\A-Za-z0-9_]*)::class\)\]\s*$')
USE = re.compile(r'^use\s+([\\A-Za-z0-9_]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*;', re.M)
NS = re.compile(r'^namespace\s+([\\A-Za-z0-9_]+)\s*;', re.M)
KIND = re.compile(r'^\s*(?:(?:abstract|final|readonly)\s+)*(class|interface|trait|enum)\s+([A-Za-z0-9_]+)', re.M)
_kinds = {}


def kind_of(path, short):
    if path not in _kinds:
        found = {}
        for m in KIND.finditer(open(path, encoding='utf-8').read()):
            found.setdefault(m.group(2), m.group(1))
        _kinds[path] = found
    return _kinds[path].get(short)


def excluded(rel):
    return (rel.startswith('lib/Migration/') or rel.startswith('lib/Contract/')
            or rel.endswith('FieldTypes.php') or rel in ('lib/AppInfo/Application.php', 'lib/Db/FieldTypesFile.php'))


def resolve(name, uses, ns):
    if name.startswith('\\'):
        return name[1:]
    head, _, rest = name.partition('\\')
    if head in uses:
        return uses[head] + ('\\' + rest if rest else '')
    return (ns + '\\' + name) if ns else name


def verdict(fqcn):
    """drop, trait, or None (keep)."""
    if not fqcn.startswith(PREFIX) or fqcn.startswith(PREFIX + 'Tests\\'):
        return 'drop'  # test fakes, vendor and other classes outside lib/
    rel = 'lib/' + fqcn[len(PREFIX):].replace('\\', '/') + '.php'
    path = os.path.join(ROOT, rel)
    if not os.path.isfile(path):
        return None  # unknown layout: leave it alone
    if excluded(rel):
        return 'drop'
    kind = kind_of(path, fqcn.rsplit('\\', 1)[-1])
    if kind == 'interface':
        return 'drop'
    if kind == 'trait':
        return 'trait'
    return None


changed_files = 0
for base, _dirs, files in os.walk(os.path.join(ROOT, 'tests')):
    for fn in files:
        if not fn.endswith('.php'):
            continue
        path = os.path.join(base, fn)
        rel = os.path.relpath(path, ROOT)
        if rel in SKIP:
            continue
        text = open(path, encoding='utf-8').read()
        if 'CoversClass(' not in text and 'UsesClass(' not in text and 'Trait(' not in text:
            continue
        uses = {}
        for m in USE.finditer(text):
            uses[m.group(2) or m.group(1).rsplit('\\', 1)[-1]] = m.group(1).lstrip('\\')
        nsm = NS.search(text)
        ns = nsm.group(1) if nsm else ''
        out, seen, notes = [], set(), []
        for line in text.split('\n'):
            m = ATTR.match(line)
            if not m:
                out.append(line)
                continue
            indent, qual, attr, name = m.groups()
            qual = qual or ''
            plain = attr.replace('Trait', 'Class')
            fqcn = resolve(name, uses, ns)
            key = (plain, fqcn)
            if key in seen:
                notes.append(f'repeat {attr} {fqcn}')
                continue
            seen.add(key)
            v = verdict(fqcn)
            if attr.endswith('Trait'):
                out.append(line)
                continue
            if v == 'drop':
                notes.append(f'drop {attr} {fqcn}')
                continue
            if v == 'trait':
                new = 'CoversTrait' if attr == 'CoversClass' else 'UsesTrait'
                notes.append(f'{attr}->{new} {fqcn}')
                line = f'{indent}#[{qual}{new}({name}::class)]'
            out.append(line)
        if not notes:
            continue
        new_text = '\n'.join(out)
        body = new_text
        # imports: add the trait attributes used, remove the class attributes no longer used
        for attr in ('CoversTrait', 'UsesTrait'):
            imp = f'use PHPUnit\\Framework\\Attributes\\{attr};'
            if f'#[{attr}(' in body and imp not in body:
                anchor = re.search(r'^use PHPUnit\\Framework\\Attributes\\[A-Za-z]+;\n', body, re.M) or re.search(r'^use [^\n]+;\n', body, re.M)
                body = body[:anchor.start()] + imp + '\n' + body[anchor.start():]
        for attr in ('CoversClass', 'UsesClass'):
            imp = f'use PHPUnit\\Framework\\Attributes\\{attr};\n'
            if imp in body and f'#[{attr}(' not in body.replace(imp, ''):
                body = body.replace(imp, '')
        # imports of dropped targets that are now unused
        for alias, fq in list(uses.items()):
            imp_re = re.compile(r'^use\s+\\?' + re.escape(fq) + r'(?:\s+as\s+' + re.escape(alias) + r')?\s*;\n', re.M)
            mm = imp_re.search(body)
            if mm and not re.search(r'(?<![\\A-Za-z0-9_])' + re.escape(alias) + r'(?![A-Za-z0-9_])', body[:mm.start()] + body[mm.end():]):
                if any(n.endswith(' ' + fq) for n in notes if n.startswith(('drop', 'repeat'))):
                    body = body[:mm.start()] + body[mm.end():]
        changed_files += 1
        for n in notes:
            print(f'{rel}\t{n}')
        if WRITE:
            open(path, 'w', encoding='utf-8').write(body)
print(f'files {changed_files}', file=sys.stderr)
