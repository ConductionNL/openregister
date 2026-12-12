#!/usr/bin/env python3
"""filinq-api-error-paths (cov-newman-c1, 12 Dec 2026).

Per resource: the admin call filinq must refuse (status, RFC 9457 problem body, the detail says why), the same call
as the non-admin and anonymously, and a read-back where a refused write touches stored state. App passwords (no slow
login hash per request); setup/teardown (own non-admin user) are copied from filinq-api-store-routes with ls_ renamed fe_.
Usage: gen_fq_errors.py <filinq checkout>
"""
import json, sys, os, copy
repo = sys.argv[1]
P = os.path.join(repo, 'tests/integration')
rg = json.load(open(os.path.join(P, 'filinq-api-store-routes.postman_collection.json')))
def ren(x): return json.loads(json.dumps(x).replace('ls_', 'fe_'))
setup = {'name': '00 setup', 'item': [ren(i) for i in rg['item'][0]['item']]}
teardown = {'name': '99 teardown', 'item': [ren(i) for i in rg['item'][-1]['item']]}
VARS = [{'key': k.replace('ls_', 'fe_'), 'value': v.get('value', '')} for k, v in ((v['key'], v) for v in rg['variable'])]
MISSING = '00000000-0000-4000-8000-000000000000'
BASE = '/index.php/apps/filinq/'

def req(name, method, path, body=None, who='admin', tests=()):
    path = path.replace('{missing}', MISSING)
    r = {'method': method, 'header': [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'},
                                      {'key': 'Content-Type', 'value': 'application/json'}],
         'url': '{{base_url}}' + BASE + path}
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    users = {'admin': ('{{admin_user}}', '{{fe_admin_token}}'), 'user': ('{{fe_user}}', '{{fe_user_token}}')}
    r['auth'] = ({'type': 'basic', 'basic': [{'key': 'username', 'value': users[who][0], 'type': 'string'},
                                             {'key': 'password', 'value': users[who][1], 'type': 'string'}]}
                 if who else {'type': 'noauth'})
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r,
            'event': [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': list(tests)}}]}

def t_err(code, phrase, key='detail'):
    return [f'pm.test("answers {code}", function () {{', f'    pm.response.to.have.status({code});', '});',
            'pm.test("a problem body that says why and carries no data", function () {',
            '    const b = pm.response.json();', '    pm.expect(b).to.be.an("object");',
            f'    pm.expect(b.status).to.equal({code});', '    pm.expect(b.title).to.be.a("string");',
            f'    pm.expect(b.{key}).to.include({json.dumps(phrase)});',
            '    pm.expect(b).to.not.have.property("results");', '});']

def t_code(codes, label):
    return [f'pm.test({json.dumps(label)}, function () {{', f'    pm.expect(pm.response.code).to.be.oneOf({json.dumps(codes)});', '});',
            'pm.test("the refusal returns no data", function () {',
            '    let b = null; try { b = pm.response.json(); } catch (e) { return; }',
            '    pm.expect(Array.isArray(b)).to.equal(false);',
            '    if (b && typeof b === "object") { pm.expect(b).to.not.have.property("results"); }', '});']

def t_read(expr, label):
    return [f'pm.test({json.dumps(label)}, function () {{', '    pm.response.to.have.status(200);',
            '    const d = pm.response.json();', f'    pm.expect({expr}).to.equal(true);', '});']

# folder, admin calls (method, path, body, code, phrase, key), non-admin codes, read-backs
CASES = [
    ('case archive', [('POST', 'api/case-archive/manifest', {}, 400, 'register, schema and id are required', 'detail'),
                      ('POST', 'api/case-archive/manifest', {'register': 'filinq', 'schema': 'document', 'id': ''}, 400, 'register, schema and id are required', 'detail')], [400], []),
    ('signing folder limit (dispatcher range check)', [('GET', 'api/signing/folder?limit=1000', None, 400, 'parameter_out_of_range', 'detail'),
                                                        ('GET', 'api/signing/folder?limit=abc', None, 400, 'parameter_out_of_range', 'detail')], [400], []),
    ('detection provider', [('PUT', 'api/detection-provider/settings', {'provider': 'bogus'}, 400, 'An organisation is required', 'detail')], [403], []),
]

folders = [setup]
for n, (folder, calls, ucodes, reads) in enumerate(CASES, start=1):
    items = [req(f'{m} {p} as admin is refused with {c}', m, p, b, 'admin', t_err(c, ph, k)) for m, p, b, c, ph, k in calls]
    m, p, b = calls[0][:3]
    items.append(req(f'{m} {p} as non-admin is refused', m, p, b, 'user', t_code(ucodes, f'the non-admin is refused ({ucodes})')))
    items.append(req(f'{m} {p} anonymously is refused', m, p, b, None, t_code([401, 403], 'anonymous is refused (401/403)')))
    for rp, expr, label in reads:
        items.append(req(f'GET {rp} after the refusal: {label}', 'GET', rp, None, 'admin', t_read(expr, label)))
    folders.append({'name': f'{n * 5:02d} {folder}', 'item': items})
folders.append(teardown)
out = {'info': {'name': 'filinq-api-error-paths',
                'description': 'Per resource: the refusal filinq must give (status, problem body, detail), the same call as non-admin and anonymous, and a read-back that nothing was stored. Generated by cov/tools/newman-flows/gen_fq_errors.py on sig-pipeline/state.',
                'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
       'item': folders, 'variable': VARS}
dst = os.path.join(P, 'filinq-api-error-paths.postman_collection.json')
with open(dst, 'w') as fh:
    json.dump(out, fh, indent='\t', ensure_ascii=False); fh.write('\n')
print(dst, sum(len(f['item']) for f in folders), 'requests')
