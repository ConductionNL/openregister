"""openregister-api-admin-stats-depth (cc-2, 14 Dec 2026): the once-hit read routes for instance statistics and catalogues.
BEFORE: GET /api/files/stats, /files/types, /flow/node-catalog, /flow/principal-types, /organisations/stats, /scopes, /callers,
/audit-trails/statistics, /search-trails/popular-terms had 0-2 requests in all collections.
Covers: anonymous 401, non-admin 403 where the route is admin or auditor only, body shape, filters of node-catalog.
Creates one non-admin user and removes it again.
usage: python3 gen_or_admin_stats.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{as_user}}', '{{as_pass}}')
A = '/index.php/apps/openregister/api'
ANON = status(401)
def forbidden(text):
    return status(403) + t('the refusal says why', "pm.expect(pm.response.json().error).to.include(%s);" % json.dumps(text))
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('as_user', 'asdepth' + Date.now());\npm.collectionVariables.set('as_pass', 'As-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{as_user}}', 'password': '{{as_pass}}'}),
]
anon = [req('%s: anonymous -> 401' % p, 'GET', A + '/' + p, ANON, who=None) for p in
        ['files/stats', 'files/types', 'flow/node-catalog', 'flow/principal-types', 'organisations/stats', 'scopes', 'callers', 'audit-trails/statistics', 'search-trails/popular-terms']]
admin_only = [
    req('files stats: a non-admin is refused', 'GET', A + '/files/stats', forbidden('Admin privileges required'), who=US),
    req('callers: a non-admin is refused', 'GET', A + '/callers', forbidden('administrator actions'), who=US),
    req('audit trail statistics: a non-admin is refused', 'GET', A + '/audit-trails/statistics', forbidden('administrators and the auditor group'), who=US),
    req('popular search terms: a non-admin is refused', 'GET', A + '/search-trails/popular-terms', forbidden('administrators and the auditor group'), who=US),
]
admin_reads = [
    req('files stats: the five counters are numbers', 'GET', A + '/files/stats', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "['totalFiles','untrackedFiles','totalChunks','totalObjects','totalEntities'].forEach(k => pm.expect(b.data[k], k).to.be.a('number').at.least(0));",
        "pm.expect(b.data.untrackedFiles).to.be.at.most(b.data.totalFiles);"), who=AD),
    req('files types: a list', 'GET', A + '/files/types', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.data).to.be.an('array');"), who=AD),
    req('callers: window, total and a caller list', 'GET', A + '/callers', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.callers).to.be.an('array');",
        "pm.expect(b.total).to.be.a('number').at.least(b.callers.length);", "pm.expect(Date.parse(b.from)).to.be.below(Date.parse(b.to));", "pm.expect(b.truncated).to.be.a('boolean');",
        "b.callers.forEach(c => { pm.expect(c.principal).to.be.a('string'); pm.expect(c.method).to.be.a('string'); pm.expect(c.calls).to.be.a('number').at.least(1); });"), who=AD),
    req('audit trail statistics: the four counters', 'GET', A + '/audit-trails/statistics', status(200) + t('shape', "const b = pm.response.json();",
        "['total','create','update','delete','read'].forEach(k => pm.expect(b[k], k).to.be.a('number').at.least(0));", "pm.expect(b.create + b.update + b.delete + b.read).to.be.at.most(b.total);"), who=AD),
    req('popular search terms: a page of results', 'GET', A + '/search-trails/popular-terms', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');",
        "pm.expect(b.total).to.be.a('number').at.least(0);", "pm.expect(b.page).to.eql(1);", "pm.expect(b.limit).to.eql(10);", "pm.expect(b).to.have.property('total_searches');", "pm.expect(b.period).to.have.keys(['from', 'to']);"), who=AD),
]
catalog_check = lambda: status(200) + t('catalogue', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array').and.not.empty;", "pm.expect(b.total).to.eql(b.results.length);",
    "b.results.forEach(n => { pm.expect(n.id).to.match(/^[a-z0-9-]+\\.[a-z0-9-]+/i); pm.expect(n.displayName).to.be.a('string').and.not.empty; pm.expect(n.role).to.be.oneOf(['trigger','step','end']); pm.expect(n.category).to.be.a('string').and.not.empty; });",
    "pm.expect(new Set(pm.response.json().results.map(n => n.id)).size, 'ids are unique').to.eql(b.results.length);")
catalog = [
    req('node catalogue as admin: unique ids, roles, categories', 'GET', A + '/flow/node-catalog', catalog_check(), who=AD),
    req('node catalogue as a non-admin gets the same list', 'GET', A + '/flow/node-catalog', catalog_check(), who=US),
    req('node catalogue holds a trigger, a step and an end', 'GET', A + '/flow/node-catalog', status(200) + t('roles', "const roles = new Set(pm.response.json().results.map(n => n.role));",
        "['trigger','step','end'].forEach(r => pm.expect(roles.has(r), r).to.eql(true));"), who=US),
    req('principal types: agent, group, user', 'GET', A + '/flow/principal-types', status(200) + t('types', "const b = pm.response.json();", "pm.expect(b.results).to.eql(['agent','group','user']);", "pm.expect(b.total).to.eql(3);"), who=US),
]
orgs = [
    req('organisation stats: statistics.total counts at least one', 'GET', A + '/organisations/stats', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.statistics.total).to.be.a('number').at.least(1);"), who=US),
    req('organisation statistics is the same answer', 'GET', A + '/organisations/statistics', status(200) + t('same', "pm.expect(pm.response.json().statistics.total).to.be.a('number').at.least(1);"), who=US),
    req('scopes of a non-admin: not admin, own name, a scope per register', 'GET', A + '/scopes', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.user).to.eql(pm.collectionVariables.get('as_user'));",
        "pm.expect(b.isAdmin).to.eql(false);", "pm.expect(b.scopes).to.be.an('array').and.not.empty;",
        "b.scopes.forEach(s => { pm.expect(s.register).to.be.a('string'); pm.expect(s.schema).to.be.a('string'); pm.expect(s.actions).to.be.an('array'); pm.expect(s.provenance).to.be.an('object'); });"), who=US),
    req('scopes of the admin: admin, every action granted from the admin source', 'GET', A + '/scopes', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.isAdmin).to.eql(true);", "pm.expect(b.groups).to.include('admin');",
        "b.scopes.forEach(s => { pm.expect(s.actions).to.include.members(['read','create','update','delete','list']); pm.expect(s.provenance.read.source).to.eql('admin'); });"), who=AD),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{as_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-admin-stats-depth-2026-12-14', 'name': 'OpenRegister instance statistics and catalogue depth',
        'description': 'Files stats and types, callers, audit trail statistics, popular search terms, flow node catalogue, principal types, organisation stats and scopes: anonymous 401, non-admin 403 on the admin routes, body shapes. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('as_user', ''), ('as_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Admin only: refused for a non-admin', admin_only), F('03 - Admin reads', admin_reads), F('04 - Flow catalogue', catalog), F('05 - Organisations and scopes', orgs), F('06 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-admin-stats-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
