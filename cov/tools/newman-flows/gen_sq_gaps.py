"""shillinq-api-route-gaps: the shillinq API routes no CI-run collection reached (11 Dec 2026).

The OpenRegister AppHost standard routes shillinq serves under its own path (health, metrics,
settings index/create/update/load, preferences get/set, the store) and the two journey payment
steps (signed-in POST /api/journey/payment-step, portal POST /api/portal/journey/payment-step/{register}/{schema}).

Seeds its own non-admin user, a register + admin-only schema + object for the payment step, and
portaliq's assertion signing secret (put back in teardown). Settings it changes are read first and
put back (an empty value is deleted through the provisioning API).

Usage: python3 gen_sq_gaps.py <shillinq checkout>
"""
import json, sys, os
API = '{{base_url}}/index.php/apps/shillinq/api'
OR = '{{base_url}}/index.php/apps/openregister/api'
OCS = '{{base_url}}/ocs/v2.php'
CFG = OCS + '/apps/provisioning_api/api/v1/config/apps'
items = []; folder = None


def auth(who):
    if who == 'anon':
        return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{admin_user}}', '{{admin_password}}'), 'user-pw': ('{{sg_user}}', '{{sg_password}}'),
            'admin': ('{{admin_user}}', '{{sg_admin_token}}'), 'user': ('{{sg_user}}', '{{sg_user_token}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}


def group(n):
    global folder
    folder = {'name': n, 'item': []}; items.append(folder)


def req(name, who, method, url, tests, body=None, pre=None, headers=None, form=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}] + (headers or [])
    r = {'method': method, 'header': h, 'url': url, 'auth': auth(who)}
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': body if isinstance(body, str) else json.dumps(body)}
    if form is not None:
        r['body'] = {'mode': 'urlencoded', 'urlencoded': [{'key': k, 'value': v, 'type': 'text'} for k, v in form.items()]}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip().split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip().split('\n')}})
    folder['item'].append({'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'event': ev, 'request': r})


def st(codes, extra=''):
    codes = codes if isinstance(codes, list) else [codes]
    return "pm.test('status %s', () => pm.expect(pm.response.code).to.be.oneOf(%s));\n%s" % ('/'.join(map(str, codes)), json.dumps(codes), extra)


J = "const b = pm.response.json();\n"
OCSOK = J + "pm.test('ocs ok', () => pm.expect(b.ocs.meta.statuscode).to.be.oneOf([100, 200]));"

# A signed portal assertion (HS256, base64url), built in a pre-request step.
JWT = """
const C = require('crypto-js');
const b64u = (w) => C.enc.Base64.stringify(w).replace(/=+$/, '').replace(/\\+/g, '-').replace(/\\//g, '_');
const now = Math.floor(Date.now() / 1000);
const sign = (claims, secret) => {
  const h = b64u(C.enc.Utf8.parse(JSON.stringify({alg: 'HS256', typ: 'JWT'})));
  const c = b64u(C.enc.Utf8.parse(JSON.stringify(claims)));
  return h + '.' + c + '.' + b64u(C.HmacSHA256(h + '.' + c, secret));
};
const secret = pm.collectionVariables.get('sg_secret');
const base = {use: 'assertion', iss: 'portaliq', sub: 'newman-sq-gaps-subject', iat: now, exp: now + 300};
pm.collectionVariables.set('sg_jwt_citizen', sign(Object.assign({}, base, {audience: 'citizen'}), secret));
pm.collectionVariables.set('sg_jwt_staff', sign(Object.assign({}, base, {audience: 'staff'}), secret));
pm.collectionVariables.set('sg_jwt_wrong_key', sign(Object.assign({}, base, {audience: 'citizen'}), secret + '-not-it'));
pm.collectionVariables.set('sg_jwt_expired', sign(Object.assign({}, base, {audience: 'citizen', iat: now - 600, exp: now - 300}), secret));
"""

RUN = """
const run = Date.now().toString(36);
pm.collectionVariables.set('sg_run', run);
pm.collectionVariables.set('sg_user', 'newman-sq-gaps');
pm.collectionVariables.set('sg_password', 'Newman-Sq-Gaps-2026x');
pm.collectionVariables.set('sg_register', 'newman-sq-gaps-' + run);
pm.collectionVariables.set('sg_schema', 'newman-sq-gaps-item-' + run);
pm.collectionVariables.set('sg_pref', 'newman-sq-gaps-' + run);
pm.collectionVariables.set('sg_secret', 'newman-sq-gaps-secret-' + run + '-0123456789');
"""

group('00 setup')
req('create the non-admin user', 'admin-pw', 'POST', OCS + '/cloud/users?format=json', st([200, 400]),
    body={'userid': '{{sg_user}}', 'password': '{{sg_password}}'}, pre=RUN)
for who, var in (('admin-pw', 'sg_admin_token'), ('user-pw', 'sg_user_token')):
    req('app password (%s)' % ('admin' if who == 'admin-pw' else 'non-admin'), who, 'GET', OCS + '/core/getapppassword?format=json',
        st(200, "pm.collectionVariables.set('%s', pm.response.json().ocs.data.apppassword);" % var))
req('the user is no admin', 'user', 'GET', OCS + '/cloud/user?format=json',
    st(200, "pm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))
req('remember portaliq\'s assertion signing secret', 'admin-pw', 'GET', CFG + '/portaliq/jwt_signing_secret?format=json',
    st(200, J + "pm.collectionVariables.set('sg_secret_before', b.ocs.data.data || '');"))
req('a known portaliq assertion signing secret', 'admin-pw', 'POST', CFG + '/portaliq/jwt_signing_secret?format=json',
    st(200, OCSOK), form={'value': '{{sg_secret}}'})
req('a register for the payment step', 'admin', 'POST', OR + '/registers',
    st(201, "pm.collectionVariables.set('sg_register_id', pm.response.json().id);"), body={'title': 'Newman shillinq gaps {{sg_run}}', 'slug': '{{sg_register}}'})
req('an admin-only schema', 'admin', 'POST', OR + '/schemas',
    st(201, "pm.collectionVariables.set('sg_schema_id', pm.response.json().id);"),
    body={'title': 'Newman shillinq gaps item {{sg_run}}', 'slug': '{{sg_schema}}', 'properties': {'name': {'type': 'string'}},
          'authorization': {'create': ['admin'], 'read': ['admin'], 'update': ['admin'], 'delete': ['admin']}})
req('the register holds the schema', 'admin', 'PUT', OR + '/registers/{{sg_register_id}}', st(200),
    body='{"title": "Newman shillinq gaps {{sg_run}}", "slug": "{{sg_register}}", "schemas": [{{sg_schema_id}}]}')
req('an object to raise a fee for', 'admin', 'POST', OR + '/objects/{{sg_register}}/{{sg_schema}}',
    st(201, "pm.collectionVariables.set('sg_object', pm.response.json().id);"), body={'name': 'Newman shillinq gaps'})

group('01 health and metrics')
HEALTH = J + "pm.test('shillinq is up, database and OpenRegister ok', () => { pm.expect(b.status).to.eql('ok'); pm.expect(b.app).to.eql('shillinq'); pm.expect(b.version).to.be.a('string').and.not.empty; pm.expect(b.checks.database).to.eql('ok'); pm.expect(b.checks.openregister).to.eql('ok'); });"
for who in ('admin', 'user', 'anon'):
    req('health (%s)' % who, who, 'GET', API + '/health', st(200, HEALTH))
req('metrics (admin): Prometheus text', 'admin', 'GET', API + '/metrics',
    st(200, "const t = pm.response.text();\npm.test('info and up gauges', () => { pm.expect(t).to.include('# TYPE shillinq_info gauge'); pm.expect(t).to.match(/^shillinq_up 1$/m); pm.expect(t).to.match(/shillinq_info\\{version=\"[^\"]+\"/); });"))
req('metrics as a non-admin - 403', 'user', 'GET', API + '/metrics', st(403, "pm.test('no metrics', () => pm.expect(pm.response.text()).to.not.include('shillinq_up'));"))
req('metrics anonymous - 401', 'anon', 'GET', API + '/metrics', st(401, "pm.test('no metrics', () => pm.expect(pm.response.text()).to.not.include('shillinq_up'));"))

group('02 settings')
KEYS = ['register', 'rgs_template', 'administration_id', 'legal_region', 'portal_payment_redirect_url', 'oecd_xsd_folder', 'sandbox_payments', 'vpb_reminder_days']
SHAPE = J + "pm.test('every setting, OpenRegister and the admin flag', () => { pm.expect(b).to.include.all.keys(%s); pm.expect(b.openregisters).to.eql(true); pm.expect(b.isAdmin).to.eql(true); });" % json.dumps(KEYS + ['openregisters', 'isAdmin'])
req('settings (admin)', 'admin', 'GET', API + '/settings', st(200, SHAPE + "\npm.collectionVariables.set('sg_days_before', b.vpb_reminder_days);\npm.collectionVariables.set('sg_redirect_before', b.portal_payment_redirect_url);"))
REFUSED = J + "pm.test('no settings in the answer', () => pm.expect(b).to.not.have.property('vpb_reminder_days'));"
req('settings as a non-admin - 403', 'user', 'GET', API + '/settings', st(403, REFUSED))
req('settings anonymous - 401', 'anon', 'GET', API + '/settings', st(401, "pm.test('no settings', () => pm.expect(pm.response.text()).to.not.include('vpb_reminder_days'));"))
req('save reminder days (PUT): stored largest first', 'admin', 'PUT', API + '/settings',
    st(200, J + "pm.test('saved and normalised', () => { pm.expect(b.success).to.eql(true); pm.expect(b.config.vpb_reminder_days).to.eql('14,3'); pm.expect(b.config.isAdmin).to.eql(true); });"),
    body={'vpb_reminder_days': '3,14'})
req('save the portal return address (POST create)', 'admin', 'POST', API + '/settings',
    st(200, J + "pm.test('saved', () => { pm.expect(b.success).to.eql(true); pm.expect(b.config.portal_payment_redirect_url).to.eql('https://newman.example.org/paid'); pm.expect(b.config.vpb_reminder_days).to.eql('14,3'); });"),
    body={'portal_payment_redirect_url': 'https://newman.example.org/paid'})
req('a plain http return address - 400, nothing stored', 'admin', 'POST', API + '/settings',
    st(400, J + "pm.test('says why', () => { pm.expect(b.success).to.eql(false); pm.expect(b.error).to.be.a('string').and.not.empty; });"),
    body={'portal_payment_redirect_url': 'http://newman.example.org/paid', 'vpb_reminder_days': '30'})
req('reminder days that are no days - 400', 'admin', 'PUT', API + '/settings',
    st(400, J + "pm.test('says why', () => { pm.expect(b.success).to.eql(false); pm.expect(b.error).to.be.a('string').and.not.empty; });"),
    body={'vpb_reminder_days': 'soon'})
req('a sandbox switch that is no switch - 400', 'admin', 'PUT', API + '/settings',
    st(400, J + "pm.test('refused', () => pm.expect(b.success).to.eql(false));"), body={'sandbox_payments': 'maybe'})
req('the refused saves stored nothing', 'admin', 'GET', API + '/settings',
    st(200, J + "pm.test('the earlier values stand', () => { pm.expect(b.portal_payment_redirect_url).to.eql('https://newman.example.org/paid'); pm.expect(b.vpb_reminder_days).to.eql('14,3'); pm.expect(b.sandbox_payments).to.not.eql('maybe'); });"))
req('save as a non-admin (PUT) - 403', 'user', 'PUT', API + '/settings', st(403, REFUSED), body={'vpb_reminder_days': '1'})
req('save as a non-admin (POST) - 403', 'user', 'POST', API + '/settings', st(403, REFUSED), body={'vpb_reminder_days': '1'})
req('save anonymous (PUT) - 401', 'anon', 'PUT', API + '/settings', st(401), body={'vpb_reminder_days': '1'})
req('save anonymous (POST) - 401', 'anon', 'POST', API + '/settings', st(401), body={'vpb_reminder_days': '1'})
req('the non-admin saves stored nothing', 'admin', 'GET', API + '/settings',
    st(200, J + "pm.test('unchanged', () => pm.expect(b.vpb_reminder_days).to.eql('14,3'));"))
req('load the configuration (admin)', 'admin', 'POST', API + '/settings/load',
    st(200, J + "pm.test('imported', () => { pm.expect(b.success).to.eql(true); pm.expect(b.message).to.be.a('string').and.not.empty; });"), body={})
req('the shillinq register is there after a load', 'admin', 'GET', OR + '/registers?_limit=500',
    st(200, J + "pm.test('register shillinq', () => pm.expect((b.results || []).map(r => r.slug)).to.include('shillinq'));"))
req('load as a non-admin - 403', 'user', 'POST', API + '/settings/load', st(403, "pm.test('no import', () => pm.expect(pm.response.text()).to.not.include('imported'));"), body={})
req('load anonymous - 401', 'anon', 'POST', API + '/settings/load', st(401), body={})
PUTBACK = """
const v = pm.collectionVariables.get('%s');
if (v === '') {
  pm.request.method = 'DELETE';
}
pm.request.body = {mode: 'urlencoded', urlencoded: [{key: 'value', value: v}]};
"""
req('put the reminder days back', 'admin-pw', 'POST', CFG + '/shillinq/vpb_reminder_days?format=json', st(200, OCSOK), form={'value': ''}, pre=PUTBACK % 'sg_days_before')
req('put the portal return address back', 'admin-pw', 'POST', CFG + '/shillinq/portal_payment_redirect_url?format=json', st(200, OCSOK), form={'value': ''}, pre=PUTBACK % 'sg_redirect_before')
req('settings are as before', 'admin', 'GET', API + '/settings',
    st(200, J + "pm.test('as read at the start', () => { pm.expect(b.vpb_reminder_days).to.eql(pm.collectionVariables.get('sg_days_before')); pm.expect(b.portal_payment_redirect_url).to.eql(pm.collectionVariables.get('sg_redirect_before')); });"))

group('03 preferences')
PREF = API + '/preferences/{{sg_pref}}'
req('an unset preference reads null', 'admin', 'GET', PREF, st(200, J + "pm.test('null', () => { pm.expect(b.key).to.eql(pm.collectionVariables.get('sg_pref')); pm.expect(b.value).to.eql(null); });"))
req('set a preference', 'admin', 'PUT', PREF, st(200, J + "pm.test('echoed', () => { pm.expect(b.key).to.eql(pm.collectionVariables.get('sg_pref')); pm.expect(b.value).to.eql('compact'); });"), body={'value': 'compact'})
req('the preference reads back', 'admin', 'GET', PREF, st(200, J + "pm.test('stored', () => pm.expect(b.value).to.eql('compact'));"))
req('the key is cleaned: upper case and odd characters dropped', 'admin', 'GET', API + '/preferences/NEWMAN-sq-gaps-{{sg_run}}!',
    st(200, J + "pm.test('same key, same value', () => { pm.expect(b.key).to.eql(pm.collectionVariables.get('sg_pref')); pm.expect(b.value).to.eql('compact'); });"))
req('another user does not see it', 'user', 'GET', PREF, st(200, J + "pm.test('own preferences only', () => pm.expect(b.value).to.eql(null));"))
req('the other user sets their own', 'user', 'PUT', PREF, st(200, J + "pm.test('echoed', () => pm.expect(b.value).to.eql('wide'));"), body={'value': 'wide'})
req('the admin value is untouched', 'admin', 'GET', PREF, st(200, J + "pm.test('still compact', () => pm.expect(b.value).to.eql('compact'));"))
req('a key without a letter or digit - 400', 'admin', 'GET', API + '/preferences/!!!', st(400, J + "pm.test('says why', () => pm.expect(b.message).to.include('Invalid key'));"))
req('a key over 64 characters - 400', 'admin', 'PUT', API + '/preferences/' + 'k' * 65, st(400, J + "pm.test('says why', () => pm.expect(b.message).to.include('too long'));"), body={'value': 'x'})
req('read anonymous - 401', 'anon', 'GET', PREF, st(401, "pm.test('no value', () => pm.expect(pm.response.text()).to.not.include('compact'));"))
req('set anonymous - 401', 'anon', 'PUT', PREF, st(401), body={'value': 'x'})
req('an empty value clears it', 'admin', 'PUT', PREF, st(200, J + "pm.test('cleared', () => pm.expect(b.value).to.eql(null));"), body={'value': ''})
req('cleared reads null', 'admin', 'GET', PREF, st(200, J + "pm.test('null', () => pm.expect(b.value).to.eql(null));"))
req('the other user clears theirs', 'user', 'PUT', PREF, st(200, J + "pm.test('cleared', () => pm.expect(b.value).to.eql(null));"), body={'value': ''})

group('04 store')
ITEMS = J + "pm.test('the store answer', () => { pm.expect(b.outcome).to.eql('ok'); pm.expect(b.cards).to.be.an('array'); pm.expect(b.kinds).to.include('openregister.configset'); pm.expect(b.kindNames['openregister.configset']).to.be.a('string'); pm.expect(b.installed).to.be.an('array'); pm.expect(b.builtIn).to.be.an('array'); });"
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

group('05 journey payment step (signed in)')
STEP = API + '/journey/payment-step'
SUBJ = {'register': '{{sg_register}}', 'schema': '{{sg_schema}}', 'objectId': '{{sg_object}}'}
req('a type without a published fee: nothing to pay', 'admin', 'POST', STEP,
    st(200, J + "pm.test('no fee, no request', () => { pm.expect(b).to.have.all.keys('outcome', 'requestId', 'reason', 'request', 'payAtIntake'); pm.expect(b.outcome).to.eql('noFee'); pm.expect(b.requestId).to.eql(null); pm.expect(b.request).to.eql(null); pm.expect(b.payAtIntake).to.eql(null); pm.expect(b.reason).to.include('nothing to pay'); });"),
    body=SUBJ)
req('asked again: the same answer, still no request', 'admin', 'POST', STEP,
    st(200, J + "pm.test('idempotent', () => { pm.expect(b.outcome).to.eql('noFee'); pm.expect(b.requestId).to.eql(null); });"), body=dict(SUBJ, intakeChannel='desk'))
req('no object named - 400', 'admin', 'POST', STEP, st(400, J + "pm.test('says what is missing', () => pm.expect(b.error).to.include('Name the register'));"), body={'register': '{{sg_register}}', 'schema': '{{sg_schema}}'})
req('a made-up object - 404', 'admin', 'POST', STEP, st(404, J + "pm.test('no such object', () => pm.expect(b.error).to.eql('No such object.'));"),
    body=dict(SUBJ, objectId='00000000-0000-4000-8000-00000000dead'))
req('a register this instance does not have - 404', 'admin', 'POST', STEP, st(404, J + "pm.test('no such object', () => pm.expect(b.error).to.eql('No such object.'));"),
    body=dict(SUBJ, register='newman-no-such-register'))
req('a non-admin who may not read the object - 404', 'user', 'POST', STEP,
    st(404, J + "pm.test('no read, no fee', () => { pm.expect(b.error).to.eql('No such object.'); pm.expect(b).to.not.have.property('outcome'); });"), body=SUBJ)
req('anonymous - 401', 'anon', 'POST', STEP, st(401, "pm.test('no decision', () => pm.expect(pm.response.text()).to.not.include('outcome'));"), body=SUBJ)

group('06 journey payment step (portal)')
PSTEP = API + '/portal/journey/payment-step'
PH = lambda v: [{'key': 'X-Portal-Subject', 'value': '{{%s}}' % v}]
req('no portal assertion - 401', 'anon', 'POST', PSTEP + '/dossiq/case', st(401, J + "pm.test('unauthorized', () => pm.expect(b.error).to.eql('unauthorized'));"),
    body={'objectId': '00000000-0000-4000-8000-00000000dead'}, pre=JWT)
req('an assertion signed with another key - 401', 'anon', 'POST', PSTEP + '/dossiq/case', st(401, J + "pm.test('unauthorized', () => pm.expect(b.error).to.eql('unauthorized'));"),
    body={'objectId': '00000000-0000-4000-8000-00000000dead'}, headers=PH('sg_jwt_wrong_key'))
req('an expired assertion - 401', 'anon', 'POST', PSTEP + '/dossiq/case', st(401, J + "pm.test('unauthorized', () => pm.expect(b.error).to.eql('unauthorized'));"),
    body={'objectId': '00000000-0000-4000-8000-00000000dead'}, headers=PH('sg_jwt_expired'))
req('an audience that is no resident or business - 403', 'anon', 'POST', PSTEP + '/dossiq/case', st(403, J + "pm.test('forbidden', () => pm.expect(b.error).to.eql('forbidden'));"),
    body={'objectId': '00000000-0000-4000-8000-00000000dead'}, headers=PH('sg_jwt_staff'))
req('a register the portal may not pay for - 404', 'anon', 'POST', PSTEP + '/{{sg_register}}/{{sg_schema}}',
    st(404, J + "pm.test('not found, no decision', () => { pm.expect(b.error).to.eql('not_found'); pm.expect(b).to.not.have.property('outcome'); });"),
    body={'objectId': '{{sg_object}}'}, headers=PH('sg_jwt_citizen'))
req('a case that is not the resident\'s own - 404', 'anon', 'POST', PSTEP + '/dossiq/case',
    st(404, J + "pm.test('not found', () => pm.expect(b.error).to.eql('not_found'));"),
    body={'objectId': '00000000-0000-4000-8000-00000000dead'}, headers=PH('sg_jwt_citizen'))
req('no row named - 404', 'anon', 'POST', PSTEP + '/dossiq/case', st(404, J + "pm.test('not found', () => pm.expect(b.error).to.eql('not_found'));"),
    body={}, headers=PH('sg_jwt_citizen'))
req('a signed-in session is no portal assertion - 401', 'admin', 'POST', PSTEP + '/{{sg_register}}/{{sg_schema}}',
    st(401, J + "pm.test('unauthorized', () => pm.expect(b.error).to.eql('unauthorized'));"), body={'objectId': '{{sg_object}}'})

group('99 teardown')
req('delete the object', 'admin', 'DELETE', OR + '/objects/{{sg_register}}/{{sg_schema}}/{{sg_object}}', st([200, 204]))
req('delete the register', 'admin', 'DELETE', OR + '/registers/{{sg_register_id}}', st([200, 204]))
req('delete the schema', 'admin', 'DELETE', OR + '/schemas/{{sg_schema_id}}', st([200, 204]))
req('put portaliq\'s assertion signing secret back', 'admin-pw', 'POST', CFG + '/portaliq/jwt_signing_secret?format=json', st(200, OCSOK),
    form={'value': ''}, pre=PUTBACK % 'sg_secret_before')
req('revoke the user app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('delete the user', 'admin-pw', 'DELETE', OCS + '/cloud/users/{{sg_user}}?format=json', st([200, 404]))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

VARS = ('sg_run', 'sg_user', 'sg_password', 'sg_admin_token', 'sg_user_token', 'sg_register', 'sg_schema', 'sg_register_id', 'sg_schema_id',
        'sg_object', 'sg_pref', 'sg_secret', 'sg_secret_before', 'sg_days_before', 'sg_redirect_before',
        'sg_jwt_citizen', 'sg_jwt_staff', 'sg_jwt_wrong_key', 'sg_jwt_expired')
coll = {'info': {'name': 'shillinq-api-route-gaps', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': 'The shillinq API routes no CI-run collection reached on 11 Dec 2026. The OpenRegister AppHost standard routes under shillinq\'s path: /api/health (public), /api/metrics (admin; non-admin 403, anonymous 401), /api/settings index/create/update (shape, normalised reminder days, a plain-http portal return address and a bad switch 400 with nothing stored, non-admin 403, anonymous 401, values put back), /api/settings/load (admin import; non-admin 403, anonymous 401), /api/preferences/{key} (per user, key cleaned, 400 on an empty or too long key, anonymous 401, cleared by an empty value), the store (items, install, publish). The journey payment step signed in (no fee on a type without a schedule, 400 without an object, 404 on a made-up object or register, 404 for a non-admin who may not read it, anonymous 401) and on the portal (HS256 assertion signed with a per-run portaliq secret: none, another key or expired 401, wrong audience 403, a register outside the portal map or a case not the resident\'s own 404, a session instead of an assertion 401). Seeds its own user, register, admin-only schema and object; puts portaliq\'s signing secret back. Generated by gen_sq_gaps.py (cov-newman-5).'},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in VARS]}
out = os.path.join(sys.argv[1], 'tests/integration/shillinq-api-route-gaps.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
