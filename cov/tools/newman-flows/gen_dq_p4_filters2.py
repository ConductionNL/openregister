#!/usr/bin/env python3
"""decidiq p4-integration REQ-API-002 field filters, part 2: persons, memberships, motions, amendments, agenda items, minutes, voting rounds, votes (cov-newman-d1, 13 Dec 2026).

Writes tests/integration/decidiq-p4-rest-filters-2.postman_collection.json in the decidiq clone given as argv[1].
Seeds two of each through the OpenRegister object API with run-unique values where the property is free text,
asserts each filter (seeded match listed, seeded non-match not, every result matches), the 400 for an empty
value, the anonymous 401, and deletes what it made.
"""
import json, sys, os

BASE = '{{baseUrl}}/index.php/apps'
ANON = '{{noAuthBase}}/index.php/apps'
ADMIN = {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{adminUser}}'}, {'key': 'password', 'value': '{{adminPass}}'}]}
NOAUTH = {'type': 'noauth'}
V1 = f'{BASE}/decidiq/api/v1'

def req(name, method, url, tests, auth=ADMIN, body=None, pre=None):
    h = [{'key': 'Accept', 'value': 'application/json'}, {'key': 'OCS-APIRequest', 'value': 'true'}]
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests}}]
    if pre:
        ev.append({'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre}})
    host = '{{baseUrl}}' if url.startswith('{{baseUrl}}') else '{{noAuthBase}}'
    u = url.replace(host, '')
    path, _, query = u.partition('?')
    r = {'method': method, 'auth': auth, 'header': h,
         'url': {'raw': url, 'host': [host], 'path': [p for p in path.split('/') if p]}}
    if query:
        r['url']['query'] = [dict(zip(('key', 'value'), q.split('=', 1))) for q in query.split('&')]
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body, indent=2)}
    return {'name': name, 'request': r, 'event': ev}

def status(code, label=None):
    return f"pm.test('{label or 'answers ' + str(code)}', () => pm.response.to.have.status({code}));"

ENVELOPE = ["const b = pm.response.json();",
            "pm.test('list envelope: total, page, pages, results', () => { pm.expect(b.total).to.be.a('number'); pm.expect(b.page).to.eql(1); pm.expect(b.pages).to.be.a('number'); pm.expect(b.results).to.be.an('array'); pm.expect(b.total).to.eql(b.results.length); });",
            "const idOf = o => String(o.id || o.uuid || (o['@self'] && o['@self'].id) || '');",
            "const ids = b.results.map(idOf);",
            "const v = k => pm.collectionVariables.get(k);"]

def has(keys, label):
    return f"pm.test('{label}', () => {{ {' '.join(f'pm.expect(ids).to.include(v({k!r}));' for k in keys)} }});"

def hasnot(keys, label):
    return f"pm.test('{label}', () => {{ {' '.join(f'pm.expect(ids).to.not.include(v({k!r}));' for k in keys)} }});"

def every(js, label):
    return f"pm.test('{label}', () => b.results.forEach(o => pm.expect({js}, idOf(o)).to.be.true));"

def bad(param_label):
    return [status(400, 'a malformed filter value is a 400, not a 500 or an unfiltered list'),
            "const b = pm.response.json();",
            f"pm.test('the message names the parameter', () => pm.expect(b.message || b.error).to.eql(\"Invalid value for parameter '{param_label}'\"));",
            "pm.test('no results leak with the error', () => pm.expect(b).to.not.have.property('results'));"]

def seed_one(name, schema, key, body):
    return req(name, 'POST', f'{BASE}/openregister/api/objects/decidiq/{schema}', [
        "pm.test('created', () => pm.expect(pm.response.code).to.be.oneOf([200, 201]));",
        "const b = pm.response.json(); const id = b.id || b.uuid || (b['@self'] && b['@self'].id);",
        "pm.test('has an id', () => pm.expect(id).to.be.a('string').and.not.empty);",
        f"pm.collectionVariables.set('{key}', id);"], body=body,
        pre=["if (!pm.collectionVariables.get('p4gTag')) { pm.collectionVariables.set('p4gTag', 'p4g' + Date.now()); }"])

