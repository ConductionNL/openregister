"""larpinq-api-flows: seeded success paths (cov-newman-1, 7 Dec 2026). Usage: python3 gen_lq.py <larpinq repo>"""
import json, sys, uuid
from flowlib import req, t, status, ADMIN

USER = ("{{reach_user}}", "{{user_token}}")
repo = sys.argv[1]
read = json.load(open(f'{repo}/tests/integration/larpinq-api-reach-read.postman_collection.json'))
setup, teardown = read['item'][0], read['item'][-1]
assert setup['name'] == '00 setup' and teardown['name'] == '99 teardown'
A = '/index.php/apps/larpinq'
OR = '/index.php/apps/openregister/api/objects'
REFUSED = status(403) + t('the refusal says why', "pm.expect(pm.response.json().error).to.eql('Access denied');")


def keep(var, expr):
    return f"pm.collectionVariables.set('{var}', {expr});"


def members(role, present):
    exp = 'include' if present else 'not.include'
    return t(f"newman user {'is' if present else 'is not'} in {role}",
             f"const r = pm.response.json().roles.find(x => x.role === '{role}');",
             "pm.expect(r, 'role listed').to.be.an('object');",
             f"pm.expect(r.members.map(m => m.uid)).to.{exp}(pm.collectionVariables.get('reach_user'));")


inv = []
inv.append(req('start clean: newman user not a writer (200 removed or 404)', 'DELETE', A + '/api/staff/larpinq-writers/members/{{reach_user}}', status(200, 404)))
inv.append(req('the team as non-admin -> 403', 'GET', A + '/api/staff', REFUSED, who=USER))
inv.append(req('create an invite for an unknown role -> 400', 'POST', A + '/api/staff-invites',
    status(400) + t('says Unknown role', "pm.expect(pm.response.json().error).to.eql('Unknown role');"), body={'role': 'nonsense'}))
inv.append(req('create an invite valid for 500 days -> 400', 'POST', A + '/api/staff-invites',
    status(400) + t('names the 1-90 day limit', "pm.expect(pm.response.json().error).to.eql('An invite is valid for 1 to 90 days');"),
    body={'role': 'larpinq-writers', 'days': 500}))
inv.append(req('create an invite as non-admin -> 403', 'POST', A + '/api/staff-invites', REFUSED, who=USER, body={'role': 'larpinq-writers'}))
inv.append(req('create a single-use writers invite (3 days) -> 201', 'POST', A + '/api/staff-invites',
    status(201) + t('invite with token, unused', "const b = pm.response.json();",
        "pm.expect(b.token).to.be.a('string').and.not.empty;",
        "pm.expect(b.invite.role).to.eql('larpinq-writers');", "pm.expect(b.invite.maxUses).to.eql(1);",
        "pm.expect(b.invite.uses).to.eql([]);", "pm.expect(b.invite.createdBy).to.eql(pm.collectionVariables.get('admin_user'));",
        "const days = (new Date(b.invite.expiresAt) - Date.now()) / 86400000;", "pm.expect(days).to.be.within(2.9, 3.1);",
        keep('invite_token', 'b.token'), keep('invite_id', 'b.invite.id'),
        keep('invite_register', "b.invite['@self'].register"), keep('invite_schema', "b.invite['@self'].schema")),
    body={'role': 'larpinq-writers', 'days': 3, 'maxUses': 1}))
inv.append(req('the team lists the open invite', 'GET', A + '/api/staff',
    status(200) + members('larpinq-writers', False) + t('invite listed', "pm.expect(pm.response.json().invites.map(i => i.id)).to.include(pm.collectionVariables.get('invite_id'));")))
inv.append(req('the invitee inspects the token: valid', 'POST', A + '/api/staff-invites/inspect',
    status(200) + t('role and state', "pm.expect(pm.response.json()).to.eql({role: 'larpinq-writers', state: 'valid'});"), who=USER,
    body='{"token": "{{invite_token}}"}'))
inv.append(req('inspect an unknown token -> 404', 'POST', A + '/api/staff-invites/inspect',
    status(404) + t('says No such invite', "pm.expect(pm.response.json().error).to.eql('No such invite');"), who=USER, body={'token': 'newman-no-such-token'}))
inv.append(req('the invitee redeems it -> joined', 'POST', A + '/api/staff-invites/redeem',
    status(200) + t('joined the role', "pm.expect(pm.response.json()).to.eql({role: 'larpinq-writers', joined: true});"), who=USER,
    body='{"token": "{{invite_token}}"}'))
inv.append(req('the team now has the invitee as writer, the use recorded', 'GET', A + '/api/staff',
    status(200) + members('larpinq-writers', True) + t('one use by the invitee',
        "const i = pm.response.json().invites.find(x => x.id === pm.collectionVariables.get('invite_id'));",
        "pm.expect(i, 'invite listed').to.be.an('object');", "pm.expect(i.uses.map(u => u.uid)).to.eql([pm.collectionVariables.get('reach_user')]);")))
inv.append(req('redeem the single-use invite again -> 410 used-up', 'POST', A + '/api/staff-invites/redeem',
    status(410) + t('state used-up', "pm.expect(pm.response.json().state).to.eql('used-up');"), who=USER, body='{"token": "{{invite_token}}"}'))
