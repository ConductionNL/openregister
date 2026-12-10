"""decidiq-api-v1: the public /api/v1 API (health, decision types, generic resources, integration decisions) and the step-down schedule export.

Usage: python3 gen_dc_v1.py <decidiq checkout>
"""
import json, sys, os
API = '{{baseUrl}}/index.php/apps/decidiq/api'
OCS = '{{baseUrl}}/ocs/v2.php'
MISSING = '00000000-0000-4000-8000-000000000000'
items = []; folder = None

def auth(who):
    if who == 'anon': return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{adminUser}}', '{{adminPass}}'), 'user-pw': ('{{v1_user}}', '{{v1_password}}'),
            'admin': ('{{adminUser}}', '{{v1_admin_token}}'), 'user': ('{{v1_user}}', '{{v1_user_token}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}

def group(n):
    global folder
    folder = {'name': n, 'item': []}; items.append(folder)

def req(name, who, method, url, tests, body=None, pre=None, headers=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    for k, v in (headers or {}).items(): h.append({'key': k, 'value': v})
    r = {'method': method, 'header': h, 'url': url, 'auth': auth(who)}
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'}); r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip().split('\n')}}]
    if pre: ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip().split('\n')}})
    folder['item'].append({'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'event': ev, 'request': r})

def st(codes, extra=''):
    codes = codes if isinstance(codes, list) else [codes]
    return "pm.test('status %s', () => pm.expect(pm.response.code).to.be.oneOf(%s));\n%s" % ('/'.join(map(str, codes)), json.dumps(codes), extra)
J = "const b = pm.response.json();\n"
MSG = J + "pm.test('says why', () => pm.expect(b.message).to.be.a('string').and.not.empty);\n"
NODATA = "pm.test('no data', () => { const t = pm.response.text(); pm.expect(t).to.not.include('Newman v1'); pm.expect(t).to.not.include('results'); });\n"
def anon(name, method, url, body=None):
    req(name + ' - anonymous 401', 'anon', method, url, st(401, NODATA), body=body)

group('00 setup')
req('create the non-admin user', 'admin-pw', 'POST', OCS + '/cloud/users?format=json', st([200, 400]),
    body={'userid': '{{v1_user}}', 'password': '{{v1_password}}'},
    pre="pm.collectionVariables.set('v1_user', 'newman-v1-user');\npm.collectionVariables.set('v1_password', 'Newman-V1-Pass-2026x');\npm.collectionVariables.set('v1_tag', 'newman-v1-' + Date.now());")
for who, var, name in (('admin-pw', 'v1_admin_token', 'app password for the admin'), ('user-pw', 'v1_user_token', 'first login of the v1 user, app password')):
    req(name, who, 'GET', OCS + '/core/getapppassword?format=json',
        st(200, "const t = pm.response.json().ocs.data.apppassword;\npm.test('a token', () => pm.expect(t).to.be.a('string').and.not.empty);\npm.collectionVariables.set('%s', t);" % var))
req('the user is no admin', 'user', 'GET', OCS + '/cloud/user?format=json',
    st(200, "pm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))

group('01 health and decision types')
req('health, anonymous (public probe)', 'anon', 'GET', API + '/v1/health',
    st(200, J + "pm.test('ok, OpenRegister connected', () => { pm.expect(b.status).to.eql('ok'); pm.expect(b.openregister).to.eql('connected'); pm.expect(b.version).to.be.a('string').and.not.empty; });"))
req('health preflight, anonymous', 'anon', 'OPTIONS', API + '/v1/health',
    st(200, "pm.test('allows GET', () => pm.expect(pm.response.headers.get('Access-Control-Allow-Methods')).to.include('GET'));"), headers={'Origin': 'https://consumer.example.test'})
req('decision types', 'user', 'GET', API + '/v1/decision-types',
    st(200, J + "pm.test('the shipped vocabulary', () => { pm.expect(b.types).to.be.an('array'); ['motion', 'amendment', 'resolution', 'contract-termination'].forEach(t => pm.expect(b.types).to.include(t)); });"))
anon('decision types', 'GET', API + '/v1/decision-types')

group('02 governance bodies (the writable resource)')
req('create without the required fields - 400', 'admin', 'POST', API + '/v1/governance-bodies',
    st(400, MSG + "pm.test('names the missing fields', () => pm.expect(b.message).to.include('bodyType'));"), body={'name': 'Newman v1 incomplete'})
req('create with a bodyType outside the list - 400', 'admin', 'POST', API + '/v1/governance-bodies',
    st(400, MSG + "pm.test('lists the allowed values', () => pm.expect(b.message).to.include('legislative'));"), body={'name': 'Newman v1 bad type', 'bodyType': 'council', 'domain': 'newman-v1'})
req('create a governance body', 'admin', 'POST', API + '/v1/governance-bodies',
    st(201, J + "pm.test('stored', () => { pm.expect(b.id).to.match(/^[0-9a-f-]{36}$/); pm.expect(b.name).to.eql('Newman v1 body ' + pm.collectionVariables.get('v1_tag')); pm.expect(b.bodyType).to.eql('legislative'); });\npm.collectionVariables.set('v1_body', b.id);"),
    body={'name': 'Newman v1 body {{v1_tag}}', 'bodyType': 'legislative', 'domain': 'newman-v1'})
req('read it back', 'admin', 'GET', API + '/v1/governance-bodies/{{v1_body}}',
    st(200, J + "pm.test('the body', () => { pm.expect(b.id).to.eql(pm.collectionVariables.get('v1_body')); pm.expect(b.domain).to.eql('newman-v1'); });"))
req('list governance bodies', 'admin', 'GET', API + '/v1/governance-bodies?_limit=100',
    st(200, J + "pm.test('paginated envelope', () => { ['total', 'page', 'pages'].forEach(k => pm.expect(b[k]).to.be.a('number')); pm.expect(b.results).to.be.an('array'); });\npm.test('lists ours', () => pm.expect(b.results.map(r => r.id)).to.include(pm.collectionVariables.get('v1_body')));"))
req('list with a bad page - 400', 'admin', 'GET', API + '/v1/governance-bodies?_page=0',
    st(400, MSG + "pm.test('pagination', () => pm.expect(b.message).to.include('pagination'));"))
req('update it', 'admin', 'PUT', API + '/v1/governance-bodies/{{v1_body}}',
    st(200, J + "pm.test('renamed in place', () => { pm.expect(b.id).to.eql(pm.collectionVariables.get('v1_body')); pm.expect(b.name).to.eql('Newman v1 body renamed'); });"),
    body={'name': 'Newman v1 body renamed', 'bodyType': 'legislative', 'domain': 'newman-v1'})
req('update with an empty body - 400', 'admin', 'PUT', API + '/v1/governance-bodies/{{v1_body}}',
    st(400, MSG + "pm.test('empty body', () => pm.expect(b.message).to.eql('Empty body'));"), body={})
req('the rename is stored', 'admin', 'GET', API + '/v1/governance-bodies/{{v1_body}}',
    st(200, J + "pm.test('renamed', () => pm.expect(b.name).to.eql('Newman v1 body renamed'));"))
req('an unknown id - 404, not 500', 'admin', 'GET', API + '/v1/governance-bodies/' + MISSING,
    st(404, MSG + "pm.test('not found', () => pm.expect(b.message).to.eql('Not found'));"))
req('an unknown resource - 404', 'admin', 'GET', API + '/v1/newman-unknown',
    st(404, MSG + "pm.test('unknown resource', () => pm.expect(b.message).to.eql('Unknown resource'));"))
req('meetings are not writable - 404', 'admin', 'POST', API + '/v1/meetings',
    st(404, MSG + "pm.test('unknown resource', () => pm.expect(b.message).to.eql('Unknown resource'));"), body={'title': 'Newman v1'})
req('meetings are not writable by PUT either - 404', 'admin', 'PUT', API + '/v1/meetings/' + MISSING,
    st(404, MSG), body={'title': 'Newman v1'})
req('collection preflight', 'admin', 'OPTIONS', API + '/v1/governance-bodies',
    st(200, "pm.test('CORS methods and headers', () => { pm.expect(pm.response.headers.get('Access-Control-Allow-Methods')).to.include('GET'); pm.expect(pm.response.headers.get('Access-Control-Allow-Headers')).to.include('Authorization'); });"), headers={'Origin': 'https://consumer.example.test'})
req('item preflight', 'admin', 'OPTIONS', API + '/v1/governance-bodies/{{v1_body}}',
    st(200, "pm.test('CORS methods', () => pm.expect(pm.response.headers.get('Access-Control-Allow-Methods')).to.include('GET'));"), headers={'Origin': 'https://consumer.example.test'})
req('a non-admin cannot rename it - 403 (OpenRegister RBAC)', 'user', 'PUT', API + '/v1/governance-bodies/{{v1_body}}',
    st(403, NODATA + "pm.test('names the refusal', () => pm.expect(pm.response.json().message).to.include('does not have permission'));"), body={'name': 'Newman v1 hijacked', 'bodyType': 'legislative', 'domain': 'newman-v1'})
req('still renamed by the admin only', 'admin', 'GET', API + '/v1/governance-bodies/{{v1_body}}',
    st(200, J + "pm.test('unchanged', () => pm.expect(b.name).to.eql('Newman v1 body renamed'));"))
for m, path, body in (('GET', '/v1/governance-bodies', None), ('GET', '/v1/governance-bodies/{{v1_body}}', None),
                      ('POST', '/v1/governance-bodies', {'name': 'x'}), ('PUT', '/v1/governance-bodies/{{v1_body}}', {'name': 'x'})):
    anon('%s %s' % (m, path), m, API + path, body)

group('03 step-down schedule export')
EXP = API + '/governance-bodies/{{v1_body}}/step-down-schedule/export'
req('export without a publication date - 400', 'admin', 'GET', EXP,
    st(400, MSG + "pm.test('asks for the date format', () => pm.expect(b.message).to.include('YYYY-MM-DD'));"))
req('export with a depublication before the publication - 400', 'admin', 'GET', EXP + '?publicationDate=2026-12-10&depublicationDate=2026-12-01',
    st(400, MSG + "pm.test('names both dates', () => { pm.expect(b.message).to.include('2026-12-01'); pm.expect(b.message).to.include('2026-12-10'); });"))
req('export of an unknown body - 404', 'admin', 'GET', API + '/governance-bodies/' + MISSING + '/step-down-schedule/export?publicationDate=2026-12-10',
    st(404, MSG))
req('export the schedule - a dated PDF, or 503 without filinq', 'admin', 'GET', EXP + '?publicationDate=2026-12-10&window=all',
    st([200, 503], "if (pm.response.code === 200) { pm.test('a PDF named after the body and the date', () => { pm.expect(pm.response.headers.get('Content-Type')).to.include('application/pdf'); pm.expect(pm.response.headers.get('Content-Disposition')).to.include('step-down-schedule-newman-v1-body-renamed-2026-12-10.pdf'); pm.expect(pm.response.stream.slice(0, 5).toString()).to.eql('%PDF-'); }); }\nelse { pm.test('says filinq is needed', () => pm.expect(pm.response.json().message).to.include('filinq')); }"))
req('a non-admin may export it too (governance bodies are readable to every user)', 'user', 'GET', EXP + '?publicationDate=2026-12-10',
    st([200, 503], "if (pm.response.code === 200) { pm.test('a PDF', () => pm.expect(pm.response.headers.get('Content-Type')).to.include('application/pdf')); }"))
anon('export', 'GET', EXP + '?publicationDate=2026-12-10')

group('04 integration decisions')
req('raise without the required fields - 400', 'admin', 'POST', API + '/v1/decisions',
    st(400, MSG + "pm.test('names them', () => ['decisionType', 'title', 'text', 'decisionDate'].forEach(f => pm.expect(b.message).to.include(f)));"), body={})
req('raise with a date that is no date-time - 422', 'admin', 'POST', API + '/v1/decisions',
    st(422, MSG + "pm.test('names the format', () => pm.expect(b.message).to.include('date-time'));"),
    body={'decisionType': 'resolution', 'title': 'Newman v1', 'text': 'x', 'decisionDate': '2026-12-10'})
req('raise a decision', 'admin', 'POST', API + '/v1/decisions',
    st(201, J + "pm.test('created', () => { pm.expect(b.success).to.eql(true); pm.expect(b.created).to.eql(true); pm.expect(b.decisionId).to.match(/^[0-9a-f-]{36}$/); });\npm.collectionVariables.set('v1_decision', b.decisionId);"),
    body={'decisionType': 'resolution', 'title': 'Newman v1 decision {{v1_tag}}', 'text': 'Raised by the newman v1 collection.', 'decisionDate': '2026-12-10T10:00:00+00:00', 'externalReference': '{{v1_tag}}'})
req('its outcome, pending', 'admin', 'GET', API + '/v1/decisions/{{v1_decision}}/outcome',
    st(200, J + "pm.test('the envelope', () => { pm.expect(b.decisionId).to.eql(pm.collectionVariables.get('v1_decision')); pm.expect(b.decisionType).to.eql('resolution'); pm.expect(b.decidedAt).to.eql(null); pm.expect(b.signed).to.eql(false); pm.expect(b.signers).to.eql([]); pm.expect(b.externalReference).to.eql(pm.collectionVariables.get('v1_tag')); });"))
req('outcome of an unknown decision - 404', 'admin', 'GET', API + '/v1/decisions/' + MISSING + '/outcome', st(404, MSG))
req('the decision through the generic read', 'admin', 'GET', API + '/v1/decisions/{{v1_decision}}',
    st(200, J + "pm.test('the decision', () => { pm.expect(b.id).to.eql(pm.collectionVariables.get('v1_decision')); pm.expect(b.decisionType).to.eql('resolution'); });"))
req('the same id is no motion - 404', 'admin', 'GET', API + '/v1/motions/{{v1_decision}}',
    st(404, MSG + "pm.test('not found', () => pm.expect(b.message).to.eql('Not found'));"))
req('subscribe without a callback - 400', 'admin', 'POST', API + '/v1/decisions/{{v1_decision}}/subscriptions',
    st(400, MSG + "pm.test('names callbackUrl', () => pm.expect(b.message).to.include('callbackUrl'));"), body={})
req('subscribe a plain-http callback - 403 (anti-SSRF)', 'admin', 'POST', API + '/v1/decisions/{{v1_decision}}/subscriptions',
    st(403, MSG), body={'callbackUrl': 'http://consumer.example.test/hook'})
req('subscribe a loopback callback - 403 (anti-SSRF)', 'admin', 'POST', API + '/v1/decisions/{{v1_decision}}/subscriptions',
    st(403, MSG), body={'callbackUrl': 'https://127.0.0.1/hook'})
req('subscribe a public https callback - registered, or 403 where the integriq registry does not know it', 'admin', 'POST', API + '/v1/decisions/{{v1_decision}}/subscriptions',
    st([201, 403], J + "if (pm.response.code === 201) { pm.test('registered', () => { pm.expect(b.success).to.eql(true); pm.expect(b.decisionId).to.eql(pm.collectionVariables.get('v1_decision')); pm.expect(b.callbackUrl).to.eql('https://consumer.example.test/hook'); }); }\nelse { pm.test('says why', () => pm.expect(b.message).to.be.a('string').and.not.empty); }"),
    body={'callbackUrl': 'https://consumer.example.test/hook'})
req('subscribe on an unknown decision - 404', 'admin', 'POST', API + '/v1/decisions/' + MISSING + '/subscriptions',
    st([404, 403], MSG), body={'callbackUrl': 'https://consumer.example.test/hook'})
req('another user cannot attach a callback - 403', 'user', 'POST', API + '/v1/decisions/{{v1_decision}}/subscriptions',
    st(403, MSG), body={'callbackUrl': 'https://consumer.example.test/other'})
req('another user cannot read the outcome', 'user', 'GET', API + '/v1/decisions/{{v1_decision}}/outcome',
    st([403, 404], NODATA + "pm.test('no envelope', () => pm.expect(pm.response.text()).to.not.include('signers'));"))
for m, path, body in (('POST', '/v1/decisions', {'decisionType': 'resolution'}), ('GET', '/v1/decisions/{{v1_decision}}/outcome', None),
                      ('POST', '/v1/decisions/{{v1_decision}}/subscriptions', {'callbackUrl': 'https://consumer.example.test/hook'})):
    anon('%s %s' % (m, path), m, API + path, body)

group('99 teardown')
req('delete the decision', 'admin', 'DELETE', '{{baseUrl}}/index.php/apps/openregister/api/objects/decidiq/decision/{{v1_decision}}', st([200, 204, 404]))
req('delete the governance body', 'admin', 'DELETE', '{{baseUrl}}/index.php/apps/openregister/api/objects/decidiq/governance-body/{{v1_body}}', st([200, 204, 404]))
req('revoke the user app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('delete the user', 'admin-pw', 'DELETE', OCS + '/cloud/users/{{v1_user}}?format=json', st([200, 404]))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

coll = {'info': {'name': 'decidiq-api-v1', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': "decidiq's public /api/v1 API and the step-down schedule export: health (public) and decision types; the generic resource API with governance bodies as its one writable resource (create, read, list, update, refusals, unknown id 404, unknown and read-only resources, CORS preflights, a non-admin cannot rename, anonymous 401); integration decisions (raise, outcome, generic read, motion-type mismatch, outcome subscriptions with the anti-SSRF refusals, another user refused). Seeds its own user, body and decision; teardown removes them. Generated by gen_dc_v1.py (cov-newman-5)."},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in ('v1_user', 'v1_password', 'v1_tag', 'v1_admin_token', 'v1_user_token', 'v1_body', 'v1_decision')]}
out = os.path.join(sys.argv[1], 'tests/integration/decidiq-api-v1.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
