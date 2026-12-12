#!/usr/bin/env python3
"""versioniq-api-error-paths (cov-newman-c1, 12 Dec 2026).

Per resource: the admin call with input the app must refuse (status, OCS envelope, the message says why),
the same call as the non-admin (403 before any validation, no data) and anonymously (401), and where the
refused write touches a setting, a read-back that shows nothing changed. Setup/teardown copied from
versioniq-api-flows. Writes are #[PasswordConfirmationRequired]: account passwords, not app passwords.
Usage: gen_vq_errors.py <versioniq checkout>
"""
import json, sys, copy, os
repo = sys.argv[1]
P = os.path.join(repo, 'tests/postman')
flows = json.load(open(os.path.join(P, 'versioniq-api-flows.postman_collection.json')))
setup = next(i for i in flows['item'] if i['name'].startswith('00'))
teardown = next(i for i in flows['item'] if i['name'].startswith('99'))
API = '/ocs/v2.php/apps/versioniq/api/'

def req(name, method, path, body=None, who='admin', tests=()):
    url = '{{base_url}}' + API + path
    q = ''
    if '?' in path:
        path, q = path.split('?', 1)
    r = {'method': method,
         'header': [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'},
                    {'key': 'Content-Type', 'value': 'application/json'}],
         'url': {'raw': url, 'host': ['{{base_url}}'], 'path': (API + path).strip('/').split('/')}}
    if q:
        r['url']['query'] = [{'key': k, 'value': v} for k, v in (p.split('=', 1) for p in q.split('&'))]
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    if who == 'admin' and method == 'GET':
        u, p = '{{admin_user}}', '{{admin_token}}'  # reads take the app password (no slow hash)
    elif who == 'admin':
        u, p = '{{admin_user}}', '{{admin_password}}'
    elif who == 'user' and method == 'GET':
        u, p = '{{user_name}}', '{{user_token}}'
    elif who == 'user':
        u, p = '{{user_name}}', '{{user_password}}'
    if who:
        r['auth'] = {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'},
                                                 {'key': 'password', 'value': p, 'type': 'string'}]}
    else:
        r['auth'] = {'type': 'noauth'}
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r,
            'event': [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': list(tests)}}]}

def t_err(code, phrase, extra=()):
    lines = [f'pm.test("answers {code}", function () {{', f'    pm.response.to.have.status({code});', '});',
             'pm.test("OCS failure envelope with a message that says why", function () {',
             '    const b = pm.response.json();',
             f'    pm.expect(b.ocs.meta.status).to.equal("failure");',
             f'    pm.expect(b.ocs.meta.statuscode).to.equal({code});',
             '    pm.expect(b.ocs.data).to.be.an("object");',
             '    pm.expect(b.ocs.data.message).to.be.a("string");',
             f'    pm.expect(b.ocs.data.message).to.include({json.dumps(phrase)});']
    lines += ['    ' + e for e in extra]
    return lines + ['});']

def t_user():
    return ['pm.test("the non-admin is refused with 403 before the input is looked at", function () {',
            '    pm.response.to.have.status(403);', '    const b = pm.response.json();',
            '    pm.expect(b.ocs.meta.statuscode).to.equal(403);',
            '    pm.expect(JSON.stringify(b.ocs.data)).to.not.include("must");', '});']

def t_anon():
    return ['pm.test("anonymous is refused with 401", function () {', '    pm.response.to.have.status(401);', '});',
            'pm.test("no data is returned", function () {',
            '    let b = null; try { b = pm.response.json(); } catch (e) { b = null; }',
            '    if (b && b.ocs) { pm.expect(b.ocs.data).to.satisfy(d => d === null || (Array.isArray(d) && d.length === 0) || Object.keys(d).length === 0 || d.message !== undefined); }',
            '});']

def t_read(expr, label):
    return [f'pm.test({json.dumps(label)}, function () {{', '    pm.response.to.have.status(200);',
            '    const d = pm.response.json().ocs.data;', f'    pm.expect({expr}).to.equal(true);', '});']

# (folder, [(method, path, body, code, phrase, extra_asserts)], [read-back (path, expr, label)])
CASES = [
    ('advisory triage', [
        ('POST', 'advisory-triage/dismiss', {}, 400, 'reason must be one of', ()),
        ('POST', 'advisory-triage/dismiss', {'appId': 'versioniq', 'advisoryId': 'GHSA-newm-an00-0000', 'reason': 'bogus'}, 400, 'reason must be one of', ()),
        ('POST', 'advisory-triage/reopen', {'appId': 'versioniq', 'advisoryId': 'GHSA-newm-an00-0000'}, 404, 'not in the stored advisory check', ()),
        ('POST', 'advisory-triage/assign', {'appId': 'versioniq', 'advisoryId': 'GHSA-newm-an00-0000'}, 404, 'not in the stored advisory check', ()),
    ], []),
    ('advisory feed', [
        ('POST', 'advisory/feed-copy', {}, 400, 'Choose a feed file', ()),
    ], []),
    ('apps restore', [
        ('POST', 'apps/newmanmissingapp/restore', {}, 409, 'no backup', ('pm.expect(b.ocs.data.code).to.equal("no_backup");',)),
    ], []),
    ('auto-update', [
        ('POST', 'auto-update/proposals/versioniq/approve', {}, 400, 'version is required', ()),
        ('POST', 'auto-update/proposals/versioniq/decline', {}, 400, 'version is required', ()),
        ('DELETE', 'auto-update/proposals/versioniq/decline/99.99.99', None, 404, 'not declined', ()),
        ('PUT', 'auto-update/groups', {'groups': 'notalist'}, 400, 'groups must be a list', ()),
    ], []),
    ('changelog', [
        ('POST', 'changelog/translate', {}, 400, 'Name a version and a language', ()),
    ], []),
    ('channel', [
        ('PUT', 'channel', {'channel': 'bogus'}, 400, 'Unknown release channel', ()),
        ('PUT', 'app/versioniq/channel', {'channel': 'bogus'}, 400, 'Unknown release channel', ()),
        ('PUT', 'app/Not-An-App!/channel', {'channel': 'beta'}, 400, 'Unknown app id', ()),
    ], [('channels', 'd.default !== "bogus" && d.channels.indexOf("bogus") === -1 && Object.values(d.apps).indexOf("bogus") === -1 && !Object.prototype.hasOwnProperty.call(d.apps, "Not-An-App!")', 'the refused channels were not stored')]),
    ('follow', [
        ('POST', 'follow', {'appId': 'Not-An-App!'}, 400, 'must be a Nextcloud app id', ()),
    ], [('release-alerts', '!d.follows.some(f => (f.appId || f) === "Not-An-App!")', 'nothing is followed')]),
    ('forges', [
        ('PUT', 'forges/forgejo', {'host': 'ftp://forge.invalid'}, 400, 'must be an https address', ()),
        ('PUT', 'forges/gitlab', {'host': 'https://user:pw@forge.invalid'}, 400, 'must be an https address', ()),
    ], [('forges/forgejo', 'd.host.indexOf("forge.invalid") === -1', 'the forgejo host is unchanged'),
        ('forges/gitlab', 'd.host.indexOf("forge.invalid") === -1', 'the gitlab host is unchanged')]),
    ('instances', [
        ('POST', 'instances', {}, 400, 'lowercase letters, digits and hyphens', ()),
        ('POST', 'instances', {'id': 'Not An Id'}, 400, 'lowercase letters, digits and hyphens', ()),
        ('PUT', 'instances/newman-missing', {'name': 'x'}, 404, 'No such connection', ()),
        ('DELETE', 'instances/newman-missing', None, 404, 'No such connection', ()),
    ], [('instances', '!d.instances.some(i => i.id === "newman-missing" || i.id === "Not An Id")', 'no connection was created')]),
    ('pats', [
        ('POST', 'pats', {}, 400, 'label, targetPattern and token are required', ()),
        ('PATCH', 'pats/999999999', {'label': 'x'}, 404, 'PAT not found', ()),
        ('DELETE', 'pats/999999999', None, 404, 'PAT not found', ()),
    ], []),
    ('readiness', [
        ('POST', 'readiness', {}, 400, 'Give a server major', ()),
    ], []),
    ('release alerts', [
        ('PUT', 'release-alerts/scope', {'scope': 'bogus'}, 400, 'must be forge, all or off', ()),
    ], [('release-alerts', '["forge", "all", "off"].indexOf(d.scope) !== -1', 'the scope is still a valid one')]),
    ('source binding', [
        ('POST', 'source/versioniq/bind', {}, 400, 'Unknown source kind', ()),
        ('POST', 'source/versioniq/bind', {'kind': 'bogus'}, 400, 'Unknown source kind', ()),
    ], []),
    ('successors', [
        ('POST', 'successors', {}, 400, 'Both apps must be app ids', ()),
    ], []),
    ('trusted sources', [
        ('POST', 'trusted-sources', {}, 422, 'Unknown forge', ()),
        ('DELETE', 'trusted-sources', {}, 400, 'A pattern is required', ()),
    ], []),
    ('upload', [
        ('POST', 'upload/inspect', {}, 400, 'Upload a .tar.gz app archive', ()),
        ('POST', 'upload/newman-missing-token/install', {}, 404, 'unknown or expired', ()),
    ], []),
    ('snapshots', [
        ('GET', 'snapshots/999999999/plan', None, 404, 'Snapshot not found', ()),
        ('POST', 'snapshots/999999999/run-log', {'phase': 'start'}, 404, 'Snapshot not found', ()),
    ], []),
]

folders = [setup]
for n, (folder, calls, reads) in enumerate(CASES, start=1):
    items = []
    for m, path, body, code, phrase, extra in calls:
        items.append(req(f'{m} {path} as admin is refused with {code}', m, path, body, 'admin', t_err(code, phrase, extra)))
    m, path, body = calls[0][0], calls[0][1], calls[0][2]
    items.append(req(f'{m} {path} as non-admin is refused with 403', m, path, body, 'user', t_user()))
    items.append(req(f'{m} {path} anonymously is refused with 401', m, path, body, None, t_anon()))
    for path, expr, label in reads:
        items.append(req(f'GET {path} after the refusals: {label}', 'GET', path, None, 'admin', t_read(expr, label)))
    folders.append({'name': f'{n * 5:02d} {folder}', 'item': items})
folders.append(teardown)

out = {'info': {'name': 'versioniq-api-error-paths',
                'description': 'Per resource: input the app must refuse (status, OCS envelope, message), the same call as non-admin (403) and anonymous (401), and a read-back that nothing changed. Generated by cov/tools/newman-flows/gen_vq_errors.py on sig-pipeline/state.',
                'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
       'item': folders, 'variable': copy.deepcopy(flows['variable'])}
dst = os.path.join(P, 'versioniq-api-error-paths.postman_collection.json')
json.dump(out, open(dst, 'w'), indent='\t', ensure_ascii=False)
open(dst, 'a').write('\n')
print(dst, sum(len(f['item']) for f in folders), 'requests')
