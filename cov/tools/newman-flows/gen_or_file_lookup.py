"""openregister-api-file-lookup-depth (cb-2, 15 Dec 2026): per-file reads and the file-wide lists: near-duplicates (scope rule),
attach-targets, extraction stats and bulk extract (admin), the file sidebar reads (objects, extraction-status, thread), the inbound message
reads (message, frame, remote-content), file text read/write, download and digest verify. BEFORE: 1 request each.
Anonymous 401 (download and digest verify 403 'File not available for anonymous access'), non-admin 403 on the admin-only stats/bulk,
unknown file ids are 404 with the reason, exactly one near-duplicates scope. Figures depend on the instance, so only invariants are asserted.
Creates one non-admin user, removes it.
usage: python3 gen_or_file_lookup.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{fl_user}}', '{{fl_pass}}')
A = '/index.php/apps/openregister/api'
NOFILE = 999999999
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('fl_user', 'fldepth' + Date.now());\npm.collectionVariables.set('fl_pass', 'Fl-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{fl_user}}', 'password': '{{fl_pass}}'}),
]
GET401 = ['files/near-duplicates', 'files/attach-targets', 'files/extraction/stats', 'files/%d/objects' % NOFILE, 'files/%d/extraction-status' % NOFILE,
          'files/%d/thread' % NOFILE, 'files/%d/message' % NOFILE, 'files/%d/message/frame' % NOFILE, 'files/%d/text' % NOFILE]
anon = [req('GET %s: anonymous -> 401' % p, 'GET', A + '/' + p, status(401), who=None) for p in GET401] + [
    req('POST files/extract/bulk: anonymous -> 401', 'POST', A + '/files/extract/bulk', status(401), who=None, body={}),
    req('POST files/{id}/message/remote-content: anonymous -> 401', 'POST', A + '/files/%d/message/remote-content' % NOFILE, status(401), who=None, body={}),
    req('PUT files/{id}/text: anonymous -> 401', 'PUT', A + '/files/%d/text' % NOFILE, status(401), who=None, body={'text': 'x'}),
    req('GET files/{id}/download: anonymous -> 403 names why', 'GET', A + '/files/%d/download' % NOFILE, status(403) + t('says why', "pm.expect(pm.response.json().error).to.eql('File not available for anonymous access');"), who=None),
    req('GET files/{id}/digest/verify: anonymous -> 403 names why', 'GET', A + '/files/%d/digest/verify' % NOFILE, status(403) + t('says why', "pm.expect(pm.response.json().error).to.eql('File not available for anonymous access');"), who=None),
]
def nf(name, m, p, who, msg, key='error', body=None, extra=()):
    return req(name, m, A + '/' + p, status(404) + t('says why', "const b = pm.response.json();", "pm.expect(b.%s).to.eql(%s);" % (key, json.dumps(msg)), *extra), who=who, body=body)
unknown = []
for who, tag in ((AD, 'admin'), (US, 'a non-admin')):
    unknown += [
        nf('objects of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/objects' % NOFILE, who, 'File not found or access denied', extra=["pm.expect(b.success).to.eql(false);"]),
        nf('extraction status of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/extraction-status' % NOFILE, who, 'File not found or access denied', extra=["pm.expect(b.success).to.eql(false);"]),
        nf('thread of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/thread' % NOFILE, who, 'File not found or access denied', extra=["pm.expect(b.success).to.eql(false);"]),
        nf('message of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/message' % NOFILE, who, 'File not found or access denied'),
        nf('message frame of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/message/frame' % NOFILE, who, 'File not found or access denied'),
        nf('allow remote content on an unknown file -> 404 (%s)' % tag, 'POST', 'files/%d/message/remote-content' % NOFILE, who, 'File not found or access denied', body={}),
        nf('download of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/download' % NOFILE, who, 'File not found'),
        nf('digest verify of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/digest/verify' % NOFILE, who, 'File not found'),
        nf('text of an unknown file -> 404 (%s)' % tag, 'GET', 'files/%d/text' % NOFILE, who, 'File not found.', key='message', extra=["pm.expect(b.success).to.eql(false);", "pm.expect(b.fileId).to.eql(%d);" % NOFILE]),
        nf('writing text to an unknown file -> 404 (%s)' % tag, 'PUT', 'files/%d/text' % NOFILE, who, 'File not found.', key='message', body={'text': 'x'}, extra=["pm.expect(b.success).to.eql(false);"]),
    ]
lists = [
    req('near-duplicates: no scope -> 400 names the three', 'GET', A + '/files/near-duplicates', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('Give exactly one scope: objectIds, folderId or fileIds');"), who=AD),
    req('near-duplicates: two scopes -> 400 as well', 'GET', A + '/files/near-duplicates?fileIds=%d&folderId=1' % NOFILE, status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('Give exactly one scope: objectIds, folderId or fileIds');"), who=AD),
    req('near-duplicates: a file nobody has holds no group', 'GET', A + '/files/near-duplicates?fileIds=%d' % NOFILE, status(200) + t('empty groups', "const b = pm.response.json();", "pm.expect(b.groups).to.be.an('array').that.is.empty;", "pm.expect(b.notCompared).to.be.an('array');"), who=AD),
    req('near-duplicates: a non-admin is held to the same scope rule', 'GET', A + '/files/near-duplicates', status(400), who=US),
    req('attach targets: a list of schema + register + label', 'GET', A + '/files/attach-targets', status(200) + t('rows', "const b = pm.response.json();", "pm.expect(b.targets).to.be.an('array').that.is.not.empty;",
        "b.targets.forEach(x => { pm.expect(x.schema, 'schema').to.be.a('string').and.not.empty; pm.expect(x.register, 'register').to.be.a('string').and.not.empty; pm.expect(x.label, 'label').to.be.a('string').and.not.empty; });"), who=AD),
    req('attach targets: a non-admin gets rows too', 'GET', A + '/files/attach-targets', status(200) + t('rows', "pm.expect(pm.response.json().targets).to.be.an('array');"), who=US),
    req('extraction stats: non-negative counters, untracked within total', 'GET', A + '/files/extraction/stats', status(200) + t('counters', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "['totalFiles','untrackedFiles','totalChunks','totalObjects','totalEntities'].forEach(k => pm.expect(b.stats[k], k).to.be.a('number').at.least(0));", "pm.expect(b.stats.untrackedFiles).to.be.at.most(b.stats.totalFiles);"), who=AD),
    req('extraction stats: a non-admin is refused', 'GET', A + '/files/extraction/stats', status(403) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.message).to.eql('Admin privileges required');"), who=US),
    req('bulk extract: a non-admin is refused', 'POST', A + '/files/extract/bulk', status(403) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.message).to.eql('Admin privileges required');"), who=US, body={}),
    req('bulk extract: processed + failed = total', 'POST', A + '/files/extract/bulk', status(200) + t('adds up', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.processed + b.failed).to.eql(b.total);", "pm.expect(b.truncated).to.be.a('boolean');"), who=AD, body={}),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{fl_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-file-lookup-depth-2026-12-15', 'name': 'OpenRegister file lookup and file-list depth',
        'description': 'Per-file reads (objects, extraction status, thread, message, text, download, digest verify) and the file-wide lists (near-duplicates, attach targets, extraction stats, bulk extract): anonymous 401/403, non-admin 403 on the admin lists, unknown files 404 with the reason, exactly one near-duplicates scope. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('fl_user', ''), ('fl_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Unknown files', unknown), F('03 - Lists', lists), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-file-lookup-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
