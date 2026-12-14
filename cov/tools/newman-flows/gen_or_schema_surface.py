"""openregister-api-schema-surface-depth (cb-4, 14 Dec 2026): schema vocabulary/extending-forms/versions (read surface),
schema runs + changelog + revalidate (admin), translation search and per-object translations (admin).
BEFORE each of these routes had one request. Covers: anonymous 401 (versions is public), non-admin 403 on the admin routes,
vocabulary and extending-forms shape and counts, a fresh schema's empty changelog/runs, a revalidation run opened over the
schema's two objects and listed under runs, unknown schema -> 404 on revalidate, empty translation search and an untranslated object.
Creates a register, a schema, two objects and one non-admin user; removes all of it again.
usage: python3 gen_or_schema_surface.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{ss_user}}', '{{ss_pass}}')
A = '/index.php/apps/openregister/api'
def keep(var, expr):
    return "pm.collectionVariables.set(%s, %s);" % (json.dumps(var), expr)
ADMIN_ONLY = status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');")
ANON = status(401) + t('says why', "pm.expect(pm.response.json().message).to.eql('Current user is not logged in');")
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('ss_user', 'ssdepth' + Date.now());\npm.collectionVariables.set('ss_pass', 'Ss-' + Date.now() + '-Xy9!');\npm.collectionVariables.set('ss_slug', 'ssdepth-' + Date.now());"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{ss_user}}', 'password': '{{ss_pass}}'}),
    req('setup: register', 'POST', A + '/registers', status(201, 200) + t('stored', keep('ss_reg', "pm.response.json().id")), who=AD, body={'title': 'schema surface depth', 'slug': '{{ss_slug}}'}),
    req('setup: schema', 'POST', A + '/schemas', status(201, 200) + t('stored', keep('ss_schema', "pm.response.json().id")), who=AD,
        body={'title': 'schema surface depth', 'slug': '{{ss_slug}}-s', 'properties': {'name': {'type': 'string'}}}),
    req('setup: the register carries the schema', 'PUT', A + '/registers/{{ss_reg}}', status(200), who=AD, body={'title': 'schema surface depth', 'slug': '{{ss_slug}}', 'schemas': ['{{ss_schema}}']}),
    req('setup: object one', 'POST', A + '/objects/{{ss_reg}}/{{ss_schema}}', status(201, 200) + t('stored', keep('ss_o1', "pm.response.json().id")), who=AD, body={'name': 'one'}),
    req('setup: object two', 'POST', A + '/objects/{{ss_reg}}/{{ss_schema}}', status(201, 200) + t('stored', keep('ss_o2', "pm.response.json().id")), who=AD, body={'name': 'two'}),
]
anon = []
for name, verb, path, body in [
    ('property vocabulary', 'GET', '/schemas/property-vocabulary', None), ('extending forms', 'GET', '/schemas/extending-forms', None),
    ('schema changelog', 'GET', '/schemas/{{ss_schema}}/changelog', None), ('schema runs', 'GET', '/schemas/{{ss_schema}}/runs', None),
    ('schema revalidate', 'POST', '/schemas/{{ss_schema}}/revalidate', {}), ('translation search', 'GET', '/translations/search', None),
    ('object translations', 'GET', '/translations/object/{{ss_o1}}', None)]:
    anon.append(req('%s: anonymous -> 401' % name, verb, A + path, ANON, who=None, body=body))
anon.append(req('API versions: public, anonymous -> 200', 'GET', A + '/versions', status(200) + t('the contract list', "const b = pm.response.json();", "pm.expect(b.currentVersion).to.eql('1');", "pm.expect(b.versions).to.be.an('array').with.lengthOf.at.least(1);", "pm.expect(b.versions[0].version).to.eql('1');", "pm.expect(b.versions[0].status).to.eql('supported');", "pm.expect(b.versions[0].description).to.be.a('string').and.not.empty;"), who=None))
nonadmin = [
    req('schema changelog: non-admin -> 403', 'GET', A + '/schemas/{{ss_schema}}/changelog', ADMIN_ONLY, who=US),
    req('schema runs: non-admin -> 403', 'GET', A + '/schemas/{{ss_schema}}/runs', ADMIN_ONLY, who=US),
    req('schema revalidate: non-admin -> 403', 'POST', A + '/schemas/{{ss_schema}}/revalidate', ADMIN_ONLY, who=US, body={}),
    req('translation search: non-admin -> 403', 'GET', A + '/translations/search', ADMIN_ONLY, who=US),
    req('object translations: non-admin -> 403', 'GET', A + '/translations/object/{{ss_o1}}', ADMIN_ONLY, who=US),
    req('a refused revalidation opened no run', 'GET', A + '/schemas/{{ss_schema}}/runs', status(200) + t('no runs', "pm.expect(pm.response.json().results).to.eql([]);"), who=AD),
]
vocab = [
    req('property vocabulary: every type has a category and its constraints (non-admin may read)', 'GET', A + '/schemas/property-vocabulary', status(200) + t('vocabulary', "const b = pm.response.json();",
        "pm.expect(b.types).to.be.an('array').and.not.empty;", "pm.expect(b.counts.types).to.eql(b.types.length);",
        "b.types.forEach(x => { pm.expect(x.type, 'type').to.be.a('string').and.not.empty; pm.expect(x.category, x.type).to.be.a('string').and.not.empty; pm.expect(x.constraints, x.type).to.be.an('array'); });",
        "const s = b.types.find(x => x.type === 'string');", "pm.expect(s, 'a string type').to.be.an('object');", "['format', 'pattern', 'maxLength', 'enum'].forEach(c => pm.expect(s.constraints).to.include(c));",
        "pm.expect(s.formats).to.include('email');", "['constraints', 'modifiers', 'passthrough', 'formats', 'keys'].forEach(k => pm.expect(b.counts[k], k).to.be.a('number').above(0));"), who=US),
    req('extending forms: the annotation and the vocabulary keys it may override', 'GET', A + '/schemas/extending-forms', status(200) + t('extending forms', "const b = pm.response.json();",
        "pm.expect(b.annotation).to.eql('x-openregister-extends-form');", "pm.expect(b.declarations).to.be.an('array');", "pm.expect(b.counts.declarations).to.eql(b.declarations.length);",
        "pm.expect(b.vocabularyKeys).to.be.an('array').and.include.members(['type', 'format', 'pattern', 'maxLength']);"), who=US),
]
runs = [
    req('changelog of a fresh schema is empty', 'GET', A + '/schemas/{{ss_schema}}/changelog', status(200) + t('empty', "pm.expect(pm.response.json()).to.eql({results: []});"), who=AD),
    req('runs of a fresh schema is empty', 'GET', A + '/schemas/{{ss_schema}}/runs', status(200) + t('empty', "pm.expect(pm.response.json()).to.eql({results: []});"), who=AD),
    req('revalidate an unknown schema -> 404', 'POST', A + '/schemas/99999999/revalidate', status(404) + t('the refusal says why', "pm.expect(pm.response.json().error).to.eql('Schema not found');"), who=AD, body={}),
    req('revalidate opens a run over the schema\'s two objects', 'POST', A + '/schemas/{{ss_schema}}/revalidate', status(201) + t('the run', "const b = pm.response.json();", keep('ss_run', "b.uuid"),
        "pm.expect(String(b.schemaId)).to.eql(String(pm.collectionVariables.get('ss_schema')));", "pm.expect(String(b.registerId)).to.eql(String(pm.collectionVariables.get('ss_reg')));",
        "pm.expect(b.type).to.eql('revalidation');", "pm.expect(b.state).to.be.a('string').and.not.empty;", "pm.expect(b.total).to.eql(2);", "pm.expect(b.startedBy).to.eql('admin');",
        "pm.expect(b.report).to.have.all.keys('valid', 'invalid');", "pm.expect(b.rolledBackFrom).to.eql(null);", "pm.expect(b.uuid).to.match(/^[0-9a-f-]{36}$/);"), who=AD, body={}),
    req('a second revalidation while the first is active -> 409 naming the schema', 'POST', A + '/schemas/{{ss_schema}}/revalidate', status(409) + t('the refusal says why', "const e = pm.response.json().error;", "pm.expect(e).to.include('An active run (#');", "pm.expect(e).to.include('already exists for schema ' + pm.collectionVariables.get('ss_schema'));"), who=AD, body={}),
    req('the run is listed under the schema\'s runs', 'GET', A + '/schemas/{{ss_schema}}/runs', status(200) + t('listed', "const r = pm.response.json().results;", "pm.expect(r).to.have.lengthOf(1);", "pm.expect(r[0].uuid).to.eql(pm.collectionVariables.get('ss_run'));", "pm.expect(r[0].type).to.eql('revalidation');"), who=AD),
    req('a revalidation changes no schema version: the changelog stays empty', 'GET', A + '/schemas/{{ss_schema}}/changelog', status(200) + t('empty', "pm.expect(pm.response.json().results).to.eql([]);"), who=AD),
]
trans = [
    req('translation search with nothing translated: empty, count 0', 'GET', A + '/translations/search', status(200) + t('empty', "const b = pm.response.json();", "pm.expect(b.results).to.eql([]);", "pm.expect(b.count).to.eql(0);"), who=AD),
    req('translation search with a query keeps the shape', 'GET', A + '/translations/search?q=zzz-no-such-text-zzz', status(200) + t('shape', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');", "pm.expect(b.count).to.eql(b.results.length);"), who=AD),
    req('translations of an untranslated object: none, no completeness', 'GET', A + '/translations/object/{{ss_o1}}', status(200) + t('empty', "const b = pm.response.json();", "pm.expect(b.translations).to.eql([]);", "pm.expect(b.completeness).to.eql([]);"), who=AD),
]
clean = [
    req('teardown: delete the objects', 'DELETE', A + '/objects/{{ss_reg}}/{{ss_schema}}/{{ss_o1}}', status(200, 204), who=AD),
    req('teardown: delete the second object', 'DELETE', A + '/objects/{{ss_reg}}/{{ss_schema}}/{{ss_o2}}', status(200, 204, 404), who=AD),
    req('teardown: delete the schema', 'DELETE', A + '/schemas/{{ss_schema}}', status(200, 204), who=AD),
    req('teardown: delete the register', 'DELETE', A + '/registers/{{ss_reg}}', status(200, 204), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{ss_user}}?format=json', status(200), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-schema-surface-depth-2026-12-14', 'name': 'OpenRegister schema surface depth',
        'description': 'Property vocabulary, extending forms, API versions, schema runs/changelog/revalidate and translation search: anonymous 401, non-admin 403, shapes, a revalidation run. Creates and removes one register, one schema, two objects and one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')] + [(k, '') for k in ('ss_user', 'ss_pass', 'ss_slug', 'ss_reg', 'ss_schema', 'ss_o1', 'ss_o2', 'ss_run')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Non-admin', nonadmin), F('03 - Vocabulary', vocab), F('04 - Runs and revalidation', runs), F('05 - Translations', trans), F('06 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-schema-surface-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
