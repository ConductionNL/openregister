"""openregister-api-export-runs-instance-sets-depth (cb-3, 15 Dec 2026): the export run ledger (GET /api/exports, GET /api/exports/{uuid}/download)
and the instance-set jobs (POST /api/instance-sets, POST /api/instance-sets/load, GET /api/instance-sets/{id}). BEFORE: 1 request each.
Ledger: anonymous 401, a non-admin reads their own page, both dates are validated (400 names the key and the value), every filter is echoed back,
an unknown run is 404 for admin and non-admin. Instance sets are admin only (the framework's 403 'Logged in account must be an admin' for a
non-admin, anonymous 401): serialise queues a job (202, action instance.serialise, startedBy), a bad encryption block is 400 and names the modes,
load without a file is 400, download of a job without a set is 409 (or the set itself when a cron already ran the job).
Creates one non-admin user, removes it. usage: python3 gen_or_export_runs_instance_sets.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{ei_user}}', '{{ei_pass}}')
A = '/index.php/apps/openregister/api'
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD, pre="pm.collectionVariables.set('ei_user', 'eidepth' + Date.now());\npm.collectionVariables.set('ei_pass', 'Ei-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{ei_user}}', 'password': '{{ei_pass}}'}),
]
anon = [
    req('exports: anonymous -> 401', 'GET', A + '/exports', status(401), who=None),
    req('export download: anonymous -> 401', 'GET', A + '/exports/none/download', status(401), who=None),
    req('instance set serialise: anonymous -> 401', 'POST', A + '/instance-sets', status(401), who=None, body={}),
    req('instance set load: anonymous -> 401', 'POST', A + '/instance-sets/load', status(401), who=None, body={}),
    req('instance set download: anonymous -> 401', 'GET', A + '/instance-sets/1', status(401), who=None),
]
def page(name, who, q, extra):
    return req(name, 'GET', A + '/exports' + q, status(200) + t('page shape', "const b = pm.response.json();", "pm.expect(b.results).to.be.an('array');", *extra), who=who)
ledger = [
    page('exports: admin page with the defaults', AD, '', ["pm.expect(b.limit).to.eql(50);", "pm.expect(b.offset).to.eql(0);", "pm.expect(b.filters).to.be.empty;"]),
    page('exports: a non-admin gets their own (empty) page', US, '', ["pm.expect(b.results).to.be.empty;", "pm.expect(b.limit).to.eql(50);", "pm.expect(b.filters).to.be.empty;"]),
    page('exports: every filter is echoed back', AD, '?register=r1&schema=s1&profile=p1&source=ui&status=done&format=csv&actor=admin&from=2026-01-01&until=2026-12-31&limit=7&offset=3',
         ["pm.expect(b.limit).to.eql(7);", "pm.expect(b.offset).to.eql(3);",
          "pm.expect(b.filters).to.eql({register: 'r1', schema: 's1', profile: 'p1', source: 'ui', status: 'done', format: 'csv', actor: 'admin', from: '2026-01-01', until: '2026-12-31'});",
          "pm.expect(b.results).to.be.empty;"]),
    page('exports: an unknown filter key is not echoed', AD, '?colour=red&status=done', ["pm.expect(b.filters).to.eql({status: 'done'});"]),
    req('exports: from is not a date -> 400 names key and value', 'GET', A + '/exports?from=notadate', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('The from date \"notadate\" is not a date.');"), who=AD),
    req('exports: until is not a date -> 400 names key and value', 'GET', A + '/exports?until=2020-13-45', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('The until date \"2020-13-45\" is not a date.');"), who=AD),
    req('exports: a bad date is refused for a non-admin too', 'GET', A + '/exports?from=zzz', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('The from date \"zzz\" is not a date.');"), who=US),
    req('export download of an unknown run -> 404 (admin)', 'GET', A + '/exports/no-such-run-zz/download', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('No export with this id.');"), who=AD),
    req('export download of an unknown run -> 404 (a non-admin)', 'GET', A + '/exports/00000000-0000-0000-0000-000000000000/download', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('No export with this id.');"), who=US),
]
FORBID = status(403) + t('admin only', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');")
sets = [
    req('serialise: a non-admin is refused', 'POST', A + '/instance-sets', FORBID, who=US, body={}),
    req('load: a non-admin is refused', 'POST', A + '/instance-sets/load', FORBID, who=US, body={}),
    req('download: a non-admin is refused', 'GET', A + '/instance-sets/1', FORBID, who=US),
    req('serialise: a bad encryption block -> 400 names the modes', 'POST', A + '/instance-sets', status(400) + t('says why',
        "pm.expect(pm.response.json().error).to.eql('An encryption block names mode passphrase or key.');"), who=AD, body={'encryption': '{"bad":1}'}),
    req('load: no file -> 400', 'POST', A + '/instance-sets/load', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('No file uploaded');"), who=AD, body={}),
    req('download: a job id that wrote no set -> 409', 'GET', A + '/instance-sets/999999', status(409) + t('says why', "pm.expect(pm.response.json().error).to.eql('This job has not written an instance set.');"), who=AD),
    req('download: a non-numeric id is no route -> 404', 'GET', A + '/instance-sets/abc', status(404), who=AD),
    req('serialise: queues a job (202)', 'POST', A + '/instance-sets', status(202) + t('job', "const b = pm.response.json();", "pm.expect(b.id).to.be.a('number');", "pm.collectionVariables.set('ei_job', b.id);",
        "pm.expect(b.uuid).to.match(/^[0-9a-f-]{36}$/);", "pm.expect(b.action).to.eql('instance.serialise');", "pm.expect(b.selection).to.eql({instance: true});",
        "pm.expect(b.startedBy).to.eql(pm.collectionVariables.get('username'));", "pm.expect(b.failed).to.eql(0);", "pm.expect(b.state).to.be.a('string').and.not.empty;"), who=AD, body={}),
    req('download: the fresh job is 409 until a cron wrote the set, the JSON file after', 'GET', A + '/instance-sets/{{ei_job}}', status(200, 409) + t('either', "if (pm.response.code === 409) {",
        "    pm.expect(pm.response.json().error).to.eql('This job has not written an instance set.');", "} else {",
        "    pm.expect(pm.response.headers.get('Content-Disposition')).to.include('instance-set-' + pm.collectionVariables.get('ei_job') + '.json');", "}"), who=AD),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{ei_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-export-runs-instance-sets-depth-2026-12-15', 'name': 'OpenRegister export runs and instance sets depth',
        'description': 'The export run ledger (filters echoed, dates validated, unknown run 404, anonymous 401) and the admin-only instance-set jobs (serialise 202, bad encryption 400, load without file 400, download 409, non-admin 403). Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('ei_user', ''), ('ei_pass', ''), ('ei_job', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Export run ledger', ledger), F('03 - Instance sets', sets), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-export-runs-instance-sets-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
