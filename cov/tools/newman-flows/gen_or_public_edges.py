"""openregister-api-public-edges-depth (ag-1, 15 Dec 2026): once-hit routes at the public edge and the owner-only admin actions.
BEFORE: public links download/journey (GET+POST), public surveys (GET+POST), shared/{token}, oauth2 client-metadata,
delegations revoke, gdpr case bundle, machine-credentials delete, operations reindex and journeys runs/resume had one request each.
Anonymous: unknown public link/survey/share anchors answer 404 without a session; client-metadata is public JSON for the
OAuth client; owner routes answer 401. Non-admin: reindex and machine-credential delete 403 'Logged in account must be an admin';
delegation revoke and gdpr bundle of an unknown id 404 (no existence leak). Admin: reindex needs exactly one selection (400),
machine credential unknown 404, resume of an unknown run 404 with an empty findings list.
Creates one non-admin user and removes it.
usage: python3 gen_or_public_edges.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{pe_user}}', '{{pe_pass}}')
A = '/index.php/apps/openregister'


def msg(key, text):
    return t('says why', "const b = pm.response.json();", "pm.expect(b.%s).to.eql(%s);" % (key, json.dumps(text)), "pm.expect(b.status).to.eql(pm.response.code);")


PUBLIC = [
    ('public link download', 'GET', '/api/public/links/nope/download', None, 'message', 'Not Found'),
    ('public link journey read', 'GET', '/api/public/links/nope/journey', None, 'message', 'Not Found'),
    ('public link journey submit', 'POST', '/api/public/links/nope/journey', {}, 'message', 'Not Found'),
    ('public survey read', 'GET', '/api/public/surveys/nope', None, 'error', 'Not found'),
    ('public survey answer', 'POST', '/api/public/surveys/nope', {}, 'error', 'Not found'),
    ('shared token', 'GET', '/api/shared/nope', None, 'message', 'No such share'),
]
OWNER = [
    ('delegation revoke', 'POST', '/api/delegations/nope/revoke', {}),
    ('gdpr case bundle', 'POST', '/api/gdpr/cases/nope/bundle', {}),
    ('machine credential delete', 'DELETE', '/api/admin/machine-credentials/nope', None),
    ('operations reindex', 'POST', '/api/operations/reindex', {}),
]
KEYS = ("pm.collectionVariables.set('pe_user', 'pubedge' + Date.now());\n"
        "pm.collectionVariables.set('pe_pass', 'Pe-' + Date.now() + '-Xy9!');")
setup = [
    req('setup: random names', 'GET', A + '/api/health', status(200), who=AD, pre=KEYS),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{pe_user}}', 'password': '{{pe_pass}}'}),
]
anon = [req('%s: unknown anchor, no session -> 404' % n, m, A + p, status(404) + msg(k, v), who=None, body=b) for n, m, p, b, k, v in PUBLIC]
anon.append(req('oauth2 client metadata: public JSON describing the client', 'GET', A + '/oauth2/client-metadata.json', status(200) + t('client metadata',
    "const b = pm.response.json();", "pm.expect(pm.response.headers.get('Content-Type')).to.include('application/json');",
    "pm.expect(b.client_id).to.include('/oauth2/client-metadata.json');", "pm.expect(b.redirect_uris).to.be.an('array').with.lengthOf(1);",
    "pm.expect(b.redirect_uris[0]).to.include('/oauth2/callback');", "pm.expect(b.grant_types).to.eql(['authorization_code', 'refresh_token']);",
    "pm.expect(b.response_types).to.eql(['code']);", "pm.expect(b.token_endpoint_auth_method).to.eql('none');", "pm.expect(b.dpop_bound_access_tokens).to.eql(true);"), who=None))
anon += [req('%s: anonymous -> 401' % n, m, A + p, status(401) + msg('message', 'Current user is not logged in'), who=None, body=b) for n, m, p, b in OWNER]
anon.append(req('journey run resume of an unknown run: no existence leak, still 404', 'GET', A + '/api/journeys/nope/runs/resume', status(404) + msg('message', 'This run does not exist.'), who=None))
user = [req('%s: non-admin -> 403' % n, m, A + p, status(403) + msg('message', 'Logged in account must be an admin'), who=US, body=b)
        for n, m, p, b in OWNER if p.startswith('/api/admin') or p.endswith('/reindex')]
user += [
    req('delegation revoke: unknown delegation -> 404 for a non-admin', 'POST', A + '/api/delegations/nope/revoke', status(404) + msg('error', 'No such delegation.'), who=US, body={}),
    req('gdpr bundle: unknown or foreign case -> 404, no existence leak', 'POST', A + '/api/gdpr/cases/nope/bundle', status(404) + msg('error', 'Not found or not authorised.'), who=US, body={}),
    req('journey run resume: unknown run -> 404 with no findings', 'GET', A + '/api/journeys/nope/runs/resume', status(404) + t('empty findings',
        "const b = pm.response.json();", "pm.expect(b.message).to.eql('This run does not exist.');", "pm.expect(b.findings).to.eql([]);"), who=US),
]
admin = [
    req('reindex: no selection -> 400 naming the rule', 'POST', A + '/api/operations/reindex', status(400) + t('refused', "const b = pm.response.json();",
        "pm.expect(b.error).to.eql('refused');", "pm.expect(b.message).to.include('Send exactly one selection');"), who=AD, body={}),
    req('reindex: register and ids together -> 400 (exactly one selection)', 'POST', A + '/api/operations/reindex', status(400) + t('refused', "const b = pm.response.json();",
        "pm.expect(b.error).to.eql('refused');", "pm.expect(b.message).to.include('exactly one selection');"), who=AD, body={'register': 'x', 'schema': 'y', 'ids': ['a']}),
    req('machine credential: unknown service account -> 404', 'DELETE', A + '/api/admin/machine-credentials/nope', status(404) + msg('error', 'No service account with this id'), who=AD),
    req('delegation revoke: unknown -> 404', 'POST', A + '/api/delegations/nope/revoke', status(404) + msg('error', 'No such delegation.'), who=AD, body={}),
    req('gdpr bundle: unknown case -> 404', 'POST', A + '/api/gdpr/cases/nope/bundle', status(404) + msg('error', 'Not found or not authorised.'), who=AD, body={}),
    req('journey run resume: unknown run -> 404 with no findings', 'GET', A + '/api/journeys/nope/runs/resume', status(404) + t('empty findings',
        "const b = pm.response.json();", "pm.expect(b.message).to.eql('This run does not exist.');", "pm.expect(b.findings).to.eql([]);"), who=AD),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{pe_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-public-edges-depth-2026-12-15', 'name': 'OpenRegister public edge depth',
        'description': 'Public link/survey/share anchors, OAuth client metadata, owner-only actions (reindex, machine credentials, delegations, GDPR bundle) and journey run resume: anonymous, non-admin and admin refusals with their messages. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('pe_user', ''), ('pe_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Non-admin', user), F('03 - Admin', admin), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-public-edges-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
