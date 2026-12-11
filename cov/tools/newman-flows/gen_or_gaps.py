"""openregister-api-route-gaps (cov-newman-5, 11 Dec 2026).

The 25 OpenRegister API routes no CI-run collection reached on 11 Dec, each with its own seed where a success path
is reachable on a clean CI instance: credential provider decisions, remote object grants, an object's draft versions,
anonymiser entity types, the auditor group, a DSAR deadline extension, contact search, task list create, flow
webhooks (a published webhook flow), the file sidebar and inbound message (an .eml uploaded over WebDAV), the OData
metadata, an object POST-patch, the chunked upload part/status/complete, the MCP protected-resource document and an
archival reclassification.

usage: python3 gen_or_gaps.py <openregister checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402

repo = sys.argv[1]
AD = ('{{admin_user}}', '{{gap_admin_token}}')
US = ('{{gap_user}}', '{{gap_user_token}}')
# Nextcloud core's user, group and app-password calls need the login password (a password confirmation).
AD_PW = ('{{admin_user}}', '{{admin_password}}')
US_PW = ('{{gap_user}}', '{{gap_password}}')
A = '/index.php/apps/openregister/api'
OBJ = A + '/objects/{{gap_register}}/{{gap_schema}}/{{gap_object}}'
MISSING = '00000000-0000-4000-8000-000000000000'


def r(name, method, path, tests, who=AD, body=None, pre=None, headers=None):
    item = req(name, method, path, tests, who=who, body=body, pre=pre)
    for k, v in (headers or {}).items():
        item['request']['header'].append({'key': k, 'value': v})
    return item


def raw(item, text, ctype):
    item['request']['header'] = [h for h in item['request']['header'] if h['key'] != 'Content-Type']
    item['request']['header'].append({'key': 'Content-Type', 'value': ctype})
    item['request']['body'] = {'mode': 'raw', 'raw': text}
    return item


def detail(text):
    return t('the problem names why', "const b = pm.response.json();", "pm.expect(b.detail || b.error || b.message).to.eql(%s);" % json.dumps(text))


ANON = status(401) + t('no data for an anonymous caller', "pm.expect(pm.response.text()).to.not.include('\"results\":[{');")
NONADMIN = status(403) + t('the refusal leaks no data', "pm.expect(pm.response.text()).to.not.include('\"results\":[{');")

RUN = """
const run = Date.now().toString(36) + Math.floor(Math.random() * 1e6).toString(36);
pm.collectionVariables.set('gap_run', run);
pm.collectionVariables.set('gap_user', 'newman-gaps-' + run);
pm.collectionVariables.set('gap_password', 'Newman-Gaps-' + run + '-2026!');
pm.collectionVariables.set('gap_register', 'newman-gaps-' + run);
pm.collectionVariables.set('gap_schema', 'newman-gaps-item-' + run);
"""

EML = ('From: Newman Sender <sender@example.org>\r\nTo: admin@example.org\r\nSubject: Newman inbound\r\n'
       'Message-ID: <newman-gaps@example.org>\r\nContent-Type: text/html; charset=utf-8\r\n\r\n'
       '<p>Hello <img src="https://example.org/newman-pixel.png"></p>\r\n')


def fileid(var):
    return status(201, 204) + t('Nextcloud names the file id', "const h = pm.response.headers.get('OC-FileId');", "pm.expect(h).to.be.a('string');",
                                "pm.collectionVariables.set('%s', String(parseInt(h.slice(0, 8), 10)));" % var)


setup = [
    r('create the non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200) + t('created', "pm.expect(pm.response.json().ocs.meta.statuscode).to.eql(200);"),
      body={'userid': '{{gap_user}}', 'password': '{{gap_password}}'}, pre=RUN, who=AD_PW),
    r('app password for the admin', 'GET', '/ocs/v2.php/core/getapppassword?format=json', status(200) + t('issued',
      "pm.collectionVariables.set('gap_admin_token', pm.response.json().ocs.data.apppassword);"), who=AD_PW),
    r('app password for the non-admin user (first login)', 'GET', '/ocs/v2.php/core/getapppassword?format=json', status(200) + t('issued',
      "pm.collectionVariables.set('gap_user_token', pm.response.json().ocs.data.apppassword);"), who=US_PW),
    r('a gaps register', 'POST', A + '/registers', status(201) + t('id', "pm.collectionVariables.set('gap_register_id', pm.response.json().id);"),
      body={'title': 'Newman gaps {{gap_run}}', 'slug': '{{gap_register}}'}),
    r('a gaps schema', 'POST', A + '/schemas', status(201) + t('id', "pm.collectionVariables.set('gap_schema_id', pm.response.json().id);"),
      body={'title': 'Newman gaps item {{gap_run}}', 'slug': '{{gap_schema}}', 'properties': {'name': {'type': 'string'}, 'note': {'type': 'string'}},
            'authorization': {'create': ['admin'], 'read': ['admin'], 'update': ['admin'], 'delete': ['admin']}}),
    r('the gaps register holds the schema', 'PUT', A + '/registers/{{gap_register_id}}', status(200),
      body='{"title": "Newman gaps {{gap_run}}", "slug": "{{gap_register}}", "schemas": [{{gap_schema_id}}]}'),
    r('a gaps object', 'POST', A + '/objects/{{gap_register}}/{{gap_schema}}', status(201) + t('id', "pm.collectionVariables.set('gap_object', pm.response.json().id);"),
      body={'name': 'Newman gaps', 'note': 'seeded'}),
    raw(r('an inbound message (.eml) over WebDAV', 'PUT', '/remote.php/dav/files/{{admin_user}}/newman-gaps-{{gap_run}}.eml', fileid('gap_eml')), EML, 'message/rfc822'),
    raw(r('a plain text file over WebDAV', 'PUT', '/remote.php/dav/files/{{admin_user}}/newman-gaps-{{gap_run}}.txt', fileid('gap_txt')), 'newman gaps\n', 'text/plain'),
    r('remember the auditor group', 'GET', A + '/settings/auditor-group', status(200) + t('read', "pm.collectionVariables.set('gap_auditor_before', pm.response.json().group || '');")),
    r('an auditor group', 'POST', '/ocs/v2.php/cloud/groups?format=json', status(200), body={'groupid': 'newman-gaps-auditors-{{gap_run}}'}, who=AD_PW),
]

credentials = []
for d in ('approve', 'reject', 'revoke'):
    p = A + '/credentials/providers/newman:-missing-{{gap_run}}/' + d
    credentials += [
        r(f'{d} a provider anonymously -> 401', 'POST', p, status(401), who=None, body={}),
        r(f'{d} a provider as a non-admin -> 403', 'POST', p, status(403), who=US, body={}),
        r(f'{d} a provider no enabled app declares -> 404', 'POST', p, status(404) + detail('No enabled app declares this provider.'), body={'note': 'newman'}),
    ]

grants = [
    r('remote objects shared with me', 'GET', A + '/shared-with-me/remote-objects', status(200) + t('a list', "const b = pm.response.json();",
      "pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.eql(b.results.length);")),
    r('remote objects shared with a non-admin: their own list', 'GET', A + '/shared-with-me/remote-objects', status(200) + t('a list', "pm.expect(pm.response.json().results).to.be.an('array');"), who=US),
    r('remote objects shared with me anonymously -> 401', 'GET', A + '/shared-with-me/remote-objects', ANON, who=None),
    r('a remote object share that does not exist -> 404', 'GET', A + '/shared-with-me/remote-objects/999999999', status(404)),
    r('a remote object share anonymously -> 401', 'GET', A + '/shared-with-me/remote-objects/999999999', ANON, who=None),
    r('the granted object without a grant token -> 404 (once: brute-force protected)', 'GET', A + '/federated/grants/object',
      status(404) + t('nothing about the object', "pm.expect(pm.response.json().message).to.eql('Not found');"), who=None),
]

versions = [
    r('a named draft of the object (seed)', 'POST', OBJ + '/versions', status(200, 201), body={'key': 'newman-draft', 'object': {'name': 'Newman gaps draft'}}),
    r("the object's drafts", 'GET', OBJ + '/versions', status(200) + t('the draft is listed', "const v = pm.response.json().results;",
      "pm.expect(v).to.be.an('array');", "pm.expect(v.map(x => x.key)).to.include('newman-draft');")),
    r('drafts of an object that does not exist -> 404', 'GET', A + '/objects/{{gap_register}}/{{gap_schema}}/' + MISSING + '/versions', status(404) + detail('This object does not exist.')),
    r("the object's drafts as a non-admin -> refused", 'GET', OBJ + '/versions', status(403, 404) + t('no drafts leak', "pm.expect(pm.response.text()).to.not.include('newman-draft');"), who=US),
    r("the object's drafts anonymously -> 401", 'GET', OBJ + '/versions', ANON, who=None),
]

anonymiser = [
    r('anonymiser entity types without OpenAnonymiser -> 503', 'GET', A + '/admin/anonymisation/entity-types', status(503) + detail('OpenAnonymiser did not list its entity types.')),
    r('anonymiser entity types as a non-admin -> 403', 'GET', A + '/admin/anonymisation/entity-types', NONADMIN, who=US),
    r('anonymiser entity types anonymously -> 401', 'GET', A + '/admin/anonymisation/entity-types', ANON, who=None),
]

AG = A + '/settings/auditor-group'
auditor = [
    r('the auditor group', 'GET', AG, status(200) + t('a group name', "pm.expect(pm.response.json().group).to.be.a('string');")),
    r('an auditor group that does not exist -> 400', 'PUT', AG, status(400) + detail("Group 'newman-no-such-group' does not exist."), body={'group': 'newman-no-such-group'}),
    r('the admin group as auditor group -> 400', 'PUT', AG, status(400) + detail('The admin group already reads the trails; name a separate auditor group.'), body={'group': 'admin'}),
    r('set the auditor group', 'PUT', AG, status(200) + t('stored', "pm.expect(pm.response.json().group).to.eql('newman-gaps-auditors-' + pm.collectionVariables.get('gap_run'));"),
      body={'group': 'newman-gaps-auditors-{{gap_run}}'}),
    r('read the auditor group back', 'GET', AG, status(200) + t('the new group', "pm.expect(pm.response.json().group).to.eql('newman-gaps-auditors-' + pm.collectionVariables.get('gap_run'));")),
    r('the auditor group as a non-admin -> 403', 'GET', AG, NONADMIN, who=US),
    r('set the auditor group as a non-admin -> 403', 'PUT', AG, NONADMIN, who=US, body={'group': ''}),
    r('the auditor group anonymously -> 401', 'GET', AG, ANON, who=None),
    r('set the auditor group anonymously -> 401', 'PUT', AG, ANON, who=None, body={'group': ''}),
    r('the refused changes left the group', 'GET', AG, status(200) + t('unchanged', "pm.expect(pm.response.json().group).to.eql('newman-gaps-auditors-' + pm.collectionVariables.get('gap_run'));")),
    r('put the auditor group back', 'PUT', AG, status(200) + t('restored', "pm.expect(pm.response.json().group).to.eql(pm.collectionVariables.get('gap_auditor_before'));"),
      body={'group': '{{gap_auditor_before}}'}),
]

EXT = A + '/gdpr/cases/{{gap_case}}/extend'
dsar = [
    r('a data subject request handled by the admin (seed)', 'POST', A + '/gdpr/cases', status(201) + t('a case with a due date', "const b = pm.response.json();",
      "pm.expect(b.dueAt).to.be.a('string');", "pm.collectionVariables.set('gap_case', b.id);", "pm.collectionVariables.set('gap_case_due', b.dueAt);"),
      body={'type': 'access', 'subjectId': 'newman-gaps-{{gap_run}}', 'subjectName': 'Newman Gaps', 'receivedAt': '2026-12-10T10:00:00+00:00', 'handler': '{{admin_user}}'}),
    r('extend without a reason -> 400', 'POST', EXT, status(400) + detail('A reason for the extension is required.'), body={}),
    r('extend as a non-admin who does not handle it -> refused', 'POST', EXT, status(403, 404) + t('nothing extended', "pm.expect(pm.response.text()).to.not.include('extendedUntil');"),
      who=US, body={'reason': 'newman'}),
    r('extend anonymously -> 401', 'POST', EXT, ANON, who=None, body={'reason': 'newman'}),
    r('extend a case that does not exist -> 404', 'POST', A + '/gdpr/cases/' + MISSING + '/extend', status(404) + detail('Not found or not authorised.'), body={'reason': 'newman'}),
    r('extend the deadline', 'POST', EXT, status(200) + t('two months on, the reason kept', "const b = pm.response.json();",
      "pm.expect(b.dueAt).to.eql(pm.collectionVariables.get('gap_case_due'));", "pm.expect(b.extendedUntil).to.eql('2027-03-10T10:00:00+00:00');",
      "pm.expect(b.extensionReason).to.eql('Complex request with many records');"), body={'reason': 'Complex request with many records'}),
    r('extend a second time -> 409', 'POST', EXT, status(409) + detail('The deadline has already been extended once.'), body={'reason': 'again'}),
]

contacts = [
    r('contact search with one character -> 400', 'GET', A + '/contacts/search?q=a', status(400) + detail('Type at least 2 characters to search.')),
    r('contact search', 'GET', A + '/contacts/search?q=newman-gaps', status(200) + t('a list', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');",
      "pm.expect(b.total).to.eql(b.results.length);")),
    r('contact search anonymously -> 401', 'GET', A + '/contacts/search?q=newman-gaps', ANON, who=None),
]

TL = A + '/integrations/tasks/lists'
tasks = [
    r('a task list (made once per instance: no delete route)', 'POST', TL, status(200, 201) + t('the list', "const b = pm.response.json();",
      "pm.expect(b.id).to.be.a('number');", "pm.expect(b.uri).to.be.a('string').and.not.empty;", "pm.collectionVariables.set('gap_list', b.id);"),
      body={'name': 'Newman tasks'}),
    r('the same task list again is not made twice', 'POST', TL, status(200) + t('the existing list', "const b = pm.response.json();",
      "pm.expect(b.created).to.eql(false);", "pm.expect(String(b.id)).to.eql(String(pm.collectionVariables.get('gap_list')));"), body={'name': 'Newman tasks'}),
    r('the task list is writable', 'GET', TL, status(200) + t('listed', "pm.expect(JSON.stringify(pm.response.json())).to.include(String(pm.collectionVariables.get('gap_list')));")),
    r('a task list anonymously -> 401', 'POST', TL, ANON, who=None, body={'name': 'Newman tasks'}),
]

HOOK = A + '/flows/hooks/{{gap_token}}'
webhook = [
    r('a webhook flow (seed)', 'POST', A + '/flows', status(201) + t('a token and a secret, once', "const b = pm.response.json();",
      "pm.collectionVariables.set('gap_flow', b.uuid);", "pm.collectionVariables.set('gap_token', b.nodes[0].config.token);",
      "pm.collectionVariables.set('gap_secret', b.webhookSecrets.hook.secret);", "pm.expect(b.webhookSecrets.hook.address).to.include(b.nodes[0].config.token);"),
      body={'name': 'Newman gaps webhook {{gap_run}}', 'enabled': True, 'edges': [],
            'nodes': [{'id': 'hook', 'type': 'openregister.trigger-webhook', 'config': {'authentication': 'secret', 'runAs': '{{admin_user}}'}, 'exit': True}]}),
    r('a token nobody holds -> 404', 'POST', A + '/flows/hooks/0123456789abcdef0123456789abcdef', status(404) + detail('Not found'), who=None, body={'a': 1}),
    r('the token before the flow is published -> 404', 'POST', HOOK, status(404), who=None, body={'a': 1}, headers={'X-OpenRegister-Secret': '{{gap_secret}}'}),
    r('publish the webhook flow (seed)', 'POST', A + '/flows/{{gap_flow}}/publish', status(200) + t('published', "pm.expect(pm.response.json().status).to.eql('published');"), body={}),
    r('the token without its secret -> 401', 'POST', HOOK, status(401) + detail('Unauthorized'), who=None, body={'a': 1}),
    r('the token with a wrong secret -> 401', 'POST', HOOK, status(401), who=None, body={'a': 1}, headers={'X-OpenRegister-Secret': 'wrong'}),
    raw(r('a body that is not JSON -> 400', 'POST', HOOK, status(400) + detail('The body must be JSON.'), who=None, headers={'X-OpenRegister-Secret': '{{gap_secret}}'}),
        'not json', 'application/json'),
    r('the signed call runs the flow', 'POST', HOOK, status(202) + t('a run id', "pm.expect(pm.response.json().runId).to.be.a('string').and.not.empty;"),
      who=None, body={'a': 1}, headers={'X-OpenRegister-Secret': '{{gap_secret}}'}),
    r('a call on a sub-path with a delivery id', 'POST', HOOK + '/orders/42', status(202) + t('a run id', "pm.collectionVariables.set('gap_run_id', pm.response.json().runId);"),
      who=None, body={'a': 2}, headers={'X-OpenRegister-Secret': '{{gap_secret}}', 'X-Delivery-Id': 'newman-{{gap_run}}'}),
    # The same X-Delivery-Id answers the first run only where Nextcloud has a distributed cache; the CI instance has none, so a repeat is a new run.
    r('the same delivery again is accepted', 'POST', HOOK + '/orders/42', status(202) + t('a run id', "pm.expect(pm.response.json().runId).to.be.a('string').and.not.empty;"),
      who=None, body={'a': 2}, headers={'X-OpenRegister-Secret': '{{gap_secret}}', 'X-Delivery-Id': 'newman-{{gap_run}}'}),
]

F = A + '/files/'
files = [
    r('the objects a file belongs to', 'GET', F + '{{gap_txt}}/objects', status(200) + t('none for a loose file', "const b = pm.response.json();",
      "pm.expect(b.success).to.eql(true);", "pm.expect(b.data).to.eql([]);")),
    r('the objects of a file that does not exist -> 404', 'GET', F + '999999999/objects', status(404) + detail('File not found or access denied')),
    r("the objects of the admin's file as a non-admin -> 404", 'GET', F + '{{gap_txt}}/objects', status(404) + detail('File not found or access denied'), who=US),
    r('the objects of a file anonymously -> 401', 'GET', F + '{{gap_txt}}/objects', ANON, who=None),
    r('an inbound message, remote content held', 'GET', F + '{{gap_eml}}/message', status(200) + t('the message, the remote image held back', "const b = pm.response.json();",
      "pm.expect(b.subject).to.eql('Newman inbound');", "pm.expect(b.from).to.eql('sender@example.org');", "pm.expect(b.remoteHeld).to.eql(1);",
      "pm.expect(b.remoteAllowed).to.eql(false);", "pm.expect(b.html).to.not.include('newman-pixel.png');")),
    r('a file that is no message -> 404', 'GET', F + '{{gap_txt}}/message', status(404) + detail('This file is not a message')),
    r("the admin's message as a non-admin -> 404", 'GET', F + '{{gap_eml}}/message', status(404) + t('nothing of the message', "pm.expect(pm.response.text()).to.not.include('Newman inbound');"), who=US),
    r('a message anonymously -> 401', 'GET', F + '{{gap_eml}}/message', ANON, who=None),
    r('allow remote content in a file that is no message -> 404', 'POST', F + '{{gap_txt}}/message/remote-content', status(404) + detail('This file is not a message'), body={}),
    r("allow remote content in the admin's message as a non-admin -> 404", 'POST', F + '{{gap_eml}}/message/remote-content', status(404), who=US, body={}),
    r('allow remote content anonymously -> 401', 'POST', F + '{{gap_eml}}/message/remote-content', ANON, who=None, body={}),
    r('allow remote content in the message', 'POST', F + '{{gap_eml}}/message/remote-content', status(200) + t('the image is shown', "const b = pm.response.json();",
      "pm.expect(b.remoteAllowed).to.eql(true);", "pm.expect(b.remoteHeld).to.eql(0);", "pm.expect(b.html).to.include('newman-pixel.png');"), body={}),
]

odata = [
    r('the OData metadata document', 'GET', A + '/odata/$metadata', status(200) + t('an EDMX document', "pm.expect(pm.response.text()).to.include('edmx:Edmx');",
      "pm.expect(pm.response.text()).to.include('Version=\"4.0\"');")),
    r('the OData metadata anonymously -> 401', 'GET', A + '/odata/$metadata', ANON, who=None),
]

postpatch = [
    r('POST-patch the object', 'POST', OBJ, status(200) + t('the field changed, the rest kept', "const b = pm.response.json();",
      "pm.expect(b.name).to.eql('Newman gaps patched');", "pm.expect(b.note).to.eql('seeded');"), body={'name': 'Newman gaps patched'}),
    r('read the object back', 'GET', OBJ, status(200) + t('stored', "pm.expect(pm.response.json().name).to.eql('Newman gaps patched');")),
    r('POST-patch an object that does not exist -> 404', 'POST', A + '/objects/{{gap_register}}/{{gap_schema}}/' + MISSING, status(404) + detail('Object not found'), body={'name': 'x'}),
    r('POST-patch the object as a non-admin -> refused', 'POST', OBJ, status(403, 404), who=US, body={'name': 'Newman gaps by a non-admin'}),
    r('POST-patch the object anonymously -> refused', 'POST', OBJ, status(401, 403, 404), who=None, body={'name': 'Newman gaps anonymous'}),
    r('the refused patches changed nothing', 'GET', OBJ, status(200) + t('unchanged', "pm.expect(pm.response.json().name).to.eql('Newman gaps patched');")),
]

CHUNK = 'hello newman chunk'
UP = OBJ + '/uploads/{{gap_upload}}'
uploads = [
    r('open a chunked upload (seed)', 'POST', OBJ + '/uploads', status(201) + t('one part', "const b = pm.response.json();", "pm.expect(b.partCount).to.eql(1);",
      "pm.collectionVariables.set('gap_upload', b.uploadId);"), body={'name': 'newman-gaps.txt', 'size': len(CHUNK),
                                                                       'sha256': '39e8d2a76710337935352c4634b49f015a1d007d78704dc403e46504f477d899'}),
    r('the upload before any part', 'GET', UP, status(200) + t('part 1 missing', "const b = pm.response.json();", "pm.expect(b.missing).to.eql([1]);",
      "pm.expect(b.complete).to.eql(false);")),
    raw(r('a part anonymously -> 401', 'PUT', UP + '/parts/1', ANON, who=None), CHUNK, 'application/octet-stream'),
    raw(r('a part as a non-admin -> refused', 'PUT', UP + '/parts/1', status(403, 404), who=US), CHUNK, 'application/octet-stream'),
    raw(r('send part 1', 'PUT', UP + '/parts/1', status(200) + t('received', "const b = pm.response.json();", "pm.expect(b.received).to.eql([1]);",
        "pm.expect(b.complete).to.eql(true);")), CHUNK, 'application/octet-stream'),
    r('the upload after its part', 'GET', UP, status(200) + t('nothing missing', "const b = pm.response.json();", "pm.expect(b.missing).to.eql([]);",
      "pm.expect(b.name).to.eql('newman-gaps.txt');")),
    r('an upload that does not exist -> 404', 'GET', OBJ + '/uploads/' + MISSING, status(404) + detail('Upload session not found')),
    r('the upload as a non-admin -> refused', 'GET', UP, status(403, 404), who=US),
    r('the upload anonymously -> 401', 'GET', UP, ANON, who=None),
    r('complete an upload that does not exist -> 404', 'POST', OBJ + '/uploads/' + MISSING + '/complete', status(404, 503), body={}),
    r('complete the upload', 'POST', UP + '/complete', status(201, 503) + t('the file, or the scanner refusal on an instance without files_antivirus',
      "const b = pm.response.json();", "if (pm.response.code === 201) {", "    pm.expect(b.name || b.title || b.path).to.include('newman-gaps');", "} else {",
      "    pm.expect(b.detail).to.include('files_antivirus');", "}"), body={}),
]

misc = [
    r('the MCP protected-resource document without an OAuth server -> 404', 'GET', A + '/mcp/oauth-protected-resource',
      status(404) + detail('No OAuth authorization server is configured for the MCP endpoint'), who=None),
    r('reclassify without a reason -> 400', 'PUT', A + '/archival/objects/{{gap_object}}/classification',
      status(400) + detail("Changing a record's classification is recorded, so a reason is required"), body={'classification': None}),
    r('reclassify a record whose schema declares no archiving -> 409', 'PUT', A + '/archival/objects/{{gap_object}}/classification',
      status(409) + detail('This schema declares no archiving, so the record has no classification to set'), body={'reason': 'newman', 'classification': None}),
    r('reclassify with a classification that is no text -> 400', 'PUT', A + '/archival/objects/{{gap_object}}/classification',
      status(400) + detail('The classification must be a selectielijst category (text) or null'), body={'reason': 'newman', 'classification': {'code': '1.1'}}),
    r('reclassify as a non-admin -> 403', 'PUT', A + '/archival/objects/{{gap_object}}/classification', NONADMIN, who=US, body={'reason': 'newman'}),
    r('reclassify anonymously -> 401', 'PUT', A + '/archival/objects/{{gap_object}}/classification', ANON, who=None, body={'reason': 'newman'}),
]

teardown = [
    r('switch the webhook flow off', 'PUT', A + '/flows/{{gap_flow}}', status(200) + t('off', "pm.expect(pm.response.json().enabled).to.eql(false);"), body={'enabled': False}),
    r('the token of a flow that is off -> 404', 'POST', HOOK, status(404) + detail('Not found'), who=None, body={'a': 1}, headers={'X-OpenRegister-Secret': '{{gap_secret}}'}),
    # The queued runs wait for a background worker the Newman instance does not run, and a flow with an unfinished run is kept.
    r('delete the webhook flow (kept while its queued runs wait for a worker)', 'DELETE', A + '/flows/{{gap_flow}}', status(200, 204, 409) + t('deleted, or kept for its runs',
      "if (pm.response.code === 409) {", "    pm.expect(pm.response.json().reason).to.eql('runs-in-flight');", "}")),
    r('delete the data subject request', 'DELETE', A + '/objects/data-subject-requests/dataSubjectRequest/{{gap_case}}', status(200, 204)),
    r('delete the seeded gaps object', 'DELETE', OBJ, status(200, 204)),
    r('delete the gaps register', 'DELETE', A + '/registers/{{gap_register_id}}', status(200, 204)),
    r('delete the gaps schema', 'DELETE', A + '/schemas/{{gap_schema_id}}', status(200, 204)),
    r('delete the .eml', 'DELETE', '/remote.php/dav/files/{{admin_user}}/newman-gaps-{{gap_run}}.eml', status(204)),
    r('delete the gaps text file', 'DELETE', '/remote.php/dav/files/{{admin_user}}/newman-gaps-{{gap_run}}.txt', status(204)),
    r('delete the auditor group', 'DELETE', '/ocs/v2.php/cloud/groups/newman-gaps-auditors-{{gap_run}}?format=json', status(200), who=AD_PW),
    r('revoke the app password of the non-admin user', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200), who=US),
    r('delete the non-admin user', 'DELETE', '/ocs/v2.php/cloud/users/{{gap_user}}?format=json', status(200), who=AD_PW),
    r('revoke the app password of the admin', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200)),
]

folders = [('00 setup', setup), ('10 credential provider decisions', credentials), ('11 remote object grants', grants), ("12 an object's draft versions", versions),
           ('13 anonymiser entity types', anonymiser), ('14 the auditor group', auditor), ('15 a DSAR deadline extension', dsar), ('16 contact search', contacts),
           ('17 task lists', tasks), ('18 flow webhooks', webhook), ('19 file sidebar and inbound message', files), ('20 OData metadata', odata),
           ('21 an object POST-patch', postpatch), ('22 a chunked upload', uploads), ('23 MCP resource document and archival reclassification', misc), ('99 teardown', teardown)]
keys = ['gap_run', 'gap_user', 'gap_password', 'gap_admin_token', 'gap_user_token', 'gap_register', 'gap_schema', 'gap_register_id', 'gap_schema_id', 'gap_object', 'gap_eml', 'gap_txt',
        'gap_auditor_before', 'gap_case', 'gap_case_due', 'gap_list', 'gap_flow', 'gap_token', 'gap_secret', 'gap_run_id', 'gap_upload']
# Placeholders in the shape the routes require; the setup overwrites them with the seeded values.
SHAPE = {'gap_token': '0' * 32, 'gap_upload': MISSING}
coll = {
    'info': {
        'name': 'openregister-api-route-gaps',
        'description': 'Seeded calls for the 25 API routes no CI-run collection reached on 11 Dec 2026 (cov-newman-5): status, body shape, an error path and '
                       'a non-admin and anonymous refusal per route, with a success path wherever a clean CI instance can reach one. Generated by '
                       'cov/tools/newman-flows/gen_or_gaps.py on the sig-pipeline/state branch.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    },
    'item': [{'name': n, 'item': i} for n, i in folders],
    'variable': [{'key': 'base_url', 'value': 'http://localhost:8080', 'type': 'string'}, {'key': 'admin_user', 'value': 'admin', 'type': 'string'},
                 {'key': 'admin_password', 'value': 'admin', 'type': 'string'}] + [{'key': k, 'value': SHAPE.get(k, ''), 'type': 'string'} for k in keys],
}
out = os.path.join(repo, 'tests/integration/openregister-api-route-gaps.postman_collection.json')
with open(out, 'w') as f:
    json.dump(coll, f, indent='\t', ensure_ascii=False)
    f.write('\n')
print(out, sum(len(i) for _, i in folders))
