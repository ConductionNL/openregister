#!/usr/bin/env python3
"""Add a collection-level pre-request that clears Newman's cookie jar before a request that is not made as the admin.

Newman keeps the session cookie Nextcloud sets on a basic-auth admin call; Nextcloud then
serves a later request from that session even when it carries another user's (or no)
Authorization header, so a member or anonymous refusal check runs as the admin.
Usage: clear_jar.py <collection.json>...
"""
import json, sys
MARK = 'cookie jar: a non-admin request must not ride the admin session'
SNIPPET = [
    "// " + MARK + " (Newman keeps the oc_session cookie of earlier admin basic-auth calls and Nextcloud prefers the session).",
    "(function () {",
    "    const auth = pm.request.auth;",
    "    const user = auth && auth.type === 'basic' ? (auth.parameters().get('username') || '') : null;",
    "    const admin = pm.variables.get('adminUser') || 'admin';",
    "    if (auth && auth.type === 'basic' && pm.variables.replaceIn(user) === admin) { return; }",
    "    if (!auth || auth.type === 'inherit') { return; }",
    "    const url = pm.variables.replaceIn(pm.request.url.toString());",
    "    pm.cookies.jar().clear(url, function () {});",
    "})();",
]
for f in sys.argv[1:]:
    src = open(f).read(); d = json.loads(src)
    if MARK in src:
        continue
    ev = d.setdefault('event', [])
    pre = [e for e in ev if e.get('listen') == 'prerequest']
    if pre:
        pre[0]['script']['exec'] = SNIPPET + list(pre[0]['script'].get('exec', []))
    else:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': SNIPPET}})
    indent = '\t' if '\n\t' in src[:200] else 2
    open(f, 'w').write(json.dumps(d, indent=indent, ensure_ascii=False) + ('\n' if src.endswith('\n') else ''))
    print('jar-clear added', f)
