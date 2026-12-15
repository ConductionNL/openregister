"""openregister-api-lifecycle-depth (cb-4, 14 Dec 2026): restore from the trash (POST /api/deleted/{id}/restore), bulk schema
validation (POST /api/bulk/schema/{id}/validate), geo-search body validation, the object-actions index/history/invoke refusals,
import-preview failed rows, an object's contracts and its graph CSV export.
BEFORE: one request each. Covers: anonymous 401, unknown ids 404, a soft-deleted object gone then restored (by a non-admin the
open schema lets update), restoring what is not deleted 400, the retention block in the restore answer, validation errors of
geo-search (422 naming what is missing), invoke refusals (400), the empty contracts page, the graph CSV header.
Creates a register, a schema, two objects and one non-admin user; removes all of it again.
usage: python3 gen_or_lifecycle.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{lc_user}}', '{{lc_pass}}')
A = '/index.php/apps/openregister/api'
O1 = A + '/objects/{{lc_reg}}/{{lc_schema}}/{{lc_o1}}'
O2 = A + '/objects/{{lc_reg}}/{{lc_schema}}/{{lc_o2}}'
S = A + '/objects/{{lc_reg}}/{{lc_schema}}'
def keep(var, expr):
    return "pm.collectionVariables.set(%s, %s);" % (json.dumps(var), expr)
ANON = status(401) + t('says why', "pm.expect(pm.response.json().message).to.eql('Current user is not logged in');")
def err(msg):
    return t('the refusal says why', "pm.expect(pm.response.json().error).to.eql(%s);" % json.dumps(msg))
RESTORED = lambda: status(200) + t('restored', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.message).to.eql('Object restored successfully');",
    "pm.expect(b.restored).to.eql(1);", "pm.expect(b.restoredWithin.lapsed).to.eql(false);", "pm.expect(b.restoredWithin.retentionDays).to.be.a('number').above(0);",
    "pm.expect(b.restoredWithin.daysRemaining).to.be.a('number').above(0);", "pm.expect(b.restoredWithin.deletedAt).to.be.a('string').and.not.empty;",
    "pm.expect(b.skipped).to.eql({changed: [], gone: [], already: []});")
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('lc_user', 'lcdepth' + Date.now());\npm.collectionVariables.set('lc_pass', 'Lc-' + Date.now() + '-Xy9!');\npm.collectionVariables.set('lc_slug', 'lcdepth-' + Date.now());"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{lc_user}}', 'password': '{{lc_pass}}'}),
    req('setup: register', 'POST', A + '/registers', status(201, 200) + t('stored', keep('lc_reg', "pm.response.json().id")), who=AD, body={'title': 'lifecycle depth', 'slug': '{{lc_slug}}'}),
    req('setup: schema', 'POST', A + '/schemas', status(201, 200) + t('stored', keep('lc_schema', "pm.response.json().id")), who=AD, body={'title': 'lifecycle depth', 'slug': '{{lc_slug}}-s', 'properties': {'name': {'type': 'string'}}}),
    req('setup: the register carries the schema', 'PUT', A + '/registers/{{lc_reg}}', status(200), who=AD, body={'title': 'lifecycle depth', 'slug': '{{lc_slug}}', 'schemas': ['{{lc_schema}}']}),
    req('setup: object one', 'POST', S, status(201, 200) + t('stored', keep('lc_o1', "pm.response.json().id")), who=AD, body={'name': 'lifecycle one'}),
    req('setup: object two', 'POST', S, status(201, 200) + t('stored', keep('lc_o2', "pm.response.json().id")), who=AD, body={'name': 'lifecycle two'}),
]
anon = []
for name, verb, path, body in [
    ('restore', 'POST', '/deleted/{{lc_o2}}/restore', {}), ('bulk schema validate', 'POST', '/bulk/schema/{{lc_schema}}/validate', {}),
    ('object actions', 'GET', '/objects/{{lc_reg}}/{{lc_schema}}/{{lc_o1}}/actions', None),
    ('object actions history', 'GET', '/objects/{{lc_reg}}/{{lc_schema}}/{{lc_o1}}/actions/history', None), ('object action invoke', 'POST', '/object-actions/{{lc_reg}}/{{lc_schema}}/some-key', {'ids': ['x'], 'inputs': {}}),
    ('import preview failed rows', 'GET', '/import-previews/1/failed', None), ('contracts', 'GET', '/objects/{{lc_reg}}/{{lc_schema}}/{{lc_o1}}/contracts', None),
    ('graph export', 'GET', '/objects/{{lc_reg}}/{{lc_schema}}/{{lc_o1}}/graph/export', None)]:
    anon.append(req('%s: anonymous -> 401' % name, verb, A + path, ANON, who=None, body=body))
trash = [
    req('restore of an object that is not deleted -> 400', 'POST', A + '/deleted/{{lc_o2}}/restore', status(400) + err('Object is not deleted'), who=AD, body={}),
    req('restore of an unknown id -> 404', 'POST', A + '/deleted/no-such-object/restore', status(404) + t('the refusal says why', "const b = pm.response.json();", "pm.expect(b.error).to.eql('does-not-exist');", "pm.expect(b.message).to.include(\"'no-such-object'\");"), who=AD, body={}),
    req('delete object two (soft delete) -> 204', 'DELETE', O2, status(204), who=AD),
    req('the deleted object is gone from the register', 'GET', O2, status(404), who=AD),
    req('restore as the admin brings it back with its retention window', 'POST', A + '/deleted/{{lc_o2}}/restore', RESTORED(), who=AD, body={}),
    req('the restored object is readable again, unchanged', 'GET', O2, status(200) + t('back', "const b = pm.response.json();", "pm.expect(b.id).to.eql(pm.collectionVariables.get('lc_o2'));", "pm.expect(b.name).to.eql('lifecycle two');"), who=AD),
    req('restore twice -> 400', 'POST', A + '/deleted/{{lc_o2}}/restore', status(400) + err('Object is not deleted'), who=AD, body={}),
    req('delete object two again', 'DELETE', O2, status(204), who=AD),
    req('a non-admin whom the open schema lets update can restore it', 'POST', A + '/deleted/{{lc_o2}}/restore', RESTORED(), who=US, body={}),
]
bulk = [
    req('bulk schema validate: both stored objects are valid, none invalid', 'POST', A + '/bulk/schema/{{lc_schema}}/validate', status(200) + t('valid', "const b = pm.response.json();", "pm.expect(b.invalid).to.eql([]);", "pm.expect(b.valid).to.have.lengthOf(2);",
        "const ids = b.valid.map(v => v.uuid).sort();", "pm.expect(ids).to.eql([pm.collectionVariables.get('lc_o1'), pm.collectionVariables.get('lc_o2')].sort());",
        "b.valid.forEach(v => { pm.expect(v.name).to.match(/^lifecycle (one|two)$/); pm.expect(v.data.id).to.eql(v.uuid); });"), who=AD, body={}),
]
geo = [
    req('geo-search is public and RBAC-filtered: anonymous gets an empty page for objects without geometry', 'POST', S + '/geo-search', status(200) + t('empty page', "const b = pm.response.json();", "pm.expect(b.results).to.eql([]);", "pm.expect(b.total).to.eql(0);", "pm.expect(b.page).to.eql(1);", "pm.expect(b['@self'].rbac).to.eql(true);", "pm.expect(b['@self'].query._schema).to.eql(Number(pm.collectionVariables.get('lc_schema')));"), who=None, body={'geometry': {'within': {'type': 'Polygon', 'coordinates': [[[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]]]}}}),
    req('geo-search without a body -> 422', 'POST', S + '/geo-search', status(422) + err('geo-search body MUST include a geometry object'), who=AD, body={}),
    req('geo-search with a geometry that is not an object -> 422', 'POST', S + '/geo-search', status(422) + err('geo-search body MUST include a geometry object'), who=AD, body={'geometry': 'bogus'}),
    req('geo-search with a geometry lacking within and intersects -> 422', 'POST', S + '/geo-search', status(422) + err('geo-search body MUST include at least one of: geometry.within, geometry.intersects'), who=AD, body={'geometry': {'type': 'Point', 'coordinates': [5, 52]}}),
]
actions = [
    req('object actions of an object with none declared', 'GET', O1 + '/actions', status(200) + t('none', "pm.expect(pm.response.json()).to.eql({actions: []});"), who=AD),
    req('object action history of an object nothing ran on', 'GET', O1 + '/actions/history', status(200) + t('none', "pm.expect(pm.response.json()).to.eql({results: []});"), who=AD),
    req('invoke without ids and inputs -> 400', 'POST', A + '/object-actions/{{lc_reg}}/{{lc_schema}}/some-key', status(400) + err('Send the selection as a non-empty list "ids" and the inputs as an object "inputs".'), who=AD, body={}),
    req('invoke an action the schema does not offer -> 400', 'POST', A + '/object-actions/{{lc_reg}}/{{lc_schema}}/some-key', status(400) + err('Action "some-key" is not offered on a selection.'), who=AD, body={'ids': ['{{lc_o1}}'], 'inputs': {}}),
    req('invoke as a non-admin gets the same refusal', 'POST', A + '/object-actions/{{lc_reg}}/{{lc_schema}}/some-key', status(400) + err('Action "some-key" is not offered on a selection.'), who=US, body={'ids': ['{{lc_o1}}'], 'inputs': {}}),
]
misc = [
    req('import preview failed rows of an unknown preview -> 404', 'GET', A + '/import-previews/99999999/failed', status(404) + err('Import preview not found'), who=AD),
    req('contracts of an object with none: an empty first page', 'GET', O1 + '/contracts', status(200) + t('empty page', "pm.expect(pm.response.json()).to.eql({results: [], total: 0, page: 1, pages: 1, limit: 20, offset: 0});"), who=AD),
    req('graph export of an unrelated object is a CSV with only the header', 'GET', O1 + '/graph/export', status(200) + t('csv header', "pm.expect(pm.response.text().trim()).to.eql('from,fromTitle,relation,direction,to,toTitle,origin,distance');"), who=AD),
    req('graph export of an unknown object -> 404', 'GET', S + '/no-such-object/graph/export', status(404) + err('Object not found'), who=AD),
]
clean = [
    req('teardown: delete object one', 'DELETE', O1, status(200, 204), who=AD),
    req('teardown: delete object two', 'DELETE', O2, status(200, 204), who=AD),
    req('teardown: delete the schema', 'DELETE', A + '/schemas/{{lc_schema}}', status(200, 204), who=AD),
    req('teardown: delete the register', 'DELETE', A + '/registers/{{lc_reg}}', status(200, 204), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{lc_user}}?format=json', status(200), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-lifecycle-depth-2026-12-14', 'name': 'OpenRegister restore, bulk validate, geo-search and object actions depth',
        'description': 'Trash restore, bulk schema validation, geo-search validation, object-actions refusals, import-preview failed rows, contracts and graph export: anonymous 401, unknown 404, soft delete and restore. Creates and removes one register, one schema, two objects and one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')] + [(k, '') for k in ('lc_user', 'lc_pass', 'lc_slug', 'lc_reg', 'lc_schema', 'lc_o1', 'lc_o2')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Trash and restore', trash), F('03 - Bulk validate', bulk), F('04 - Geo-search', geo), F('05 - Object actions', actions), F('06 - Previews, contracts, graph', misc), F('07 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-lifecycle-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
