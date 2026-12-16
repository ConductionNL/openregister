"""keepiq: link-share follow-up routes, setup config/action and the portal handover routes, refusal and not-found paths
(folder '73 link-share, setup and portal refusals') in keepiq-api-flows. Nothing is written: every id is made up.
usage: gen_kq_misc_refusals.py <keepiq checkout> [dir of flowlib.py]"""
import json, sys, os
repo = sys.argv[1]
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status, USER
A = '/index.php/apps/keepiq/api'
V = A + '/v1'
ADMINONLY = status(403) + t('says it needs an admin', "pm.expect(pm.response.json().message).to.include('must be an admin');")
ANON = status(401) + t('says nobody is signed in', "pm.expect(pm.response.json().message).to.include('not logged in');")
def nf(text):
    return status(404) + t('the message says what is missing', "pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(text))
items = [
 req('GET secrets/{id}/link-shares/status of a made-up secret is 404', 'GET', V + '/secrets/{{missing_id}}/link-shares/status', nf('Secret not found'), who=USER),
 req('GET secrets/{id}/link-shares/status anonymous is refused', 'GET', V + '/secrets/{{missing_id}}/link-shares/status', status(401), who=None),
]
for act in ('resend', 'remind', 'passphrase-read-out'):
    items.append(req('POST link-shares/{id}/%s of a made-up share is 404' % act, 'POST', V + '/link-shares/{{missing_id}}/' + act, nf('Link share not found'), who=USER, body={}))
    items.append(req('POST link-shares/{id}/%s anonymous is refused' % act, 'POST', V + '/link-shares/{{missing_id}}/' + act, status(401), who=None, body={}))
items += [
 req('GET public/link-shares/{token}/about of a made-up token is 404 and says nothing more', 'GET', V + '/public/link-shares/abcdefghijklmnopqrstuvwxyzabcdef/about', status(404) + t(
     'one message for unknown and expired links', "pm.expect(pm.response.json()).to.eql({message: 'Link not found or expired'});"), who=None),
 req('POST setup/config as the admin stores nothing for an empty body', 'POST', A + '/setup/config', status(200) + t(
     'success with an empty config', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.config).to.be.an('array');"), body={}),
 req('POST setup/config as a non-admin is refused', 'POST', A + '/setup/config', ADMINONLY, who=USER, body={}),
 req('POST setup/config anonymous is refused', 'POST', A + '/setup/config', ANON, who=None, body={}),
 req('POST setup/action/{id} with an unknown action is 404', 'POST', A + '/setup/action/nope', status(404) + t(
     'names the action', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);", "pm.expect(b.message).to.eql('Unknown setup action: nope');"), body={}),
 req('POST setup/action/{id} as a non-admin is refused', 'POST', A + '/setup/action/nope', ADMINONLY, who=USER, body={}),
 req('POST setup/action/{id} anonymous is refused', 'POST', A + '/setup/action/nope', ANON, who=None, body={}),
]
# The portal routes are per-IP AnonRateLimit-ed: after a few anonymous calls in a window the answer is 429. Either way the
# call is refused and the body says nothing about what exists; the 404 body is pinned when it comes.
PORTAL = t('refused: not found, or rate limited, never data', "const b = pm.response.json();",
    "pm.expect(pm.response.code).to.be.oneOf([404, 429]);",
    "pm.expect(b).to.eql(pm.response.code === 404 ? {message: 'Not found'} : {message: 'Too many requests'});")
for r in ('handovers', 'handovers/reveal', 'handovers/log', 'handovers/confirm', 'rotation-requests'):
    items.append(req('POST portal/%s without a portal session is refused' % r, 'POST', A + '/portal/' + r, PORTAL, who=None, body={}))
f = os.path.join(repo, 'tests/integration/keepiq-api-flows.postman_collection.json')
d = json.load(open(f))
d['item'] = [i for i in d['item'] if not i['name'].startswith('73 ')]
pos = [i['name'] for i in d['item']].index('99 teardown')
d['item'].insert(pos, {'name': '73 link-share, setup and portal refusals', 'item': items})
json.dump(d, open(f, 'w'), indent='\t', ensure_ascii=False); open(f, 'a').write('\n')
