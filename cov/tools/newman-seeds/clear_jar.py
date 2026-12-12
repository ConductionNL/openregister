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
        pre[0]['script']['exec'] = new + list(pre[0]['script'].get('exec', []))
    else:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': new}})
    indent = '\t' if '\n\t' in src[:200] else 2
    open(f, 'w').write(json.dumps(d, indent=indent, ensure_ascii=False) + ('\n' if src.endswith('\n') else ''))
    print('jar-clear written', f, '(inherited = anonymous)' if anon else '')
