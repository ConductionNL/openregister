#!/usr/bin/env python3
"""decidiq p4-integration REQ-API-002 field filters on the public REST v1 (cov-newman-d1, 13 Dec 2026).

Writes tests/integration/decidiq-p4-rest-filters.postman_collection.json in the decidiq clone given as argv[1].
Seeds one governance body with a run-unique domain and three meetings in 2031 (scheduled regular on 15 June,
draft committee on 30 June 19:30, scheduled regular on 1 July) through the OpenRegister object API, then
asserts the lifecycle / meetingType / scheduledDate[gte|lte] / domain / bodyType filters, the 400 for a
malformed filter value, the anonymous refusal, and deletes what it made.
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
        pre=["if (!pm.collectionVariables.get('p4fDomain')) { pm.collectionVariables.set('p4fDomain', 'p4-filter-' + Date.now()); }"])

def meeting(title, lifecycle, mtype, date):
    return {'title': title, 'meetingType': mtype, 'meetingMode': 'in-person', 'lifecycle': lifecycle,
            'scheduledDate': date, 'isPublic': True, 'governanceBody': '{{p4fBody}}'}

items = []
items.append({'name': 'seed', 'item': [
    seed_one('seed: governance body with a run-unique domain (admin)', 'governance-body', 'p4fBody',
             {'name': 'P4 filter raad', 'bodyType': 'advisory-body', 'domain': '{{p4fDomain}}'}),
    seed_one('seed: scheduled regular meeting, 15 June 2031 (admin)', 'meeting', 'p4fJune15',
             meeting('P4 filter 15 juni', 'scheduled', 'regular', '2031-06-15T19:30:00+00:00')),
    seed_one('seed: draft committee meeting, 30 June 2031 evening (admin)', 'meeting', 'p4fJune30',
             meeting('P4 filter 30 juni', 'draft', 'committee', '2031-06-30T19:30:00+00:00')),
    seed_one('seed: scheduled regular meeting, 1 July 2031 (admin)', 'meeting', 'p4fJuly1',
             meeting('P4 filter 1 juli', 'scheduled', 'regular', '2031-07-01T10:00:00+00:00')),
]})

JUNE = 'scheduledDate[gte]=2031-06-01&scheduledDate[lte]=2031-06-30'
IN_JUNE = "(o.scheduledDate || '') >= '2031-06-01' && (o.scheduledDate || '') <= '2031-06-30T23:59:59~'"
f = []
f.append(req('REQ-API-002: date range filter: June 2031 holds both June meetings, a date-only upper bound includes the evening of the 30th', 'GET',
             f'{V1}/meetings?{JUNE}&_limit=100',
             [status(200)] + ENVELOPE + [has(['p4fJune15', 'p4fJune30'], 'both June meetings listed'),
                                       hasnot(['p4fJuly1'], 'the 1 July meeting is not'),
                                       every(IN_JUNE, 'every result is scheduled within June 2031')]))
f.append(req('REQ-API-002: filter meetings by lifecycle within June 2031: scheduled only', 'GET',
             f'{V1}/meetings?lifecycle=scheduled&{JUNE}&_limit=100',
             [status(200)] + ENVELOPE + [has(['p4fJune15'], 'the scheduled June meeting listed'),
                                       hasnot(['p4fJune30', 'p4fJuly1'], 'the draft one and the July one are not'),
                                       every("o.lifecycle === 'scheduled'", 'every result has lifecycle scheduled')]))
f.append(req('REQ-API-002: filter meetings by lifecycle draft', 'GET',
             f'{V1}/meetings?lifecycle=draft&scheduledDate[gte]=2031-01-01&scheduledDate[lte]=2031-12-31&_limit=100',
             [status(200)] + ENVELOPE + [has(['p4fJune30'], 'the draft meeting listed'),
                                       hasnot(['p4fJune15', 'p4fJuly1'], 'the scheduled ones are not'),
                                       every("o.lifecycle === 'draft'", 'every result has lifecycle draft')]))
f.append(req('REQ-API-002: filter meetings by meetingType committee', 'GET',
             f'{V1}/meetings?meetingType=committee&scheduledDate[gte]=2031-01-01&scheduledDate[lte]=2031-12-31&_limit=100',
             [status(200)] + ENVELOPE + [has(['p4fJune30'], 'the committee meeting listed'),
                                       hasnot(['p4fJune15', 'p4fJuly1'], 'the regular ones are not'),
                                       every("o.meetingType === 'committee'", 'every result is a committee meeting')]))
f.append(req('REQ-API-002: only a lower bound: from 1 July 2031', 'GET',
             f'{V1}/meetings?scheduledDate[gte]=2031-07-01&_limit=100',
             [status(200)] + ENVELOPE + [has(['p4fJuly1'], 'the July meeting listed'),
                                       hasnot(['p4fJune15', 'p4fJune30'], 'the June meetings are not'),
                                       every("(o.scheduledDate || '') >= '2031-07-01'", 'every result is on or after 1 July 2031')]))
f.append(req('REQ-API-002: filter governance bodies by domain and bodyType', 'GET',
             f'{V1}/governance-bodies?domain={{{{p4fDomain}}}}&bodyType=advisory-body&_limit=100',
             [status(200)] + ENVELOPE + [has(['p4fBody'], 'the seeded body listed'),
                                       "pm.test('the run-unique domain matches the seeded body only', () => pm.expect(b.total).to.eql(1));",
                                       every("o.domain === pm.collectionVariables.get('p4fDomain') && o.bodyType === 'advisory-body'", 'every result has that domain and bodyType')]))
f.append(req('REQ-API-002: a bodyType the seeded body does not have excludes it', 'GET',
             f'{V1}/governance-bodies?domain={{{{p4fDomain}}}}&bodyType=legislative&_limit=100',
             [status(200)] + ENVELOPE + ["pm.test('nothing matches', () => { pm.expect(b.total).to.eql(0); pm.expect(b.results).to.eql([]); });"]))
items.append({'name': 'REQ-API-002 filters (admin)', 'item': f})

e = []
e.append(req('REQ-API-003: scheduledDate[gte] that is no date is refused', 'GET', f'{V1}/meetings?scheduledDate[gte]=next-week', bad('scheduledDate')))
e.append(req('REQ-API-003: an impossible date (30 February) is refused', 'GET', f'{V1}/meetings?scheduledDate[lte]=2031-02-30', bad('scheduledDate')))
e.append(req('REQ-API-003: a range operator other than gte/lte is refused', 'GET', f'{V1}/meetings?scheduledDate[after]=2031-06-01', bad('scheduledDate')))
e.append(req('REQ-API-003: a bare scheduledDate (no operator) is refused', 'GET', f'{V1}/meetings?scheduledDate=2031-06-15', bad('scheduledDate')))
e.append(req('REQ-API-003: an empty lifecycle is refused', 'GET', f'{V1}/meetings?lifecycle=', bad('lifecycle')))
e.append(req('REQ-API-003: an empty bodyType is refused', 'GET', f'{V1}/governance-bodies?bodyType=', bad('bodyType')))
e.append(req('REQ-API-001: a filtered list is refused to an anonymous caller', 'GET',
             f'{ANON}/decidiq/api/v1/meetings?{JUNE}', [status(401, 'anonymous gets 401'),
             "const b = pm.response.json();",
             "pm.test('an error, no results', () => { pm.expect(b.message || b.error).to.be.a('string').and.not.empty; pm.expect(b).to.not.have.property('results'); });"], auth=NOAUTH))
items.append({'name': 'error and auth paths', 'item': e})

t = []
for key, schema in [('p4fJune15', 'meeting'), ('p4fJune30', 'meeting'), ('p4fJuly1', 'meeting'), ('p4fBody', 'governance-body')]:
    t.append(req(f'teardown: delete {key}', 'DELETE', f'{BASE}/openregister/api/objects/decidiq/{schema}/{{{{{key}}}}}',
                 ["pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));"]))
items.append({'name': 'teardown', 'item': t})

coll = {
    'info': {'name': 'decidiq p4-integration REST v1 field filters',
             'description': 'openspec/specs/p4-integration REQ-API-002 (field filters: lifecycle, meetingType, scheduledDate[gte|lte], domain, bodyType), REQ-API-003 (400 naming the malformed filter) and REQ-API-001 (anonymous refused) on seeded objects. Generated by cov/tools/newman-flows/gen_dq_p4_filters.py on the sig-pipeline/state branch.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'variable': [{'key': k, 'value': ''} for k in ('p4fDomain', 'p4fBody', 'p4fJune15', 'p4fJune30', 'p4fJuly1')],
    'event': [{'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': [
        "// cookie jar: a non-admin request must not ride the admin session (Newman keeps the oc_session cookie of earlier admin basic-auth calls and Nextcloud prefers the session).",
        "(function () {",
        "    const auth = pm.request.auth;",
        "    const user = auth && auth.type === 'basic' ? (auth.parameters().get('username') || '') : null;",
        "    const admin = pm.variables.get('adminUser') || 'admin';",
        "    if (auth && auth.type === 'basic' && pm.variables.replaceIn(user) === admin) { return; }",
        "    if (!auth || auth.type === 'inherit') { return; }",
        "    pm.cookies.jar().clear(pm.variables.replaceIn(pm.request.url.toString()), function () {});",
        "})();"]}}],
    'item': items,
}
out = os.path.join(sys.argv[1], 'tests/integration/decidiq-p4-rest-filters.postman_collection.json')
with open(out, 'w') as fh:
    json.dump(coll, fh, indent=2, ensure_ascii=False)
    fh.write('\n')
print(out)
