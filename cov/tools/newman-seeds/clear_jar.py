#!/usr/bin/env python3
"""Add a collection-level pre-request that clears Newman's cookie jar before a request that is not made as the admin.

Newman keeps the session cookie Nextcloud sets on a basic-auth admin call; Nextcloud then
serves a later request from that session even when it carries another user's (or no)
Authorization header, so a member or anonymous refusal check runs as the admin.
Usage: clear_jar.py <collection.json>...

v2 (cov-newman-d1, 12 Dec): a request without its own auth inherits; inside the sandbox
pm.request.auth is then undefined, so v1 skipped it. When the collection's auth is noauth
(or absent) and no folder sets one, an inherited request IS anonymous (thematiq: 16 'anonymous
-> 401' checks still carried the admin cookie). The tool now bakes that fact into the snippet
and upgrades a v1 snippet in place.
"""
import json, sys
MARK = 'cookie jar: a non-admin request must not ride the admin session'
def snippet(inherited_anon):
    return [l.replace('INHERITED_ANON', 'true' if inherited_anon else 'false') for l in SNIPPET]
SNIPPET = [
    "// " + MARK + " (Newman keeps the oc_session cookie of earlier admin basic-auth calls and Nextcloud prefers the session).",
    "(function () {",
    "    const auth = pm.request.auth;",
    "    const user = auth && auth.type === 'basic' ? (auth.parameters().get('username') || '') : null;",
    "    const admin = pm.variables.get('adminUser') || 'admin';",
    "    if (auth && auth.type === 'basic' && pm.variables.replaceIn(user) === admin) { return; }",
    "    if ((!auth || auth.type === 'inherit') && !INHERITED_ANON) { return; }",
    "    const url = pm.variables.replaceIn(pm.request.url.toString());",
    "    pm.cookies.jar().clear(url, function () {});",
    "})();",
]
for f in sys.argv[1:]:
    src = open(f).read(); d = json.loads(src)
    def folder_auth(items):
        return any(('item' in it and (it.get('auth') is not None or folder_auth(it['item']))) for it in items)
    anon = (d.get('auth') or {'type': 'noauth'}).get('type') == 'noauth' and not folder_auth(d.get('item', []))
    new = snippet(anon)
    ev = d.setdefault('event', [])
    pre = [e for e in ev if e.get('listen') == 'prerequest']
    if MARK in src:
        ex = pre[0]['script']['exec'] if pre else []
        if isinstance(ex, str): ex = ex.split('\n')
        if ex[:len(new)] == new:
            continue
        i = next((k for k, l in enumerate(ex) if MARK in l), None)
        if i is None or ex[i:i + len(SNIPPET)][-1] != SNIPPET[-1]:
            print('jar-clear present but not recognised, left alone', f); continue
        pre[0]['script']['exec'] = ex[:i] + new + ex[i + len(SNIPPET):]
    elif pre:
        # v3: prepend as text into the top-level prerequest's exec array, so the rest of the file stays byte-identical.
        import re as _re
        m = _re.search(r'\n([ \t]+)"item": \[', src)
        ev_at = src.find('\n' + m.group(1) + '"event": [') if m else -1
        if ev_at >= 0:  # the collection-level "event" sits at the same indent as the top-level "item"
            ex_at = src.find('"exec": [', src.find('"prerequest"', ev_at))
            nl = src.find('\n', ex_at) + 1
            ind = _re.match(r'[ \t]*', src[nl:]).group(0)
            esc = '\\u' in src
            ins = ''.join(ind + json.dumps(l, ensure_ascii=esc) + ',\n' for l in new)
            if src[nl:].lstrip().startswith(']'):
                ins = ins[:-2] + '\n'
            out = src[:nl] + ins + src[nl:]
            json.loads(out)
            if MARK in out and json.loads(out)['event'][[e.get('listen') for e in json.loads(out)['event']].index('prerequest')]['script']['exec'][:len(new)] == new:
                open(f, 'w').write(out); print('jar-clear written', f, '(inherited = anonymous)' if anon else '', '(text prepend)'); continue
        pre[0]['script']['exec'] = new + list(pre[0]['script'].get('exec', []))
    else:
        # v3 (cov-newman-d1, run 2): no collection-level event yet -> insert the block as text before the
        # top-level "item", so hand-indented files and \u escapes stay byte-identical (keepiq: 526 -> 20 lines).
        import re as _re
        m = _re.search(r'\n([ \t]+)"item": \[', src)
        if m:  # the first '"item": [' in a collection file is the top-level one (nested items live inside it)
            ws = m.group(1)
            unit = '\t' if ws.startswith('\t') else ' ' * len(ws)
            block = json.dumps([{'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': new}}], indent=unit, ensure_ascii='\\u' in src)
            block = ('\n' + ws).join(block.split('\n'))
            out = src.replace(m.group(0), '\n' + ws + '"event": ' + block + ',' + m.group(0), 1)
            json.loads(out); open(f, 'w').write(out)
            print('jar-clear written', f, '(inherited = anonymous)' if anon else '', '(text insert)'); continue
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': new}})
    # Keep the file's own indentation (tab, 1, 2 or 4 spaces): a re-indent buries the guard in a whole-file diff.
    import re as _re
    m = _re.search(r'\n([ \t]+)"', src)
    ws = m.group(1) if m else '  '
    indent = '\t' if ws.startswith('\t') else len(ws)
    open(f, 'w').write(json.dumps(d, indent=indent, ensure_ascii=False) + ('\n' if src.endswith('\n') else ''))
    print('jar-clear written', f, '(inherited = anonymous)' if anon else '')
