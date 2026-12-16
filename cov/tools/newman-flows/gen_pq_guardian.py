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
# ---- 50 seeded: a message thread. A direct thread with a staff member and one message from
# them are stored over the admin API; A (a participant) reads, answers and marks it read, and
# a thread A is not part of stays closed to A.
ME = 'newman-jr-a-{{jr_run}}'
STAFF = 'newman-guard-staff-{{jr_run}}'
THREAD = OR + '/portaliq/messageThread'
MESSAGE = OR + '/portaliq/guardianMessage'
CREATED = ['pm.test("stored", function () { pm.expect(pm.response.code).to.be.oneOf([200, 201]); });']
threads = [
    admin('a direct thread between A and a staff member', 'POST', THREAD,
          {'kind': 'direct', 'participantRefs': [ME, STAFF], 'groupRef': None, 'createdBy': STAFF, 'createdAt': '2026-12-01T09:00:00+00:00'},
          CREATED + ['pm.test("remember the thread", function () { ' + saved('gd_thread', 'pm.response.json().id') + ' });'], True),
    admin('a thread between two other people', 'POST', THREAD,
          {'kind': 'direct', 'participantRefs': ['newman-guard-other-a-{{jr_run}}', STAFF], 'groupRef': None, 'createdBy': STAFF, 'createdAt': '2026-12-01T09:00:00+00:00'},
          CREATED + ['pm.test("remember the thread", function () { ' + saved('gd_thread_other', 'pm.response.json().id') + ' });'], True),
    admin('a first message from the staff member', 'POST', MESSAGE,
          {'threadRef': '{{gd_thread}}', 'senderRef': STAFF, 'body': 'Goedemiddag, de ouderavond is verplaatst.', 'sentAt': '2026-12-01T09:01:00+00:00', 'readBy': []},
          CREATED + ['pm.test("remember the message", function () { ' + saved('gd_message', 'pm.response.json().id') + ' });'], True),
    req('A lists its threads: its own thread is there, the other one is not', 'GET', '/api/messages/threads', A, None,
        status(200) + IN('gd_thread', 'the thread A takes part in is listed') + NOT_IN('gd_thread_other', 'a thread of two other people is not') + [
        'pm.test("the thread carries its kind, participants and a summary", function () {',
        '    const t = pm.response.json().find(x => x.id === pm.collectionVariables.get("gd_thread"));',
        '    pm.expect(t.kind).to.eql("direct");',
        '    pm.expect(t.participantRefs).to.include("newman-jr-a-" + pm.collectionVariables.get("jr_run"));',
        '    pm.expect(t).to.have.property("summary");', '});']),
    req('A reads the messages of its thread', 'GET', '/api/messages/threads/{{gd_thread}}/messages', A, None,
        status(200) + ['pm.test("one message, from the staff member, unread by A", function () {',
        '    const m = pm.response.json();', '    pm.expect(m).to.have.lengthOf(1);',
        '    pm.expect(m[0].body).to.include("ouderavond");',
        '    pm.expect(m[0].senderRef).to.eql("newman-guard-staff-" + pm.collectionVariables.get("jr_run"));',
        '    pm.expect(m[0].readBy).to.not.include("newman-jr-a-" + pm.collectionVariables.get("jr_run"));', '});']),
    req('A reads the messages of the other people\'s thread -> 404', 'GET', '/api/messages/threads/{{gd_thread_other}}/messages', A, None, err(404, 'not_found')),
    req('A posts to the other people\'s thread -> 404', 'POST', '/api/messages/threads/{{gd_thread_other}}/messages', A, {'body': 'mag dit?'}, err(404, 'not_found')),
    req('A marks the other people\'s thread read -> 404', 'POST', '/api/messages/threads/{{gd_thread_other}}/read', A, None, err(404, 'not_found')),
    req('A answers in its own thread -> 204', 'POST', '/api/messages/threads/{{gd_thread}}/messages', A, {'body': 'Dank, ik kom.'}, status(204)),
    req('the thread now holds both messages', 'GET', '/api/messages/threads/{{gd_thread}}/messages', A, None,
        status(200) + ['pm.test("two messages, A\'s answer last", function () {',
        '    const m = pm.response.json();', '    pm.expect(m).to.have.lengthOf(2);',
        '    const mine = m.find(x => x.body === "Dank, ik kom.");',
        '    pm.expect(mine.senderRef).to.eql("newman-jr-a-" + pm.collectionVariables.get("jr_run"));',
        '    ' + saved('gd_msg_a', 'mine.id'), '});']),
    req('A marks its thread read -> 204', 'POST', '/api/messages/threads/{{gd_thread}}/read', A, None, status(204)),
    req('every message of the thread is read by A', 'GET', '/api/messages/threads/{{gd_thread}}/messages', A, None,
        status(200) + ['pm.test("A is in readBy of every message", function () {',
        '    const me = "newman-jr-a-" + pm.collectionVariables.get("jr_run");',
        '    pm.response.json().forEach(function (m) { pm.expect(m.readBy).to.include(me); });', '});']),
    req('marking the thread read again -> 204, no double entry', 'POST', '/api/messages/threads/{{gd_thread}}/read', A, None, status(204)),
    req('readBy holds A once', 'GET', '/api/messages/threads/{{gd_thread}}/messages', A, None,
        status(200) + ['pm.test("A once per message", function () {',
        '    const me = "newman-jr-a-" + pm.collectionVariables.get("jr_run");',
        '    pm.response.json().forEach(function (m) { pm.expect(m.readBy.filter(r => r === me)).to.have.lengthOf(1); });', '});']),
]
seeded += threads

