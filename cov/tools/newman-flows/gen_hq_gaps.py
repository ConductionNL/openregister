"""hermiq-api-route-gaps: the hermiq API routes no CI-run collection reached (10 Dec 2026).

The deprecated /api/conversations/{uuid} aliases of the session routes (show, messages, rename,
archive, restore, permanent delete) on a session the collection starts itself, and the prompt
library edit PUT /api/assistant-prompts/{id}.

Usage: python3 gen_hq_gaps.py <hermiq checkout>
"""
import json, sys, os
API = '{{base_url}}/index.php/apps/hermiq/api'
OR = '{{base_url}}/index.php/apps/openregister/api'
OCS = '{{base_url}}/ocs/v2.php'
items = []; folder = None


def auth(who):
    if who == 'anon':
        return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{admin_user}}', '{{admin_password}}'), 'user-pw': ('{{hg_user}}', '{{hg_password}}'),
            'admin': ('{{admin_user}}', '{{hg_admin_token}}'), 'user': ('{{hg_user}}', '{{hg_user_token}}')}[who]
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
NOTITLE = "pm.test('no session data', () => pm.expect(pm.response.text()).to.not.include('Newman legacy'));"

group('00 setup')
req('create the non-admin user', 'admin-pw', 'POST', OCS + '/cloud/users?format=json', st([200, 400]),
    body={'userid': '{{hg_user}}', 'password': '{{hg_password}}'},
    pre="pm.collectionVariables.set('hg_user', 'newman-hq-gaps');\npm.collectionVariables.set('hg_password', 'Newman-Hq-Gaps-2026x');")
for who, var in (('admin-pw', 'hg_admin_token'), ('user-pw', 'hg_user_token')):
    req('app password (%s)' % ('admin' if who == 'admin-pw' else 'non-admin'), who, 'GET', OCS + '/core/getapppassword?format=json',
        st(200, "pm.collectionVariables.set('%s', pm.response.json().ocs.data.apppassword);" % var))
