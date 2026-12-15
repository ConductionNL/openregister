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


# ---- 40 seeded: a guardian audience. A fixture row names A's school, group and child; then the
# news items and events the school publishes reach A (and the ones for another school do not).
OR = '{{base_url}}/index.php/apps/openregister/api/objects'
def admin(name, method, url, body=None, tail=None, absolute=False):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
    full = url if absolute else BASE + url
    path = [p for p in full.replace('{{base_url}}/', '').split('/') if p]
    r = {'method': method, 'header': h,
         'url': {'raw': full, 'host': ['{{base_url}}'], 'path': path},
         'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{admin_user}}', 'type': 'string'},
                                              {'key': 'password', 'value': '{{admin_token}}', 'type': 'string'}]}}
    if body is not None:
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r, 'event': [tests(tail or [])]}

def saved(var, expr):
    return 'pm.collectionVariables.set("%s", %s);' % (var, expr)

SCHOOL, OTHER, CHILD = 'newman-guard-school', 'newman-guard-other-school', 'newman-guard-child'
FIXTURE = OR + '/portaliq/guardianAudienceFixture'
NOT_IN = lambda var, what: ['pm.test("%s", function () {' % what,
    '    const ids = pm.response.json().map(x => x.id);',
    '    pm.expect(ids).to.not.include(pm.collectionVariables.get("%s"));' % var, '});']
IN = lambda var, what: ['pm.test("%s", function () {' % what,
    '    const ids = pm.response.json().map(x => x.id);',
    '    pm.expect(ids).to.include(pm.collectionVariables.get("%s"));' % var, '});']

