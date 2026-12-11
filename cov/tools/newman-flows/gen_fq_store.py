"""filinq-api-store-routes: the filinq API routes no CI-run collection reached (11 Dec 2026).

The OpenRegister AppHost store routes filinq serves under its own path (Routes::standard()):
items, install, publish. Health and metrics were already covered.

Usage: python3 gen_fq_store.py <filinq checkout>
"""
import json, sys, os
API = '{{base_url}}/index.php/apps/filinq/api'
OR = '{{base_url}}/index.php/apps/openregister/api'
OCS = '{{base_url}}/ocs/v2.php'
items = []; folder = None


def auth(who):
    if who == 'anon':
        return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{admin_user}}', '{{admin_password}}'), 'user-pw': ('{{ls_user}}', '{{ls_password}}'),
            'admin': ('{{admin_user}}', '{{ls_admin_token}}'), 'user': ('{{ls_user}}', '{{ls_user_token}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}


def group(n):
    global folder
    folder = {'name': n, 'item': []}; items.append(folder)


def req(name, who, method, url, tests, body=None, pre=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    r = {'method': method, 'header': h, 'url': url, 'auth': auth(who)}
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip().split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip().split('\n')}})
    folder['item'].append({'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'event': ev, 'request': r})


def st(codes, extra=''):
    codes = codes if isinstance(codes, list) else [codes]
    return "pm.test('status %s', () => pm.expect(pm.response.code).to.be.oneOf(%s));\n%s" % ('/'.join(map(str, codes)), json.dumps(codes), extra)


J = "const b = pm.response.json();\n"


group('00 setup')
req('create the non-admin user', 'admin-pw', 'POST', OCS + '/cloud/users?format=json', st([200, 400]),
    body={'userid': '{{ls_user}}', 'password': '{{ls_password}}'},
    pre="pm.collectionVariables.set('ls_user', 'newman-fq-store');\npm.collectionVariables.set('ls_password', 'Newman-Fq-Store-2026x');")
for who, var in (('admin-pw', 'ls_admin_token'), ('user-pw', 'ls_user_token')):
    req('app password (%s)' % ('admin' if who == 'admin-pw' else 'non-admin'), who, 'GET', OCS + '/core/getapppassword?format=json',
        st(200, "pm.collectionVariables.set('%s', pm.response.json().ocs.data.apppassword);" % var))
req('the user is no admin', 'user', 'GET', OCS + '/cloud/user?format=json',
    st(200, "pm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))

group('01 store')
ITEMS = J + "pm.test('the store answer', () => { pm.expect(b.outcome).to.eql('ok'); pm.expect(b.cards).to.be.an('array'); pm.expect(b.kinds).to.include('openregister.configset'); pm.expect(b.kinds).to.include('openregister.flows'); pm.expect(b.kindNames['openregister.configset']).to.be.a('string'); pm.expect(b.installed).to.be.an('array'); pm.expect(b.builtIn).to.be.an('array'); });"
req('store items (admin)', 'admin', 'GET', API + '/store/items', st(200, ITEMS))
req('store items searched (admin)', 'admin', 'GET', API + '/store/items?search=newman-no-such-item', st(200, ITEMS + "\npm.test('nothing matches', () => pm.expect(b.cards).to.eql([]));"))
req('store items (non-admin)', 'user', 'GET', API + '/store/items', st(200, ITEMS))
req('store items anonymous - 401', 'anon', 'GET', API + '/store/items', st(401, "pm.test('no store data', () => pm.expect(pm.response.text()).to.not.include('kindNames'));"))
req('install a made-up item - 404', 'admin', 'POST', API + '/store/items/newman-no-such-item/install', st(404, J + "pm.test('says why', () => { pm.expect(b.success).to.eql(false); pm.expect(b.message).to.include('could not be resolved'); });"), body={})
req('install as a non-admin - 403', 'user', 'POST', API + '/store/items/newman-no-such-item/install', st(403, J + "pm.test('needs an administrator', () => pm.expect(b.message).to.include('administrator'));"), body={})
req('install anonymous - 401', 'anon', 'POST', API + '/store/items/newman-no-such-item/install', st(401), body={})
req('publish without publish rights - 403 (admin)', 'admin', 'POST', API + '/store/publish', st(403, J + "pm.test('forbidden, nothing published', () => { pm.expect(b.outcome).to.eql('forbidden'); pm.expect(b.slug).to.eql(''); });"), body={'item': {}})
req('publish as a non-admin - 403', 'user', 'POST', API + '/store/publish', st(403, J + "pm.test('forbidden', () => pm.expect(b.outcome).to.eql('forbidden'));"), body={'item': {}})
req('publish anonymous - 401', 'anon', 'POST', API + '/store/publish', st(401), body={'item': {}})
req('nothing was installed or published', 'admin', 'GET', API + '/store/items', st(200, J + "pm.test('no item from this run', () => pm.expect(JSON.stringify(b)).to.not.include('newman-no-such-item'));"))

group('99 teardown')
req('revoke the user app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('delete the user', 'admin-pw', 'DELETE', OCS + '/cloud/users/{{ls_user}}?format=json', st([200, 404]))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

coll = {'info': {'name': 'filinq-api-store-routes', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': 'The OpenRegister AppHost store routes filinq serves under its own path, which no CI-run collection reached on 11 Dec 2026: items (shape, search, non-admin reads, anonymous 401), install (made-up item 404, non-admin 403, anonymous 401), publish (no publish rights on a default instance: 403 for admin and non-admin, anonymous 401), and nothing installed or published afterwards. Seeds its own non-admin user. Generated by gen_fq_store.py (cov-newman-5).'},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in ('ls_user', 'ls_password', 'ls_admin_token', 'ls_user_token')]}
out = os.path.join(sys.argv[1], 'tests/integration/filinq-api-store-routes.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
