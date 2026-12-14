"""openregister-api-user-surface-depth (cc-5, 14 Dec 2026): shape + audience + refusal depth on small per-user and
unknown-id routes: MCP protected-resource, parties search, delegations, AVG purposes, GitHub repositories, contexts
and object-actions on unknown ids. Creates/removes one non-admin user.
usage: python3 gen_or_surface.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{sf_user}}', '{{sf_pass}}')
A = '/index.php/apps/openregister/api'
def b(*l): return t('body shape', 'const b = pm.response.json();', *l)
NOLEAK = lambda s: t('nothing leaks', "pm.expect(pm.response.text()).to.not.include(%s);" % json.dumps(s))
setup = [
    req('setup: random user name', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('sf_user', 'sfdepth' + Date.now());\npm.collectionVariables.set('sf_pass', 'Sf-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{sf_user}}', 'password': '{{sf_pass}}'}),
]
mcp = [req('mcp protected-resource: 404 says no authorization server (anonymous too)', 'GET', A + '/mcp/oauth-protected-resource',
    status(404) + t('the answer says why', "pm.expect(pm.response.json().message).to.include('No OAuth authorization server')"), who=None)]
parties = [
    req('parties search: shape and cap', 'GET', A + '/parties/search?q=a', status(200) + b("pm.expect(b.results).to.be.an('array');", "pm.expect(b.total).to.eql(b.results.length);", "pm.expect(b.cap).to.eql(50);"), who=US),
    req('parties search: anonymous -> 401', 'GET', A + '/parties/search?q=a', status(401) + NOLEAK('"results"'), who=None)]
deleg = [
    req('delegations: three lists for the caller', 'GET', A + '/delegations', status(200) + b(
        "['awaitingMyAnswer', 'overMe', 'heldByMe'].forEach(k => pm.expect(b[k], k).to.be.an('array'));", "pm.expect(Object.keys(b).sort()).to.eql(['awaitingMyAnswer', 'heldByMe', 'overMe']);"), who=US),
    req('delegations: anonymous -> 401', 'GET', A + '/delegations', status(401) + NOLEAK('awaitingMyAnswer'), who=None)]
avg = [
    req('avg purposes: count equals results', 'GET', A + '/avg/purposes', status(200) + b("pm.expect(b.results).to.be.an('array');", "pm.expect(b.count).to.eql(b.results.length);"), who=US),
    req('avg purposes: anonymous -> 401', 'GET', A + '/avg/purposes', status(401) + NOLEAK('"results"'), who=None)]
gh = [
    req('github repositories: admin gets a list', 'GET', A + '/configurations/github/repositories', status(200) + b("pm.expect(b.repositories).to.be.an('array');"), who=AD),
    req('github repositories: non-admin -> 403', 'GET', A + '/configurations/github/repositories', status(403) + t('the refusal says why', "pm.expect(pm.response.json().error).to.include('Admin')") + NOLEAK('"repositories"'), who=US),
    req('github repositories: anonymous -> 401', 'GET', A + '/configurations/github/repositories', status(401) + NOLEAK('"repositories"'), who=None)]
nf = lambda s: t('the problem names the missing thing', "pm.expect(pm.response.json().error).to.eql(%s);" % json.dumps(s))
unknown = [
    req('contexts of an unknown register -> 404', 'GET', A + '/contexts/no-such-register', status(404) + nf('Register not found'), who=US),
    req('contexts of an unknown register and schema -> 404', 'GET', A + '/contexts/no-such-register/no-such-schema', status(404) + nf('Register not found'), who=US),
    req('object actions of an unknown schema -> 404', 'GET', A + '/object-actions/no-such-register/no-such-schema', status(404) + nf('No such schema'), who=US),
    req('object actions: anonymous -> 401', 'GET', A + '/object-actions/no-such-register/no-such-schema', status(401), who=None)]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{sf_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-user-surface-depth-2026-12-14', 'name': 'OpenRegister per-user surface depth',
        'description': 'Shape, audience and refusals on small per-user routes (MCP protected-resource, parties search, delegations, AVG purposes, GitHub repositories) and the 404 answers of contexts and object-actions on unknown ids. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('sf_user', ''), ('sf_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - MCP', mcp), F('02 - Parties', parties), F('03 - Delegations', deleg), F('04 - AVG purposes', avg), F('05 - GitHub repositories', gh), F('06 - Unknown ids', unknown), F('07 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-user-surface-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
