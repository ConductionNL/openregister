#!/usr/bin/env python3
"""Generates portaliq's tests/integration/portaliq-api-guardian.postman_collection.json.
Reuses the setup, organisation, dev-login and cleanup items of portaliq-api-journeys-preview
(read from the app checkout given as argv[1]) and adds the guardian news, events, activities
and messages routes called with real portal sessions."""
import json, copy, sys
app = sys.argv[1]
src = json.load(open(app + '/tests/integration/portaliq-api-journeys-preview.postman_collection.json'))
setup = src['item'][0]
seed = src['item'][1]['item']
clean = src['item'][4]['item']
teardown = src['item'][5]
BASE = '{{base_url}}/index.php/apps/portaliq'

def tests(lines):
    return {'listen': 'test', 'script': {'type': 'text/javascript', 'exec': lines}}

def req(name, method, path, token=None, body=None, tail=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
    if token:
        h.append({'key': 'Authorization', 'value': 'Bearer ' + token})
    r = {'method': method, 'header': h,
         'url': {'raw': BASE + path, 'host': ['{{base_url}}'], 'path': ['index.php', 'apps', 'portaliq'] + [p for p in path.split('/') if p]},
         'auth': {'type': 'noauth'}}
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r,
            'event': [tests(tail)]}

def status(code):
    return ['pm.test("answers %d", function () {' % code, '    pm.response.to.have.status(%d);' % code, '});']

def err(code, text):
    return status(code) + ['pm.test("the error is %s", function () {' % text,
            '    if (pm.response.code !== %d) { return; }' % code,
            "    pm.expect(pm.response.json().error).to.eql('%s');" % text, '});']

def unauth():
    return status(401) + ['pm.test("nothing is returned", function () {',
            '    pm.expect(pm.response.text()).to.not.include("subjectRef");',
            "    pm.expect(pm.response.json().authenticated).to.eql(false);", '});']

A = '{{jr_token_a}}'
FORGED = '{{missing_id}}'
routes = [  # name, method, path, body, empty-list feed?
    ('event feed', 'GET', '/api/events/feed', None),
    ('news feed', 'GET', '/api/news/feed', None),
    ('newsletter archive', 'GET', '/api/newsletters/archive', None),
    ('activity feed', 'GET', '/api/activities/feed', None),
    ('message threads', 'GET', '/api/messages/threads', None),
    ('message contacts', 'GET', '/api/messages/contacts', None),
]
feeds = []
for n, m, p, b in routes:
    feeds.append(req(n + ' with a forged bearer -> 401', m, p, FORGED, b, unauth()))
    if p.endswith('contacts'):
        t = status(200) + ['pm.test("a resident with no records has no contacts", function () {',
            '    const b = pm.response.json();',
            '    pm.expect(b.contacts).to.be.an("array").that.is.empty;',
            '    pm.expect(b.composeLabel).to.be.a("string");',
            '    pm.expect(b.composeHint).to.be.a("string");', '});']
    else:
        t = status(200) + ['pm.test("a resident outside every audience sees an empty list", function () {',
            '    pm.expect(pm.response.json()).to.be.an("array").that.is.empty;', '});']
    feeds.append(req(n + ' as resident A', m, p, A, b, t))

writes = []
def w(name, method, path, body, code, text):
    writes.append(req(name + ' as a forged bearer -> 401', method, path, FORGED, body, unauth()))
    writes.append(req(name + ' as resident A -> %d' % code, method, path, A, body, err(code, text)))
w('RSVP to an unknown event', 'POST', '/api/events/{{missing_id}}/rsvp', {'childRef': 'child-1', 'response': 'yes'}, 404, 'not_found')
w('sign up for a role of an unknown event', 'POST', '/api/events/{{missing_id}}/signup', {'roleId': 'role-1'}, 404, 'not_found')
w('mark an unknown news item read', 'POST', '/api/news/{{missing_id}}/read', None, 404, 'not_found')
w('sign up for an unknown activity', 'POST', '/api/activities/{{missing_id}}/signup', {'childRef': 'child-1'}, 404, 'not_found')
w('withdraw from an unknown activity', 'POST', '/api/activities/{{missing_id}}/withdraw', {'childRef': 'child-1'}, 404, 'not_found')
w('read the messages of an unknown thread', 'GET', '/api/messages/threads/{{missing_id}}/messages', None, 404, 'not_found')
w('post to an unknown thread', 'POST', '/api/messages/threads/{{missing_id}}/messages', {'body': 'hello'}, 404, 'not_found')
w('mark an unknown thread read', 'POST', '/api/messages/threads/{{missing_id}}/read', None, 404, 'not_found')
w('open a thread with no recipient', 'POST', '/api/messages/threads', {}, 403, 'forbidden')

out_cleanup = [i for i in clean if i['name'] in ('sign resident A out', "A's signed-out bearer opens nothing -> 401")]
# the signed-out check in the journeys collection hits a journey route; use the event feed instead
out_cleanup = [i for i in clean if i['name'] == 'sign resident A out']
out_cleanup.append(req("A's signed-out bearer opens no feed -> 401", 'GET', '/api/events/feed', A, None, unauth()))
out_cleanup += [i for i in clean if i['name'] == 'put dev login back']

# in the seed folder keep: remember dev login, switch on, org lookup, org create, session A
keep = [seed[0], seed[1], seed[2], seed[3]]
sess = [i for i in seed if i['name'] == 'a portal session for resident A']
setup_folder = {'name': '10 seeded: an organisation and a resident session', 'item': keep + sess}

c = {'info': {'name': 'portaliq-api-guardian',
              'description': 'The guardian-facing portal routes (news, events, activities and direct messages, all PortalProtected) called with a real resident session from dev-login, which the run switches on and puts back: forged-bearer refusals, the empty feeds of a resident outside every audience, the not-found answers for unknown ids and the refusal of a thread with no recipient, then the signed-out bearer opens nothing. Generated by cov/tools/newman-flows/gen_pq_guardian.py on the sig-pipeline/state branch of openregister.',
              'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
     'item': [setup, setup_folder,
              {'name': '20 guardian reads', 'item': feeds},
              {'name': '30 guardian writes', 'item': writes},
              {'name': '90 cleanup', 'item': out_cleanup},
              teardown],
     'variable': src['variable']}
json.dump(c, open(app + '/tests/integration/portaliq-api-guardian.postman_collection.json', 'w'), indent='\t')
print('ok', sum(len(f.get('item', [f])) for f in c['item']))
