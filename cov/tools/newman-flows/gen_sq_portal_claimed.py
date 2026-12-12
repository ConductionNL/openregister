#!/usr/bin/env python3
"""Add a portalClaimedUsage folder to stackiq's write-guards collection (cov-newman-n1, 12 Dec 2026).

POST /api/portal/claimed-usage/{accept,decline} are public routes that only answer a valid X-Portal-Subject
assertion (HS256, signed with portaliq's jwt_signing_secret, iss portaliq, use assertion, aud vendor-org).
The folder sets that secret through the provisioning API, signs its own assertions in pre-request scripts,
asserts every refusal (no/garbled/wrongly signed/expired assertion 401, a Nextcloud login without one 401,
another audience 403, no usageId 400, an unknown usage 404) and deletes the secret again.
The route registers a brute-force attempt per 401/404, so the folder keeps those few (the delay doubles each).
usage: gen_sq_portal_claimed.py <stackiq checkout>
"""
import json, sys, copy
d = sys.argv[1]
p = d + '/tests/postman/stackiq-api-write-guards.postman_collection.json'
c = json.load(open(p))
BASE = '{{base_url}}/index.php/apps/stackiq/api/portal/claimed-usage/'
H = [{'key': 'Accept', 'value': 'application/json'}, {'key': 'Content-Type', 'value': 'application/json'}]

SIGN = [
    "// Signs an X-Portal-Subject assertion the way portaliq mints one (HS256 over header.claims).",
    "const CryptoJS = require('crypto-js');",
    "const b64u = (wa) => CryptoJS.enc.Base64.stringify(wa).replace(/=+$/, '').replace(/\\+/g, '-').replace(/\\//g, '_');",
    "const enc = (o) => b64u(CryptoJS.enc.Utf8.parse(JSON.stringify(o)));",
    "function assertion(claims, secret, alg) {",
    "    const now = Math.floor(Date.now() / 1000);",
    "    const body = Object.assign({ iss: 'portaliq', use: 'assertion', sub: pm.collectionVariables.get('user_name'), audience: 'vendor-org', iat: now, exp: now + 300 }, claims);",
    "    const head = enc({ alg: alg || 'HS256', typ: 'JWT' }) + '.' + enc(body);",
    "    return head + '.' + b64u(CryptoJS.HmacSHA256(head, secret || pm.collectionVariables.get('portal_secret')));",
    "}",
]

def req(name, method, url, body, test, pre=None, auth=None, header=None):
    hs = copy.deepcopy(H) + ([{'key': 'X-Portal-Subject', 'value': header}] if header is not None else [])
    r = {'name': name, 'protocolProfileBehavior': {'disableCookies': True},
         'request': {'method': method, 'header': hs, 'url': {'raw': url, 'host': ['{{base_url}}'], 'path': url.replace('{{base_url}}/', '').split('?')[0].split('/')},
                     'body': {'mode': 'raw', 'raw': body}},
         'event': [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': test}}]}
    r['request']['auth'] = auth or {'type': 'noauth'}
    if pre: r['event'].insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': ['{'] + ['    ' + l for l in SIGN + pre] + ['}']}})
    return r

ADMIN = {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{admin_user}}', 'type': 'string'}, {'key': 'password', 'value': '{{admin_password}}', 'type': 'string'}]}
USER = {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{user_name}}', 'type': 'string'}, {'key': 'password', 'value': '{{user_password}}', 'type': 'string'}]}

def status(code, word, title):
    return ["pm.test(%s, function () {" % json.dumps(title), "    pm.response.to.have.status(%d);" % code, "});",
            "pm.test('body is exactly {status: %s}', function () {" % word, "    const b = pm.response.json();",
            "    pm.expect(b).to.be.an('object');", "    pm.expect(b.status).to.eql('%s');" % word,
            "    pm.expect(Object.keys(b)).to.eql(['status']);", "});"]

ocs = lambda m: {'name': 'portal assertion secret (%s, portaliq jwt_signing_secret)' % ('set' if m == 'POST' else 'delete'),
                 'protocolProfileBehavior': {'disableCookies': True},
                 'request': {'method': m, 'header': [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}, {'key': 'Content-Type', 'value': 'application/json'}],
                             'url': {'raw': '{{base_url}}/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/portaliq/jwt_signing_secret?format=json', 'host': ['{{base_url}}'],
                                     'path': ['ocs', 'v2.php', 'apps', 'provisioning_api', 'api', 'v1', 'config', 'apps', 'portaliq', 'jwt_signing_secret'], 'query': [{'key': 'format', 'value': 'json'}]},
                             'auth': ADMIN, 'body': {'mode': 'raw', 'raw': json.dumps({'value': '{{portal_secret}}'}) if m == 'POST' else '{}'}},
                 'event': [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': [
                     "pm.test('the provisioning API %s the secret', function () {" % ('stored' if m == 'POST' else 'deleted'),
                     "    pm.response.to.have.status(200);", "    pm.expect(pm.response.json().ocs.meta.statuscode).to.eql(200);", "});"]}}]}

