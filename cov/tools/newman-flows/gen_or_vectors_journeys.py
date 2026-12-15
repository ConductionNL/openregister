"""openregister-api-vectors-journeys-depth (cb-5, 15 Dec 2026): vector-store admin routes (stats, model mismatch, test-embedding, clear-all),
journey run routes (start/answer/save/resume) for an unknown journey, and schema reimport refusals. BEFORE: 1 request each.
Anonymous 401, non-admin 403 'Logged in account must be an admin', request validation 400, unknown ids 404. Instance-independent invariants only.
Creates one non-admin user, removes it.
usage: python3 gen_or_vectors_journeys.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{vj_user}}', '{{vj_pass}}')
A = '/index.php/apps/openregister/api'
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('vj_user', 'vjdepth' + Date.now());\npm.collectionVariables.set('vj_pass', 'Vj-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{vj_user}}', 'password': '{{vj_pass}}'}),
]
ROUTES = [('GET', 'vectors/stats', None), ('GET', 'vectors/check-model-mismatch', None), ('DELETE', 'vectors/clear-all', None),
          ('POST', 'vectors/test-embedding', {'provider': 'x', 'config': {}}), ('POST', 'schemas/999999/reimport', {})]
anon = [req('%s %s: anonymous -> 401' % (m, p), m, A + '/' + p, status(401) + t('says why', "pm.expect(pm.response.json().message).to.eql('Current user is not logged in');"), who=None, body=b) for m, p, b in ROUTES]
admin_only = [req('%s %s: a non-admin is refused' % (m, p), m, A + '/' + p, status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');"), who=US, body=b) for m, p, b in ROUTES]
vectors = [
    req('stats: the counters are consistent', 'GET', A + '/vectors/stats', status(200) + t('stats', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "['total_vectors','object_vectors','file_vectors'].forEach(k => pm.expect(b[k], k).to.be.a('number').at.least(0));",
        "pm.expect(b.object_vectors + b.file_vectors).to.be.at.most(b.total_vectors);"), who=AD),
    req('model mismatch: answers has_vectors and mismatch flags', 'GET', A + '/vectors/check-model-mismatch', status(200) + t('flags', "const b = pm.response.json();",
        "pm.expect(b.has_vectors).to.be.a('boolean');", "pm.expect(b.mismatch).to.be.a('boolean');", "if (!b.has_vectors) { pm.expect(b.mismatch).to.eql(false); }"), who=AD),
    req('test-embedding without a provider -> 400', 'POST', A + '/vectors/test-embedding', status(400) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);",
        "pm.expect(b.error).to.eql('Missing provider');", "pm.expect(b.message).to.eql('Provider is required for testing');"), who=AD, body={}),
    req('test-embedding with a config that is not an object -> 400', 'POST', A + '/vectors/test-embedding', status(400) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);",
        "pm.expect(b.error).to.eql('Invalid config');", "pm.expect(b.message).to.eql('Config must be provided as an object');"), who=AD, body={'provider': 'openai', 'config': 'not-an-object'}),
    req('test-embedding with no model -> 400 and the reason', 'POST', A + '/vectors/test-embedding', status(400) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);",
        "pm.expect(b.error).to.include('Model is required');"), who=AD, body={'provider': 'openai', 'config': {'apiKey': 'x'}}),
    req('clear-all: answers success with a deleted count', 'DELETE', A + '/vectors/clear-all', status(200) + t('answer', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.deleted).to.be.a('number').at.least(0);", "pm.expect(b.message).to.be.a('string');"), who=AD),
    req('stats after clear-all: no vectors left', 'GET', A + '/vectors/stats', status(200) + t('empty', "const b = pm.response.json();", "pm.expect(b.total_vectors).to.eql(0);",
        "pm.expect(b.object_vectors).to.eql(0);", "pm.expect(b.file_vectors).to.eql(0);"), who=AD),
    req('clear-all twice: the second run deletes nothing', 'DELETE', A + '/vectors/clear-all', status(200) + t('nothing left', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.deleted).to.eql(0);"), who=AD),
]
J = 'journeys/no-such-journey/runs'
def nf(name, m, p, msg, who, body=None):
    return req(name, m, A + '/' + p, status(404) + t('says why', "const b = pm.response.json();", "pm.expect(b.message).to.eql(%s);" % json.dumps(msg)), who=who, body=body)
journeys = [
    nf('start an unknown journey -> 404', 'POST', J, 'This journey does not exist.', AD, {}),
    nf('answer on an unknown journey -> 404', 'POST', J + '/answer', 'This journey does not exist.', AD, {}),
    nf('save on an unknown journey -> 404', 'POST', J + '/save', 'This journey does not exist.', AD, {}),
    nf('resume an unknown run -> 404', 'GET', J + '/resume', 'This run does not exist.', AD),
    nf('start an unknown journey as a non-admin -> 404', 'POST', J, 'This journey does not exist.', US, {}),
    nf('resume an unknown run as a non-admin -> 404', 'GET', J + '/resume', 'This run does not exist.', US),
]
reimport = [req('reimport of an unknown schema -> 404', 'POST', A + '/schemas/999999/reimport', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Schema not found');"), who=AD, body={})]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{vj_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-vectors-journeys-depth-2026-12-15', 'name': 'OpenRegister vector store, journey runs and schema reimport depth',
        'description': 'Vector store stats, model mismatch, test-embedding validation, clear-all; journey run routes for unknown journeys; schema reimport refusals. Anonymous 401, non-admin 403, validation 400, unknown ids 404. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('vj_user', ''), ('vj_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Admin only: refused for a non-admin', admin_only), F('03 - Vector store', vectors), F('04 - Journey runs', journeys), F('05 - Schema reimport', reimport), F('06 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-vectors-journeys-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
