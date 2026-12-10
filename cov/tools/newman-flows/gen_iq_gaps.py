"""integriq-api-route-gaps: routes the reach collections could not reach (parameters that fail the route's requirements) or never called.

Usage: python3 gen_iq_gaps.py <integriq checkout>
"""
import json, sys, os
API = '{{base_url}}/index.php/apps/integriq/api'
OCS = '{{base_url}}/ocs/v2.php'
ORB = '{{base_url}}/index.php/apps/openregister/api/objects/integriq'
items = []; folder = None

def auth(who):
    if who == 'anon': return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{admin_user}}', '{{admin_password}}'), 'user-pw': ('{{gq_user}}', '{{gq_password}}'),
            'admin': ('{{admin_user}}', '{{gq_admin_token}}'), 'user': ('{{gq_user}}', '{{gq_user_token}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}

def group(n):
    global folder
    folder = {'name': n, 'item': []}; items.append(folder)

def req(name, who, method, url, tests, body=None, pre=None, headers=None, form=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    for k, v in (headers or {}).items(): h.append({'key': k, 'value': v})
    r = {'method': method, 'header': h, 'url': url, 'auth': auth(who)}
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'}); r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    if form is not None:
        r['body'] = {'mode': 'formdata', 'formdata': form}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip().split('\n')}}]
    if pre: ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip().split('\n')}})
    folder['item'].append({'name': name, 'protocolProfileBehavior': {'disableCookies': True, 'followRedirects': False}, 'event': ev, 'request': r})

def st(codes, extra=''):
    codes = codes if isinstance(codes, list) else [codes]
    return "pm.test('status %s', () => pm.expect(pm.response.code).to.be.oneOf(%s));\n%s" % ('/'.join(map(str, codes)), json.dumps(codes), extra)
J = "const b = pm.response.json();\n"
ERR = J + "pm.test('says why', () => pm.expect(b.error).to.be.a('string').and.not.empty);\n"
NODATA = "pm.test('no data', () => { const t = pm.response.text(); pm.expect(t).to.not.include('Resources'); pm.expect(t).to.not.include('installed'); });\n"
BEARER = {'Authorization': 'Bearer {{gq_scim_key}}'}

group('00 setup')
req('create the non-admin user', 'admin-pw', 'POST', OCS + '/cloud/users?format=json', st([200, 400]),
    body={'userid': '{{gq_user}}', 'password': '{{gq_password}}'},
    pre="pm.collectionVariables.set('gq_user', 'newman-gq-user');\npm.collectionVariables.set('gq_password', 'Newman-Gq-Pass-2026x');")
for who, var, name in (('admin-pw', 'gq_admin_token', 'app password for the admin'), ('user-pw', 'gq_user_token', 'first login of the route-gaps user, app password')):
    req(name, who, 'GET', OCS + '/core/getapppassword?format=json',
        st(200, "const t = pm.response.json().ocs.data.apppassword;\npm.test('a token', () => pm.expect(t).to.be.a('string').and.not.empty);\npm.collectionVariables.set('%s', t);" % var))
req('a consumer with the scim scope', 'admin', 'POST', ORB + '/consumer',
    st([200, 201], J + "pm.collectionVariables.set('gq_consumer', b.uuid || b.id || (b['@self'] && b['@self'].id));\npm.test('has an id', () => pm.expect(pm.collectionVariables.get('gq_consumer')).to.be.a('string').and.not.empty);"),
    body={'name': 'newman-route-gaps', 'description': 'Newman: SCIM discovery (integriq-api-route-gaps)', 'scopes': ['scim']})
req('an API key for it', 'admin', 'POST', API + '/consumers/{{gq_consumer}}/credentials',
    st([200, 201], J + "pm.test('a key, once', () => pm.expect(b.key).to.be.a('string').and.not.empty);\npm.collectionVariables.set('gq_scim_key', b.key);"),
    body={'type': 'apiKey', 'label': 'newman-route-gaps'})

group('01 SCIM discovery')
req('ServiceProviderConfig', 'anon', 'GET', API + '/scim/v2/ServiceProviderConfig',
    st(200, J + "pm.test('the SCIM config', () => { pm.expect(b.schemas).to.include('urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'); pm.expect(b.patch.supported).to.eql(true); pm.expect(b.bulk.supported).to.eql(false); pm.expect(b.filter.supported).to.eql(true); pm.expect(b.filter.maxResults).to.be.a('number'); });"), headers=BEARER)
req('ResourceTypes', 'anon', 'GET', API + '/scim/v2/ResourceTypes',
    st(200, J + "pm.test('User and Group', () => { pm.expect(b.schemas).to.include('urn:ietf:params:scim:api:messages:2.0:ListResponse'); pm.expect(b.totalResults).to.eql(b.Resources.length); pm.expect(b.Resources.map(r => r.id)).to.include.members(['User', 'Group']); pm.expect(b.Resources.find(r => r.id === 'User').endpoint).to.eql('/Users'); });"), headers=BEARER)
req('Schemas', 'anon', 'GET', API + '/scim/v2/Schemas',
    st(200, J + "pm.test('the core User and Group schemas', () => { pm.expect(b.totalResults).to.eql(b.Resources.length); const ids = b.Resources.map(r => r.id); pm.expect(ids).to.include('urn:ietf:params:scim:schemas:core:2.0:User'); pm.expect(ids).to.include('urn:ietf:params:scim:schemas:core:2.0:Group'); b.Resources.forEach(r => pm.expect(r.attributes).to.be.an('array').and.not.empty); });"), headers=BEARER)
