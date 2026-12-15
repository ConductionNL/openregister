"""openregister-api-merge-depth (cb-4, 14 Dec 2026): the MDM merge routes (/api/objects/merge/preview|execute|{id}/reverse) and the
duplicate dismissal routes (/api/objects/duplicates/{register}/{schema}/dismiss|undismiss).
BEFORE: each of these five routes had one request. Covers: anonymous 401, self/unknown/empty refusals (404), a decision map that
omits or invents a property (422 naming it), the executed merge with per-property decisions (the survivor takes the chosen
values), the reversal (200, then no second reversal), dismissal refusals (400 same object / missing objects, 403 outside the
schema's dismissGroups, 404 unreadable object, 404 nothing to undo) and the dismissal lifecycle.
Creates a register, a schema with dismissGroups ["admin"], three objects and one non-admin user; removes all of it again.
usage: python3 gen_or_merge.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{mg_user}}', '{{mg_pass}}')
A = '/index.php/apps/openregister/api'
M = A + '/objects/merge'
D = A + '/objects/duplicates/{{mg_reg}}/{{mg_schema}}'
def err(msg):
    return t('the refusal says why', "pm.expect(pm.response.json().error).to.eql(%s);" % json.dumps(msg))
def errs(fragment):
    return t('the refusal says why', "pm.expect(pm.response.json().error).to.include(%s);" % json.dumps(fragment))
def keep(var, expr):
    return "pm.collectionVariables.set(%s, %s);" % (json.dumps(var), expr)
SCHEMA = {
    'title': 'merge depth schema', 'slug': '{{mg_slug}}-s',
    'properties': {'name': {'type': 'string'}, 'email': {'type': 'string'}},
    'authorization': {k: ['authenticated'] for k in ('read', 'create', 'update', 'delete')},
    'configuration': {'x-openregister-dedup': {
        'matchRules': [{'field': 'name', 'method': 'normalized', 'weight': 0.5}, {'field': 'email', 'method': 'exact', 'weight': 0.5}],
        'threshold': 0.85, 'dismissGroups': ['admin']}},
}
def obj(label, name, email, var):
    return req('setup: object ' + label, 'POST', A + '/objects/{{mg_reg}}/{{mg_schema}}', status(201, 200) + t('stored', "const b = pm.response.json();", keep(var, "b.id"), "pm.expect(b.name).to.eql(%s);" % json.dumps(name)), who=AD, body={'name': name, 'email': email})
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('mg_user', 'mgdepth' + Date.now());\npm.collectionVariables.set('mg_pass', 'Mg-' + Date.now() + '-Xy9!');\npm.collectionVariables.set('mg_slug', 'mgdepth-' + Date.now());"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{mg_user}}', 'password': '{{mg_pass}}'}),
    req('setup: register', 'POST', A + '/registers', status(201, 200) + t('stored', keep('mg_reg', "pm.response.json().id")), who=AD, body={'title': 'merge depth', 'slug': '{{mg_slug}}'}),
    req('setup: schema with dismissGroups [admin]', 'POST', A + '/schemas', status(201, 200) + t('stored', keep('mg_schema', "pm.response.json().id")), who=AD, body=SCHEMA),
    req('setup: the register carries the schema', 'PUT', A + '/registers/{{mg_reg}}', status(200), who=AD, body={'title': 'merge depth', 'slug': '{{mg_slug}}', 'schemas': ['{{mg_schema}}']}),
    obj('one (Alice)', 'Alice', 'alice@example.nl', 'mg_a'),
    obj('two (Alicia)', 'Alicia', 'alicia@example.nl', 'mg_b'),
    obj('three (Bob)', 'Bob', 'bob@example.nl', 'mg_c'),
]
anon = []
for name, verb, path, body in [
    ('merge preview', 'POST', M + '/preview', {'from': 'x', 'into': 'y'}), ('merge execute', 'POST', M + '/execute', {'from': 'x', 'into': 'y'}),
    ('merge reverse', 'POST', M + '/some-operation/reverse', None), ('dismiss', 'POST', D + '/dismiss', {'objectA': 'x', 'objectB': 'y'}),
    ('undismiss', 'POST', D + '/undismiss', {'objectA': 'x', 'objectB': 'y'})]:
    anon.append(req('%s: anonymous -> 401' % name, verb, path, status(401), who=None, body=body))
refuse = [
    req('preview of an object into itself -> 404', 'POST', M + '/preview', status(404) + err('Cannot merge an object into itself.'), who=AD, body={'from': '{{mg_a}}', 'into': '{{mg_a}}'}),
    req('preview without from and into -> 404', 'POST', M + '/preview', status(404) + err('Cannot merge an object into itself.'), who=AD, body={}),
    req('preview of an unknown object -> 404 naming it', 'POST', M + '/preview', status(404) + errs('Object "no-such-object" is not readable'), who=AD, body={'from': 'no-such-object', 'into': '{{mg_a}}'}),
    req('preview into an unknown object -> 404 naming it', 'POST', M + '/preview', status(404) + errs('Object "no-such-target" is not readable'), who=AD, body={'from': '{{mg_a}}', 'into': 'no-such-target'}),
    req('execute of an object into itself -> 404', 'POST', M + '/execute', status(404) + err('Cannot merge an object into itself.'), who=AD, body={'from': '{{mg_a}}', 'into': '{{mg_a}}'}),
    req('execute with an unknown source -> 404', 'POST', M + '/execute', status(404) + errs('Object "no-such-object" is not readable'), who=AD, body={'from': 'no-such-object', 'into': '{{mg_a}}', 'reason': 'x'}),
    req('reverse of an unknown merge operation -> 404', 'POST', M + '/no-such-operation/reverse', status(404) + t('the refusal says why', "pm.expect(pm.response.json().error).to.be.a('string').and.not.empty;"), who=AD),
]
preview = [
    req('preview offers a choice per property, proposing the survivor\'s value', 'POST', M + '/preview', status(200) + t('choices', "const b = pm.response.json();",
        "pm.expect(b.from).to.eql(pm.collectionVariables.get('mg_a'));", "pm.expect(b.into).to.eql(pm.collectionVariables.get('mg_b'));",
        "['name', 'email'].forEach(k => { pm.expect(b.fieldChoices[k], k).to.be.an('object'); });",
        "pm.expect(b.fieldChoices.name.from).to.eql('Alice');", "pm.expect(b.fieldChoices.name.into).to.eql('Alicia');",
        "pm.expect(b.fieldChoices.name.proposed).to.eql('Alicia');", "pm.expect(b.fieldChoices.name.proposedFrom).to.eql('into');",
        "pm.expect(b.reversalDeadline).to.match(/^\\d{4}-\\d{2}-\\d{2}$/);", "pm.expect(b.references).to.be.an('array');"), who=AD, body={'from': '{{mg_a}}', 'into': '{{mg_b}}'}),
    req('preview is a read: both objects are untouched', 'GET', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_b}}', status(200) + t('untouched', "pm.expect(pm.response.json().name).to.eql('Alicia');"), who=AD),
    req('a non-admin who may read both objects can preview', 'POST', M + '/preview', status(200) + t('choices', "pm.expect(pm.response.json().fieldChoices.name.from).to.eql('Alice');"), who=US, body={'from': '{{mg_a}}', 'into': '{{mg_b}}'}),
    req('execute with a decision map that omits a property -> 422 naming it', 'POST', M + '/execute', status(422) + err('The decision map omits properties this merge offers: email.') + t('names the property', "pm.expect(pm.response.json().properties).to.eql(['email']);"), who=AD, body={'from': '{{mg_a}}', 'into': '{{mg_b}}', 'decisions': {'name': 'from'}}),
    req('execute with a decision map that invents a property -> 422 naming it', 'POST', M + '/execute', status(422) + err('The decision map names properties this merge does not offer: nonexistent.') + t('names the property', "pm.expect(pm.response.json().properties).to.eql(['nonexistent']);"), who=AD, body={'from': '{{mg_a}}', 'into': '{{mg_b}}', 'decisions': {'name': 'from', 'email': 'into', 'nonexistent': 'from'}}),
    req('the refusals wrote nothing: the survivor keeps its name', 'GET', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_b}}', status(200) + t('untouched', "pm.expect(pm.response.json().name).to.eql('Alicia');"), who=AD),
]
merge = [
    req('execute with decisions: name from the source, email from the survivor', 'POST', M + '/execute', status(200) + t('the merge record', "const b = pm.response.json();", keep('mg_op', "b.id"),
        "pm.expect(b.id).to.be.a('string').and.not.empty;", "pm.expect(b.mergedIntoUuid).to.eql(pm.collectionVariables.get('mg_b'));",
        "pm.expect(b.mergedFromUuids).to.eql([pm.collectionVariables.get('mg_a')]);", "pm.expect(b.reason).to.eql('same person');", "pm.expect(b.reversible).to.eql(true);",
        "pm.expect(b.preMergeSnapshot.objects[pm.collectionVariables.get('mg_a')].name).to.eql('Alice');",
        "pm.expect(b.preMergeSnapshot.objects[pm.collectionVariables.get('mg_b')].name).to.eql('Alicia');"), who=AD,
        body={'from': '{{mg_a}}', 'into': '{{mg_b}}', 'reason': 'same person', 'decisions': {'name': 'from', 'email': 'into'}}),
    req('the survivor took the name chosen from the source and kept its own email', 'GET', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_b}}', status(200) + t('merged values', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Alice');", "pm.expect(b.email).to.eql('alicia@example.nl');"), who=AD),
    req('reverse as a non-admin whom the schema lets update: puts the pre-merge values back and closes the operation', 'POST', M + '/{{mg_op}}/reverse', status(200) + t('reversed by the caller, not by the merger', "const b = pm.response.json();",
        "pm.expect(b.id).to.eql(pm.collectionVariables.get('mg_op'));", "pm.expect(b.reversible).to.eql(false);", "pm.expect(b.reversedBy).to.eql(pm.collectionVariables.get('mg_user'));", "pm.expect(b.reversedAt).to.be.a('string').and.not.empty;"), who=US),
    req('the survivor is back to its pre-merge name', 'GET', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_b}}', status(200) + t('restored', "pm.expect(pm.response.json().name).to.eql('Alicia');"), who=AD),
    req('a second reversal of the same merge (by the admin) -> 404', 'POST', M + '/{{mg_op}}/reverse', status(404) + t('the refusal says why', "pm.expect(pm.response.json().error).to.be.a('string').and.not.empty;"), who=AD),
]
dismiss = [
    req('dismiss: the same object twice -> 400', 'POST', D + '/dismiss', status(400) + err('A dismissal needs two different objects.'), who=AD, body={'objectA': '{{mg_a}}', 'objectB': '{{mg_a}}'}),
    req('dismiss without objects -> 400', 'POST', D + '/dismiss', status(400) + err('A dismissal needs two different objects.'), who=AD, body={}),
    req('dismiss by a user outside the schema\'s dismissGroups -> 403', 'POST', D + '/dismiss', status(403) + err('You are not in a group this schema allows to dismiss duplicate pairs.'), who=US, body={'objectA': '{{mg_a}}', 'objectB': '{{mg_c}}'}),
    req('dismiss with an object that cannot be read -> 404', 'POST', D + '/dismiss', status(404) + err('One of the objects could not be read.'), who=AD, body={'objectA': '{{mg_a}}', 'objectB': 'no-such-object'}),
    req('undismiss by a user outside the dismissGroups -> 403', 'POST', D + '/undismiss', status(403) + err('You are not in a group this schema allows to dismiss duplicate pairs.'), who=US, body={'objectA': '{{mg_a}}', 'objectB': '{{mg_c}}'}),
    req('undismiss without objects -> 400', 'POST', D + '/undismiss', status(400) + err('A reversal needs two objects.'), who=AD, body={}),
    req('undismiss a pair that was never dismissed -> 404', 'POST', D + '/undismiss', status(404) + err('This pair has no dismissal to undo.'), who=AD, body={'objectA': '{{mg_a}}', 'objectB': '{{mg_c}}'}),
    req('dismiss a reviewed pair, with a reason', 'POST', D + '/dismiss', status(200) + t('the dismissal row', "const b = pm.response.json();",
        "pm.expect(b.reason).to.eql('different people');", "pm.expect(b.dismissedBy).to.eql('admin');", "pm.expect(b.active).to.eql(true);",
        "pm.expect(b.fingerprint).to.match(/^[0-9a-f]{64}$/);", "pm.expect([b.objectA, b.objectB].sort()).to.eql([pm.collectionVariables.get('mg_a'), pm.collectionVariables.get('mg_c')].sort());"), who=AD,
        body={'objectA': '{{mg_a}}', 'objectB': '{{mg_c}}', 'reason': 'different people'}),
    req('undismiss with the objects the other way round reverses the same row', 'POST', D + '/undismiss', status(200) + t('reversed', "const b = pm.response.json();",
        "pm.expect(b.reversedBy).to.eql('admin');", "pm.expect(b.reversedAt).to.be.a('string').and.not.empty;", "pm.expect(b.reason).to.eql('different people');"), who=AD, body={'objectA': '{{mg_c}}', 'objectB': '{{mg_a}}'}),
    req('a second undismiss is idempotent: 200 and the same, already reversed row', 'POST', D + '/undismiss', status(200) + t('same row', "const b = pm.response.json();", "pm.expect(b.reversedBy).to.eql('admin');", "pm.expect(b.reason).to.eql('different people');"), who=AD, body={'objectA': '{{mg_a}}', 'objectB': '{{mg_c}}'}),
]
clean = [
    req('teardown: delete the objects', 'DELETE', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_c}}', status(200, 204), who=AD),
    req('teardown: delete the second object', 'DELETE', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_b}}', status(200, 204, 404), who=AD),
    req('teardown: delete the first object', 'DELETE', A + '/objects/{{mg_reg}}/{{mg_schema}}/{{mg_a}}', status(200, 204, 404), who=AD),
    req('teardown: delete the schema', 'DELETE', A + '/schemas/{{mg_schema}}', status(200, 204), who=AD),
    req('teardown: delete the register', 'DELETE', A + '/registers/{{mg_reg}}', status(200, 204), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{mg_user}}?format=json', status(200), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-merge-depth-2026-12-14', 'name': 'OpenRegister merge depth',
        'description': 'Merge preview/execute/reverse and duplicate dismiss/undismiss: anonymous 401, self/unknown refusals, decision-map 422s, the executed merge and its reversal, dismissal refusals and lifecycle. Creates and removes one register, one schema, three objects and one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')] + [(k, '') for k in ('mg_user', 'mg_pass', 'mg_slug', 'mg_reg', 'mg_schema', 'mg_a', 'mg_b', 'mg_c', 'mg_op')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Refusals', refuse), F('03 - Preview and decision map', preview), F('04 - Merge and reversal', merge), F('05 - Dismissal', dismiss), F('06 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-merge-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
