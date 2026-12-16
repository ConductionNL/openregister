"""keepiq: the handover release gate and the staff-only handover reads (folder '71 handover gate and staff reads')
in keepiq-api-flows. A staff group is made through the OCS group API (account password: app passwords are refused
there), the gate is filled with evidence, accepted and enabled, the staff reads answer, then everything is put back
(evidence cleared, staff groups empty, handovers off, group removed). The acceptance record has no clear route, so it stays.
usage: gen_kq_handover_gate.py <keepiq checkout> [dir of flowlib.py]"""
import json, sys, os
repo = sys.argv[1]
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status, USER
PW = ("{{admin_user}}", "{{admin_password}}")
A = '/index.php/apps/keepiq/api'
G = A + '/admin/handover-gate'
H = A + '/handovers'
OCS = '/ocs/v1.php/cloud'
ITEMS = ['threat_model_reviewed', 'csp_evidence', 'key_handling_tests', 'rate_limits', 'audit_reconciliation',
         'retention_statement', 'log_scan', 'external_review', 'penetration_test']
GROUP = 'newman-handover-staff'
ADMINONLY = status(403) + t('says it needs an admin', "pm.expect(pm.response.json().message).to.include('must be an admin');")
ANON = status(401) + t('says nobody is signed in', "pm.expect(pm.response.json().message).to.include('not logged in');")
def refusal(code, check, text=None):
    lines = ["const b = pm.response.json();", "pm.expect(b.check).to.eql(%s);" % json.dumps(check), "pm.expect(b.message).to.be.a('string').and.not.empty;"]
    if text:
        lines.append("pm.expect(b.message).to.include(%s);" % json.dumps(text))
    return status(code) + t('the refusal names the failed check (%s)' % check, *lines)
def gate(*lines):
    return status(200) + t('the gate as stored', "const g = pm.response.json();", *lines)
OPEN_ALL = "pm.expect(g.openItems).to.have.members(%s);" % json.dumps(ITEMS)