for p in ('ServiceProviderConfig', 'ResourceTypes', 'Schemas'):
    req(p + ' with a wrong key - 401', 'anon', 'GET', API + '/scim/v2/' + p,
        st(401, J + "pm.test('a SCIM error', () => { pm.expect(b.schemas).to.include('urn:ietf:params:scim:api:messages:2.0:Error'); pm.expect(b.status).to.eql('401'); });\n" + NODATA), headers={'Authorization': 'Bearer newman-wrong-key'})
    req(p + ' with a Nextcloud login instead of a key - 401', 'user', 'GET', API + '/scim/v2/' + p, st(401, NODATA))
    req(p + ' anonymous - 401', 'anon', 'GET', API + '/scim/v2/' + p, st(401, NODATA))

group('02 office intake')
req('send without a file - 400', 'admin', 'POST', API + '/office-intake/document',
    st(400, ERR + "pm.test('asks for the file', () => pm.expect(b.error).to.include('file'));"), body={})
req('a user without the intake grant - 403', 'user', 'POST', API + '/office-intake/document',
    st(403, ERR + "pm.test('names the grant', () => pm.expect(b.error).to.include('may not send documents'));"), body={})
req('anonymous - 401', 'anon', 'POST', API + '/office-intake/document', st(401), body={})

group('03 SMS delivery status callback (public)')
req('a status for a provider without a connection - 503, nothing stored', 'anon', 'POST', API + '/sms/newmanprovider/status/NewmanToken123',
    st(503, J + "pm.test('names the cause', () => pm.expect(b.error).to.eql('smsstatus_connection_not_configured'));"), body={'MessageSid': 'SMnewman', 'MessageStatus': 'delivered'})

group('04 IdP broker')
for m in ('GET', 'POST'):
    if m == 'GET':
        req('start DigiD without a broker session - 400 page', 'anon', 'GET', API + '/idp/digid/start',
            st(400, "pm.test('a sign-in refusal page, no redirect', () => { pm.expect(pm.response.text()).to.include('cannot sign in'); pm.expect(pm.response.headers.get('Location')).to.be.undefined; });"))
    req('%s callback without a signed state - 400 page' % m, 'anon', m, API + '/idp/' + ('yivi' if m == 'GET' else 'eherkenning') + '/callback',
        st(400, "pm.test('a sign-in refusal page, no session', () => { pm.expect(pm.response.text()).to.include('cannot sign in'); pm.expect(pm.response.headers.get('Location')).to.be.undefined; });"),
        body={} if m == 'POST' else None)

group('05 served endpoints, write verbs')
for m in ('PUT', 'PATCH', 'DELETE'):
    req('%s on an unconfigured path - 404 problem' % m, 'admin', m, API + '/endpoint/newman/route-gaps-missing',
        st(404, J + "pm.test('a problem document naming the path and verb', () => { pm.expect(b.type).to.include('not-found'); pm.expect(b.detail).to.include('newman/route-gaps-missing %s'); });" % m),
        body={'x': 1} if m != 'DELETE' else None)
    req('%s anonymous on an unconfigured path - no data' % m, 'anon', m, API + '/endpoint/newman/route-gaps-missing',
        st([401, 404], "pm.test('no data', () => pm.expect(pm.response.text()).to.not.include('route-gaps-secret'));"), body={'x': 1} if m != 'DELETE' else None)

group('06 PDOK lookup by query')
req('lookup without an id - 400', 'admin', 'GET', API + '/pdok/lookup',
    st(400, ERR + "pm.test('missing query', () => { pm.expect(b.error).to.eql('missing_query'); pm.expect(b.message_key).to.eql('pdok.error.missing_query'); });"))
req('a non-admin without the PDOK grant - 403', 'user', 'GET', API + '/pdok/lookup', st(403, J + "pm.test('names the action', () => pm.expect(b.message).to.include('pdok.lookup'));"))
req('anonymous - 401', 'anon', 'GET', API + '/pdok/lookup', st(401))

group('07 ZGW set install')
req('install a set that is not packaged - refused with the list', 'admin', 'POST', API + '/zgw-sets/zgw-newmanmissing/install',
    st([404, 409], ERR + "pm.test('lists the packaged sets', () => { pm.expect(b.error).to.include('zgw-newmanmissing'); pm.expect(b.error).to.include('zgw-zaken'); });"))
req('a non-admin may not install - 403', 'user', 'POST', API + '/zgw-sets/zgw-zaken/install', st(403, NODATA))
req('anonymous - 401', 'anon', 'POST', API + '/zgw-sets/zgw-zaken/install', st(401, NODATA))

group('99 teardown')
req('delete the consumer', 'admin', 'DELETE', ORB + '/consumer/{{gq_consumer}}', st([200, 204, 404]))
req('the key no longer opens SCIM', 'anon', 'GET', API + '/scim/v2/ServiceProviderConfig', st(401), headers=BEARER)
req('revoke the user app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('delete the user', 'admin-pw', 'DELETE', OCS + '/cloud/users/{{gq_user}}?format=json', st([200, 404]))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

coll = {'info': {'name': 'integriq-api-route-gaps', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': "integriq routes the reach collections could not reach (their made-up parameters fail the route requirements: [a-z]+ providers, zgw-[a-z]+ slugs) or never called: SCIM discovery with a consumer key (and refused without one, with a Nextcloud login, anonymously), office intake, the public SMS status callback, the IdP broker start and callback, the PUT/PATCH/DELETE verbs of served endpoints, the PDOK lookup by query and the ZGW set install. Seeds its own user, consumer and key; teardown removes them and checks the key stops working. Generated by gen_iq_gaps.py (cov-newman-5)."},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in ('gq_user', 'gq_password', 'gq_admin_token', 'gq_user_token', 'gq_consumer', 'gq_scim_key')]}
out = os.path.join(sys.argv[1], 'tests/postman/integriq-api-route-gaps.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