items = [ocs('POST'),
    req('POST accept without an assertion (anonymous) answers 401', 'POST', BASE + 'accept', json.dumps({'usageId': '{{missing_id}}'}),
        status(401, 'unauthorized', 'no X-Portal-Subject: 401')),
    req('POST decline with an assertion signed by another secret answers 401', 'POST', BASE + 'decline', json.dumps({'usageId': '{{missing_id}}'}),
        status(401, 'unauthorized', 'a forged signature is refused: 401'), pre=["pm.variables.set('portal_assertion', assertion({}, 'not-the-portaliq-secret-0000'));"], header='{{portal_assertion}}'),
    req('POST accept with an expired assertion answers 401', 'POST', BASE + 'accept', json.dumps({'usageId': '{{missing_id}}'}),
        status(401, 'unauthorized', 'an expired assertion is refused: 401'), pre=["const t = Math.floor(Date.now() / 1000);", "pm.variables.set('portal_assertion', assertion({ iat: t - 600, exp: t - 60 }));"], header='{{portal_assertion}}'),
    req('POST decline logged in as a non-admin Nextcloud user, no assertion, answers 401', 'POST', BASE + 'decline', json.dumps({'usageId': '{{missing_id}}'}),
        status(401, 'unauthorized', 'a Nextcloud login is not a portal assertion: 401'), auth=USER),
    req('POST accept with a valid assertion for another audience answers 403', 'POST', BASE + 'accept', json.dumps({'usageId': '{{missing_id}}'}),
        status(403, 'forbidden', 'audience other than vendor-org: 403'), pre=["pm.variables.set('portal_assertion', assertion({ audience: 'resident' }));"], header='{{portal_assertion}}'),
    req('POST decline with a valid assertion and no usageId answers 400', 'POST', BASE + 'decline', '{}',
        status(400, 'invalid', 'no usageId: 400'), pre=["pm.variables.set('portal_assertion', assertion({}));"], header='{{portal_assertion}}'),
    req('POST accept with a valid assertion and a blank usageId answers 400', 'POST', BASE + 'accept', json.dumps({'usageId': '   '}),
        status(400, 'invalid', 'blank usageId: 400'), pre=["pm.variables.set('portal_assertion', assertion({}));"], header='{{portal_assertion}}'),
    req('POST accept with a valid assertion and an unknown usage answers 404', 'POST', BASE + 'accept', json.dumps({'usageId': '{{missing_id}}'}),
        status(404, 'not_found', 'unknown usage: 404'), pre=["pm.variables.set('portal_assertion', assertion({}));"], header='{{portal_assertion}}'),
    ocs('DELETE')]
folder = {'name': 'portalClaimedUsage', 'description': __doc__.split('usage:')[0].strip(), 'item': items}
c['item'] = [i for i in c['item'] if i['name'] != 'portalClaimedUsage']
c['item'].insert(next(n for n, i in enumerate(c['item']) if i['name'] == '99 teardown'), folder)
if not any(v['key'] == 'portal_secret' for v in c['variable']):
    c['variable'].append({'key': 'portal_secret', 'value': 'newman-portal-assertion-secret-0123456789'})
json.dump(c, open(p, 'w'), indent='\t', ensure_ascii=False)