items = [
 req('make the staff group', 'POST', OCS + '/groups?format=json', status(200) + t('answered', "pm.expect(pm.response.json().ocs.meta.statuscode).to.be.oneOf([100, 102]);"), who=PW, body={'groupid': GROUP}),
 req('put the non-admin in it', 'POST', OCS + '/users/{{user_name}}/groups?format=json', status(200) + t('added', "pm.expect(pm.response.json().ocs.meta.statuscode).to.eql(100);"), who=PW, body={'groupid': GROUP}),
 req('PUT handover-gate with a trust below the floor is 400', 'PUT', G, refusal(400, 'trust', 'never lower'), body={'staffGroups': [GROUP], 'minTrust': 'low'}),
 req('PUT handover-gate names the staff group and a high trust floor', 'PUT', G, gate(
     "pm.expect(g.staffGroups).to.eql(['%s']);" % GROUP, "pm.expect(g.minTrust).to.eql('high');", "pm.expect(g.enabled).to.eql(false);",
     "pm.expect(g.items.map(i => i.id)).to.have.members(%s);" % json.dumps(ITEMS)), body={'staffGroups': [GROUP], 'minTrust': 'high'}),
 req('PUT handover-gate as a non-admin is refused', 'PUT', G, ADMINONLY, who=USER, body={'staffGroups': [GROUP], 'minTrust': 'high'}),
 req('PUT handover-gate anonymous is refused', 'PUT', G, ANON, who=None, body={'staffGroups': [], 'minTrust': 'high'}),
 req('POST evidence for an unknown item is 400', 'POST', G + '/evidence', refusal(400, 'evidence', 'Name a gate item'), body={'item': 'nope', 'link': 'https://example.org/e'}),
 req('POST evidence without a link is 400', 'POST', G + '/evidence', refusal(400, 'evidence', 'Name a gate item'), body={'item': 'log_scan', 'link': ''}),
 req('POST evidence as a non-admin is refused', 'POST', G + '/evidence', ADMINONLY, who=USER, body={'item': 'log_scan', 'link': 'https://example.org/e'}),
 req('POST evidence anonymous is refused', 'POST', G + '/evidence', ANON, who=None, body={'item': 'log_scan', 'link': 'https://example.org/e'}),
 req('POST evidence records one item with who and when', 'POST', G + '/evidence', gate(
     "const e = g.items.find(i => i.id === 'log_scan').evidence;",
     "pm.expect(e.link).to.eql('https://example.org/log_scan');", "pm.expect(e.note).to.eql('newman');",
     "pm.expect(e.recordedBy).to.eql(pm.collectionVariables.get('admin_user'));", "pm.expect(e.recordedAt).to.match(/^\\d{4}-\\d{2}-\\d{2}T/);",
     "pm.expect(g.openItems).to.not.include('log_scan');", "pm.expect(g.openItems).to.have.lengthOf(%d);" % (len(ITEMS) - 1)),
     body={'item': 'log_scan', 'link': 'https://example.org/log_scan', 'note': 'newman'}),
 req('DELETE evidence as a non-admin is refused', 'DELETE', G + '/evidence/log_scan', ADMINONLY, who=USER),
 req('DELETE evidence anonymous is refused', 'DELETE', G + '/evidence/log_scan', ANON, who=None),
 req('DELETE evidence clears the item again', 'DELETE', G + '/evidence/log_scan', gate(
     "pm.expect(g.items.find(i => i.id === 'log_scan').evidence).to.eql(null);", "pm.expect(g.openItems).to.include('log_scan');", OPEN_ALL)),
 req('POST acceptance while evidence is missing is 400', 'POST', G + '/acceptance', refusal(400, 'gate', 'Evidence is missing for'), body={'acceptedBy': 'Ruben', 'statement': 'newman'}),
 req('POST enable while the gate is open is 409', 'POST', G + '/enable', refusal(409, 'gate', 'The release gate is open'), body={}),
 req('POST enable as a non-admin is refused', 'POST', G + '/enable', ADMINONLY, who=USER, body={}),
 req('POST disable as a non-admin is refused', 'POST', G + '/disable', ADMINONLY, who=USER, body={}),
 req('POST acceptance as a non-admin is refused', 'POST', G + '/acceptance', ADMINONLY, who=USER, body={'acceptedBy': 'x', 'statement': 'x'}),
 req('POST enable anonymous is refused', 'POST', G + '/enable', ANON, who=None, body={}),
]
for i in ITEMS:
    items.append(req('POST evidence for %s' % i, 'POST', G + '/evidence', gate(
        "pm.expect(g.items.find(i => i.id === '%s').evidence.link).to.eql('https://example.org/%s');" % (i, i),
        "pm.expect(g.openItems).to.not.include('%s');" % i), body={'item': i, 'link': 'https://example.org/' + i}))
