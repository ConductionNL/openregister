"""openregister-api-discovery-depth (cc-5, 14 Dec 2026): body-shape, audience and refusal depth on the read-only
discovery routes: /api/capabilities, /api/health, /api/permissions, /api/register-descriptors, /api/rules/vocabulary,
/api/schemas/calculation-operators. Needs a throwaway non-admin user (created and removed here).

usage: python3 gen_or_discovery.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{dv_user}}', '{{dv_pass}}')
A = '/index.php/apps/openregister/api'
def b(*lines): return t('body shape', 'const b = pm.response.json();', *lines)
setup = [
    req('setup: random user name', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('dv_user', 'dvdepth' + Date.now());\npm.collectionVariables.set('dv_pass', 'Dv-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{dv_user}}', 'password': '{{dv_pass}}'}),
]
cap = [
    req('capabilities: contract, limits, feature switches', 'GET', A + '/capabilities', status(200) + b(
        "pm.expect(b.currentVersion).to.eql('1');", "pm.expect(b.versionHeader).to.eql('API-Version');",
        "pm.expect(b.apiVersions).to.be.an('array').and.not.empty;", "pm.expect(b.apiVersions[0].version).to.eql('1');", "pm.expect(b.apiVersions[0].status).to.eql('supported');",
        "pm.expect(b.contracts['1']).to.include('/api/versions/1/oas');",
        "pm.expect(b.limits.pageSize.default).to.be.a('number');", "pm.expect(b.limits.pageSize.maximum).to.be.at.least(b.limits.pageSize.default);",
        "pm.expect(b.limits.uploadBytes).to.be.above(0);", "pm.expect(b.limits.authentication.windowSeconds).to.be.above(0);",
        "pm.expect(b.features).to.be.an('object');", "pm.expect(b.features.rbacInheritFromPublic).to.be.a('boolean');"), who=AD),
    req('capabilities: a non-admin reads the same contract', 'GET', A + '/capabilities', status(200) + b("pm.expect(b.currentVersion).to.eql('1');", "pm.expect(b.limits.pageSize.maximum).to.be.a('number');"), who=US),
    req('capabilities: an anonymous caller may discover the API', 'GET', A + '/capabilities', status(200) + b("pm.expect(b.apiVersions).to.be.an('array').and.not.empty;"), who=None),
]
health = [
    req('health: every check reports ok', 'GET', A + '/health', status(200) + b(
        "pm.expect(b.status).to.eql('ok');", "pm.expect(b.app).to.eql('openregister');", "pm.expect(b.version).to.be.a('string').and.not.empty;",
        "['database', 'filesystem', 'search_backend', 'webhooks', 'database_latency'].forEach(k => pm.expect(b.checks[k], k).to.eql('ok'));"), who=AD),
    req('health: answers an anonymous probe without leaking data', 'GET', A + '/health', status(200) + t('no credentials in the answer', "pm.expect(pm.response.text()).to.not.match(/password|secret|token/i);"), who=None),
]
perm = [
    req('permissions: the verb catalogue', 'GET', A + '/permissions', status(200) + b(
        "const verbs = b.permissions.map(p => p.verb);",
        "['read', 'create', 'update', 'delete', 'list', 'export', 'manage'].forEach(v => pm.expect(verbs, v).to.include(v));",
        "b.permissions.forEach(p => { pm.expect(p.description).to.be.a('string').and.not.empty; pm.expect(p.levels).to.be.an('array').and.not.empty; pm.expect(p.canonical).to.be.a('boolean'); pm.expect(p.app).to.be.a('string'); });",
        "pm.expect(new Set(verbs).size).to.eql(verbs.length);", "pm.expect(b.actions).to.exist;", "pm.expect(b.denyEnforcement).to.exist;"), who=AD),
    req('permissions: a non-admin reads the catalogue', 'GET', A + '/permissions', status(200) + b("pm.expect(b.permissions.length).to.be.above(5);"), who=US),
    req('permissions: anonymous -> 401', 'GET', A + '/permissions', status(401) + t('no catalogue leaks', "pm.expect(pm.response.text()).to.not.include('\"verb\"');"), who=None),
]
desc = [
    req('register-descriptors: shipped registers are current', 'GET', A + '/register-descriptors', status(200) + b(
        "pm.expect(b.results).to.be.an('array').and.not.empty;", "pm.expect(b.total).to.eql(b.results.length);",
        "pm.expect(b.absent).to.exist;", "pm.expect(b.behind).to.exist;",
        "b.results.forEach(r => { ['appId', 'slug', 'title', 'state', 'installedVersion', 'shippedVersion', 'descriptor'].forEach(k => pm.expect(r[k], k).to.be.a('string').and.not.empty); });",
        "const slugs = b.results.map(r => r.slug);", "pm.expect(slugs).to.include('credential-broker');", "pm.expect(new Set(slugs).size).to.eql(slugs.length);"), who=AD),
    req('register-descriptors: non-admin -> 403', 'GET', A + '/register-descriptors', status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.include('admin');", "pm.expect(pm.response.text()).to.not.include('credential-broker');"), who=US),
    req('register-descriptors: anonymous -> 401', 'GET', A + '/register-descriptors', status(401) + t('no data', "pm.expect(pm.response.text()).to.not.include('credential-broker');"), who=None),
]
rules = [
    req('rules vocabulary: the five rule kinds in evaluation order', 'GET', A + '/rules/vocabulary', status(200) + b(
        "pm.expect(b.kinds.map(k => k.kind)).to.eql(['calculation', 'stateFieldRule', 'lifecycleCondition', 'administeredValidation', 'flow']);",
        "pm.expect(b.kinds.map(k => k.order)).to.eql([1, 2, 3, 4, 5]);",
        "b.kinds.forEach(k => { pm.expect(k.description).to.be.a('string').and.not.empty; pm.expect(k.actions).to.be.an('array'); pm.expect(k.source).to.be.a('string'); });",
        "pm.expect(b.kinds[0].actions).to.eql(['setValue']);", "pm.expect(b.verdicts).to.exist;", "pm.expect(b.actions).to.exist;"), who=AD),
    req('rules vocabulary: non-admin may read it', 'GET', A + '/rules/vocabulary', status(200) + b("pm.expect(b.kinds).to.have.lengthOf(5);"), who=US),
    req('rules vocabulary: anonymous -> 401', 'GET', A + '/rules/vocabulary', status(401) + t('no vocabulary leaks', "pm.expect(pm.response.text()).to.not.include('calculation');"), who=None),
]
ops = [
    req('calculation operators: catalogue and categories', 'GET', A + '/schemas/calculation-operators', status(200) + b(
        "pm.expect(b.operators.length).to.be.at.least(30);",
        "b.operators.forEach(o => { pm.expect(o.op, 'op').to.be.a('string').and.not.empty; pm.expect(o.category, o.op).to.be.a('string'); pm.expect(o.description, o.op).to.be.a('string').and.not.empty; pm.expect(o.operands, o.op).to.be.an('array'); });",
        "const names = b.operators.map(o => o.op);", "pm.expect(new Set(names).size).to.eql(names.length);",
        "['prop', 'lit', 'if', 'and', 'or', 'not', 'eq', 'concat', 'coalesce', 'now', 'diffDays'].forEach(n => pm.expect(names, n).to.include(n));",
        "const cats = new Set(b.operators.map(o => o.category));", "pm.expect(b.categories, 'categories').to.exist;",
        "['reference', 'logic', 'arithmetic', 'comparison', 'string', 'date'].forEach(c => pm.expect(cats.has(c), c).to.eql(true));"), who=AD),
    req('calculation operators: non-admin may read them', 'GET', A + '/schemas/calculation-operators', status(200) + b("pm.expect(b.operators.length).to.be.at.least(30);"), who=US),
    req('calculation operators: anonymous -> 401', 'GET', A + '/schemas/calculation-operators', status(401) + t('no operators leak', "pm.expect(pm.response.text()).to.not.include('coalesce');"), who=None),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{dv_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-discovery-depth-2026-12-14', 'name': 'OpenRegister API discovery depth',
        'description': 'Body shape, audience and refusals on the read-only discovery routes: capabilities, health, permissions, register-descriptors, rules vocabulary, calculation operators. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('dv_user', ''), ('dv_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Capabilities', cap), F('02 - Health', health), F('03 - Permissions', perm), F('04 - Register descriptors', desc),
             F('05 - Rules vocabulary', rules), F('06 - Calculation operators', ops), F('07 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-discovery-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
