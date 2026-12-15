"""openregister-api-example-sets-depth (cb-3, 15 Dec 2026): the example-set admin API (GET /api/example-sets, GET /{set}/run,
POST /{set}/check, POST /{set}/install, DELETE /{set}). BEFORE: no collection named these routes.
Admin setting (AuthorizedAdminSetting): anonymous 401, a non-admin 403 on all five. The catalogue lists each set with id, apps, loaded flag and
last run (only invariants are asserted: other enabled apps ship sets too). An unknown set is 404 with outcome unknown-set on check/install/remove,
and 404 'has no run' on run; a set id outside [a-z0-9-] is no route (404). Does not queue a real install or check.
Creates one non-admin user, removes it. usage: python3 gen_or_example_sets.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{es_user}}', '{{es_pass}}')
A = '/index.php/apps/openregister/api'
ROUTES = [('GET', 'example-sets', None), ('GET', 'example-sets/zz-none/run', None), ('POST', 'example-sets/zz-none/check', {}),
          ('POST', 'example-sets/zz-none/install', {}), ('DELETE', 'example-sets/zz-none', None)]
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD, pre="pm.collectionVariables.set('es_user', 'esdepth' + Date.now());\npm.collectionVariables.set('es_pass', 'Es-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{es_user}}', 'password': '{{es_pass}}'}),
]
anon = [req('%s %s: anonymous -> 401' % (m, p), m, A + '/' + p, status(401), who=None, body=b) for m, p, b in ROUTES]
WHY = "Logged in account must be an admin, a sub admin or gotten special right to access this setting"
refused = [req('%s %s: a non-admin -> 403 names the setting right' % (m, p), m, A + '/' + p, status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(WHY)), who=US, body=b) for m, p, b in ROUTES]
UNKNOWN = lambda m: [
    "const b = pm.response.json();", "pm.expect(b.outcome).to.eql('unknown-set');", "pm.expect(b.message).to.eql('No enabled app ships an example set \"zz-none\".');", "pm.expect(b.run).to.eql(null);"]
sets = [
    req('catalogue: every set has id, apps, loaded flag and last run', 'GET', A + '/example-sets', status(200) + t('rows', "const b = pm.response.json();", "pm.expect(b.sets).to.be.an('array');",
        "b.sets.forEach(s => { pm.expect(s.id, 'id').to.match(/^[a-z0-9-]+$/); pm.expect(s.apps, 'apps').to.be.an('array').that.is.not.empty; pm.expect(s.loaded, 'loaded').to.be.a('boolean'); pm.expect(s).to.have.property('run'); });",
        "pm.expect(new Set(b.sets.map(s => s.id)).size, 'ids are unique').to.eql(b.sets.length);",
        "b.sets.filter(s => s.run === null).forEach(s => pm.expect(s.loaded, s.id + ' not run, not loaded').to.eql(false));",
        "pm.collectionVariables.set('es_first', b.sets.length ? b.sets[0].id : '');"), who=AD),
    req('run of an unknown set -> 404 \'has no run\'', 'GET', A + '/example-sets/zz-none/run', status(404) + t('says why', "const b = pm.response.json();", "pm.expect(b.run).to.eql(null);",
        "pm.expect(b.message).to.eql('Set \"zz-none\" has no run.');"), who=AD),
    req('run of a listed set: its run, or 404 when it never ran', 'GET', A + '/example-sets/{{es_first}}/run', status(200, 404) + t('shape', "const b = pm.response.json();", "if (pm.response.code === 200) {",
        "    pm.expect(b.run).to.be.an('object');", "} else {", "    pm.expect(b.run).to.eql(null);", "    pm.expect(b.message).to.eql('Set \"' + pm.collectionVariables.get('es_first') + '\" has no run.');", "}"), who=AD),
    req('check of an unknown set -> 404 unknown-set', 'POST', A + '/example-sets/zz-none/check', status(404) + t('says why', *UNKNOWN('check')), who=AD, body={}),
    req('install of an unknown set -> 404 unknown-set', 'POST', A + '/example-sets/zz-none/install', status(404) + t('says why', *UNKNOWN('install')), who=AD, body={}),
    req('install of an unknown set with adopt and refresh -> still 404', 'POST', A + '/example-sets/zz-none/install', status(404) + t('says why', *UNKNOWN('install')), who=AD, body={'adopt': ['a', 'b'], 'refresh': True}),
    req('remove of an unknown set -> 404 unknown-set', 'DELETE', A + '/example-sets/zz-none', status(404) + t('says why', *UNKNOWN('remove')), who=AD),
    req('a set id with capitals or underscores is no route -> 404', 'GET', A + '/example-sets/No_Such/run', status(404), who=AD),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{es_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-example-sets-depth-2026-12-15', 'name': 'OpenRegister example sets depth',
        'description': 'The example-set admin API: anonymous 401, non-admin 403 on all five routes, the catalogue shape, unknown set 404 with outcome unknown-set on check/install/remove, run 404. Queues no real install. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('es_user', ''), ('es_pass', ''), ('es_first', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Non-admin', refused), F('03 - Admin', sets), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-example-sets-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
