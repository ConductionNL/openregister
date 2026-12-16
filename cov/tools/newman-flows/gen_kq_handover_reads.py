"""keepiq: reads that had no call in any collection (folder '70 handover, setup and link-share reads')
in keepiq-api-flows: setup/status, handovers/context + the staff-gated handover reads, admin/handover-gate,
link-share-defaults, link-share-contacts.  usage: gen_kq_handover_reads.py <keepiq checkout> [dir of flowlib.py]"""
import json, sys, os
repo = sys.argv[1]
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status, USER
A = '/index.php/apps/keepiq/api'
NOTLOGGED = t('says nobody is signed in', "pm.expect(pm.response.json().message).to.include('not logged in');")
ANON = status(401) + NOTLOGGED
ADMINONLY = status(403) + t('says it needs an admin', "pm.expect(pm.response.json().message).to.include('must be an admin');")
STAFF = status(404) + t('the staff check answers "not found", not 403, so a non-staff user learns nothing',
    "const b = pm.response.json();", "pm.expect(b.message).to.eql('Not found');", "pm.expect(b.check).to.eql('staff');")
items = [
 req('GET setup/status lists the datasets and steps', 'GET', A + '/setup/status', status(200) + t(
     'a finished wizard with the none dataset first',
     "const b = pm.response.json();", "pm.expect(b.version).to.eql(1);", "pm.expect(b.completed).to.be.a('boolean');",
     "pm.expect(b.datasets.map(d => d.id)).to.include('none');",
     "b.datasets.forEach(d => { pm.expect(d.label).to.be.a('string').and.not.empty; pm.expect(d.description).to.be.a('string').and.not.empty; });",
     "pm.expect(Object.keys(b.steps)).to.include.members(['welcome', 'example-set', 'done']);")),
 req('GET setup/status as a non-admin is refused', 'GET', A + '/setup/status', ADMINONLY, who=USER),
 req('GET setup/status anonymous is refused', 'GET', A + '/setup/status', ANON, who=None),
 req('GET handovers/context tells a non-staff user the feature facts only', 'GET', A + '/handovers/context', status(200) + t(
     'not staff, the allowed types, lifetimes and statuses',
     "const b = pm.response.json();", "pm.expect(b.isStaff).to.eql(false);", "pm.expect(b.enabled).to.be.a('boolean');",
     "pm.expect(b.types).to.eql(['api_key', 'client_secret', 'password', 'login']);",
     "pm.expect(b.expiryHours).to.eql([24, 168, 720]);",
     "pm.expect(b.statuses).to.include.members(['sent', 'shown', 'confirmed', 'expired', 'rotation_requested', 'revoked']);"), who=USER),
 req('GET handovers/context for the admin is not staff either', 'GET', A + '/handovers/context', status(200) + t(
     'no staff group is configured, so nobody is staff', "pm.expect(pm.response.json().isStaff).to.eql(false);")),
 req('GET handovers/context anonymous is refused', 'GET', A + '/handovers/context', ANON, who=None),
]
for path in ('handovers/organisations', 'handovers/items', 'handovers/items/{{missing_id}}', 'handovers/export',
             'handovers/rotation-requests', 'handovers/rotation-requests/{{missing_id}}'):
    items.append(req('GET %s as a non-staff user is "not found"' % path.replace('{{missing_id}}', '<id>'), 'GET', A + '/' + path, STAFF, who=USER))
    items.append(req('GET %s anonymous is refused' % path.replace('{{missing_id}}', '<id>'), 'GET', A + '/' + path, ANON, who=None))
items += [
 req('GET handovers/organisations as the admin (no staff group) is "not found"', 'GET', A + '/handovers/organisations', STAFF),
 req('GET admin/handover-gate lists the readiness checklist', 'GET', A + '/admin/handover-gate', status(200) + t(
     'switched off, with the checklist and a minimum trust level',
     "const b = pm.response.json();", "pm.expect(b.enabled).to.be.a('boolean');", "pm.expect(b.staffGroups).to.be.an('array');",
     "pm.expect(b.minTrust).to.be.a('string').and.not.empty;",
     "pm.expect(b.items.map(i => i.id)).to.include.members(['threat_model_reviewed', 'csp_evidence', 'key_handling_tests', 'rate_limits', 'audit_reconciliation', 'retention_statement', 'log_scan', 'external_review']);")),
 req('GET admin/handover-gate as a non-admin is refused', 'GET', A + '/admin/handover-gate', ADMINONLY, who=USER),
 req('GET admin/handover-gate anonymous is refused', 'GET', A + '/admin/handover-gate', ANON, who=None),
 req('GET v1/link-share-defaults gives the choices and the word list', 'GET', A + '/v1/link-share-defaults', status(200) + t(
     'the default is one of the choices, 24 h reminders, a word list for passphrases',
     "const b = pm.response.json();", "pm.expect(b.expiryChoices).to.eql(['24h', '7d', '30d']);",
     "pm.expect(b.expiryChoices).to.include(b.defaultExpiry);", "pm.expect(b.reminderHours).to.be.a('number').and.above(0);",
     "pm.expect(b.passphraseWords).to.be.an('array').with.length.above(30);",
     "b.passphraseWords.forEach(w => pm.expect(w).to.match(/^[a-z]+$/));"), who=USER),
 req('GET v1/link-share-defaults anonymous is refused', 'GET', A + '/v1/link-share-defaults', status(401), who=None),
 req('GET v1/link-share-contacts has no contacts for a fresh user', 'GET', A + '/v1/link-share-contacts', status(200) + t(
     'an empty list, and not answered yet',
     "const b = pm.response.json();", "pm.expect(b.contacts).to.eql([]);", "pm.expect(b.answered).to.eql(false);"), who=USER),
 req('GET v1/link-share-contacts anonymous is refused', 'GET', A + '/v1/link-share-contacts', status(401), who=None),
]
f = os.path.join(repo, 'tests/integration/keepiq-api-flows.postman_collection.json')
d = json.load(open(f))
d['item'] = [i for i in d['item'] if not i['name'].startswith('70 ')]
pos = [i['name'] for i in d['item']].index('99 teardown')
d['item'].insert(pos, {'name': '70 handover, setup and link-share reads', 'item': items})
json.dump(d, open(f, 'w'), indent='\t', ensure_ascii=False); open(f, 'a').write('\n')