# ---- 60 seeded: activities. Offers of A's school in every state a guardian can meet: open with a
# consent statement, draft, closed, full, full with a waiting list, and one of another school.
OFFER = OR + '/portaliq/activityOffer'
SIGNUP = OR + '/portaliq/activitySignup'
STATEMENT = 'Ik geef toestemming voor deelname aan de schaakclub.'
def offer(name, var, school, status, capacity, waitlist=False, consent=False):
    body = {'title': 'Newman ' + name + ' {{jr_run}}', 'kind': 'club', 'target': {'schoolRef': school},
            'termStart': '2027-02-01', 'termEnd': '2027-06-30', 'capacity': capacity, 'waitlistEnabled': waitlist, 'status': status}
    if consent:
        body.update({'consentRequired': True, 'consentStatement': STATEMENT})
    return admin('an activity: ' + name, 'POST', OFFER, body,
                 CREATED + ['pm.test("remember the activity", function () { ' + saved(var, 'pm.response.json().id') + ' });'], True)
def fedtest(var, name, expected, extra=None):
    t = [('pm.test("%s", function () {' % name),
        '    const a = pm.response.json().find(x => x.id === pm.collectionVariables.get("%s"));' % var]
    t += ['    pm.expect(a !== undefined).to.eql(%s);' % ('true' if expected else 'false')]
    if extra:
        t += extra
    return t + ['});']
def fed(var, name, expected, extra=None):
    return status(200) + fedtest(var, name, expected, extra)
