"""launchpad-api-weather-visibility: weather provider admin settings and the visibility group picker.

Usage: python3 gen_lp_weather.py <launchpad checkout>
"""
import json, sys, os
API = '{{baseUrl}}/index.php/apps/launchpad/api'
OCS = '{{baseUrl}}/ocs/v2.php'
items = []; folder = None

def auth(who):
    if who == 'anon': return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{adminUser}}', '{{adminPassword}}'), 'user-pw': ('{{wv_user}}', '{{wv_password}}'),
            'admin': ('{{adminUser}}', '{{wv_admin_token}}'), 'user': ('{{wv_user}}', '{{wv_user_token}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}

def group(n):
    global folder
    folder = {'name': n, 'item': []}; items.append(folder)

def req(name, who, method, url, tests, body=None, pre=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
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
NOKEY = "pm.test('never echoes a key', () => pm.expect(pm.response.text()).to.not.include('newman-weather-key'));\n"

group('00 setup')

for who, var, name in (('admin-pw', 'wv_admin_token', 'app password for the admin'), ('user-pw', 'wv_user_token', 'first login of the weather-visibility user, app password')):
    if who == 'user-pw':
        req('create the non-admin user', 'admin-pw', 'POST', OCS + '/cloud/users?format=json', st([200, 400]),
            body={'userid': '{{wv_user}}', 'password': '{{wv_password}}'},
            pre="pm.collectionVariables.set('wv_user', 'newman-wv-user');\npm.collectionVariables.set('wv_password', 'Newman-Wv-Pass-2026x');\npm.collectionVariables.set('wv_group', 'newman-wv-' + Date.now());")
        req('create a group', 'admin-pw', 'POST', OCS + '/cloud/groups?format=json', st(200), body={'groupid': '{{wv_group}}', 'displayname': 'Newman visibility {{wv_group}}'})
        req('put the user in it', 'admin-pw', 'POST', OCS + '/cloud/users/{{wv_user}}/groups?format=json', st(200), body={'groupid': '{{wv_group}}'})
    req(name, who, 'GET', OCS + '/core/getapppassword?format=json',
        st(200, "const t = pm.response.json().ocs.data.apppassword;\npm.test('a token', () => pm.expect(t).to.be.a('string').and.not.empty);\npm.collectionVariables.set('%s', t);" % var))
req('the user is no admin', 'user', 'GET', OCS + '/cloud/user?format=json',
    st(200, "pm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))

group('01 weather provider (admin setting)')
req('read the setting', 'admin', 'GET', API + '/admin/weather-provider',
    st(200, J + "pm.test('shape', () => { pm.expect(b.providerUrl).to.be.a('string'); pm.expect(b.apiKeyConfigured).to.be.a('boolean'); pm.expect(b).to.not.have.property('apiKey'); });\npm.collectionVariables.set('wv_orig_url', b.providerUrl);\npm.collectionVariables.set('wv_orig_key', String(b.apiKeyConfigured));"))
req('a URL without a scheme - 400, nothing stored', 'admin', 'PUT', API + '/admin/weather-provider',
    st(400, J + "pm.test('says why', () => pm.expect(b.message).to.include('https://'));"), body={'providerUrl': 'ftp://weather.example.test'})
req('the refused URL was not stored', 'admin', 'GET', API + '/admin/weather-provider',
    st(200, J + "pm.test('unchanged', () => pm.expect(b.providerUrl).to.eql(pm.collectionVariables.get('wv_orig_url')));"))
req('set the provider URL (trimmed)', 'admin', 'PUT', API + '/admin/weather-provider',
    st(200, J + "pm.test('stored trimmed, key state untouched', () => { pm.expect(b.providerUrl).to.eql('https://weather.example.test/forecast'); pm.expect(String(b.apiKeyConfigured)).to.eql(pm.collectionVariables.get('wv_orig_key')); });"),
    body={'providerUrl': '  https://weather.example.test/forecast  '})
req('read it back', 'admin', 'GET', API + '/admin/weather-provider',
    st(200, J + "pm.test('persisted', () => pm.expect(b.providerUrl).to.eql('https://weather.example.test/forecast'));"))
KEYGUARD = "if (pm.collectionVariables.get('wv_orig_key') === 'true') { pm.test('skipped: this instance already has a weather API key, which is never overwritten', () => {}); } else {\n%s}"
req('set an API key - reported as configured, never returned', 'admin', 'PUT', API + '/admin/weather-provider',
    KEYGUARD % st(200, J + NOKEY + "pm.test('configured', () => pm.expect(b.apiKeyConfigured).to.eql(true));"),
    body={'apiKey': 'newman-weather-key'},
    pre="if (pm.collectionVariables.get('wv_orig_key') === 'true') { pm.request.body.raw = '{}'; }")
req('clear the API key', 'admin', 'PUT', API + '/admin/weather-provider',
    KEYGUARD % st(200, J + "pm.test('not configured', () => pm.expect(b.apiKeyConfigured).to.eql(false));"),
    body={'apiKey': ''},
    pre="if (pm.collectionVariables.get('wv_orig_key') === 'true') { pm.request.body.raw = '{}'; }")
for m in ('GET', 'PUT'):
    body = {'providerUrl': 'https://evil.example.test'} if m == 'PUT' else None
    req('%s as a non-admin - 403' % m, 'user', m, API + '/admin/weather-provider',
        st(403, "pm.test('no setting data', () => pm.expect(pm.response.text()).to.not.include('providerUrl'));"), body=body)
    req('%s anonymous - 401' % m, 'anon', m, API + '/admin/weather-provider',
        st(401, "pm.test('no setting data', () => pm.expect(pm.response.text()).to.not.include('providerUrl'));"), body=body)
req('the refused writes changed nothing', 'admin', 'GET', API + '/admin/weather-provider',
    st(200, J + "pm.test('still ours', () => pm.expect(b.providerUrl).to.eql('https://weather.example.test/forecast'));"))
req('restore the original URL', 'admin', 'PUT', API + '/admin/weather-provider',
    st(200, J + "pm.test('restored', () => pm.expect(b.providerUrl).to.eql(pm.collectionVariables.get('wv_orig_url')));"),
    body={'providerUrl': '{{wv_orig_url}}'})

group('02 visibility group picker')
req('admin sees every group, sorted', 'admin', 'GET', API + '/visibility/groups',
    st(200, J + "const ids = b.groups.map(g => g.id);\npm.test('every group, the new one too', () => { pm.expect(ids).to.include('admin'); pm.expect(ids).to.include(pm.collectionVariables.get('wv_group')); });\npm.test('id and display name', () => b.groups.forEach(g => { pm.expect(g.id).to.be.a('string'); pm.expect(g.displayName).to.be.a('string'); }));\npm.test('sorted by display name', () => { const n = b.groups.map(g => g.displayName.toLowerCase()); pm.expect(n).to.eql([...n].sort()); });\npm.test('the display name is shown', () => pm.expect(b.groups.find(g => g.id === pm.collectionVariables.get('wv_group')).displayName).to.include('Newman visibility'));"))
req('a non-admin sees only their own groups', 'user', 'GET', API + '/visibility/groups',
    st(200, J + "pm.test('exactly their one group', () => pm.expect(b.groups.map(g => g.id)).to.eql([pm.collectionVariables.get('wv_group')]));\npm.test('not the admin group', () => pm.expect(b.groups.map(g => g.id)).to.not.include('admin'));"))
req('anonymous - 401', 'anon', 'GET', API + '/visibility/groups',
    st(401, "pm.test('no groups', () => pm.expect(pm.response.text()).to.not.include('displayName'));"))

group('99 teardown')
req('revoke the user app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('delete the user', 'admin-pw', 'DELETE', OCS + '/cloud/users/{{wv_user}}?format=json', st([200, 404]))
req('delete the group', 'admin-pw', 'DELETE', OCS + '/cloud/groups/{{wv_group}}?format=json', st([200, 404]))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

coll = {'info': {'name': 'launchpad-api-weather-visibility', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': 'The weather provider admin setting (GET/PUT /api/admin/weather-provider) and the visibility group picker (GET /api/visibility/groups). The setting: read, a refused URL stores nothing, set and read back, the API key is reported but never returned (skipped when the instance already has a key, which is never overwritten), non-admin 403 and anonymous 401 change nothing, the original URL is restored. The picker: the admin sees every group sorted by display name, a non-admin only their own group, anonymous 401. Seeds its own user and group; teardown removes them. Generated by gen_lp_weather.py (cov-newman-5).'},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in ('wv_user', 'wv_password', 'wv_group', 'wv_admin_token', 'wv_user_token', 'wv_orig_url', 'wv_orig_key')]}
out = os.path.join(sys.argv[1], 'tests/integration/launchpad-api-weather-visibility.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
