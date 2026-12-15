"""openregister-api-ops-facts-depth (cc-2, 14 Dec 2026): hardening report, operations facts, scope audit, agents stats/tools,
notification template gaps. BEFORE: 0-2 requests each. Covers: anonymous 401, non-admin 403 on facts/hardening/scope-audit,
body shapes and invariants (failing list agrees with meetsAllFloors and the controls). Creates one non-admin user, removes it.
usage: python3 gen_or_ops_facts.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{of_user}}', '{{of_pass}}')
A = '/index.php/apps/openregister/api'
ROUTES = ['hardening/report', 'operations/facts', 'permissions/scope-audit', 'agents/stats', 'agents/tools', 'notification-templates/gaps']
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('of_user', 'ofdepth' + Date.now());\npm.collectionVariables.set('of_pass', 'Of-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{of_user}}', 'password': '{{of_pass}}'}),
]
anon = [req('%s: anonymous -> 401' % p, 'GET', A + '/' + p, status(401), who=None) for p in ROUTES]
def refused(p, text):
    return req('%s: a non-admin is refused' % p, 'GET', A + '/' + p, status(403) + t('the refusal says why', "pm.expect(pm.response.json().detail).to.include(%s);" % json.dumps(text)), who=US)
admin_only = [refused('hardening/report', 'must be an admin'), refused('operations/facts', 'must be an admin'), refused('permissions/scope-audit', 'Administrator privileges are required')]
reads = [
    req('hardening report: the controls agree with the verdict', 'GET', A + '/hardening/report', status(200) + t('report', "const b = pm.response.json();",
        "pm.expect(Date.parse(b.generated)).to.be.a('number').and.not.NaN;", "pm.expect(b.controls).to.be.an('array').and.not.empty;",
        "b.controls.forEach(c => { pm.expect(c.id).to.be.a('string').and.not.empty; pm.expect(c.title).to.be.a('string'); pm.expect(c.category).to.be.a('string'); pm.expect(c.meetsFloor).to.be.a('boolean'); pm.expect(c.floor).to.be.a('number'); });",
        "pm.expect(new Set(b.controls.map(c => c.id)).size, 'control ids are unique').to.eql(b.controls.length);",
        "const failing = b.controls.filter(c => c.meetsFloor === false).map(c => c.id).sort();",
        "pm.expect(b.meetsAllFloors).to.eql(failing.length === 0);", "pm.expect(b.failing.map(f => (typeof f === 'string' ? f : f.id)).sort()).to.eql(failing);"), who=AD),
    req('operations facts: app, version, licence, runtime and dependencies', 'GET', A + '/operations/facts', status(200) + t('facts', "const b = pm.response.json();",
        "pm.expect(b.app).to.eql('openregister');", "pm.expect(b.version).to.match(/^\\d+\\.\\d+\\.\\d+/);", "pm.expect(b.licence).to.eql('EUPL-1.2');",
        "pm.expect(b.php).to.match(/^8\\./);", "pm.expect(b.nextcloud).to.match(/^\\d+\\./);", "pm.expect(b.dependencies).to.be.an('object');", "pm.expect(b.dependencies.openregister).to.eql(b.version);"), who=AD),
    req('scope audit: enforcement mode, schema count and a holder list per scope', 'GET', A + '/permissions/scope-audit', status(200) + t('audit', "const b = pm.response.json();",
        "pm.expect(b.denyEnforcement).to.be.a('string').and.not.empty;", "pm.expect(b.schemaCount).to.be.a('number').above(0);", "pm.expect(b.scopes).to.be.an('array').and.not.empty;",
        "b.scopes.forEach(s => { pm.expect(s.register).to.be.a('string'); pm.expect(s.schema).to.be.a('string'); pm.expect(s.holders).to.be.an('array'); pm.expect(s).to.have.property('denied'); pm.expect(s).to.have.property('byAction'); });",
        "b.scopes.forEach(s => s.holders.forEach(h => { pm.expect(h.principal).to.be.a('string'); pm.expect(h.verbs).to.be.an('array'); pm.expect(h.rules).to.be.an('array'); }));"), who=AD),
    req('notification template gaps: results and total agree (admin)', 'GET', A + '/notification-templates/gaps', status(200) + t('gaps', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.eql(b.results.length);"), who=AD),
]
user_reads = [
    req('agent stats: the counters add up (non-admin)', 'GET', A + '/agents/stats', status(200) + t('stats', "const b = pm.response.json();", "['total','active','inactive'].forEach(k => pm.expect(b[k], k).to.be.a('number').at.least(0));",
        "pm.expect(b.active + b.inactive).to.eql(b.total);"), who=US),
    req('agent tools: each tool names itself, its app and its icon', 'GET', A + '/agents/tools', status(200) + t('tools', "const b = pm.response.json();", "const ids = Object.keys(b.results);", "pm.expect(ids).to.not.be.empty;", "pm.expect(ids).to.include('openregister.register');",
        "ids.forEach(id => { const tool = b.results[id]; pm.expect(id.startsWith(tool.app + '.'), id).to.eql(true); pm.expect(tool.name).to.be.a('string').and.not.empty; pm.expect(tool.description).to.be.a('string').and.not.empty; pm.expect(tool.icon).to.be.a('string'); });"), who=US),
    req('notification template gaps for a non-admin: same shape', 'GET', A + '/notification-templates/gaps', status(200) + t('gaps', "const b = pm.response.json();", "pm.expect(b.total).to.eql(b.results.length);"), who=US),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{of_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-ops-facts-depth-2026-12-14', 'name': 'OpenRegister hardening report, operations facts and scope audit depth',
        'description': 'Hardening report, operations facts, scope audit, agent stats and tools, notification template gaps: anonymous 401, non-admin 403 on the admin routes, body shapes and internal consistency. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('of_user', ''), ('of_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Admin only: refused for a non-admin', admin_only), F('03 - Admin reads', reads), F('04 - Reads open to any user', user_reads), F('05 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-ops-facts-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
