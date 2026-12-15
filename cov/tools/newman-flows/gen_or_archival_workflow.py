"""openregister-api-archival-workflow-depth (cb-2, 15 Dec 2026): the destruction / legal-hold / classification routes of
ArchivalController (/api/archival/...). BEFORE: only draw-up had an anonymous and a user guard; approve, reject, entry reviewer and
decision, legal holds, certificates, recompute and classify were not hit.
Anonymous 401 on every route; a non-admin without the archivist role 403 'Insufficient rights: the archivist role is required'
on every archivist route (the classification route answers it in Dutch, NOTE); /reviews/pending is open to any signed-in user and
names the caller; the entry decision answers 404 for an unknown list before it checks the role (NOTE). Admin refusals: reason
required (reject, legal hold create/release, recompute, classify), objects must be a list, legal hold needs objectId or schemaId,
unknown list/hold/record 404.
Creates one non-admin user and removes it.
usage: python3 gen_or_archival_workflow.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{ar_user}}', '{{ar_pass}}')
A = '/index.php/apps/openregister/api/archival'
ROLE = 'Insufficient rights: the archivist role is required'


def err(msg):
    return t('says why', "const b = pm.response.json();", "pm.expect(b.error).to.eql(%s);" % json.dumps(msg), "pm.expect(b.status).to.eql(pm.response.code);")


# (name, method, path, body)
ROUTES = [
    ('list destruction lists', 'GET', '/destruction-lists', None),
    ('read a destruction list', 'GET', '/destruction-lists/nope', None),
    ('create a destruction list', 'POST', '/destruction-lists', {}),
    ('approve a destruction list', 'POST', '/destruction-lists/nope/approve', {}),
    ('reject a destruction list', 'POST', '/destruction-lists/nope/reject', {'reason': 'x'}),
    ('assign an entry reviewer', 'PUT', '/destruction-lists/nope/entries/e1/reviewer', {'reviewer': 'admin'}),
    ('list legal holds', 'GET', '/legal-holds', None),
    ('create a legal hold', 'POST', '/legal-holds', {'reason': 'x'}),
    ('release a legal hold', 'DELETE', '/legal-holds/nope', {'reason': 'x'}),
    ('list certificates', 'GET', '/certificates', None),
    ('recompute a nomination', 'POST', '/objects/nope/nomination/recompute', {'reason': 'x'}),
    ('classify an object', 'PUT', '/objects/nope/classification', {'classification': 'bewaren', 'reason': 'x'}),
    ('decide an entry', 'POST', '/destruction-lists/nope/entries/e1/decision', {}),
    ('my pending reviews', 'GET', '/reviews/pending', None),
]
KEYS = ("pm.collectionVariables.set('ar_user', 'archdepth' + Date.now());\n"
        "pm.collectionVariables.set('ar_pass', 'Ar-' + Date.now() + '-Xy9!');")
setup = [
    req('setup: random names', 'GET', '/index.php/apps/openregister/api/health', status(200), who=AD, pre=KEYS),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{ar_user}}', 'password': '{{ar_pass}}'}),
]
anon = [req('%s: anonymous -> 401' % n, m, A + p, status(401), who=None, body=b) for n, m, p, b in ROUTES]
user = []
for n, m, p, b in ROUTES:
    if p == '/reviews/pending':
        user.append(req('%s: any signed-in user, named as the reviewer' % n, m, A + p, status(200) + t('own queue',
            "const b = pm.response.json();", "pm.expect(b.reviewer).to.eql(pm.collectionVariables.get('ar_user'));",
            "pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.eql(b.results.length);"), who=US))
    elif p.endswith('/decision'):
        user.append(req('%s: an unknown list is 404 before the role check (NOTE)' % n, m, A + p, status(404) + err('Destruction list not found'), who=US, body=b))
    elif p.endswith('/classification'):
        user.append(req('%s: non-archivist -> 403 (answered in Dutch, NOTE)' % n, m, A + p, status(403) + err('Onvoldoende rechten: archivaris rol is vereist'), who=US, body=b))
    else:
        user.append(req('%s: non-archivist -> 403' % n, m, A + p, status(403) + err(ROLE), who=US, body=b))
admin = [
    req('reviews/pending: the admin reads an empty queue named admin', 'GET', A + '/reviews/pending', status(200) + t('own queue',
        "const b = pm.response.json();", "pm.expect(b.reviewer).to.eql(pm.environment.get('username') || 'admin');", "pm.expect(b.total).to.eql(b.results.length);"), who=AD),
    req('legal holds: the admin lists, bounded and not truncated', 'GET', A + '/legal-holds', status(200) + t('list shape',
        "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.be.a('number');", "pm.expect(b.truncated).to.be.a('boolean');"), who=AD),
    req('legal holds: create without a reason -> 400', 'POST', A + '/legal-holds', status(400) + err('A reason for the legal hold is required'), who=AD, body={}),
    req('legal holds: create with a reason but no target -> 400', 'POST', A + '/legal-holds', status(400) + err('objectId or schemaId is required'), who=AD, body={'reason': 'x'}),
    req('legal holds: release without a reason -> 400', 'DELETE', A + '/legal-holds/nope', status(400) + err('A reason for releasing the legal hold is required'), who=AD, body={}),
    req('legal holds: release of an unknown hold -> 404', 'DELETE', A + '/legal-holds/nope', status(404) + err('does-not-exist'), who=AD, body={'reason': 'x'}),
    req('certificates: the admin reads a list with a total and the missing ids', 'GET', A + '/certificates', status(200) + t('shape',
        "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.be.a('number');", "pm.expect(b.missing).to.be.an('array');"), who=AD),
    req('destruction lists: read an unknown list -> 404', 'GET', A + '/destruction-lists/nope', status(404) + err('Destruction list not found'), who=AD),
    req('destruction lists: create without objects -> 400', 'POST', A + '/destruction-lists', status(400) + err('Send "objects" as a list of 1 to 1000 object uuids.'), who=AD, body={}),
    req('destruction lists: objects that is not a list -> 400', 'POST', A + '/destruction-lists', status(400) + err('Send "objects" as a list of 1 to 1000 object uuids.'), who=AD, body={'objects': 'x'}),
    req('destruction lists: approve an unknown list -> 404', 'POST', A + '/destruction-lists/nope/approve', status(404) + err('does-not-exist'), who=AD, body={}),
    req('destruction lists: reject without a reason -> 400', 'POST', A + '/destruction-lists/nope/reject', status(400) + err('A reason for the rejection is required'), who=AD, body={}),
    req('destruction lists: reject an unknown list with a reason -> 404', 'POST', A + '/destruction-lists/nope/reject', status(404) + err('does-not-exist'), who=AD, body={'reason': 'x'}),
    req('entries: assign a reviewer on an unknown list -> 404', 'PUT', A + '/destruction-lists/nope/entries/e1/reviewer', status(404) + err('Destruction list not found'), who=AD, body={'reviewer': 'admin'}),
    req('entries: decide on an unknown list -> 404', 'POST', A + '/destruction-lists/nope/entries/e1/decision', status(404) + err('Destruction list not found'), who=AD, body={}),
    req('nomination: recompute without a reason -> 400', 'POST', A + '/objects/nope/nomination/recompute', status(400) + err('Recomputing a nomination is recorded, so a reason is required'), who=AD, body={}),
    req('nomination: recompute of an unknown record -> 404', 'POST', A + '/objects/nope/nomination/recompute', status(404) + err('Record not found'), who=AD, body={'reason': 'x'}),
    req('classification: without classification and reason -> 400', 'PUT', A + '/objects/nope/classification', status(400) + err('Setting a category is recorded, so a classification and a reason are required'), who=AD, body={}),
    req('classification: unknown record -> 404', 'PUT', A + '/objects/nope/classification', status(404) + err('Record not found'), who=AD, body={'classification': 'bewaren', 'reason': 'x'}),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{ar_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-archival-workflow-depth-2026-12-15', 'name': 'OpenRegister archival workflow depth',
        'description': 'Destruction lists, entry review, legal holds, certificates, nomination recompute and classification: anonymous 401, non-archivist 403, every admin refusal with its message. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('ar_user', ''), ('ar_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Non-archivist', user), F('03 - Admin', admin), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-archival-workflow-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