items += [
 req('POST acceptance without a name is 400', 'POST', G + '/acceptance', refusal(400, 'acceptance', 'Name who accepts'), body={'acceptedBy': '', 'statement': 'newman'}),
 req('POST acceptance records who accepted and why', 'POST', G + '/acceptance', gate(
     "pm.expect(g.openItems).to.eql([]);", "pm.expect(g.acceptance.acceptedBy).to.eql('Newman');", "pm.expect(g.acceptance.statement).to.eql('newman run');",
     "pm.expect(g.acceptance.recordedBy).to.eql(pm.collectionVariables.get('admin_user'));", "pm.expect(g.enabled).to.eql(false);"), body={'acceptedBy': 'Newman', 'statement': 'newman run'}),
 req('POST enable turns handovers on', 'POST', G + '/enable', gate("pm.expect(g.enabled).to.eql(true);", "pm.expect(g.openItems).to.eql([]);"), body={}),
 req('GET handovers/context tells the staff member handovers are on', 'GET', H + '/context', status(200) + t(
     'staff, enabled, the high floor', "const b = pm.response.json();", "pm.expect(b.enabled).to.eql(true);", "pm.expect(b.isStaff).to.eql(true);", "pm.expect(b.minTrust).to.eql('high');"), who=USER),
 req('GET handovers/organisations lists for staff', 'GET', H + '/organisations', status(200) + t('a results list', "pm.expect(pm.response.json().results).to.be.an('array');"), who=USER),
 req('GET handovers/items lists for staff with the filter counts and figures', 'GET', H + '/items', status(200) + t(
     'a page with counts and a figure per status', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');", "pm.expect(b.page).to.eql(1);",
     "pm.expect(b.total).to.be.a('number');", "pm.expect(Object.keys(b.counts)).to.have.members(['all', 'unconfirmed', 'rotation', 'expired', 'done']);",
     "pm.expect(Object.keys(b.figures.statuses)).to.have.members(['sent', 'shown', 'confirmed', 'expired', 'rotation_requested', 'revoked']);"), who=USER),
 req('GET handovers/export answers the CSV header for staff', 'GET', H + '/export', status(200) + t(
     'the header row of the export', "pm.expect(pm.response.text()).to.match(/^item,type,client,environment,recipients,sent_at,sent_by,status,shown_by,shown_at,confirmed_by,confirmed_at,expires_at/);"), who=USER),
 req('GET handovers/rotation-requests lists for staff', 'GET', H + '/rotation-requests', status(200) + t('a results list', "pm.expect(pm.response.json().results).to.be.an('array');"), who=USER),
 req('GET handovers/items/{id} of a made-up item is 404', 'GET', H + '/items/{{missing_id}}', refusal(404, 'item'), who=USER),
 req('GET handovers/rotation-requests/{id} of a made-up request is 404', 'GET', H + '/rotation-requests/{{missing_id}}', refusal(404, 'request'), who=USER),
 req('GET handovers/organisations/{id}/environments of a made-up client is 404', 'GET', H + '/organisations/{{missing_id}}/environments', refusal(404, 'client'), who=USER),
 req('GET handovers/organisations/{id}/contacts of a made-up client is 404', 'GET', H + '/organisations/{{missing_id}}/contacts', refusal(404, 'client'), who=USER),
 req('POST handovers without a client organisation is 422', 'POST', H, refusal(422, 'shape', 'clientOrganisationId'), who=USER, body={}),
 req('POST handovers/items/{id}/revoke of a made-up item is 404', 'POST', H + '/items/{{missing_id}}/revoke', refusal(404, 'scope'), who=USER, body={}),
 req('POST handovers/items/{id}/remind of a made-up item is 404', 'POST', H + '/items/{{missing_id}}/remind', refusal(404, 'scope'), who=USER, body={}),
]
for act in ('vault', 'target', 'skip', 'decline'):
    items.append(req('POST handovers/rotation-requests/{id}/%s of a made-up request is 404' % act, 'POST', H + '/rotation-requests/{{missing_id}}/' + act, refusal(404, 'request'), who=USER, body={}))
items += [
 req('POST handovers/items/{id}/revoke by the admin outside the staff group is 404', 'POST', H + '/items/{{missing_id}}/revoke', refusal(404, 'staff'), body={}),
 req('POST disable turns handovers off at once', 'POST', G + '/disable', gate("pm.expect(g.enabled).to.eql(false);"), body={}),
 req('GET handovers/context after disable: still staff, handovers off', 'GET', H + '/context', status(200) + t(
     'off', "pm.expect(pm.response.json().enabled).to.eql(false);", "pm.expect(pm.response.json().isStaff).to.eql(true);"), who=USER),
]
for i in ITEMS:
    items.append(req('DELETE evidence %s (put back)' % i, 'DELETE', G + '/evidence/' + i, gate("pm.expect(g.items.find(i => i.id === '%s').evidence).to.eql(null);" % i)))
items += [
 req('PUT handover-gate puts the staff groups and the floor back', 'PUT', G, gate("pm.expect(g.staffGroups).to.eql([]);", "pm.expect(g.minTrust).to.eql('substantial');", "pm.expect(g.enabled).to.eql(false);", OPEN_ALL), body={'staffGroups': [], 'minTrust': 'substantial'}),
 req('GET handovers/context: the member is no longer staff', 'GET', H + '/context', status(200) + t('not staff', "pm.expect(pm.response.json().isStaff).to.eql(false);"), who=USER),
 req('remove the staff group', 'DELETE', OCS + '/groups/' + GROUP + '?format=json', status(200) + t('removed', "pm.expect(pm.response.json().ocs.meta.statuscode).to.eql(100);"), who=PW),
]
f = os.path.join(repo, 'tests/integration/keepiq-api-flows.postman_collection.json')
d = json.load(open(f))
d['item'] = [i for i in d['item'] if not i['name'].startswith('71 ')]
pos = [i['name'] for i in d['item']].index('99 teardown')
d['item'].insert(pos, {'name': '71 handover gate and staff reads', 'item': items})
json.dump(d, open(f, 'w'), indent='\t', ensure_ascii=False); open(f, 'a').write('\n')