COLL_EVENT = [{'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': [
        "// cookie jar: a non-admin request must not ride the admin session (Newman keeps the oc_session cookie of earlier admin basic-auth calls and Nextcloud prefers the session).",
        "(function () {",
        "    const auth = pm.request.auth;",
        "    const user = auth && auth.type === 'basic' ? (auth.parameters().get('username') || '') : null;",
        "    const admin = pm.variables.get('adminUser') || 'admin';",
        "    if (auth && auth.type === 'basic' && pm.variables.replaceIn(user) === admin) { return; }",
        "    if (!auth || auth.type === 'inherit') { return; }",
        "    pm.cookies.jar().clear(pm.variables.replaceIn(pm.request.url.toString()), function () {});",
        "})();"]}}]

S = []   # (key, schema, body)
S.append(('p4gPersonA', 'participant', {'displayName': 'P4 filter persoon A', 'email': '{{p4gTag}}-a@example.org', 'role': 'secretary', 'party': 'Partij {{p4gTag}}'}))
S.append(('p4gPersonB', 'participant', {'displayName': 'P4 filter persoon B', 'email': '{{p4gTag}}-b@example.org', 'role': 'member', 'party': 'Partij {{p4gTag}}'}))
S.append(('p4gMotionA', 'decision', {'title': 'P4 filter motie A', 'text': 'Verzoekt het college.', 'decisionType': 'motion', 'lifecycle': 'draft', 'motionType': 'order'}))
S.append(('p4gMotionB', 'decision', {'title': 'P4 filter motie B', 'text': 'Verzoekt het college.', 'decisionType': 'motion', 'lifecycle': 'draft', 'motionType': 'procedural'}))
S.append(('p4gAmendment', 'decision', {'title': 'P4 filter amendement', 'text': 'Wijzigt het besluit.', 'decisionType': 'amendment', 'lifecycle': 'draft', 'motionType': 'order'}))
S.append(('p4gItemA', 'agenda-item', {'title': 'P4 filter punt A', 'itemType': 'decision', 'orderNumber': 1}))
S.append(('p4gItemB', 'agenda-item', {'title': 'P4 filter punt B', 'itemType': 'informational', 'orderNumber': 2}))
S.append(('p4gMinutesA', 'minutes', {'title': 'P4 filter notulen A', 'lifecycle': 'review'}))
S.append(('p4gMinutesB', 'minutes', {'title': 'P4 filter notulen B', 'lifecycle': 'signed'}))
S.append(('p4gRoundA', 'voting-round', {'votingMethod': 'show-of-hands', 'isSecret': False, 'result': 'tied'}))
S.append(('p4gRoundB', 'voting-round', {'votingMethod': 'show-of-hands', 'isSecret': False, 'result': 'invalid'}))
S.append(('p4gVoteA', 'vote', {'value': 'for', 'castAt': '2031-06-15T20:00:00+00:00', 'votingRound': '{{p4gRoundA}}'}))
S.append(('p4gVoteB', 'vote', {'value': 'against', 'castAt': '2031-06-15T20:01:00+00:00', 'votingRound': '{{p4gRoundB}}'}))
items = [{'name': 'seed', 'item': [seed_one(f'seed: {k} ({s})', s, k, b) for k, s, b in S]}]

def case(label, q, yes, no, cond, exact=None):
    t = [status(200)] + ENVELOPE + [has(yes, 'the seeded match is listed'), hasnot(no, 'the seeded non-match is not'), every(cond, 'every result matches the filter')]
    if exact is not None:
        t.append(f"pm.test('the run-unique value matches the seeded objects only', () => pm.expect(b.total).to.eql({exact}));")
    return req(f'REQ-API-002: {label}', 'GET', f'{V1}/{q}', t)

