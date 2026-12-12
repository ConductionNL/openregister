#!/usr/bin/env python3
"""Find pm.test callbacks that can never fail (cov-newman-c1, 12 Dec 2026).

Postman fails a pm.test only when its callback THROWS. `pm.test('x', () => a === b)` returns a boolean that
newman ignores, so it passes whatever the response was. This lists (or, with --fix, rewrites) every test whose
callback is an arrow EXPRESSION that holds no assertion (pm.expect / .to. / pm.response.to / throw), and every
block body whose only check is `return <expr>`.

    python3 vacuous.py <collection.json>...          report: file, vacuous count, examples
    python3 vacuous.py --fix <collection.json>...    rewrite `() => EXPR` into `() => pm.expect(EXPR, NAME).to.be.true`
                                                     and `return EXPR;` (block bodies) into `pm.expect(EXPR, NAME).to.be.true;`
--fix edits the exec line text in place (string replace on the JSON-decoded line, re-encoded by splice-style
line surgery), so formatting outside the touched lines stays byte for byte.
"""
import json, re, sys

ASSERT = re.compile(r'pm\.expect\(|\.to\.|pm\.response\.to|\bthrow\b|chai\.|tv4|pm\.expect')

def scan(src):
    """Yield (start, end, name_literal, kind, body_start, body_end) for each pm.test in src."""
    for m in re.finditer(r'pm\.test\(\s*', src):
        i = m.end()
        q = src[i] if i < len(src) else ''
        if q not in '\'"`':
            continue
        j = i + 1
        while j < len(src) and src[j] != q:
            j += 2 if src[j] == '\\' else 1
        name = src[i:j + 1]
        k = j + 1
        mm = re.compile(r'\s*,\s*(?:\(\s*\)|function\s*\(\s*\))\s*(=>)?\s*').match(src, k)
        if not mm:
            continue
        b = mm.end()
        # find the end of the callback: matching close of pm.test(
        depth, p, s = 1, b, None
        while p < len(src) and depth:
            c = src[p]
            if s:
                if c == '\\': p += 1
                elif c == s: s = None
            elif c in '\'"`': s = c
            elif c in '([{': depth += 1
            elif c in ')]}': depth -= 1
            p += 1
        end = p - 1  # index of pm.test's closing paren
        body = src[b:end].rstrip()
        yield m.start(), end, name, b, body

def vacuous(src):
    out = []
    for start, end, name, b, body in scan(src):
        if body.startswith('{'):
            inner = body[1:-1] if body.endswith('}') else body[1:]
            if ASSERT.search(inner):
                continue
            out.append((name, 'block-return' if re.search(r'\breturn\b', inner) else 'block-noassert', body))
            continue
        if ASSERT.search(body):
            continue
        out.append((name, 'expr', body))
    return out

def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it

def main(argv):
    fix = '--fix' in argv
    files = [a for a in argv if a != '--fix']
    total = 0
    for f in files:
        c = json.load(open(f))
        n = 0; ex = []
        for it in walk(c.get('item', [])):
            for e in it.get('event', []):
                if e.get('listen') != 'test': continue
                src = '\n'.join(e['script'].get('exec') or [])
                v = vacuous(src)
                n += len(v); ex += [(it['name'], x) for x in v[:1]]
        total += n
        if n:
            print(f'{n:5}  {f}')
            for nm, (tn, kind, body) in ex[:3]:
                print(f'        {nm[:50]} | {tn[:50]} | {kind} | {body[:90]!r}')
    print(f'total {total}')

if __name__ == '__main__' and '--fix' not in sys.argv:
    main(sys.argv[1:])


def fix_src(src):
    """Rewrite vacuous tests in one script source; returns (new_src, count, unfixed)."""
    edits, unfixed = [], []
    for start, end, name, b, body in scan(src):
        if body.startswith('{'):
            inner = body[1:-1] if body.endswith('}') else body[1:]
            if ASSERT.search(inner) or not re.search(r'\breturn\b', inner):
                continue
            # every top-level `return EXPR;` inside the block becomes an expect
            for rm in re.finditer(r'\breturn\s+', src[b:end]):
                rs = b + rm.start(); es = b + rm.end()
                depth, p, s = 0, es, None
                while p < end:
                    c = src[p]
                    if s:
                        if c == '\\': p += 1
                        elif c == s: s = None
                    elif c in '\'"`': s = c
                    elif c in '([{': depth += 1
                    elif c in ')]}':
                        if depth == 0: break
                        depth -= 1
                    elif c in ';\n' and depth == 0: break
                    p += 1
                expr = src[es:p].strip()
                if not expr:
                    unfixed.append((name, body)); continue
                edits.append((rs, p, f'return pm.expect({expr}, {name}).to.be.true'))
            continue
        if ASSERT.search(body):
            continue
        expr = body
        edits.append((b, b + len(body), f'pm.expect({expr}, {name}).to.be.true'))
    for s0, e0, rep in sorted(edits, reverse=True):
        src = src[:s0] + rep + src[e0:]
    return src, len(edits), unfixed


def fix_file(f):
    raw = open(f, encoding='utf-8').read()
    c = json.loads(raw)
    cursor, n = 0, 0
    for it in walk(c.get('item', [])):
        for e in it.get('event', []):
            if e.get('listen') != 'test': continue
            lines = e['script'].get('exec') or []
            src = '\n'.join(lines)
            new, k, unfixed = fix_src(src)
            for u in unfixed: print('UNFIXED', f, it['name'], u, file=sys.stderr)
            if not k: 
                continue
            nl = new.split('\n')
            assert len(nl) == len(lines), (f, it['name'])
            for old, nw in zip(lines, nl):
                if old == nw: continue
                for enc in (json.dumps(old, ensure_ascii=False), json.dumps(old)):
                    pos = raw.find(enc, cursor)
                    if pos >= 0: break
                else:
                    raise SystemExit(f'{f}: cannot find line {old[:60]!r}')
                rep = json.dumps(nw, ensure_ascii=(enc == json.dumps(old) and enc != json.dumps(old, ensure_ascii=False)))
                raw = raw[:pos] + rep + raw[pos + len(enc):]
                cursor = pos + len(rep)
            n += k
    json.loads(raw)
    open(f, 'w', encoding='utf-8').write(raw)
    print(f'{f}: {n} vacuous tests now assert')


if __name__ == '__main__' and '--fix' in sys.argv:
    for f in [a for a in sys.argv[1:] if a != '--fix']:
        fix_file(f)
