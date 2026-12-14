"""openregister-api-mapping-endpoint-depth (cb-4, 14 Dec 2026): PATCH /api/mappings/{id} and POST /api/endpoints/{id}/test.
BEFORE: one request each. Covers: anonymous 401, unknown id 404, a partial mapping update (other fields kept, version moves,
slug follows the name), an endpoint test of an unknown target type (400 with success false), of an unbuilt type (501), the
group guard (a non-admin outside the endpoint's groups gets 403 and nothing is logged, the admin is let through), and the
endpoint log + log stats that the test calls wrote.
Creates a mapping, an endpoint and one non-admin user; removes all of it again.
usage: python3 gen_or_mapping_endpoint.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{me_user}}', '{{me_pass}}')
A = '/index.php/apps/openregister/api'
def keep(var, expr):
    return "pm.collectionVariables.set(%s, %s);" % (json.dumps(var), expr)
ANON = status(401) + t('says why', "pm.expect(pm.response.json().message).to.eql('Current user is not logged in');")
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('me_user', 'medepth' + Date.now());\npm.collectionVariables.set('me_pass', 'Me-' + Date.now() + '-Xy9!');\npm.collectionVariables.set('me_slug', 'medepth-' + Date.now());"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{me_user}}', 'password': '{{me_pass}}'}),
    req('setup: a mapping', 'POST', A + '/mappings', status(201, 200) + t('stored', "const b = pm.response.json();", keep('me_map', "b.id"), keep('me_map_version', "b.version"), "pm.expect(b.mapping).to.eql({a: 'b'});"), who=AD,
        body={'name': 'mapping depth {{me_slug}}', 'mapping': {'a': 'b'}}),
    req('setup: an endpoint with an unknown target type', 'POST', A + '/endpoints', status(201, 200) + t('stored', keep('me_ep', "pm.response.json().id")), who=AD,
        body={'name': 'endpoint depth {{me_slug}}', 'endpoint': '{{me_slug}}/probe', 'method': 'GET', 'targetType': 'bogus-type', 'targetId': 'none'}),
]
mapping = [
    req('mapping patch: anonymous -> 401', 'PATCH', A + '/mappings/{{me_map}}', ANON, who=None, body={'name': 'x'}),
    req('mapping patch: unknown id -> 404', 'PATCH', A + '/mappings/99999999', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Mapping not found');"), who=AD, body={'name': 'x'}),
    req('mapping patch: a rename keeps the mapping and moves the version and slug', 'PATCH', A + '/mappings/{{me_map}}', status(200) + t('renamed', "const b = pm.response.json();", "pm.expect(String(b.id)).to.eql(String(pm.collectionVariables.get('me_map')));",
        "pm.expect(b.name).to.eql('mapping depth renamed');", "pm.expect(b.slug).to.eql('mapping-depth-renamed');", "pm.expect(b.mapping).to.eql({a: 'b'});", "pm.expect(b.version).to.not.eql(pm.collectionVariables.get('me_map_version'));"), who=AD, body={'name': 'mapping depth renamed'}),
    req('mapping patch: a description alone keeps the name', 'PATCH', A + '/mappings/{{me_map}}', status(200) + t('kept', "const b = pm.response.json();", "pm.expect(b.description).to.eql('patched description');", "pm.expect(b.name).to.eql('mapping depth renamed');", "pm.expect(b.mapping).to.eql({a: 'b'});"), who=AD, body={'description': 'patched description'}),
    req('mapping patch: the change is stored', 'GET', A + '/mappings/{{me_map}}', status(200) + t('stored', "const b = pm.response.json();", "pm.expect(b.name).to.eql('mapping depth renamed');", "pm.expect(b.description).to.eql('patched description');"), who=AD),
]
ep = [
    req('endpoint test: anonymous -> 401', 'POST', A + '/endpoints/{{me_ep}}/test', ANON, who=None, body={}),
    req('endpoint test: unknown id -> 404', 'POST', A + '/endpoints/99999999/test', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Endpoint not found');"), who=AD, body={}),
    req('endpoint test: an unknown target type -> 400 with success false', 'POST', A + '/endpoints/{{me_ep}}/test', status(400) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.statusCode).to.eql(400);", "pm.expect(b.message).to.eql('Unknown target type: bogus-type');"), who=AD, body={}),
    req('endpoint patch: an unbuilt target type, limited to a group the user is not in', 'PATCH', A + '/endpoints/{{me_ep}}', status(200) + t('patched', "const b = pm.response.json();", "pm.expect(b.targetType).to.eql('view');", "pm.expect(b.groups).to.eql(['no-such-group-' + pm.collectionVariables.get('me_slug')]);"), who=AD,
        body={'targetType': 'view', 'groups': ['no-such-group-{{me_slug}}']}),
    req('endpoint test: a non-admin outside the endpoint\'s groups -> 403', 'POST', A + '/endpoints/{{me_ep}}/test', status(403) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.message).to.eql('Access denied: You do not have permission to execute this endpoint.');"), who=US, body={}),
    req('endpoint test: the admin is let through; an unbuilt type -> 501', 'POST', A + '/endpoints/{{me_ep}}/test', status(501) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.statusCode).to.eql(501);", "pm.expect(b.message).to.eql('View endpoint type is not implemented');"), who=AD, body={}),
    req('endpoint logs: the two runs were logged, the refusal was not', 'GET', A + '/endpoints/{{me_ep}}/logs', status(200) + t('two rows', "const r = pm.response.json().results;", "pm.expect(r).to.have.lengthOf(2);",
        "pm.expect(r.map(x => x.statusCode).sort()).to.eql([400, 501]);", "r.forEach(x => { pm.expect(x.userId).to.eql('admin'); pm.expect(x.request.method).to.eql('GET'); pm.expect(x.request.path).to.eql(pm.collectionVariables.get('me_slug') + '/probe'); });",
        "pm.expect(r.find(x => x.statusCode === 400).statusMessage).to.eql('Unknown target type: bogus-type');"), who=AD),
    req('endpoint log stats: two calls, none succeeded', 'GET', A + '/endpoints/{{me_ep}}/logs/stats', status(200) + t('stats', "pm.expect(pm.response.json()).to.eql({total: 2, success: 0, failed: 2});"), who=AD),
]
clean = [
    req('teardown: delete the endpoint', 'DELETE', A + '/endpoints/{{me_ep}}', status(200, 204), who=AD),
    req('teardown: delete the mapping', 'DELETE', A + '/mappings/{{me_map}}', status(200, 204), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{me_user}}?format=json', status(200), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-mapping-endpoint-depth-2026-12-14', 'name': 'OpenRegister mapping patch and endpoint test depth',
        'description': 'PATCH /api/mappings/{id} and POST /api/endpoints/{id}/test: anonymous 401, unknown 404, partial update, unknown/unbuilt target types, the group guard, the endpoint log and stats. Creates and removes one mapping, one endpoint and one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')] + [(k, '') for k in ('me_user', 'me_pass', 'me_slug', 'me_map', 'me_map_version', 'me_ep')]],
    'item': [F('00 - Setup', setup), F('01 - Mapping patch', mapping), F('02 - Endpoint test', ep), F('03 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-mapping-endpoint-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
