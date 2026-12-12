#!/usr/bin/env python3
"""planninq-api-error-paths (cov-newman-c1, 12 Dec 2026).

Per resource with a refusable input: the admin refusal planninq gives (status, problem body, why), the same call as
the non-admin and anonymously, and the lenient answers pinned where planninq deliberately accepts (idempotent label
delete, key-available on a bad key). Setup/teardown are copied from planninq-api-reach-read with reach_ renamed ep_.
Usage: gen_pn_errors.py <planninq checkout>
"""
import json, sys, os
repo = sys.argv[1]
P = os.path.join(repo, 'tests/integration')
rr = json.load(open(os.path.join(P, 'planninq-api-reach-read.postman_collection.json')))
def ren(x): return json.loads(json.dumps(x).replace('reach_', 'ep_').replace('newman-reach-user', 'newman-ep-user').replace('Newman-Reach-User', 'Newman-Ep-User'))
setup = ren(rr['item'][0]); teardown = ren(rr['item'][-1])
variables = ren(rr['variable'])
MISSING = '00000000-0000-4000-8000-000000000000'
LONG = 'newman-long-key-' + 'a' * 58          # 74 characters: 'pref_' + 64 was a 500 page before planninq used the 59 cut
BASE = '/index.php/apps/planninq/'
WHO = {'admin': ('{{admin_user}}', '{{admin_token}}'), 'user': ('{{ep_user}}', '{{user_token}}')}