req('the user is no admin', 'user', 'GET', OCS + '/cloud/user?format=json',
    st(200, "pm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))
req('seed an agent (OpenRegister objects API)', 'admin', 'POST', OR + '/objects/hermiq/agent',
    st(201, J + "pm.collectionVariables.set('hg_agent', b.id);\npm.test('an id', () => pm.expect(b.id).to.be.a('string').and.not.empty);"),
    body={'name': 'Newman legacy-alias agent', 'description': 'Agent for the /api/conversations alias checks.'})
req('start a session through the old path', 'admin', 'POST', API + '/conversations',
    st(201, J + "pm.collectionVariables.set('hg_session', b.uuid);\npm.test('owned by the admin, on the agent', () => { pm.expect(b.userId).to.eql(pm.environment.get('admin_user') || pm.collectionVariables.get('admin_user') || b.userId); pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hg_agent')); });"),
    body={'agentId': '{{hg_agent}}', 'title': 'Newman legacy'})

C = API + '/conversations/{{hg_session}}'
MISSING = API + '/conversations/00000000-0000-4000-8000-000000000000'
group('01 /api/conversations/{uuid} aliases')
req('show', 'admin', 'GET', C, st(200, J + "pm.test('the session', () => { pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hg_session')); pm.expect(b.title).to.eql('Newman legacy'); pm.expect(b.role).to.eql('owner'); });"))
req('show: the same answer as /api/sessions/{uuid}', 'admin', 'GET', API + '/sessions/{{hg_session}}', st(200, J + "pm.test('same session', () => { pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hg_session')); pm.expect(b.title).to.eql('Newman legacy'); });"))
req('messages: none yet', 'admin', 'GET', C + '/messages', st(200, J + "pm.test('empty page', () => { pm.expect(b.results).to.eql([]); pm.expect(b.total).to.eql(0); pm.expect(b.limit).to.be.a('number'); });"))
req('rename', 'admin', 'PATCH', C, st(200, J + "pm.test('renamed', () => pm.expect(b.title).to.eql('Newman legacy hernoemd'));"), body={'title': 'Newman legacy hernoemd'})
req('read the new title back', 'admin', 'GET', C, st(200, J + "pm.test('persisted', () => pm.expect(b.title).to.eql('Newman legacy hernoemd'));"))
for m, suffix, body in (('GET', '', None), ('GET', '/messages', None), ('PATCH', '', {'title': 'Newman inbreker'}), ('DELETE', '', None), ('POST', '/restore', None), ('DELETE', '/permanent', None)):
    req('%s %s on a made-up session - 404' % (m, suffix or '/'), 'admin', m, MISSING + suffix,
        st(404, J + "pm.test('not found', () => pm.expect(b.error).to.include('not found'));"), body=body)
    req('%s %s by another user - refused' % (m, suffix or '/'), 'user', m, C + suffix,
        st([403, 404], NOTITLE), body=body)
    req('%s %s anonymous - 401' % (m, suffix or '/'), 'anon', m, C + suffix, st(401, NOTITLE), body=body)
req('the refused calls changed nothing', 'admin', 'GET', C, st(200, J + "pm.test('still there, not archived', () => { pm.expect(b.title).to.eql('Newman legacy hernoemd'); pm.expect((b.metadata || {}).deletedAt).to.eql(undefined); });"))
req('archive', 'admin', 'DELETE', C, st(200, J + "pm.test('archived', () => { pm.expect(b.archived).to.eql(true); pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hg_session')); });"))
req('read back: archived', 'admin', 'GET', C, st(200, J + "pm.test('archive marker', () => { pm.expect(b.metadata.deletedAt).to.be.a('string'); pm.expect(b.metadata.deletedBy).to.be.a('string'); });"))
req('restore', 'admin', 'POST', C + '/restore', st(200, J + "pm.test('no archive marker', () => pm.expect((b.metadata || {}).deletedAt).to.eql(undefined));"))
req('read back: restored', 'admin', 'GET', C, st(200, J + "pm.test('active again', () => pm.expect((b.metadata || {}).deletedAt).to.eql(undefined));"))
req('delete permanently', 'admin', 'DELETE', C + '/permanent', st(200, J + "pm.test('deleted', () => { pm.expect(b.message).to.include('permanently deleted'); pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hg_session')); });"))
req('gone: show - 404', 'admin', 'GET', C, st(404))
req('gone: restore - 404', 'admin', 'POST', C + '/restore', st(404))

P = API + '/assistant-prompts'
FIND = "const p = b.results.find(x => x.id === pm.collectionVariables.get('hg_prompt'));\n"
group('02 editing a prompt (PUT /api/assistant-prompts/{id})')
req('add a prompt', 'admin', 'POST', P, st(200, J + "pm.collectionVariables.set('hg_prompt', b.id);\npm.test('administered', () => pm.expect(b.administered).to.eql(true));"),
    body={'label': 'Newman prompt', 'prompt': 'Vat dit record samen.', 'usageScope': 'newman-scope', 'order': 1, 'enabled': True})
req('edit label, order and switch it off', 'admin', 'PUT', P + '/{{hg_prompt}}',
    st(200, J + "pm.test('edited, text kept', () => { pm.expect(b.id).to.eql(pm.collectionVariables.get('hg_prompt')); pm.expect(b.label).to.eql('Newman prompt bewerkt'); pm.expect(b.order).to.eql(4); pm.expect(b.enabled).to.eql(false); pm.expect(b.prompt).to.eql('Vat dit record samen.'); });"),
    body={'label': 'Newman prompt bewerkt', 'order': '4', 'enabled': False})
req('read it back', 'admin', 'GET', P, st(200, J + FIND + "pm.test('as edited', () => { pm.expect(p.label).to.eql('Newman prompt bewerkt'); pm.expect(p.enabled).to.eql(false); pm.expect(p.order).to.eql(4); });"))
req('a made-up prompt - 404', 'admin', 'PUT', P + '/00000000-0000-4000-8000-000000000000', st(404, J + "pm.test('says why', () => pm.expect(b.error).to.include('No such prompt'));"), body={'label': 'x', 'prompt': 'y'})
req('an empty label - 400', 'admin', 'PUT', P + '/{{hg_prompt}}', st(400, J + "pm.test('says why', () => pm.expect(b.error).to.include('label and a text'));"), body={'label': '  '})
req('an empty text - 400', 'admin', 'PUT', P + '/{{hg_prompt}}', st(400, J + "pm.test('says why', () => pm.expect(b.error).to.include('label and a text'));"), body={'prompt': ''})
req('an order that is no number - 400', 'admin', 'PUT', P + '/{{hg_prompt}}', st(400, J + "pm.test('says why', () => pm.expect(b.error).to.include('whole number'));"), body={'order': 'eerst'})
req('as a non-admin - 403', 'user', 'PUT', P + '/{{hg_prompt}}', st(403, "pm.test('no prompt data', () => pm.expect(pm.response.text()).to.not.include('Vat dit record'));"), body={'label': 'Newman inbreker'})
req('anonymous - 401', 'anon', 'PUT', P + '/{{hg_prompt}}', st(401, "pm.test('no prompt data', () => pm.expect(pm.response.text()).to.not.include('Vat dit record'));"), body={'label': 'Newman inbreker'})
req('the refused edits changed nothing', 'admin', 'GET', P, st(200, J + FIND + "pm.test('still listed, unchanged', () => { pm.expect(p.label).to.eql('Newman prompt bewerkt'); pm.expect(p.prompt).to.eql('Vat dit record samen.'); pm.expect(p.order).to.eql(4); });"))
req('switch it back on', 'admin', 'PUT', P + '/{{hg_prompt}}', st(200, J + "pm.test('on', () => pm.expect(b.enabled).to.eql(true));"), body={'enabled': True})

group('99 teardown')
req('delete the prompt', 'admin', 'DELETE', OR + '/objects/hermiq/agentassistantprompt/{{hg_prompt}}', st([200, 204]))
req('delete the agent', 'admin', 'DELETE', OR + '/objects/hermiq/agent/{{hg_agent}}', st([200, 204]))
req('revoke the user app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('delete the user', 'admin-pw', 'DELETE', OCS + '/cloud/users/{{hg_user}}?format=json', st([200, 404]))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

coll = {'info': {'name': 'hermiq-api-route-gaps', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': 'The hermiq API routes no CI-run collection reached on 10 Dec 2026. The deprecated /api/conversations/{uuid} aliases (show, messages, rename, archive, restore, permanent delete) on a session started through the old path on a seeded agent: each read back, a made-up session 404, another user refused, anonymous 401, the refused calls change nothing. Editing a prompt (PUT /api/assistant-prompts/{id}): edit + read back, unknown prompt 404, empty label or text and a non-numeric order 400, non-admin 403, anonymous 401. Seeds its own user, agent and prompt; teardown removes them. Generated by gen_hq_gaps.py (cov-newman-5).'},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in ('hg_user', 'hg_password', 'hg_admin_token', 'hg_user_token', 'hg_agent', 'hg_session', 'hg_prompt')]}
out = os.path.join(sys.argv[1], 'tests/integration/hermiq-api-route-gaps.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
