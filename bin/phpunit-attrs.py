import re, sys, pathlib
NS = 'PHPUnit\\Framework\\Attributes\\'
doc_re = re.compile(r'/\*\*(?:(?!\*/).)*?\*/', re.S)
def conv(src):
    needed = set()
    out = []
    pos = 0
    changed = False
    for m in doc_re.finditer(src):
        block = m.group(0)
        lines = block.split('\n')
        keep = []; attrs = []
        for ln in lines:
            s = re.match(r'^(\s*)\*\s*@(\w+)\b\s*(.*?)\s*$', ln)
            if not s: keep.append(ln); continue
            tag, arg = s.group(2), s.group(3)
            a = None
            if tag == 'runTestsInSeparateProcesses': a = ('RunTestsInSeparateProcesses', '')
            elif tag == 'runInSeparateProcess': a = ('RunInSeparateProcess', '')
            elif tag == 'preserveGlobalState':
                a = ('PreserveGlobalState', 'false' if arg.startswith('disabled') else 'true')
            elif tag == 'coversNothing': a = ('CoversNothing', '')
            elif tag in ('covers', 'uses'):
                arg = arg.split()[0] if arg else ''
                arg = re.sub(r'\(\)$', '', arg)
                kind = 'Covers' if tag == 'covers' else 'Uses'
                if not arg or '<' in arg or arg.startswith('$'): a = None
                elif arg.startswith('::'): a = (kind+'Function', "'%s'" % arg[2:])
                elif '::' in arg:
                    c, mth = arg.split('::', 1)
                    c = c if c.startswith('\\') else '\\'+c
                    a = (kind+'Method', "%s::class, '%s'" % (c, mth))
                else:
                    c = arg if arg.startswith('\\') else '\\'+arg
                    a = (kind+'Class', '%s::class' % c)
            elif tag == 'dataProvider':
                p = arg.split()[0] if arg else ''
                if '::' in p:
                    c, mth = p.split('::', 1)
                    c = c if c.startswith('\\') else '\\'+c
                    a = ('DataProviderExternal', "%s::class, '%s'" % (c, mth))
                elif p: a = ('DataProvider', "'%s'" % p)
            if a is None: keep.append(ln); continue
            attrs.append(a)
        if not attrs: continue
        indent = re.match(r'^(\s*)', lines[0]).group(1)
        # fix indent: docblock opening line indent is whatever precedes /** on its line
        ls = src.rfind('\n', 0, m.start())+1
        indent = re.match(r'^[ \t]*', src[ls:]).group(0)
        # drop empty docblock leftovers
        body = [l for l in keep[1:-1] if re.sub(r'[\s*]','',l)]
        # strip trailing blank star lines
        while keep[1:-1] and re.match(r'^\s*\*\s*$', keep[-2]): keep.pop(-2)
        new = ''
        if body: new = '\n'.join(keep)
        attr_txt = '\n'.join('%s#[%s%s]' % (indent, n, ('(%s)' % v) if v else '') for n, v in attrs)
        for n, _ in attrs: needed.add(n if n!='DataProviderExternal' else 'DataProviderExternal')
        rest_after = src[m.end():]
        # swallow newline+indent after block
        mm = re.match(r'\n', rest_after)
        if new: rep = new + '\n' + attr_txt
        else: rep = attr_txt.lstrip() if False else attr_txt[len(indent):] if True else attr_txt
        out.append((m.start(), m.end(), rep, bool(new)))
    if not out: return src, False
    res = []; last = 0
    for s, e, rep, hasdoc in out:
        res.append(src[last:s]); res.append(rep); last = e
    res.append(src[last:])
    text = ''.join(res)
    # add imports
    imports = ['%s%s' % (NS, n) for n in sorted(needed)]
    lines = text.split('\n')
    existing = set(l.strip() for l in lines if l.startswith('use '))
    for imp in imports:
        stmt = 'use %s;' % imp
        if stmt in existing: continue
        idx = [i for i,l in enumerate(lines) if re.match(r'^use [A-Za-z\\]+;', l)]
        if idx:
            # contiguous block containing... insert in sorted position over all top-level uses
            pos = None
            for i in idx:
                if lines[i].lower() > stmt.lower(): pos = i; break
            if pos is None: pos = idx[-1]+1
            lines.insert(pos, stmt)
        else:
            for i,l in enumerate(lines):
                if re.match(r'^namespace ', l):
                    lines[i+1:i+1] = ['', stmt]; break
        existing.add(stmt)
    return '\n'.join(lines), True
n = 0
for p in sys.argv[1:]:
    t = pathlib.Path(p).read_text()
    r, ch = conv(t)
    if ch and r != t: pathlib.Path(p).write_text(r); n += 1
print('changed', n)
