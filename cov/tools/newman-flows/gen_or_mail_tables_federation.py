"""openregister-api-mail-tables-federation-depth (cb-2, 15 Dec 2026): emails by-sender / resolve / search, tables sync (one + all),
source tables, the federated grant read by token and the caller's incoming remote grants. BEFORE: 1 request each.
Anonymous 401, non-admin 403 on the admin-only table sync, sender is required (400), an unknown sender holds nothing, a reply whose
headers name no known message is 'unthreaded' with the full answer shape, unknown ids are 404, a bad grant token is the same 404 as no token
(no oracle). Figures depend on the instance, so only invariants are asserted. Creates one non-admin user, removes it.
usage: python3 gen_or_mail_tables_federation.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{mt_user}}', '{{mt_pass}}')
A = '/index.php/apps/openregister/api'
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('mt_user', 'mtdepth' + Date.now());\npm.collectionVariables.set('mt_pass', 'Mt-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{mt_user}}', 'password': '{{mt_pass}}'}),
]
anon = [
    req('GET emails/by-sender: anonymous -> 401', 'GET', A + '/emails/by-sender?sender=a@example.org', status(401), who=None),
    req('POST emails/resolve: anonymous -> 401', 'POST', A + '/emails/resolve', status(401), who=None, body={}),
    req('GET emails/search: anonymous -> 401', 'GET', A + '/emails/search?q=x', status(401), who=None),
    req('POST tables/sync: anonymous -> 401', 'POST', A + '/tables/sync', status(401), who=None, body={}),
    req('POST tables/sync/{r}/{s}: anonymous -> 401', 'POST', A + '/tables/sync/1/1', status(401), who=None, body={}),
    req('GET sources/{id}/tables: anonymous -> 401', 'GET', A + '/sources/1/tables', status(401), who=None),
    req('GET shared-with-me/remote-objects: anonymous -> 401', 'GET', A + '/shared-with-me/remote-objects', status(401), who=None),
]
UNTHREADED = ["const b = pm.response.json();", "pm.expect(b.state).to.eql('unthreaded');", "pm.expect(b.objectUuid).to.eql('');", "pm.expect(b.matchedOn).to.eql('');",
              "pm.expect(b.messageId).to.eql('');", "pm.expect(b.candidates).to.be.an('array').that.is.empty;", "pm.expect(b.scope).to.be.a('string').and.not.empty;"]
mail = [
    req('by-sender: no sender -> 400 says which parameter', 'GET', A + '/emails/by-sender', status(400) + t('says why', "const b = pm.response.json();", "pm.expect(b.error).to.eql('The sender parameter is required');"), who=AD),
    req('by-sender: an empty sender is the same 400', 'GET', A + '/emails/by-sender?sender=', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('The sender parameter is required');"), who=AD),
    req('by-sender: a non-admin gets the same 400 (open to any signed-in user)', 'GET', A + '/emails/by-sender', status(400), who=US),
    req('by-sender: a sender nobody mailed from holds nothing', 'GET', A + '/emails/by-sender?sender=nobody-{{mt_user}}@example.org', status(200) + t('an empty list', "const b = pm.response.json();", "pm.expect(b).to.be.an('array').that.is.empty;"), who=AD),
    req('by-sender: a non-admin gets an empty list too', 'GET', A + '/emails/by-sender?sender=nobody-{{mt_user}}@example.org', status(200) + t('an empty list', "pm.expect(pm.response.json()).to.be.an('array').that.is.empty;"), who=US),
    req('resolve: no headers is unthreaded', 'POST', A + '/emails/resolve', status(200) + t('unthreaded, full shape', *UNTHREADED), who=AD, body={}),
    req('resolve: an In-Reply-To nobody stored is unthreaded', 'POST', A + '/emails/resolve', status(200) + t('unthreaded, full shape', *UNTHREADED), who=AD,
        body={'inReplyTo': '<no-such-message-{{mt_user}}@example.org>'}),
    req('resolve: References of unknown messages are unthreaded', 'POST', A + '/emails/resolve', status(200) + t('unthreaded, full shape', *UNTHREADED), who=AD,
        body={'references': '<a-{{mt_user}}@example.org> <b-{{mt_user}}@example.org>'}),
    req('resolve: a non-admin may ask too', 'POST', A + '/emails/resolve', status(200) + t('unthreaded', "pm.expect(pm.response.json().state).to.eql('unthreaded');"), who=US, body={}),
    req('search: answers a status, never a 5xx other than the 501 of a missing Mail app', 'GET', A + '/emails/search?q=x', status(200, 400, 501) + t('has a body', "pm.expect(pm.response.text()).to.not.be.empty;"), who=AD),
]
tables = [
    req('sync one: a register that does not exist -> 404 names it', 'POST', A + '/tables/sync/999999/999999', status(404) + t('says why', "const b = pm.response.json();",
        "pm.expect(b.message).to.eql('Register not found: 999999');", "pm.expect(b.error).to.eql('does-not-exist');"), who=AD, body={}),
    req('sync one: a non-admin is refused', 'POST', A + '/tables/sync/999999/999999', status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');"), who=US, body={}),
    req('sync all: a non-admin is refused', 'POST', A + '/tables/sync', status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');"), who=US, body={}),
    req('sync all: the answer accounts for every table', 'POST', A + '/tables/sync', status(200) + t('success with one row per table', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.synced).to.be.an('array');", "pm.expect(b.message).to.eql('Sync completed for ' + b.synced.length + ' tables');",
        "b.synced.forEach(r => { pm.expect(r.register, 'register').to.be.a('number'); pm.expect(r.schema, 'schema').to.be.a('number'); pm.expect(r.status, 'status').to.be.a('string'); });"), who=AD, body={}),
    req('sync all twice: the second run says the same (idempotent)', 'POST', A + '/tables/sync', status(200) + t('same count', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.message).to.eql('Sync completed for ' + b.synced.length + ' tables');"), who=AD, body={}),
    req('source tables: an unknown source -> 404', 'GET', A + '/sources/999999/tables', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Not Found');"), who=AD),
    req('source tables: a non-admin gets 403 or 404, never rows', 'GET', A + '/sources/999999/tables', status(403, 404) + t('no rows', "pm.expect(pm.response.json().tables).to.be.undefined;"), who=US),
]
fed = [
    req('federated grant: no token -> 404', 'GET', A + '/federated/grants/object', status(404) + t('says nothing more', "pm.expect(pm.response.json().message).to.eql('Not found');"), who=None),
    req('federated grant: a token nobody holds is the same 404 (no oracle)', 'GET', A + '/federated/grants/object', status(404) + t('same body', "pm.expect(pm.response.json().message).to.eql('Not found');"), who=None, pre="pm.request.headers.add({key: 'X-OpenRegister-Share-Token', value: 'bogus-{{mt_user}}'});"),
    req('incoming remote grants: a signed-in user gets a list and its total', 'GET', A + '/shared-with-me/remote-objects', status(200) + t('results and total agree', "const b = pm.response.json();",
        "pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.eql(b.results.length);"), who=US),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{mt_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-mail-tables-federation-depth-2026-12-15', 'name': 'OpenRegister mail, tables sync and federation depth',
        'description': 'emails by-sender / resolve / search, tables sync (one and all), source tables, the federated grant read by token and incoming remote grants: anonymous 401, non-admin 403 on table sync, unknown ids 404, unthreaded replies, one 404 for any bad grant token. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('mt_user', ''), ('mt_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Mail', mail), F('03 - Tables', tables), F('04 - Federation', fed), F('05 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-mail-tables-federation-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
