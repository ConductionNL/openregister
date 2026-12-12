#!/usr/bin/env python3
"""launchpad-api-error-paths (cov-newman-c1, 12 Dec 2026).

Per resource: the admin call launchpad must refuse or flag (status, the JSON error field says why), the same call as
the non-admin and anonymously, with app passwords. Setup/teardown and variables are copied from
launchpad-api-reach-read (own non-admin user). Usage: gen_lp_errors.py <launchpad checkout>
"""
import json, sys, os, copy
repo = sys.argv[1]
P = os.path.join(repo, 'tests/integration')
src = json.load(open(os.path.join(P, 'launchpad-api-reach-read.postman_collection.json')))
setup = copy.deepcopy(src['item'][0]); setup['name'] = '00 setup'
teardown = copy.deepcopy(src['item'][-1]); teardown['name'] = '99 teardown'
BASE = '/index.php/apps/launchpad/'

def req(name, method, path, body=None, who='admin', tests=()):
    r = {'method': method, 'header': [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'},
                                      {'key': 'Content-Type', 'value': 'application/json'}],
         'url': '{{baseUrl}}' + BASE + path}
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    users = {'admin': ('{{adminUser}}', '{{admin_token}}'), 'user': ('{{reach_user}}', '{{user_token}}')}
    r['auth'] = ({'type': 'basic', 'basic': [{'key': 'username', 'value': users[who][0], 'type': 'string'},
                                             {'key': 'password', 'value': users[who][1], 'type': 'string'}]}
                 if who else {'type': 'noauth'})
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r,
            'event': [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': list(tests)}}]}

def t_err(code, expr, label):
    return [f'pm.test("answers {code}", function () {{', f'    pm.response.to.have.status({code});', '});',
            f'pm.test({json.dumps(label)}, function () {{', '    const b = pm.response.json();',
            '    pm.expect(b).to.be.an("object");', f'    pm.expect({expr}).to.equal(true);',
            '    pm.expect(b).to.not.have.property("entries");', '    pm.expect(b).to.not.have.property("results");', '});']

def t_codes(codes, label):
    return [f'pm.test({json.dumps(label)}, function () {{', f'    pm.expect(pm.response.code).to.be.oneOf({json.dumps(codes)});', '});',
            'pm.test("the refusal returns no data", function () {',
            '    let b = null; try { b = pm.response.json(); } catch (e) { return; }',
            '    if (b && typeof b === "object") { pm.expect(b).to.not.have.property("entries"); pm.expect(b).to.not.have.property("results"); }', '});']

# folder, [(method, path, body, code, expr, label)], (non-admin codes, label)
CASES = [
    ('colleague activity', [('GET', 'api/colleague-activity?limit=abc', None, 400, 'b.error === "limit_not_a_number"', 'a limit that is no number is a 400 (was a framework 500 page)')],
     ([400], 'the non-admin gets the same 400')),
    ('work packages', [('GET', 'api/work-packages?limit=1000', None, 400, 'b.error === "parameter_out_of_range" && b.parameter === "limit" && b.min === 1 && b.max === 500', 'a limit above 500 is a 400 naming the range (was a framework 500 page)'),
                       ('GET', 'api/work-packages?limit=abc', None, 400, 'b.error === "parameter_out_of_range" && b.value === 0', 'a limit that is no number is a 400 (was a framework 500 page)')],
     ([400], 'the non-admin gets the same 400')),
    ('people', [('GET', 'api/people?limit=-1', None, 400, 'typeof b.error === "string" && b.error.indexOf("limit must be between") === 0', 'the error names the allowed range')],
     ([400], 'the non-admin gets the same 400')),
    ('widget picker', [('POST', 'api/widget-picker/proposal', {}, 400, 'b.message === "Describe what you need"', 'the message asks for a description')],
     ([400, 403], 'the non-admin is refused')),
    ('iframe tile', [('POST', 'api/iframe/validate-url', {}, 200, 'b.valid === false && b.errors.indexOf("url_required") !== -1 && b.errors.indexOf("title_required") !== -1', 'an empty tile is invalid: url and title required'),
                     ('POST', 'api/iframe/framable', {}, 200, 'b.framable === false && b.reason === "url_required"', 'nothing to frame without a url')],
     ([200, 403], 'the non-admin gets the validation or a refusal')),
    ('live tile', [('POST', 'api/livetile/validate-source', {}, 200, 'b.valid === false && b.errors.indexOf("invalid_source_mode") !== -1', 'a source without a mode is invalid'),
                   ('GET', 'api/livetile/999999999', None, 403, 'b.status === "error" && b.error === "forbidden"', 'an unknown tile is refused, not disclosed')],
     ([200, 403], 'the non-admin gets the validation or a refusal')),
    ('health ping tile', [('GET', 'api/health-ping/999999999', None, 403, 'b.status === "error" && b.error === "forbidden"', 'an unknown tile is refused, not disclosed')],
     ([403, 404], 'the non-admin is refused')),
    ('weather tile', [('GET', 'api/weather/999999999', None, 403, 'b.status === "error" && b.error === "forbidden"', 'an unknown tile is refused, not disclosed')],
     ([403, 404], 'the non-admin is refused')),
]
folders = [setup]
for n, (folder, calls, (ucodes, ulabel)) in enumerate(CASES, start=1):
    items = [req(f'{m} {p} as admin answers {c}', m, p, b, 'admin', t_err(c, e, l)) for m, p, b, c, e, l in calls]
    m, p, b = calls[0][:3]
    items.append(req(f'{m} {p} as non-admin', m, p, b, 'user', t_codes(ucodes, ulabel)))
    items.append(req(f'{m} {p} anonymously is refused', m, p, b, None, t_codes([401, 403], 'anonymous is refused (401/403)')))
    folders.append({'name': f'{n * 5:02d} {folder}', 'item': items})
folders.append(teardown)
out = {'info': {'name': 'launchpad-api-error-paths',
                'description': 'Per resource: input launchpad must refuse or flag (status, error field), the same call as non-admin and anonymous. Generated by cov/tools/newman-flows/gen_lp_errors.py on sig-pipeline/state.',
                'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
       'item': folders, 'variable': copy.deepcopy(src['variable'])}
dst = os.path.join(P, 'launchpad-api-error-paths.postman_collection.json')
with open(dst, 'w') as fh:
    json.dump(out, fh, indent='\t', ensure_ascii=False); fh.write('\n')
print(dst, sum(len(f['item']) for f in folders), 'requests')
