"""keepiq: Passwork sync admin + owner routes (folder '72 passwork sync owners and refusals') in keepiq-api-flows.
The cutover STOP route is left out on purpose: a stop cannot be undone through the API, so a CI run would break every later
Passwork request. The owner list is put back to [] at the end.
usage: gen_kq_passwork.py <keepiq checkout> [dir of flowlib.py]"""
import json, sys, os
repo = sys.argv[1]
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status, USER
A = '/index.php/apps/keepiq/api'
AD = A + '/admin/passwork-sync'
P = A + '/v1/passwork-sync'
ADMINONLY = status(403) + t('says it needs an admin', "pm.expect(pm.response.json().message).to.include('must be an admin');")
ANON = status(401) + t('says nobody is signed in', "pm.expect(pm.response.json().message).to.include('not logged in');")
def refusal(code, field, text):
    return status(code) + t('the refusal names the field (%s) and says why' % field, "const b = pm.response.json();",
        "pm.expect(b.code).to.eql(%s);" % json.dumps(field), "pm.expect(b.message).to.include(%s);" % json.dumps(text))
def state(*lines):
    return status(200) + t('the sync state', "const s = pm.response.json();", "pm.expect(s.stopped).to.eql(false);", *lines)
OWNER = "pm.expect(s.owners).to.eql([pm.collectionVariables.get('user_name')]);"
items = [
 req('GET admin/passwork-sync starts without owners and not stopped', 'GET', AD, state("pm.expect(s.owners).to.eql([]);", "pm.expect(s.stoppedAt).to.eql(null);", "pm.expect(s.stoppedBy).to.eql(null);")),
 req('GET admin/passwork-sync as a non-admin is refused', 'GET', AD, ADMINONLY, who=USER),
 req('GET admin/passwork-sync anonymous is refused', 'GET', AD, ANON, who=None),
 req('PUT admin/passwork-sync with an unknown user is 400', 'PUT', AD, status(400) + t('names the user and the check', "const b = pm.response.json();",
     "pm.expect(b.check).to.eql('owners');", "pm.expect(b.message).to.eql('Unknown user: newman-nobody-here');"), body={'owners': ['newman-nobody-here']}),
 req('PUT admin/passwork-sync with a blank owner is 400', 'PUT', AD, status(400) + t('says an owner is a user id', "pm.expect(pm.response.json().check).to.eql('owners');"), body={'owners': ['  ']}),
 req('PUT admin/passwork-sync as a non-admin is refused', 'PUT', AD, ADMINONLY, who=USER, body={'owners': ['{{user_name}}']}),
 req('GET v1/passwork-sync/vaults before the user is an owner is refused', 'GET', P + '/vaults', status(403) + t('only owners', "pm.expect(pm.response.json().message).to.eql('Only a Passwork sync owner may do this');"), who=USER),
 req('PUT admin/passwork-sync names the non-admin as owner', 'PUT', AD, state(OWNER), body={'owners': ['{{user_name}}', ' {{user_name}}']}),
 req('GET admin/passwork-sync reads the owner back, once', 'GET', AD, state(OWNER)),
 req('GET v1/passwork-sync/vaults answers an empty list for an owner (no Passwork in CI)', 'GET', P + '/vaults', status(200) + t('an empty results list', "pm.expect(pm.response.json()).to.eql({results: []});"), who=USER),
 req('GET v1/passwork-sync/vaults for the admin who is no owner is refused', 'GET', P + '/vaults', status(403)),
 req('GET v1/passwork-sync/vaults anonymous is refused', 'GET', P + '/vaults', status(401), who=None),
 req('PUT v1/passwork-sync/vaults/{id} without a team folder is 400', 'PUT', P + '/vaults/abc', refusal(400, 'teamFolderId', 'must be a non-empty id'), who=USER, body={}),
 req('PUT v1/passwork-sync/vaults/{id} with a made-up team folder is 404', 'PUT', P + '/vaults/abc', refusal(404, 'teamFolderId', 'Team folder not found'), who=USER, body={'teamFolderId': 'tf-newman'}),
 req('PUT v1/passwork-sync/vaults/{id} as a non-owner is refused', 'PUT', P + '/vaults/abc', status(403), body={'teamFolderId': 'tf-newman'}),
 req('GET v1/passwork-sync/vault-maps/{id}/items of a made-up map is 404', 'GET', P + '/vault-maps/abc/items', refusal(404, 'vaultMapId', 'Vault map not found'), who=USER),
 req('GET v1/passwork-sync/vault-maps/{id}/items as a non-owner is refused', 'GET', P + '/vault-maps/abc/items', status(403)),
 req('PUT v1/passwork-sync/items/{id} without a vault map is 400', 'PUT', P + '/items/abc', refusal(400, 'vaultMapId', 'must be a non-empty id'), who=USER, body={}),
 req('PUT v1/passwork-sync/items/{id} without a secret is 400', 'PUT', P + '/items/abc', refusal(400, 'secretId', 'must be a non-empty id'), who=USER, body={'vaultMapId': 'nope'}),
 req('POST v1/passwork-sync/call refuses a write method (reads only)', 'POST', P + '/call', refusal(400, 'refused-path', 'reads only; refused: POST /api/v1/x'), who=USER, body={'method': 'POST', 'path': '/api/v1/x'}),
 req('POST v1/passwork-sync/call refuses a path outside the read list', 'POST', P + '/call', refusal(400, 'refused-path', 'reads only; refused: GET /api/v1/x'), who=USER, body={'method': 'GET', 'path': '/api/v1/x'}),
 req('POST v1/passwork-sync/call as a non-owner is refused', 'POST', P + '/call', status(403) + t('says only owners', "pm.expect(pm.response.json().message).to.eql('Only a Passwork sync owner may call Passwork');"), body={'method': 'GET', 'path': '/api/v1/x'}),
 req('POST v1/passwork-sync/call anonymous is refused', 'POST', P + '/call', status(401), who=None, body={'method': 'GET', 'path': '/api/v1/x'}),
 req('PUT admin/passwork-sync empties the owners again', 'PUT', AD, state("pm.expect(s.owners).to.eql([]);"), body={'owners': []}),
]
f = os.path.join(repo, 'tests/integration/keepiq-api-flows.postman_collection.json')
d = json.load(open(f))
d['item'] = [i for i in d['item'] if not i['name'].startswith('72 ')]
pos = [i['name'] for i in d['item']].index('99 teardown')
d['item'].insert(pos, {'name': '72 passwork sync owners and refusals', 'item': items})
json.dump(d, open(f, 'w'), indent='\t', ensure_ascii=False); open(f, 'a').write('\n')