def req(name, method, path, body=None, who='admin', tests=()):
    r = {'method': method, 'header': [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'},
                                      {'key': 'Content-Type', 'value': 'application/json'}],
         'url': '{{base_url}}' + BASE + path.replace('{missing}', MISSING)}
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': body if isinstance(body, str) else json.dumps(body)}
    r['auth'] = ({'type': 'basic', 'basic': [{'key': 'username', 'value': WHO[who][0], 'type': 'string'},
                                             {'key': 'password', 'value': WHO[who][1], 'type': 'string'}]} if who else {'type': 'noauth'})
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r,
            'event': [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': list(tests)}}]}

def t_problem(code, phrase, key='detail'):
    return [f'pm.test("answers {code}", function () {{', f'    pm.response.to.have.status({code});', '});',
            'pm.test("a problem body that says why", function () {', '    const b = pm.response.json();',
            '    pm.expect(b).to.be.an("object");', f'    pm.expect(b.status).to.equal({code});',
            '    pm.expect(b.title).to.be.a("string").and.not.empty;', f'    pm.expect(String(b.{key})).to.include({json.dumps(phrase)});', '});']

def t_status(code, label):
    return [f'pm.test({json.dumps(label)}, function () {{', f'    pm.response.to.have.status({code});', '});']

def t_anon():
    return ['pm.test("anonymous is refused with 401", function () {', '    pm.response.to.have.status(401);', '});',
            'pm.test("the refusal says why and carries no data", function () {', '    const b = pm.response.json();',
            '    pm.expect(b.status).to.equal(401);', '    pm.expect(b.message || b.detail).to.be.a("string").and.not.empty;',
            '    pm.expect(b).to.not.have.property("value");', '    pm.expect(b).to.not.have.property("success");', '});']

def t_json(code, label, *exprs):
    return [f'pm.test({json.dumps(label)}, function () {{', f'    pm.response.to.have.status({code});', '    const b = pm.response.json();'] + \
           [f'    pm.expect({e}).to.equal(true);' for e in exprs] + ['});']

F = []
F.append(('preferences', [
    req('PUT /api/preferences/{key} with a key that sanitises to nothing is 400 (admin)', 'PUT', 'api/preferences/!!!', {'value': 'x'}, 'admin', t_problem(400, 'Invalid key')),
    req('PUT /api/preferences/{key} with a key that sanitises to nothing is 400 (non-admin)', 'PUT', 'api/preferences/!!!', {'value': 'x'}, 'user', t_problem(400, 'Invalid key')),
    req('GET /api/preferences/{key} with a key that sanitises to nothing is 400', 'GET', 'api/preferences/___', None, 'admin', t_problem(400, 'Invalid key')),
    req('PUT /api/preferences/{key} with an object value is refused 400 (value must be a string)', 'PUT', 'api/preferences/newman-ep-pref', {'value': {'a': 1}}, 'admin',
        t_status(400, 'an object value is refused with 400') + ['pm.test("nothing is echoed back as stored", function () {', '    pm.expect(pm.response.text()).to.not.include("\\"value\\"");', '});']),
    req('GET /api/preferences/{key} after the refused write: nothing was stored', 'GET', 'api/preferences/newman-ep-pref', None, 'admin', t_json(200, 'still unset', 'b.value === null')),
    req('PUT /api/preferences/{key} with a 74-character key stores it (no 500)', 'PUT', 'api/preferences/' + LONG, {'value': 'long'}, 'admin', t_json(200, 'stored', "b.value === 'long'")),
    req('GET /api/preferences/{key} with the 74-character key reads it back', 'GET', 'api/preferences/' + LONG, None, 'admin', t_json(200, 'read back', "b.value === 'long'")),
    req('GET /api/preferences/{key} with the 74-character key as the non-admin is their own (unset)', 'GET', 'api/preferences/' + LONG, None, 'user', t_json(200, 'per user', 'b.value === null')),
    req('PUT /api/preferences/{key} clears the 74-character key', 'PUT', 'api/preferences/' + LONG, {'value': ''}, 'admin', t_json(200, 'cleared', 'b.value === null')),
    req('PUT /api/preferences/{key} anonymously is refused', 'PUT', 'api/preferences/' + LONG, {'value': 'x'}, None, t_anon()),
]))
F.append(('store publish', [
    req('POST /api/store/publish without a slug is refused 403 forbidden (admin)', 'POST', 'api/store/publish', {}, 'admin',
        t_status(403, 'answers 403') + ['pm.test("the refusal names the outcome", function () {', '    const b = pm.response.json();',
                                        '    pm.expect(b.status).to.equal(403);', '    pm.expect(b.outcome).to.equal("forbidden");', '});']),
    req('POST /api/store/publish as the non-admin is refused 403', 'POST', 'api/store/publish', {}, 'user', t_status(403, 'answers 403')),
    req('POST /api/store/publish anonymously is refused', 'POST', 'api/store/publish', {}, None, t_anon()),
]))
F.append(('project key availability', [
    req('GET /api/projects/key-available without a key: not valid, not available', 'GET', 'api/projects/key-available', None, 'admin',
        t_json(200, 'no key is neither valid nor available', 'b.valid === false', 'b.available === false')),
    req('GET /api/projects/key-available with a key of punctuation: not valid', 'GET', 'api/projects/key-available?key=!!', None, 'user',
        t_json(200, 'a punctuation key is not valid', 'b.valid === false', 'b.available === false')),
    req('GET /api/projects/key-available anonymously is refused', 'GET', 'api/projects/key-available?key=ABC', None, None, t_anon()),
]))
F.append(('unknown project and portfolio', [
    req('GET /api/projects/{id}/timeline of an unknown project is 403 (no existence leak)', 'GET', 'api/projects/{missing}/timeline', None, 'admin', t_problem(403, 'Project not found or not accessible')),
    req('GET /api/projects/{id}/flow of an unknown project is 403 (no existence leak)', 'GET', 'api/projects/{missing}/flow', None, 'admin', t_problem(403, 'Project not found or not accessible')),
    req('GET /api/portfolios/{id}/flow of an unknown portfolio is 403 (no existence leak)', 'GET', 'api/portfolios/{missing}/flow', None, 'admin', t_problem(403, 'Portfolio not found or not accessible')),
    req('GET /api/projects/{id}/timeline as the non-admin is 403 with the same detail', 'GET', 'api/projects/{missing}/timeline', None, 'user', t_problem(403, 'Project not found or not accessible')),
    req('GET /api/portfolios/{id}/flow anonymously is refused', 'GET', 'api/portfolios/{missing}/flow', None, None, t_anon()),
]))
F.append(('labels', [
    req('DELETE /api/labels/{id} of an unknown label is idempotent: success, no task touched', 'DELETE', 'api/labels/{missing}', None, 'admin',
        t_json(200, 'nothing to remove', 'b.success === true', 'b.tasksUpdated === 0')),
    req('DELETE /api/labels/{id} anonymously is refused', 'DELETE', 'api/labels/{missing}', None, None, t_anon()),
]))
items = [setup] + [{'name': f'{(n + 1) * 10:02d} {name}', 'item': it} for n, (name, it) in enumerate(F)] + [teardown]
out = {'info': {'name': 'planninq-api-error-paths',
                'description': 'Per resource with a refusable input: the refusal planninq gives (status, problem body, why), the same call as non-admin and anonymous, a read-back that nothing was stored, and the deliberate lenient answers pinned. Generated by cov/tools/newman-flows/gen_pn_errors.py on sig-pipeline/state.',
                'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
       'item': items, 'variable': variables}
open(os.path.join(P, 'planninq-api-error-paths.postman_collection.json'), 'w').write(json.dumps(out, indent='\t', ensure_ascii=False) + '\n')
print(sum(len(f['item']) for f in items), 'requests')
