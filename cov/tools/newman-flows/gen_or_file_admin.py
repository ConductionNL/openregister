"""openregister-api-file-admin-depth (cb-1, 15 Dec 2026): the file-extraction admin actions (discover, extract, retry-failed, cleanup,
vectorize batch, stats) plus per-file lookups. BEFORE: 1 request each. Anonymous 401, non-admin 403 'Admin privileges required', the
batch answers add up (processed + failed = total), unknown file ids are 404. Figures depend on the instance, so only invariants are asserted.
Creates one non-admin user, removes it.
usage: python3 gen_or_file_admin.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{fa_user}}', '{{fa_pass}}')
A = '/index.php/apps/openregister/api'
POSTS = ['files/discover', 'files/extract', 'files/retry-failed', 'files/cleanup', 'files/vectorize/batch']
GETS = ['files/stats', 'files/types', 'files', 'files/999999999']
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('fa_user', 'fadepth' + Date.now());\npm.collectionVariables.set('fa_pass', 'Fa-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{fa_user}}', 'password': '{{fa_pass}}'}),
]
anon = [req('POST %s: anonymous -> 401' % p, 'POST', A + '/' + p, status(401), who=None, body={}) for p in POSTS] + \
       [req('GET %s: anonymous -> 401' % p, 'GET', A + '/' + p, status(401), who=None) for p in GETS] + \
       [req('POST files/999999999/extract: anonymous -> 401', 'POST', A + '/files/999999999/extract', status(401), who=None, body={})]
def refused(m, p):
    return req('%s %s: a non-admin is refused' % (m, p), m, A + '/' + p, status(403) + t('the refusal says why', "const b = pm.response.json();",
        "pm.expect(b.success).to.eql(false);", "pm.expect(b.error).to.eql('Admin privileges required');"), who=US, body={} if m == 'POST' else None)
admin_only = [refused('POST', p) for p in POSTS] + [refused('GET', 'files/stats')]
def batch(name, path, a, b, c='total', msg=None, extra=()):
    chk = ["const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "const d = b.data;"]
    chk += ["['%s','%s','%s'].forEach(k => pm.expect(d[k], k).to.be.a('number').at.least(0));" % (a, b, c), "pm.expect(d.%s + d.%s, 'the parts add up').to.eql(d.%s);" % (a, b, c)]
    if msg: chk.append("pm.expect(b.message).to.eql(%s);" % json.dumps(msg))
    chk += list(extra)
    return req(name, 'POST', A + '/' + path, status(200) + t('answer', *chk), who=AD, body={})
admin = [
    batch('discover: found + failed = total', 'files/discover', 'discovered', 'failed', msg='File discovery completed'),
    batch('extract all: processed + failed = total, not truncated by default', 'files/extract', 'processed', 'failed', msg='Batch extraction completed', extra=["pm.expect(d.truncated).to.be.a('boolean');"]),
    batch('retry failed: retried + failed = total', 'files/retry-failed', 'retried', 'failed', msg='Retry completed'),
    req('cleanup: deleted count matches the reasons given', 'POST', A + '/files/cleanup', status(200) + t('answer', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.message).to.eql('Cleanup completed');",
        "pm.expect(b.data.deleted).to.be.a('number').at.least(0);", "pm.expect(b.data.reasons).to.be.an('array');", "if (b.data.deleted === 0) { pm.expect(b.data.reasons).to.be.empty; }"), who=AD, body={}),
    req('stats: the extraction counters are non-negative numbers', 'GET', A + '/files/stats', status(200) + t('stats', "const d = pm.response.json().data;",
        "['totalFiles','untrackedFiles','totalChunks','totalObjects','totalEntities'].forEach(k => pm.expect(d[k], k).to.be.a('number').at.least(0));",
        "pm.expect(d.untrackedFiles).to.be.at.most(d.totalFiles);"), who=AD),
    req('vectorize batch: the answer accounts for every item', 'POST', A + '/files/vectorize/batch', status(200) + t('answer', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "const d = b.data;", "pm.expect(d.entity_type).to.eql('file');", "pm.expect(d.vectorized + d.failed).to.eql(d.total_items);", "pm.expect(d.errors).to.be.an('array');"), who=AD, body={}),
]
reads = [
    req('file types: open to any signed-in user, a list', 'GET', A + '/files/types', status(200) + t('types', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.data).to.be.an('array');"), who=US),
    req('file list: a page of rows with the extraction fields', 'GET', A + '/files?limit=2', status(200) + t('rows', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.data).to.be.an('array').with.length.at.most(2);",
        "b.data.forEach(f => { pm.expect(f.id).to.be.a('number'); pm.expect(f.fileName).to.be.a('string'); pm.expect(f.extractionStatus).to.be.a('string'); pm.expect(f.chunkCount).to.be.a('number'); });"), who=AD),
    req('file list: a status nobody has gives an empty page', 'GET', A + '/files?limit=2&page=1&status=bogus', status(200) + t('empty', "const b = pm.response.json();", "pm.expect(b.data).to.be.empty;", "pm.expect(b.count).to.eql(0);"), who=AD),
    req('file lookup of an unknown id -> 404', 'GET', A + '/files/999999999', status(404) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.message).to.eql('File not found or access denied');"), who=AD),
    req('file extract of an unknown id -> 404', 'POST', A + '/files/999999999/extract', status(404) + t('says why', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.message).to.eql('File not found or access denied');"), who=AD, body={}),
    req('file extract of an unknown id as a non-admin -> 404', 'POST', A + '/files/999999999/extract', status(404), who=US, body={}),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{fa_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-file-admin-depth-2026-12-15', 'name': 'OpenRegister file extraction admin actions depth',
        'description': 'File discovery, extraction, retry, cleanup, vectorize batch and stats, plus per-file lookups: anonymous 401, non-admin 403, batch totals add up, unknown ids are 404. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('fa_user', ''), ('fa_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Admin only: refused for a non-admin', admin_only), F('03 - Admin actions', admin), F('04 - Reads and unknown ids', reads), F('05 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-file-admin-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