TAG = "pm.collectionVariables.get('p4gTag')"
f = [
    case('persons by email', 'persons?email={{p4gTag}}-a@example.org&_limit=100', ['p4gPersonA'], ['p4gPersonB'], f"o.email === {TAG} + '-a@example.org'", 1),
    case('memberships by role and party', 'memberships?role=secretary&party=Partij%20{{p4gTag}}&_limit=100', ['p4gPersonA'], ['p4gPersonB'], f"o.role === 'secretary' && o.party === 'Partij ' + {TAG}", 1),
    case('memberships by party alone holds both members', 'memberships?party=Partij%20{{p4gTag}}&_limit=100', ['p4gPersonA', 'p4gPersonB'], [], f"o.party === 'Partij ' + {TAG}", 2),
    case('motions by lifecycle and motionType (a new decision starts as draft)', 'motions?lifecycle=draft&motionType=procedural&_limit=100', ['p4gMotionB'], ['p4gMotionA', 'p4gAmendment'], "o.lifecycle === 'draft' && o.motionType === 'procedural' && o.decisionType === 'motion'"),
    case('motions by a lifecycle none of the seeds has', 'motions?lifecycle=withdrawn&_limit=100', [], ['p4gMotionA', 'p4gMotionB', 'p4gAmendment'], "o.lifecycle === 'withdrawn' && o.decisionType === 'motion'"),
    case('motions by motionType never list an amendment of that type', 'motions?motionType=order&_limit=100', ['p4gMotionA'], ['p4gMotionB', 'p4gAmendment'], "o.motionType === 'order' && o.decisionType === 'motion'"),
    case('amendments by motionType list the amendment, not the motion', 'amendments?motionType=order&_limit=100', ['p4gAmendment'], ['p4gMotionA'], "o.motionType === 'order' && o.decisionType === 'amendment'"),
    case('agenda items by itemType', 'agenda-items?itemType=informational&_limit=100', ['p4gItemB'], ['p4gItemA'], "o.itemType === 'informational'"),
    case('minutes by lifecycle', 'minutes?lifecycle=signed&_limit=100', ['p4gMinutesB'], ['p4gMinutesA'], "o.lifecycle === 'signed'"),
    case('voting rounds by result', 'voting-rounds?result=tied&_limit=100', ['p4gRoundA'], ['p4gRoundB'], "o.result === 'tied'"),
    case('votes by votingRoundId', 'votes?votingRoundId={{p4gRoundB}}&_limit=100', ['p4gVoteB'], ['p4gVoteA'], "o.votingRound === pm.collectionVariables.get('p4gRoundB')", 1),
]
items.append({'name': 'REQ-API-002 filters (admin)', 'item': f})

e = []
for res, param in [('persons', 'email'), ('memberships', 'role'), ('motions', 'motionType'), ('agenda-items', 'itemType'), ('minutes', 'lifecycle'), ('voting-rounds', 'result'), ('votes', 'votingRoundId')]:
    e.append(req(f'REQ-API-003: an empty {param} on {res} is refused', 'GET', f'{V1}/{res}?{param}=', bad(param)))
for res in ['persons', 'memberships', 'motions', 'amendments', 'agenda-items', 'minutes', 'voting-rounds', 'votes']:
    e.append(req(f'REQ-API-001: GET /v1/{res} anonymous is refused', 'GET', f'{ANON}/decidiq/api/v1/{res}', [status(401, 'anonymous gets 401'),
             "const b = pm.response.json();",
             "pm.test('an error, no results', () => { pm.expect(b.message || b.error).to.be.a('string').and.not.empty; pm.expect(b).to.not.have.property('results'); });"], auth=NOAUTH))
items.append({'name': 'error and auth paths', 'item': e})

items.append({'name': 'teardown', 'item': [req(f'teardown: delete {k}', 'DELETE', f'{BASE}/openregister/api/objects/decidiq/{s}/{{{{{k}}}}}',
              ["pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));"]) for k, s, _ in reversed(S)]})

coll = {
    'info': {'name': 'decidiq p4-integration REST v1 field filters, part 2',
             'description': 'openspec/specs/p4-integration REQ-API-002 filters on persons (email), memberships (role, party), motions and amendments (lifecycle, motionType, kept apart by decisionType), agenda items (itemType), minutes (lifecycle), voting rounds (result) and votes (votingRoundId); REQ-API-003 400 for an empty value; REQ-API-001 anonymous 401 per resource. Generated by cov/tools/newman-flows/gen_dq_p4_filters2.py on the sig-pipeline/state branch.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'variable': [{'key': 'p4gTag', 'value': ''}] + [{'key': k, 'value': ''} for k, _, _ in S],
    'event': COLL_EVENT,
    'item': items,
}
out = os.path.join(sys.argv[1], 'tests/integration/decidiq-p4-rest-filters-2.postman_collection.json')
with open(out, 'w') as fh:
    json.dump(coll, fh, indent=2, ensure_ascii=False)
    fh.write('\n')
print(out)
