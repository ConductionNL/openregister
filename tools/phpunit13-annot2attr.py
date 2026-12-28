#!/usr/bin/env python3
"""Move PHPUnit docblock tags of a test class or method into attributes.

Only docblocks that carry a behavioural tag (test, dataProvider, testWith,
depends, group, runInSeparateProcess, preserveGlobalState) are converted, and
then every PHPUnit tag in that docblock moves, because PHPUnit 10 stops reading
an element's annotations once it has any attribute.

Usage: annot2attr.py FILE...   (rewrites in place, prints what it did)
"""
import re
import sys

BEHAVIOUR = {'test', 'dataProvider', 'testWith', 'depends', 'group', 'runInSeparateProcess', 'runTestsInSeparateProcesses', 'preserveGlobalState'}
ALL = BEHAVIOUR | {'covers', 'coversDefaultClass', 'coversNothing', 'uses'}
TAG = re.compile(r'^(\s*)\*\s*@(' + '|'.join(sorted(ALL, key=len, reverse=True)) + r')\b[ \t]*(.*)$')
DECL = re.compile(r'^(\s*)(?:#\[.*\]\s*$|(?:(?:final|abstract|readonly|public|protected|private|static)\s+)*(class|function)\s+(\w+))')


def short(fqcn):
    return fqcn.lstrip('\\')


def convert(path):
    lines = open(path, encoding='utf-8').read().split('\n')
    imports = set()
    out = []
    i = 0
    changed = []
    while i < len(lines):
        line = lines[i]
        if line.strip() != '/**':
            out.append(line)
            i += 1
            continue
        j = i
        while j < len(lines) and not lines[j].strip().endswith('*/'):
            j += 1
        block = lines[i:j + 1]
        # The declaration the docblock belongs to.
        k = j + 1
        while k < len(lines) and lines[k].strip().startswith('#['):
            k += 1
        decl = DECL.match(lines[k]) if k < len(lines) else None
        tags = [(n, TAG.match(b)) for n, b in enumerate(block)]
        tags = [(n, m) for n, m in tags if m]
        trigger = ALL if COVERAGE_MODE else BEHAVIOUR
        if not decl or not decl.group(2) or not any(m.group(2) in trigger for _, m in tags) \
                or (COVERAGE_MODE and decl.group(2) != 'class'):
            out.extend(block)
            i = j + 1
            continue
        indent = decl.group(1)
        default = next((short(m.group(3).split()[0]) for _, m in tags if m.group(2) == 'coversDefaultClass'), None)
        attrs = []
        drop = set()
        for n, m in tags:
            name, arg = m.group(2), m.group(3).strip()
            first = arg.split()[0] if arg else ''
            rest = arg[len(first):].strip()
            drop.add(n)
            if name == 'group':
                attrs.append(("Group", f"#[Group('{first}')]"))
                if rest:
                    block[n] = f"{m.group(1)}* {rest}"
                    drop.discard(n)
            elif name == 'runTestsInSeparateProcesses':
                attrs.append(("RunTestsInSeparateProcesses", "#[RunTestsInSeparateProcesses]"))
            elif name == 'runInSeparateProcess':
                attrs.append(("RunInSeparateProcess", "#[RunInSeparateProcess]"))
            elif name == 'preserveGlobalState':
                attrs.append(("PreserveGlobalState", f"#[PreserveGlobalState({'false' if first == 'disabled' else 'true'})]"))
            elif name == 'dataProvider':
                attrs.append(("DataProvider", f"#[DataProvider('{first}')]"))
            elif name == 'depends':
                attrs.append(("Depends", f"#[Depends('{first}')]"))
            elif name == 'test':
                attrs.append(("Test", "#[Test]"))
            elif name == 'coversNothing':
                attrs.append(("CoversNothing", "#[CoversNothing]"))
            elif name == 'coversDefaultClass':
                pass
            elif name in ('covers', 'uses'):
                target = first
                if target.startswith('::'):
                    target = default
                elif '::' in target:
                    target = target.split('::')[0]
                if not target:
                    raise SystemExit(f'{path}: cannot map @{name} {arg}')
                attr = 'CoversClass' if name == 'covers' else 'UsesClass'
                attrs.append((attr, f"#[{attr}(\\{short(target)}::class)]"))
            else:
                raise SystemExit(f'{path}: unhandled @{name}')
        seen = []
        for a in attrs:
            if a not in seen:
                seen.append(a)
        kept = [b for n, b in enumerate(block) if n not in drop]
        # Collapse blank ` *` lines the removed tags left next to each other.
        tidy = []
        for b in kept:
            if b.strip() == '*' and tidy and tidy[-1].strip() in ('*', '/**'):
                continue
            tidy.append(b)
        kept = tidy
        # Drop a blank ` *` line left right before the closing ` */`.
        while len(kept) > 2 and kept[-2].strip() == '*':
            kept.pop(-2)
        if len(kept) == 2:  # only /** and */ left
            kept = []
        out.extend(kept)
        for name, text in seen:
            imports.add(name)
            out.append(indent + text)
        changed.append(f'{decl.group(3)}: ' + ', '.join(t for _, t in seen))
        i = j + 1
    if not changed:
        return
    text = '\n'.join(out)
    need = sorted(n for n in imports if f'use PHPUnit\\Framework\\Attributes\\{n};' not in text)
    if need:
        # A bracketed namespace indents its use lines; keep that indent.
        uses = list(re.finditer(r'^([ \t]*)use [^;]+;$', text, re.M))
        if not uses:
            print(f'{path}: no use block, not converted', file=sys.stderr)
            global FAILED
            FAILED = True
            return
        pad = uses[0].group(1)
        block = '\n'.join(f'{pad}use PHPUnit\\Framework\\Attributes\\{n};' for n in need)
        anchor = uses[-1]
        for u in uses:
            if u.group(0).strip() > f'use PHPUnit\\Framework\\Attributes\\{need[0]};':
                anchor = None
                text = text[:u.start()] + block + '\n' + text[u.start():]
                break
        if anchor is not None:
            text = text[:anchor.end()] + '\n' + block + text[anchor.end():]
    open(path, 'w', encoding='utf-8').write(text)
    print(path)
    for c in changed:
        print('   ', c)


COVERAGE_MODE = '--coverage' in sys.argv
FAILED = False
for p in sys.argv[1:]:
    if p != '--coverage':
        convert(p)
sys.exit(1 if FAILED else 0)