inv.append(req('inspect after use: used-up', 'POST', A + '/api/staff-invites/inspect',
    status(200) + t('state used-up', "pm.expect(pm.response.json().state).to.eql('used-up');"), who=USER, body='{"token": "{{invite_token}}"}'))
inv.append(req('the invitee removes themself as non-admin -> 403', 'DELETE', A + '/api/staff/larpinq-writers/members/{{reach_user}}', REFUSED, who=USER))
inv.append(req('admin removes the invitee from writers', 'DELETE', A + '/api/staff/larpinq-writers/members/{{reach_user}}',
    status(200) + t('removed', "pm.expect(pm.response.json()).to.eql({removed: true, role: 'larpinq-writers', uid: pm.collectionVariables.get('reach_user')});")))
inv.append(req('removing again -> 404 not a member', 'DELETE', A + '/api/staff/larpinq-writers/members/{{reach_user}}',
    status(404) + t('says Not a member of this role', "pm.expect(pm.response.json().error).to.eql('Not a member of this role');")))
inv.append(req('the team no longer has the invitee', 'GET', A + '/api/staff', status(200) + members('larpinq-writers', False)))
inv.append(req('cleanup: delete the used invite', 'DELETE', OR + '/{{invite_register}}/{{invite_schema}}/{{invite_id}}', status(200, 204)))
inv.append(req('revoke the deleted invite -> 404', 'POST', A + '/api/staff-invites/{{invite_id}}/revoke',
    status(404) + t('says Invite not found', "pm.expect(pm.response.json().error).to.eql('Invite not found');")))

rv = []
rv.append(req('start clean: newman user not in rules (200 removed or 404)', 'DELETE', A + '/api/staff/larpinq-rules/members/{{reach_user}}', status(200, 404)))
rv.append(req('create a rules invite -> 201', 'POST', A + '/api/staff-invites',
    status(201) + t('valid for the default 7 days', "const b = pm.response.json();",
        "const days = (new Date(b.invite.expiresAt) - Date.now()) / 86400000;", "pm.expect(days).to.be.within(6.9, 7.1);",
        keep('rinvite_token', 'b.token'), keep('rinvite_id', 'b.invite.id')),
    body={'role': 'larpinq-rules'}))
rv.append(req('revoke the real invite as non-admin -> 403', 'POST', A + '/api/staff-invites/{{rinvite_id}}/revoke', REFUSED, who=USER))
rv.append(req('the invite still inspects as valid', 'POST', A + '/api/staff-invites/inspect',
    status(200) + t('state valid', "pm.expect(pm.response.json().state).to.eql('valid');"), who=USER, body='{"token": "{{rinvite_token}}"}'))
rv.append(req('admin revokes the invite', 'POST', A + '/api/staff-invites/{{rinvite_id}}/revoke',
    status(200) + t('revoked by the admin', "const i = pm.response.json();",
        "pm.expect(i.id).to.eql(pm.collectionVariables.get('rinvite_id'));",
        "pm.expect(i.revokedBy).to.eql(pm.collectionVariables.get('admin_user'));", "pm.expect(i.revokedAt).to.be.a('string').and.not.empty;")))
rv.append(req('inspect after revoke: revoked', 'POST', A + '/api/staff-invites/inspect',
    status(200) + t('state revoked', "pm.expect(pm.response.json()).to.eql({role: 'larpinq-rules', state: 'revoked'});"), who=USER, body='{"token": "{{rinvite_token}}"}'))
rv.append(req('redeem the revoked invite -> 410 revoked', 'POST', A + '/api/staff-invites/redeem',
    status(410) + t('state revoked', "pm.expect(pm.response.json().state).to.eql('revoked');"), who=USER, body='{"token": "{{rinvite_token}}"}'))
rv.append(req('the refused redeem added nobody to rules', 'GET', A + '/api/staff', status(200) + members('larpinq-rules', False)))
rv.append(req('cleanup: delete the revoked invite', 'DELETE', OR + '/{{invite_register}}/{{invite_schema}}/{{rinvite_id}}', status(200, 204)))

col = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'larpinq-api-flows')),
             'name': 'Larpinq API: seeded success paths',
             'description': "Seeded flows over larpinq's staff invites: an admin creates an invite, the non-admin user inspects and redeems it and joins the role, the team shows the member and the recorded use, a second redeem is refused (410 used-up), the admin removes the member; a second invite is revoked and then refused (410 revoked). Business refusals (unknown role, days out of range, unknown token) and non-admin refusals on the real objects. Each folder deletes what it made. 00 setup and 99 teardown are the same as larpinq-api-reach-read's. Needs no demo data.",
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'variable': read['variable'] + [{'key': k, 'value': ''} for k in ('invite_token', 'invite_id', 'invite_register', 'invite_schema', 'rinvite_token', 'rinvite_id')],
    'item': [setup, {'name': '10 seeded: staff invite redeemed and member removed', 'item': inv},
             {'name': '11 seeded: staff invite revoked', 'item': rv}, teardown],
}
out = f'{repo}/tests/integration/larpinq-api-flows.postman_collection.json'
json.dump(col, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in col['item']))
