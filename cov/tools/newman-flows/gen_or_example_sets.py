"""openregister-api-example-sets-depth (cb-2, 15 Dec 2026): the example-set admin routes (list, run, check, install, remove).
BEFORE: no request reached any of the 5 routes. Anonymous 401, non-admin refused, list shape, run of a set with no run -> 404 with run null,
check/install/remove of a set no enabled app ships -> 404 outcome 'unknown-set'. No set is installed or removed, so the instance is untouched.
Creates one non-admin user, removes it.
usage: python3 gen_or_example_sets.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{es_user}}', '{{es_pass}}')
A = '/index.php/apps/openregister/api/example-sets'
GHOST = 'no-such-set-depth'
CALLS = [('GET', '', None), ('GET', '/conduction/run', None), ('POST', '/conduction/check', {}), ('POST', '/conduction/install', {}), ('DELETE', '/conduction', None)]
setup = [
    req('setup: random names', 'GET', '/index.php/apps/openregister/api/health', status(200), who=AD,
        pre="pm.collectionVariables.set('es_user', 'esdepth' + Date.now());\npm.collectionVariables.set('es_pass', 'Es-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{es_user}}', 'password': '{{es_pass}}'}),
]
anon = [req('%s example-sets%s: anonymous -> 401' % (m, p), m, A + p, status(401), who=None, body=b) for m, p, b in CALLS]
refused = [req('%s example-sets%s: a non-admin is refused' % (m, p), m, A + p, status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;"), who=US, body=b) for m, p, b in CALLS]
def unknown(m, p):
    return req('%s %s: a set no app ships -> 404 unknown-set' % (m, p), m, A + p, status(404) + t('says why', "const b = pm.response.json();",
        "pm.expect(b.outcome).to.eql('unknown-set');", "pm.expect(b.run).to.eql(null);", "pm.expect(b.message).to.eql('No enabled app ships an example set \"%s\".');" % GHOST), who=AD, body={} if m == 'POST' else None)
admin = [
    req('list: every set has an id, the apps that ship it and a loaded flag', 'GET', A, status(200) + t('sets', "const b = pm.response.json();", "pm.expect(b.sets).to.be.an('array');",
        "b.sets.forEach(s => { pm.expect(s.id).to.be.a('string').and.not.empty; pm.expect(s.apps).to.be.an('array').that.is.not.empty; pm.expect(s.loaded).to.be.a('boolean'); pm.expect(s).to.have.property('run'); });",
        "const ids = b.sets.map(s => s.id); pm.expect(new Set(ids).size, 'ids are unique').to.eql(ids.length);"), who=AD),
    req('run: a set that never ran -> 404 with run null', 'GET', A + '/' + GHOST + '/run', status(404) + t('says why', "const b = pm.response.json();", "pm.expect(b.run).to.eql(null);",
        "pm.expect(b.message).to.eql('Set \"%s\" has no run.');" % GHOST), who=AD),
    unknown('POST', '/' + GHOST + '/check'), unknown('POST', '/' + GHOST + '/install'), unknown('DELETE', '/' + GHOST),
    req('install: refresh flag is read, an unknown set still wins -> 404', 'POST', A + '/' + GHOST + '/install?refresh=true', status(404) + t('outcome', "pm.expect(pm.response.json().outcome).to.eql('unknown-set');"), who=AD, body={}),
    req('check: an adopt list that is a bare string is accepted -> still 404 for the unknown set', 'POST', A + '/' + GHOST + '/check', status(404) + t('outcome', "pm.expect(pm.response.json().outcome).to.eql('unknown-set');"), who=AD, body={'adopt': 'someone'}),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{es_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-example-sets-depth-2026-12-15', 'name': 'OpenRegister example-set admin routes depth',
        'description': 'List, run, check, install and remove of example sets: anonymous 401, non-admin refused, list shape, unknown sets 404 with outcome unknown-set. Installs nothing. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('es_user', ''), ('es_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Non-admin refused', refused), F('03 - Admin', admin), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-example-sets-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
