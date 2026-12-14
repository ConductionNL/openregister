"""openregister-api-chat-depth (cb-2, 14 Dec 2026): chat routes. Anonymous -> 401 on every route, 400 on missing input,
404 (was 500) for an unknown conversation or message on history / clear history / feedback. Creates/removes one non-admin user.
usage: python3 gen_or_chat.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{sf_user}}', '{{sf_pass}}')
A = '/index.php/apps/openregister/api'
def err(label, msg=None):
    l = ["pm.expect(pm.response.json().error).to.eql(%s);" % json.dumps(label)]
    if msg: l.append("pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(msg))
    return t('the refusal says why', *l)
NOLEAK = lambda s: t('nothing leaks', "pm.expect(pm.response.text()).to.not.include(%s);" % json.dumps(s))
setup = [
    req('setup: random user name', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('sf_user', 'chdepth' + Date.now());\npm.collectionVariables.set('sf_pass', 'Ch-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{sf_user}}', 'password': '{{sf_pass}}'}),
]
anon = []
for name, verb, path, body in [
    ('send', 'POST', '/chat/send', {'message': 'hi'}), ('history', 'GET', '/chat/history?conversationId=1', None),
    ('clear history', 'DELETE', '/chat/history?conversationId=1', None), ('stats', 'GET', '/chat/stats', None),
    ('stream', 'POST', '/chat/stream', {'message': 'hi'}),
    ('feedback', 'POST', '/conversations/some-uuid/messages/1/feedback', {'type': 'positive'})]:
    anon.append(req('chat %s: anonymous -> 401' % name, verb, A + path, status(401) + NOLEAK('total_agents'), who=None, body=body))
valid = [
    req('send without a message -> 400', 'POST', A + '/chat/send', status(400) + err('Missing message', 'message content is required'), who=US, body={}),
    req('send without conversation or agent -> 400', 'POST', A + '/chat/send', status(400) + err('Missing conversation or agentUuid', 'Either conversation or agentUuid is required'), who=US, body={'message': 'hi'}),
    req('history without conversationId -> 400', 'GET', A + '/chat/history', status(400) + err('Missing conversationId', 'conversationId is required'), who=US),
    req('clear history without conversationId -> 400', 'DELETE', A + '/chat/history', status(400) + err('Missing conversationId', 'conversationId is required'), who=US),
    req('stats: empty counts for a new user', 'GET', A + '/chat/stats', status(200) + t('counts', "const b = pm.response.json();",
        "['total_agents', 'total_conversations', 'total_messages'].forEach(k => pm.expect(b[k], k).to.be.a('number'));", "pm.expect(b.total_conversations).to.eql(0);", "pm.expect(b.total_messages).to.eql(0);"), who=US),
    req('stream without a message answers an error event', 'POST', A + '/chat/stream', status(200) + t('error event', "pm.expect(pm.response.text()).to.include('event: error');", "pm.expect(pm.response.text()).to.include('missing_message');"), who=US, body={}),
]
nf = [
    req('history of an unknown conversation -> 404', 'GET', A + '/chat/history?conversationId=99999999', status(404) + err('Conversation not found', 'The requested conversation does not exist'), who=US),
    req('clear history of an unknown conversation -> 404', 'DELETE', A + '/chat/history?conversationId=99999999', status(404) + err('Conversation not found', 'The requested conversation does not exist'), who=US),
    req('feedback on an unknown conversation -> 404', 'POST', A + '/conversations/no-such-uuid/messages/1/feedback', status(404) + err('Conversation not found', 'The requested conversation does not exist'), who=US, body={'type': 'positive'}),
    req('feedback with an invalid type -> 400 before any lookup', 'POST', A + '/conversations/no-such-uuid/messages/1/feedback', status(400) + err('Invalid feedback type', 'type must be "positive" or "negative"'), who=US, body={'type': 'meh'}),
]
clean = [req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{sf_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-chat-depth-2026-12-14', 'name': 'OpenRegister chat depth',
        'description': 'Chat routes: anonymous 401, missing-input 400, empty stats, and 404 (not 500) for an unknown conversation on history, clear history and feedback. Creates and removes one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('sf_user', ''), ('sf_pass', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Validation', valid), F('03 - Unknown conversation', nf), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-chat-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
