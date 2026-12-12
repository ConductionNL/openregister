#!/usr/bin/env python3
"""Fix decidiq Newman seed drift against OpenRegister main (cov-newman-n1, 12 Dec 2026).

1. OR's LifecycleInitialStateListener refuses a create in a non-initial state
   (422 lifecycle-invalid-initial). A decision seed that posted lifecycle
   proposed/deliberating/voting/decided now posts without it (draft) and its
   test script walks the object along the declared transitions with PATCHes,
   asserting each hop.
2. governance-body: bodyType 'council' is no longer in the enum -> legislative;
   domain is required -> municipality where missing.
3. meeting: meetingMode is required -> in-person where missing.
4. agenda-item: itemType + orderNumber are required.
5. decision: text is required.
Usage: decidiq_seed_drift.py <collection.json>...
"""
import json, re, sys

PATH = {'proposed': ['proposed'], 'deliberating': ['proposed', 'deliberating'],
        'voting': ['proposed', 'deliberating', 'voting'],
        'decided': ['proposed', 'deliberating', 'voting', 'decided']}

WALK = """// OpenRegister starts every new decision in "draft" (lifecycle-invalid-initial, 422): walk this fixture along the declared transitions to "%(target)s".
(function () {
    const created = pm.response.code === 201 || pm.response.code === 200 ? pm.response.json() : {};
    const id = created.id || (created['@self'] || {}).id;
    if (!id) { return; }
    const url = pm.variables.replaceIn(pm.request.url.toString()).replace(/\\/+$/, '') + '/' + id;
    const auth = pm.request.headers.get('Authorization') || ('Basic ' + require('btoa')(pm.variables.get('adminUser') + ':' + pm.variables.get('adminPass')));
    const hops = %(hops)s;
    const step = (i) => {
        if (i >= hops.length) { return; }
        pm.sendRequest({ url: url, method: 'PATCH', header: { 'Authorization': auth, 'Content-Type': 'application/json', 'OCS-APIRequest': 'true', 'Accept': 'application/json' }, body: { mode: 'raw', raw: JSON.stringify({ lifecycle: hops[i] }) } }, (err, res) => {
            pm.test('Setup: fixture moves to ' + hops[i] + ' (200)', () => { pm.expect(err).to.equal(null); pm.expect(res.code).to.equal(200); pm.expect(res.json().lifecycle).to.equal(hops[i]); });
            if (!err && res.code === 200) { step(i + 1); }
        });
    };
    step(0);
})();"""

def drop_field(raw, field, value):
    pat = r'"%s"\s*:\s*"%s"' % (field, value)
    for p in (r',\s*' + pat, pat + r'\s*,\s*', pat):
        new, n = re.subn(p, '', raw, count=1)
        if n:
            return new
    return raw

def add_field(raw, text):
    # insert after the opening brace
    return re.sub(r'^\s*\{', '{\n  ' + text + ',', raw, count=1)

def fix_item(it, stats):
    r = it['request']
    u = r['url'] if isinstance(r['url'], str) else r['url'].get('raw', '')
    body = r.get('body') or {}
    raw = body.get('raw')
    if r['method'] != 'POST' or raw is None:
        return
    m = re.search(r'objects/(?:decidiq|\{\{register\}\})/([a-z-]+)$', u)
    if not m:
        return
    schema = m.group(1)
    if schema == 'decision':
        lm = re.search(r'"lifecycle"\s*:\s*"(proposed|deliberating|voting|decided)"', raw)
        if lm:
            target = lm.group(1)
            raw = drop_field(raw, 'lifecycle', target)
            ev = [e for e in it.setdefault('event', []) if e.get('listen') == 'test']
            if not ev:
                ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': []}}]
                it['event'].append(ev[0])
            ev[0]['script']['exec'] += (WALK % {'target': target, 'hops': json.dumps(PATH[target])}).split('\n')
            stats['walk'] += 1
        if '"text"' not in raw:
            raw = add_field(raw, '"text": "Newman fixture decision."')
            stats['text'] += 1
    elif schema == 'governance-body':
        if re.search(r'"bodyType"\s*:\s*"council"', raw):
            raw = re.sub(r'("bodyType"\s*:\s*)"council"', r'\1"legislative"', raw); stats['bodyType'] += 1
        if '"domain"' not in raw:
            raw = add_field(raw, '"domain": "municipality"'); stats['domain'] += 1
    elif schema == 'meeting':
        if '"meetingMode"' not in raw:
            raw = add_field(raw, '"meetingMode": "in-person"'); stats['meetingMode'] += 1
    elif schema == 'agenda-item':
        if '"itemType"' not in raw:
            raw = add_field(raw, '"itemType": "informational"'); stats['itemType'] += 1
        if '"orderNumber"' not in raw:
            raw = add_field(raw, '"orderNumber": 1'); stats['orderNumber'] += 1
    body['raw'] = raw

def walk(items, stats):
    for it in items:
        if 'item' in it:
            walk(it['item'], stats)
        else:
            fix_item(it, stats)

for f in sys.argv[1:]:
    src = open(f).read()
    d = json.loads(src)
    stats = dict(walk=0, text=0, bodyType=0, domain=0, meetingMode=0, itemType=0, orderNumber=0)
    walk(d['item'], stats)
    if any(stats.values()):
        indent = '\t' if '\n\t' in src[:200] else 2
        open(f, 'w').write(json.dumps(d, indent=indent, ensure_ascii=False) + ('\n' if src.endswith('\n') else ''))
        print(f, {k: v for k, v in stats.items() if v})
