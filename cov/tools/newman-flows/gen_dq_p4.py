#!/usr/bin/env python3
"""decidiq p4-integration contracts (ORI 1.4 + public REST v1) as a CI-run Newman collection.

Writes tests/integration/decidiq-p4-ori-contracts.postman_collection.json in the decidiq clone given as argv[1].
Seeds its own governance body and two meetings (one public, one not) through the OpenRegister object API,
then asserts the ORI and v1 contracts anonymously and as admin, and deletes what it made.
"""
import json, sys, os

BASE = '{{baseUrl}}/index.php/apps'
ANON = '{{noAuthBase}}/index.php/apps'
ADMIN = {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{adminUser}}'}, {'key': 'password', 'value': '{{adminPass}}'}]}
NOAUTH = {'type': 'noauth'}
UNKNOWN = '00000000-0000-4000-8000-000000000000'
ORI_TYPES = {'organizations': 'Organization', 'persons': 'Person', 'memberships': 'Membership', 'events': 'Event',
             'agendaitems': 'AgendaItem', 'motions': 'Motion', 'amendments': 'Amendment', 'voteevents': 'VoteEvent',
             'votes': 'Vote', 'reports': 'Report'}

def req(name, method, url, tests, auth=ADMIN, body=None, pre=None, headers=None):
    h = [{'key': 'Accept', 'value': 'application/json'}, {'key': 'OCS-APIRequest', 'value': 'true'}]
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
    for k, v in (headers or {}).items():
        h.append({'key': k, 'value': v})
    r = {'method': method, 'auth': auth, 'header': h, 'url': {'raw': url}}
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body, indent=2)}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests}}]
    if pre:
        ev.append({'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre}})
    # A raw-only url object is sent empty by newman 6 (decidiq#2939): split it.
    u = url.replace('{{baseUrl}}', '').replace('{{noAuthBase}}', '')
    host = '{{baseUrl}}' if url.startswith('{{baseUrl}}') else '{{noAuthBase}}'
    path, _, query = u.partition('?')
    r['url'] = {'raw': url, 'host': [host], 'path': [p for p in path.split('/') if p]}
    if query:
        r['url']['query'] = [dict(zip(('key', 'value'), q.split('=', 1))) for q in query.split('&')]
    return {'name': name, 'request': r, 'event': ev}

def status(code, label=None):
    return f"pm.test('{label or 'answers ' + str(code)}', () => pm.response.to.have.status({code}));"

def ori_list(res):
    t = ORI_TYPES[res]
    return [status(200, 'anonymous caller gets 200'),
            "pm.test('JSON-LD content type', () => pm.expect(pm.response.headers.get('Content-Type')).to.include('application/ld+json'));",
            "const b = pm.response.json();",
            f"pm.test('collection envelope of {t}', () => {{ pm.expect(b['@context']).to.be.ok; pm.expect(b['@type']).to.eql('{t}'); pm.expect(b.items).to.be.an('array'); pm.expect(b.count).to.eql(b.items.length); }});",
            "pm.test('CORS open to any origin', () => pm.expect(pm.response.headers.get('Access-Control-Allow-Origin')).to.be.ok);"]

def ids_js():
    return "const ids = (pm.response.json().items || []).map(i => String(i.id || i['@id'] || '')).join(' ');"

items = []
seed = []
seed.append(req('seed: governance body (admin)', 'POST', f'{BASE}/openregister/api/objects/decidiq/governance-body', [
    "pm.test('created', () => pm.expect(pm.response.code).to.be.oneOf([200, 201]));",
    "const b = pm.response.json(); const id = b.id || b.uuid || (b['@self'] && b['@self'].id);",
    "pm.test('has an id', () => pm.expect(id).to.be.a('string'));",
    "pm.collectionVariables.set('p4Body', id);"],
    body={'name': 'P4 Newman raad {{$timestamp}}', 'bodyType': 'legislative', 'domain': 'municipal'}))
for key, pub, title in [('p4PubMeeting', True, 'P4 Newman openbare vergadering'), ('p4PrivMeeting', False, 'P4 Newman besloten vergadering')]:
    seed.append(req(f'seed: {"public" if pub else "non-public"} scheduled meeting (admin)', 'POST',
                    f'{BASE}/openregister/api/objects/decidiq/meeting', [
        "pm.test('created', () => pm.expect(pm.response.code).to.be.oneOf([200, 201]));",
        "const b = pm.response.json(); const id = b.id || b.uuid || (b['@self'] && b['@self'].id);",
        "pm.test('has an id', () => pm.expect(id).to.be.a('string'));",
        f"pm.collectionVariables.set('{key}', id);"],
        body={'title': title, 'meetingType': 'regular', 'meetingMode': 'in-person', 'lifecycle': 'scheduled',
              'scheduledDate': '2025-06-15T19:30:00+00:00', 'isPublic': pub, 'governanceBody': '{{p4Body}}'}))
items.append({'name': 'seed', 'item': seed})

ori = []
for res in ORI_TYPES:
    ori.append(req(f'REQ-ORI: GET /ori/v1/{res} anonymous', 'GET', f'{ANON}/decidiq/api/ori/v1/{res}', ori_list(res), auth=NOAUTH))
ori.append(req('REQ-ORI-001: the seeded body is listed (admin; anonymous lists none, governance-body has no public read rule: NOTE)', 'GET', f'{BASE}/decidiq/api/ori/v1/organizations', [
    status(200), ids_js(), "pm.test('seeded body listed', () => pm.expect(ids).to.include(pm.collectionVariables.get('p4Body')));"], auth=ADMIN))
ori.append(req('REQ-ORI-001: GET /organizations/{id} serves the body as an Organization (admin)', 'GET', f'{BASE}/decidiq/api/ori/v1/organizations/{{{{p4Body}}}}', [
    status(200), "const b = pm.response.json();",
    "pm.test('one Organization with the seeded id and name', () => { pm.expect(b['@type']).to.eql('Organization'); pm.expect(JSON.stringify(b)).to.include(pm.collectionVariables.get('p4Body')); pm.expect(JSON.stringify(b)).to.include('P4 Newman raad'); });"], auth=ADMIN))
ori.append(req('REQ-ORI-003: the non-public meeting is no anonymous event either', 'GET', f'{ANON}/decidiq/api/ori/v1/events', [
    status(200), ids_js(), "pm.test('non-public meeting hidden', () => pm.expect(ids).to.not.include(pm.collectionVariables.get('p4PrivMeeting')));"], auth=NOAUTH))
ori.append(req('REQ-ORI-001: an unknown organization id is 404', 'GET', f'{ANON}/decidiq/api/ori/v1/organizations/{UNKNOWN}', [
    status(404), "pm.test('error message, no stack trace', () => { const b = pm.response.json(); pm.expect(b.message).to.be.a('string'); pm.expect(pm.response.text()).to.not.match(/Stack trace|\\.php:\\d+/); });"], auth=NOAUTH))
ori.append(req('REQ-ORI-003: the public scheduled meeting is an event, the non-public one is not (admin: the meeting rule hides it even from the admin)', 'GET', f'{BASE}/decidiq/api/ori/v1/events', [
    status(200), ids_js(),
    "pm.test('public meeting listed', () => pm.expect(ids).to.include(pm.collectionVariables.get('p4PubMeeting')));",
    "pm.test('non-public meeting hidden', () => pm.expect(ids).to.not.include(pm.collectionVariables.get('p4PrivMeeting')));"], auth=ADMIN))
ori.append(req('REQ-ORI-003: GET /events/{id} serves the public meeting as an Event (admin)', 'GET', f'{BASE}/decidiq/api/ori/v1/events/{{{{p4PubMeeting}}}}', [
    status(200), "const b = pm.response.json();",
    "pm.test('one Event for the seeded meeting', () => { pm.expect(b['@type']).to.eql('Event'); pm.expect(JSON.stringify(b)).to.include(pm.collectionVariables.get('p4PubMeeting')); });"], auth=ADMIN))
ori.append(req('REQ-ORI-003: GET /events/{id} of a non-public meeting is 404 to anyone outside', 'GET', f'{ANON}/decidiq/api/ori/v1/events/{{{{p4PrivMeeting}}}}', [
    status(404), "pm.test('names nothing of the meeting', () => pm.expect(pm.response.text()).to.not.include('besloten vergadering'));"], auth=NOAUTH))
ori.append(req('REQ-ORI: an unknown ORI resource is 404', 'GET', f'{ANON}/decidiq/api/ori/v1/newman-unknown', [
    status(404), "pm.test('error message', () => pm.expect(pm.response.json().message).to.be.a('string'));"], auth=NOAUTH))
ori.append(req('REQ-ORI-004: an unknown voteevent id is 404', 'GET', f'{ANON}/decidiq/api/ori/v1/voteevents/{UNKNOWN}', [status(404)], auth=NOAUTH))
ori.append(req('REQ-PROXY-002: ORI preflight answers with CORS headers', 'OPTIONS', f'{ANON}/decidiq/api/ori/v1/events', [
    status(200), "pm.test('allows GET from another origin', () => { pm.expect(pm.response.headers.get('Access-Control-Allow-Origin')).to.be.ok; pm.expect(String(pm.response.headers.get('Access-Control-Allow-Methods'))).to.include('GET'); });"],
    auth=NOAUTH, headers={'Origin': 'https://portal.example.org', 'Access-Control-Request-Method': 'GET'}))
items.append({'name': 'ORI 1.4 (anonymous)', 'item': ori})

v1 = []
v1.append(req('REQ-API-004: health is public and names status, baseUrl, version, openregister', 'GET', f'{ANON}/decidiq/api/v1/health', [
    status(200), "const b = pm.response.json();",
    "pm.test('health shape', () => { pm.expect(b.status).to.be.oneOf(['ok', 'degraded']); pm.expect(b.baseUrl).to.be.a('string'); pm.expect(b.version).to.match(/^\\d+\\.\\d+/); pm.expect(b.openregister).to.be.a('string'); });",
    "pm.test('ok with OpenRegister connected', () => { pm.expect(b.status).to.eql('ok'); pm.expect(b.openregister).to.eql('connected'); });"], auth=NOAUTH))
v1.append(req('REQ-API-002: GET /v1/meetings/{id} returns the seeded meeting', 'GET', f'{BASE}/decidiq/api/v1/meetings/{{{{p4PubMeeting}}}}', [
    status(200), "pm.test('the seeded meeting', () => pm.expect(JSON.stringify(pm.response.json())).to.include('P4 Newman openbare vergadering'));"]))
v1.append(req('REQ-API-002: GET /v1/meetings lists both seeded meetings to the admin', 'GET', f'{BASE}/decidiq/api/v1/meetings?_limit=100', [
    status(200), "const t = pm.response.text();",
    "pm.test('both meetings listed', () => { pm.expect(t).to.include(pm.collectionVariables.get('p4PubMeeting')); pm.expect(t).to.include(pm.collectionVariables.get('p4PrivMeeting')); });"]))
v1.append(req('REQ-API-002: GET /v1/meetings/{unknown} is 404 with a message', 'GET', f'{BASE}/decidiq/api/v1/meetings/{UNKNOWN}', [
    status(404), "pm.test('message, no stack trace', () => { pm.expect(pm.response.json().message).to.be.a('string'); pm.expect(pm.response.text()).to.not.match(/Stack trace|\\.php:\\d+/); });"]))
v1.append(req('REQ-API-001: GET /v1/meetings anonymous is refused', 'GET', f'{ANON}/decidiq/api/v1/meetings', [status(401)], auth=NOAUTH))
v1.append(req('REQ-API-001: GET /v1/meetings/{id} anonymous is refused', 'GET', f'{ANON}/decidiq/api/v1/meetings/{{{{p4PubMeeting}}}}', [
    status(401), "pm.test('names nothing of the meeting', () => pm.expect(pm.response.text()).to.not.include('P4 Newman'));"], auth=NOAUTH))
items.append({'name': 'REST v1', 'item': v1})

td = []
for key, schema in [('p4PubMeeting', 'meeting'), ('p4PrivMeeting', 'meeting'), ('p4Body', 'governance-body')]:
    td.append(req(f'teardown: delete {key}', 'DELETE', f'{BASE}/openregister/api/objects/decidiq/{schema}/{{{{{key}}}}}',
                  ["pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));"]))
items.append({'name': 'teardown', 'item': td})

# Newman keeps the oc_session cookie of the admin basic-auth calls and Nextcloud prefers the session, so an
# anonymous request would ride the admin session (decidiq#2959): clear the jar before every non-admin request.
JAR = [
    "(function () {",
    "    const auth = pm.request.auth;",
    "    const user = auth && auth.type === 'basic' ? (auth.parameters().get('username') || '') : null;",
    "    const admin = pm.variables.get('adminUser') || 'admin';",
    "    if (auth && auth.type === 'basic' && pm.variables.replaceIn(user) === admin) { return; }",
    "    if (!auth || auth.type === 'inherit') { return; }",
    "    pm.cookies.jar().clear(pm.variables.replaceIn(pm.request.url.toString()), function () {});",
    "})();"]
col = {'info': {'name': 'decidiq p4-integration ORI and REST contracts',
                'description': 'openspec/specs/p4-integration: REQ-API-001/002/004 and REQ-ORI-001..004 as anonymous and admin calls on seeded objects. Generated by cov/tools/newman-flows/gen_dq_p4.py on the sig-pipeline/state branch.',
                'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
       'event': [{'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': JAR}}],
       'item': items, 'variable': [{'key': k, 'value': ''} for k in ('p4Body', 'p4PubMeeting', 'p4PrivMeeting')]}
out = os.path.join(sys.argv[1], 'tests/integration/decidiq-p4-ori-contracts.postman_collection.json')
json.dump(col, open(out, 'w'), indent=2); open(out, 'a').write('\n')
print(out, sum(len(g['item']) for g in items), 'requests')