seeded = [
    admin('a fixture row gives resident A a school, a group and a child', 'POST', FIXTURE,
          {'guardianRef': 'newman-jr-a-{{jr_run}}', 'schoolRef': SCHOOL, 'groupRefs': ['newman-guard-group'], 'childRefs': [CHILD]},
          status(201) + ['pm.test("the row names A and the child", function () {', '    const r = pm.response.json();',
           '    pm.expect(r.guardianRef).to.eql("newman-jr-a-" + pm.collectionVariables.get("jr_run"));',
           '    pm.expect(r.childRefs).to.eql(["%s"]);' % CHILD,
           '    ' + saved('gd_fixture', 'r.id'), '});'], True),
    admin('a news item for A\'s school -> draft', 'POST', '/api/news',
          {'title': 'Newman schoolnieuws {{jr_run}}', 'body': 'Voor de ouders', 'target': {'schoolRef': SCHOOL}},
          ['pm.test("answers 201 or 200", function () { pm.expect(pm.response.code).to.be.oneOf([200, 201]); });',
           'pm.test("a draft", function () {', '    const n = pm.response.json();', '    pm.expect(n.status).to.eql("draft");',
           '    ' + saved('gd_news', 'n.id'), '});']),
    admin('a news item for another school -> draft', 'POST', '/api/news',
          {'title': 'Newman andere school {{jr_run}}', 'body': 'Niet voor A', 'target': {'schoolRef': OTHER}},
          ['pm.test("answers 201 or 200", function () { pm.expect(pm.response.code).to.be.oneOf([200, 201]); });',
           'pm.test("a draft", function () {', '    const n = pm.response.json();', '    pm.expect(n.status).to.eql("draft");',
           '    ' + saved('gd_news_other', 'n.id'), '});']),
    req('the news feed of A holds no draft', 'GET', '/api/news/feed', A, None,
        status(200) + NOT_IN('gd_news', 'the unpublished item is not in the feed')),
    admin('publish A\'s school news', 'PUT', '/api/news/{{gd_news}}/publish', None, status(200)),
    admin('publish the other school\'s news', 'PUT', '/api/news/{{gd_news_other}}/publish', None, status(200)),
    req('the news feed of A holds its own school\'s item, unread', 'GET', '/api/news/feed', A, None,
        status(200) + IN('gd_news', 'the school\'s item is in the feed') + NOT_IN('gd_news_other', 'the other school\'s item is not') + [
        'pm.test("unread, with the published fields", function () {',
        '    const n = pm.response.json().find(x => x.id === pm.collectionVariables.get("gd_news"));',
        '    pm.expect(n.status).to.eql("published");',
        '    pm.expect(n.title).to.include("Newman schoolnieuws");',
        '    pm.expect(n.readReceipts).to.be.an("array").that.is.empty;', '});']),
    req('mark an item of another school read -> 404', 'POST', '/api/news/{{gd_news_other}}/read', A, None, err(404, 'not_found')),
    req('mark A\'s item read -> 204', 'POST', '/api/news/{{gd_news}}/read', A, None, status(204)),
    req('mark it read again -> 204, still one receipt', 'POST', '/api/news/{{gd_news}}/read', A, None, status(204)),
    req('the feed carries one receipt for A', 'GET', '/api/news/feed', A, None,
        status(200) + ['pm.test("one receipt, naming A", function () {',
        '    const n = pm.response.json().find(x => x.id === pm.collectionVariables.get("gd_news"));',
        '    pm.expect(n.readReceipts).to.have.lengthOf(1);',
        '    pm.expect(n.readReceipts[0].subjectRef).to.eql("newman-jr-a-" + pm.collectionVariables.get("jr_run"));', '});']),
    admin('an event with RSVP for A\'s school -> draft', 'POST', '/api/events',
          {'title': 'Newman ouderavond {{jr_run}}', 'start': '2027-01-15T19:00:00+00:00', 'target': {'schoolRef': SCHOOL}, 'rsvpEnabled': True},
          ['pm.test("answers 201 or 200", function () { pm.expect(pm.response.code).to.be.oneOf([200, 201]); });',
           'pm.test("a draft", function () {', '    const e = pm.response.json();', '    pm.expect(e.status).to.eql("draft");',
           '    ' + saved('gd_event', 'e.id'), '});']),
    req('the event feed of A holds no draft', 'GET', '/api/events/feed', A, None,
        status(200) + NOT_IN('gd_event', 'the unpublished event is not in the feed')),
    admin('publish the event', 'PUT', '/api/events/{{gd_event}}/publish', None, status(200)),
    req('the event feed of A holds the event, no answer yet', 'GET', '/api/events/feed', A, None,
        status(200) + IN('gd_event', 'the event is in the feed') + ['pm.test("no answer recorded yet", function () {',
        '    const e = pm.response.json().find(x => x.id === pm.collectionVariables.get("gd_event"));',
        '    pm.expect(e.rsvpEnabled).to.eql(true);',
        '    pm.expect(e.myRsvp || null).to.eql(null);', '});']),
    req('RSVP yes for A\'s own child -> 204', 'POST', '/api/events/{{gd_event}}/rsvp', A, {'childRef': CHILD, 'response': 'yes'}, status(204)),
    req('the feed shows the answer yes', 'GET', '/api/events/feed', A, None,
        status(200) + ['pm.test("myRsvp is yes", function () {',
        '    const e = pm.response.json().find(x => x.id === pm.collectionVariables.get("gd_event"));',
        '    pm.expect(e.myRsvp).to.eql("yes");', '});']),
    req('RSVP no for the same child changes the answer -> 204', 'POST', '/api/events/{{gd_event}}/rsvp', A, {'childRef': CHILD, 'response': 'no'}, status(204)),
    admin('still one stored RSVP, now no', 'GET', OR + '/portaliq/eventRsvp?guardianRef=newman-jr-a-{{jr_run}}&eventRef={{gd_event}}', None,
          status(200) + ['pm.test("one row, answer no, for the child", function () {',
          '    const b = pm.response.json();', '    pm.expect(b.results).to.have.lengthOf(1);',
          '    pm.expect(b.results[0].response).to.eql("no");',
          '    pm.expect(b.results[0].childRef).to.eql("%s");' % CHILD, '});'], True),
    req('RSVP for a child that is not A\'s -> 404', 'POST', '/api/events/{{gd_event}}/rsvp', A, {'childRef': 'newman-not-my-child', 'response': 'yes'}, err(404, 'not_found')),
    req('RSVP with an answer that is not yes or no -> 404', 'POST', '/api/events/{{gd_event}}/rsvp', A, {'childRef': CHILD, 'response': 'perhaps'}, err(404, 'not_found')),
]
cleanup_seed = [
    admin('cleanup: delete the RSVP rows', 'GET', OR + '/portaliq/eventRsvp?guardianRef=newman-jr-a-{{jr_run}}', None,
          status(200) + ['pm.test("remember the rows", function () {',
          '    ' + saved('gd_rsvps', 'pm.response.json().results.map(r => r.id).join(",")'), '});'], True),
    admin('cleanup: delete the event', 'DELETE', OR + '/portaliq/schoolEvent/{{gd_event}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    admin('cleanup: delete A\'s news item', 'DELETE', OR + '/portaliq/newsItem/{{gd_news}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    admin('cleanup: delete the other school\'s news item', 'DELETE', OR + '/portaliq/newsItem/{{gd_news_other}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    admin('cleanup: delete the fixture row', 'DELETE', FIXTURE + '/{{gd_fixture}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    req('the feeds of A are empty again -> news', 'GET', '/api/news/feed', A, None,
        status(200) + ['pm.test("no audience, no items", function () { pm.expect(pm.response.json()).to.be.an("array").that.is.empty; });']),
]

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
              {'name': '40 seeded: a guardian audience', 'item': seeded},
              {'name': '80 cleanup of the seeded audience', 'item': cleanup_seed},
              {'name': '90 cleanup', 'item': out_cleanup},
              teardown],
     'variable': src['variable']}
json.dump(c, open(app + '/tests/integration/portaliq-api-guardian.postman_collection.json', 'w'), indent='\t')
print('ok', sum(len(f.get('item', [f])) for f in c['item']))
