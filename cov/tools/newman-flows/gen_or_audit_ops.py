"""openregister-api-audit-ops-depth (cb-1, 15 Dec 2026): audit-trail verify/integrity/subject-lookup, operations console and
consistency, party resolve, e-mail search, schema property conversions. BEFORE: 1 request each. Covers anonymous 401,
non-admin 403 (audit reads: 'administrators and the auditor group'), the 400 of a missing parameter, body shapes and internal
consistency. Instance-dependent figures (counts, validity) are asserted by type and invariant only. Creates one non-admin user, removes it.
usage: python3 gen_or_audit_ops.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{ao_user}}', '{{ao_pass}}')
A = '/index.php/apps/openregister/api'
ROUTES = ['audit-trails/verify', 'audit-trails/integrity', 'audit-trails/subject-lookup?identifier=x', 'operations/console', 'operations/consistency',
          'parties/resolve?address=x%40example.invalid', 'emails/search', 'schemas/property-conversions']
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('ao_user', 'aodepth' + Date.now());\npm.collectionVariables.set('ao_pass', 'Ao-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{ao_user}}', 'password': '{{ao_pass}}'}),
]
anon = [req('%s: anonymous -> 401' % p.split('?')[0], 'GET', A + '/' + p, status(401), who=None) for p in ROUTES]
def refused(p, text):
    return req('%s: a non-admin is refused' % p.split('?')[0], 'GET', A + '/' + p, status(403) + t('the refusal says why', "pm.expect(pm.response.json().detail).to.include(%s);" % json.dumps(text)), who=US)
AUD = 'administrators and the auditor group'
admin_only = [refused('audit-trails/verify', AUD), refused('audit-trails/integrity', AUD), refused('audit-trails/subject-lookup?identifier=x', AUD),
              refused('operations/console', 'must be an admin'), refused('operations/consistency', 'must be an admin'), refused('schemas/property-conversions', 'must be an admin')]
reads = [
    req('audit verify: the chain verdict is complete and self-consistent', 'GET', A + '/audit-trails/verify', status(200) + t('verdict', "const b = pm.response.json();",
        "pm.expect(b.valid).to.be.a('boolean');",
        "['entriesVerified','skippedNullHashes','purgedTombstones','unprovenTombstones','unkeyedEntries','unsealedAfterCutover'].forEach(k => pm.expect(b[k], k).to.be.a('number').at.least(0));",
        "pm.expect(b.keyBoundaryIntact).to.be.a('boolean');", "pm.expect(b.tombstoneLedger).to.be.an('object');", "pm.expect(b.tombstoneLedger.valid).to.be.a('boolean');",
        "if (b.valid === true) { pm.expect(b.brokenAt, 'a valid chain has no break').to.eql(null); }"), who=AD),
    req('audit integrity: sealed + unsealed = total, coverage within 0..1 or 0..100', 'GET', A + '/audit-trails/integrity', status(200) + t('integrity', "const b = pm.response.json();",
        "['total','sealed','unsealed'].forEach(k => pm.expect(b[k], k).to.be.a('number').at.least(0));", "pm.expect(b.sealed + b.unsealed).to.eql(b.total);",
        "pm.expect(b.coverage).to.be.a('number').within(0, 100);", "if (b.sealed === 0) { pm.expect(b.lastSealedId).to.eql(null); }"), who=AD),
    req('audit subject lookup without identifier -> 400', 'GET', A + '/audit-trails/subject-lookup', status(400) + t('says what is missing', "pm.expect(pm.response.json().error).to.eql('identifier parameter is required');"), who=AD),
    req('audit subject lookup with an empty identifier -> 400', 'GET', A + '/audit-trails/subject-lookup?identifier=', status(400), who=AD),
    req('audit subject lookup of an unknown subject is an empty list', 'GET', A + '/audit-trails/subject-lookup?identifier=aodepth-nobody-{{ao_user}}', status(200) + t('empty', "pm.expect(pm.response.json()).to.be.an('array').that.is.empty;"), who=AD),
    req('operations console: window plus the three panes', 'GET', A + '/operations/console', status(200) + t('console', "const b = pm.response.json();",
        "pm.expect(b.window.hours).to.eql(24);", "pm.expect(Date.parse(b.window.since)).to.be.a('number').and.not.NaN;",
        "pm.expect(b.panes.map(p => p.id)).to.eql(['jobs','notifications','rule-runs']);",
        "b.panes.forEach(p => { pm.expect(p.total, p.id).to.be.a('number').at.least(0); pm.expect(p.attention, p.id).to.be.a('number').within(0, p.total === 0 ? 0 : Math.max(p.total, p.attention)); });",
        "const jobs = b.panes[0]; pm.expect(jobs.registered).to.be.a('number'); pm.expect(jobs.unobserved).to.be.at.most(jobs.registered);",
        "const n = b.panes[1]; pm.expect(n.delivered + n.queued).to.be.at.most(n.total);"), who=AD),
    req('operations console: hours=1 narrows the window', 'GET', A + '/operations/console?hours=1', status(200) + t('one hour', "const b = pm.response.json();", "pm.expect(b.window.hours).to.eql(1);",
        "const age = Date.now() - Date.parse(b.window.since); pm.expect(age).to.be.within(3500000, 3700000);"), who=AD),
    req('operations console: a non-numeric hours falls back to 24', 'GET', A + '/operations/console?hours=abc', status(200) + t('default', "pm.expect(pm.response.json().window.hours).to.eql(24);"), who=AD),
    req('operations consistency: every check reports a count and a slug', 'GET', A + '/operations/consistency', status(200) + t('consistency', "const b = pm.response.json();",
        "pm.expect(b.findings).to.be.an('array').and.not.empty;", "pm.expect(b.checked).to.eql(b.findings.length);",
        "b.findings.forEach(f => { pm.expect(f.slug).to.be.a('string').and.not.empty; pm.expect(f.title).to.be.a('string'); pm.expect(f.count, f.slug).to.be.a('number').at.least(0); pm.expect(f.objects, f.slug).to.be.an('array'); });",
        "pm.expect(new Set(b.findings.map(f => f.slug)).size, 'slugs are unique').to.eql(b.findings.length);",
        "pm.expect(b.findings.map(f => f.slug)).to.include.members(['orphan-relations', 'orphan-follows', 'runs-never-closed']);",
        "pm.expect(b.inconsistent).to.eql(b.findings.filter(f => f.count > 0).length);"), who=AD),
    req('party resolve without an address -> 400 (any user)', 'GET', A + '/parties/resolve', status(400) + t('says what is missing', "pm.expect(pm.response.json().error).to.eql('address is required');"), who=US),
    req('party resolve of an address nobody holds -> 404', 'GET', A + '/parties/resolve?address=aodepth-nobody%40example.invalid', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('No party holds that address');"), who=US),
    req('property conversions: each source type names its targets', 'GET', A + '/schemas/property-conversions', status(200) + t('conversions', "const b = pm.response.json();",
        "pm.expect(b.total).to.eql(b.results.length);", "const m = {}; b.results.forEach(r => { m[r.from] = r.to; pm.expect(r.to).to.be.an('array').and.not.empty; pm.expect(r.to).to.not.include(r.from); });",
        "pm.expect(Object.keys(m)).to.have.lengthOf(b.results.length);", "pm.expect(m.string).to.include.members(['number','integer','boolean']);", "pm.expect(m.integer).to.include('string');"), who=AD),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{ao_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-audit-ops-depth-2026-12-15', 'name': 'OpenRegister audit-trail reads, operations console and consistency depth',
        'description': 'Audit-trail verify, integrity and subject lookup, operations console and consistency, party resolve, schema property conversions: anonymous 401, non-admin 403, the 400/404 refusals, body shapes and internal consistency. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('ao_user', ''), ('ao_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Admin only: refused for a non-admin', admin_only), F('03 - Reads and refusals', reads), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-audit-ops-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