CH = 'newman-guard-child'
ACT = '/api/activities/'
activities = [
    offer('schaakclub open', 'gd_act', SCHOOL, 'open', 5, consent=True),
    offer('concept', 'gd_act_draft', SCHOOL, 'draft', 5),
    offer('gesloten', 'gd_act_closed', SCHOOL, 'closed', 5),
    offer('vol zonder wachtlijst', 'gd_act_full', SCHOOL, 'open', 1),
    offer('vol met wachtlijst', 'gd_act_wait', SCHOOL, 'open', 1, waitlist=True),
    admin('another child holds the one place of the full offer', 'POST', SIGNUP,
          {'activityRef': '{{gd_act_full}}', 'childRef': 'newman-other-child', 'guardianRef': 'newman-guard-other-g-{{jr_run}}', 'status': 'confirmed', 'signedUpAt': '2026-12-01T09:00:00+00:00', 'confirmedAt': '2026-12-01T09:00:00+00:00'},
          CREATED + ['pm.test("remember the row", function () { ' + saved('gd_sigx1', 'pm.response.json().id') + ' });'], True),
    admin('another child holds the one place of the waiting-list offer', 'POST', SIGNUP,
          {'activityRef': '{{gd_act_wait}}', 'childRef': 'newman-other-child', 'guardianRef': 'newman-guard-other-g-{{jr_run}}', 'status': 'confirmed', 'signedUpAt': '2026-12-01T09:00:00+00:00', 'confirmedAt': '2026-12-01T09:00:00+00:00'},
          CREATED + ['pm.test("remember the row", function () { ' + saved('gd_sigx2', 'pm.response.json().id') + ' });'], True),
    offer('andere school', 'gd_act_other', OTHER, 'open', 5),
    req('the activity feed holds the open, closed, full and waiting-list offers of A\'s school', 'GET', ACT + 'feed', A, None,
        fed('gd_act', 'the open offer is listed, with no sign-up yet', True,
            ['    pm.expect(a.title).to.include("schaakclub open");', '    pm.expect(a.mySignups || []).to.be.empty;'])
        + fedtest('gd_act_closed', 'the closed offer is still listed', True)
        + fedtest('gd_act_full', 'the full offer is listed', True)
        + fedtest('gd_act_wait', 'the waiting-list offer is listed', True)),
    req('the activity feed holds no draft and nothing of another school', 'GET', ACT + 'feed', A, None,
        fed('gd_act_draft', 'the draft offer is not listed', False) + fedtest('gd_act_other', 'the other school\'s offer is not listed', False)),
    req('sign up without the consent statement -> 422 consent_required', 'POST', ACT + '{{gd_act}}/signup', A, {'childRef': CH}, err(422, 'consent_required')),
    req('sign up with another statement -> 422 consent_required', 'POST', ACT + '{{gd_act}}/signup', A, {'childRef': CH, 'acceptedStatement': 'ja hoor'}, err(422, 'consent_required')),
    req('sign up a child that is not A\'s -> 404', 'POST', ACT + '{{gd_act}}/signup', A, {'childRef': 'newman-not-my-child', 'acceptedStatement': STATEMENT}, err(404, 'not_found')),
    req('sign up for the other school\'s offer -> 404', 'POST', ACT + '{{gd_act_other}}/signup', A, {'childRef': CH}, err(404, 'not_found')),
    req('sign up for a draft offer -> 404', 'POST', ACT + '{{gd_act_draft}}/signup', A, {'childRef': CH}, err(404, 'not_found')),
    req('sign up for a closed offer -> 422 signup_closed', 'POST', ACT + '{{gd_act_closed}}/signup', A, {'childRef': CH}, err(422, 'signup_closed')),
    req('sign up for a full offer without a waiting list -> 422 activity_full', 'POST', ACT + '{{gd_act_full}}/signup', A, {'childRef': CH}, err(422, 'activity_full')),
    req('sign up with the consent statement -> a confirmed place', 'POST', ACT + '{{gd_act}}/signup', A, {'childRef': CH, 'note': 'Newman', 'acceptedStatement': STATEMENT},
        status(200) + ['pm.test("confirmed", function () { pm.expect(pm.response.json().status).to.eql("confirmed"); });']),
    req('sign up the same child again -> 409 already_signed_up', 'POST', ACT + '{{gd_act}}/signup', A, {'childRef': CH, 'acceptedStatement': STATEMENT}, err(409, 'already_signed_up')),
    req('the feed shows the confirmed place with the consent', 'GET', ACT + 'feed', A, None,
        fed('gd_act', 'the offer lists A\'s sign-up', True,
            ['    pm.expect(a.mySignups).to.have.lengthOf(1);', '    pm.expect(a.mySignups[0].childRef).to.eql("newman-guard-child");',
             '    pm.expect(a.mySignups[0].status).to.eql("confirmed");'])),
    req('sign up for a full offer with a waiting list -> waitlisted at position 1', 'POST', ACT + '{{gd_act_wait}}/signup', A, {'childRef': CH},
        status(200) + ['pm.test("waitlisted, first in line", function () {', '    const b = pm.response.json();',
        '    pm.expect(b.status).to.eql("waitlisted");', '    pm.expect(b.position).to.eql(1);', '});']),
    req('the feed shows the waiting-list place', 'GET', ACT + 'feed', A, None,
        fed('gd_act_wait', 'the offer lists A\'s waiting-list entry', True,
            ['    pm.expect(a.mySignups).to.have.lengthOf(1);', '    pm.expect(a.mySignups[0].status).to.eql("waitlisted");', '    pm.expect(a.mySignups[0].position).to.eql(1);'])),
    req('withdraw a child that is not A\'s -> 404', 'POST', ACT + '{{gd_act}}/withdraw', A, {'childRef': 'newman-not-my-child'}, err(404, 'not_found')),
    req('withdraw from an offer with no sign-up -> 404', 'POST', ACT + '{{gd_act_full}}/withdraw', A, {'childRef': CH}, err(404, 'not_found')),
    req('withdraw A\'s child -> 204', 'POST', ACT + '{{gd_act}}/withdraw', A, {'childRef': CH}, status(204)),
    req('withdraw again -> 404', 'POST', ACT + '{{gd_act}}/withdraw', A, {'childRef': CH}, err(404, 'not_found')),
    req('the feed no longer lists a sign-up on the offer', 'GET', ACT + 'feed', A, None,
        fed('gd_act', 'no active sign-up left', True, ['    pm.expect(a.mySignups || []).to.be.empty;'])),
    req('A can sign the same child up again after withdrawing -> confirmed', 'POST', ACT + '{{gd_act}}/signup', A, {'childRef': CH, 'acceptedStatement': STATEMENT},
        status(200) + ['pm.test("confirmed", function () { pm.expect(pm.response.json().status).to.eql("confirmed"); });']),
    admin('the stored sign-ups: three rows of A, one withdrawn', 'GET', SIGNUP + '?guardianRef=newman-jr-a-{{jr_run}}', None,
          status(200) + ['pm.test("withdrawn, confirmed and waitlisted rows", function () {',
          '    const r = pm.response.json().results;', '    pm.expect(r).to.have.lengthOf(3);',
          '    pm.expect(r.map(x => x.status).sort()).to.eql(["confirmed", "waitlisted", "withdrawn"]);',
          '    pm.expect(r.find(x => x.status === "confirmed").consent.statement).to.eql("%s");' % STATEMENT,
          '    ' + saved('gd_sig1', 'r[0].id'), '    ' + saved('gd_sig2', 'r[1].id'), '    ' + saved('gd_sig3', 'r[2].id'), '});'], True),
]
seeded += activities
activity_cleanup = [admin('cleanup: delete sign-up row %s' % i, 'DELETE', SIGNUP + '/{{gd_sig%s}}' % i, None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True) for i in (1, 2, 3, 'x1', 'x2')]
for v in ('gd_act', 'gd_act_draft', 'gd_act_closed', 'gd_act_full', 'gd_act_wait', 'gd_act_other'):
    activity_cleanup.append(admin('cleanup: delete activity ' + v, 'DELETE', OFFER + '/{{%s}}' % v, None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True))
thread_cleanup = [
    admin('cleanup: delete A\'s answer', 'DELETE', MESSAGE + '/{{gd_msg_a}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    admin('cleanup: delete the staff member\'s message', 'DELETE', MESSAGE + '/{{gd_message}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    admin('cleanup: delete the thread', 'DELETE', THREAD + '/{{gd_thread}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
    admin('cleanup: delete the other thread', 'DELETE', THREAD + '/{{gd_thread_other}}', None, ['pm.test("deleted", function () { pm.expect(pm.response.code).to.be.oneOf([200, 204]); });'], True),
]
cleanup_seed = thread_cleanup + activity_cleanup + [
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
