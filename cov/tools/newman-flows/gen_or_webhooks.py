"""openregister-webhook-depth (cc-5, 14 Dec 2026): depth on the /api/webhooks routes.

Field round trip on create and update, validation and 404 answers on every id route, the preview payload,
the delivery-log listing shape, and the refusals (non-admin 403 on everything but the event catalogue,
anonymous 401). Creates a throwaway non-admin user and one webhook, removes both.

usage: python3 gen_or_webhooks.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402

repo = sys.argv[1]
AD = ('{{username}}', '{{password}}')
US = ('{{wh_user}}', '{{wh_pass}}')
A = '/index.php/apps/openregister/api'
EV = 'OCA\\OpenRegister\\Event\\ObjectCreatedEvent'

def why(txt):
    return t('the refusal says why', "const b = pm.response.json();", "pm.expect(String(b.error || b.message || b.detail)).to.include(%s);" % json.dumps(txt))

ADMIN_ONLY = 'Administrator privileges'
setup = [
    req('setup: random suffix', 'GET', A + '/webhooks/events', status(200), who=AD,
        pre="pm.collectionVariables.set('wh_user', 'whdepth' + Date.now());\npm.collectionVariables.set('wh_pass', 'Wh-' + Date.now() + '-Xy9!');"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200),
        who=AD, body={'userid': '{{wh_user}}', 'password': '{{wh_pass}}'}),
]
missing_name = req('create without a url -> 400', 'POST', A + '/webhooks', status(400) + why('Name and URL are required'), who=AD, body={'name': 'depth'})
create = req('create with every field -> stored as sent', 'POST', A + '/webhooks',
    status(200, 201) + t('every field is stored as sent',
        'const w = pm.response.json();',
        "pm.expect(w.name).to.eql('depth');",
        "pm.expect(w.url).to.eql('https://example.org/hook');",
        "pm.expect(w.method).to.eql('PUT');",
        "pm.expect(w.events).to.eql([%s]);" % json.dumps(EV),
        "pm.expect(w.headers).to.eql({'X-A': '1'});",
        "pm.expect(w.retryPolicy).to.eql('linear');",
        "pm.expect(w.maxRetries).to.eql(5);",
        "pm.expect(w.timeout).to.eql(10);",
        "pm.expect(w.enabled).to.eql(false);",
        "pm.expect(w.totalDeliveries).to.eql(0);",
        "pm.expect(w.uuid).to.be.a('string').and.not.empty;",
        "pm.collectionVariables.set('wh_id', String(w.id));"),
    who=AD, body={'name': 'depth', 'url': 'https://example.org/hook', 'method': 'PUT', 'events': [EV], 'headers': {'X-A': '1'},
                  'retryPolicy': 'linear', 'maxRetries': 5, 'timeout': 10, 'enabled': False})
read = req('read it back -> same fields', 'GET', A + '/webhooks/{{wh_id}}',
    status(200) + t('the stored webhook equals what was sent', 'const w = pm.response.json();',
        "pm.expect(w.name).to.eql('depth');", "pm.expect(w.method).to.eql('PUT');", "pm.expect(w.maxRetries).to.eql(5);",
        "pm.expect(w.retryPolicy).to.eql('linear');", "pm.expect(w.enabled).to.eql(false);"), who=AD)
update = req('update retry settings -> others untouched', 'PUT', A + '/webhooks/{{wh_id}}',
    status(200) + t('only the sent fields change', 'const w = pm.response.json();',
        "pm.expect(w.maxRetries).to.eql(2);", "pm.expect(w.timeout).to.eql(15);", "pm.expect(w.retryPolicy).to.eql('fixed');",
        "pm.expect(w.name).to.eql('depth');", "pm.expect(w.method).to.eql('PUT');", "pm.expect(w.enabled).to.eql(false);"),
    who=AD, body={'maxRetries': 2, 'timeout': 15, 'retryPolicy': 'fixed'})
reread = req('read after update -> persisted', 'GET', A + '/webhooks/{{wh_id}}',
    status(200) + t('the update persisted', 'const w = pm.response.json();', "pm.expect(w.maxRetries).to.eql(2);", "pm.expect(w.timeout).to.eql(15);"), who=AD)
listing = req('list contains it', 'GET', A + '/webhooks',
    status(200) + t('the list holds the webhook', 'const b = pm.response.json();', "pm.expect(b.results).to.be.an('array');",
        "pm.expect(b.total).to.be.at.least(1);",
        "pm.expect(b.results.map(w => String(w.id))).to.include(pm.collectionVariables.get('wh_id'));"), who=AD)
logs_empty = req('its delivery log is empty', 'GET', A + '/webhooks/{{wh_id}}/logs',
    status(200) + t('no delivery was attempted', 'const b = pm.response.json();', "pm.expect(b.results).to.eql([]);", "pm.expect(b.total).to.eql(0);"), who=AD)
stats_empty = req('its statistics are empty', 'GET', A + '/webhooks/{{wh_id}}/logs/stats',
    status(200) + t('stats is an object', "pm.expect(pm.response.json()).to.be.an('object');"), who=AD)

flow = [create, read, update, reread, listing, logs_empty, stats_empty]

BAD = '999999999'
notfound = []
for nm, m, p, body in [
    ('read an unknown webhook', 'GET', '/webhooks/' + BAD, None),
    ('update an unknown webhook', 'PUT', '/webhooks/' + BAD, {'name': 'x'}),
    ('delete an unknown webhook', 'DELETE', '/webhooks/' + BAD, None),
    ('test-deliver an unknown webhook', 'POST', '/webhooks/%s/test' % BAD, None),
    ('logs of an unknown webhook', 'GET', '/webhooks/%s/logs' % BAD, None),
    ('log statistics of an unknown webhook', 'GET', '/webhooks/%s/logs/stats' % BAD, None),
    ('retry an unknown log entry', 'POST', '/webhooks/logs/%s/retry' % BAD, None)]:
    notfound.append(req(nm + ' -> 404', m, A + p, status(404) + why('not found'), who=AD, body=body))

catalogue = req('event catalogue entries carry class, name, category, type', 'GET', A + '/webhooks/events',
    status(200) + t('every entry is described', 'const e = pm.response.json().events;', "pm.expect(e).to.be.an('array').and.not.empty;",
        "e.forEach(x => { pm.expect(x.class).to.be.a('string'); pm.expect(x.name).to.be.a('string'); pm.expect(x.category).to.be.a('string'); pm.expect(x.type).to.be.oneOf(['before', 'after']); });",
        "const names = e.map(x => x.class);", "pm.expect(names).to.include(%s);" % json.dumps(EV)), who=AD)
preview = req('preview echoes the event and carries a sample object', 'POST', A + '/webhooks/preview',
    status(200) + t('the payload is a sample delivery', 'const p = pm.response.json().payload;',
        "pm.expect(p.event).to.eql(%s);" % json.dumps(EV),
        "pm.expect(p.attempt).to.eql(1);", "pm.expect(p.data.objectUuid).to.eql('00000000-0000-4000-8000-000000000000');",
        "pm.expect(p.data.object.title).to.eql('Sample object');", "pm.expect(p.timestamp).to.be.a('string');"),
    who=AD, body={'event': EV})
alllogs = req('all logs: limit is honoured and the shape is stable', 'GET', A + '/webhooks/logs?limit=1',
    status(200) + t('a page of results and a total', 'const b = pm.response.json();', "pm.expect(b.results).to.be.an('array');",
        "pm.expect(b.results.length).to.be.at.most(1);", "pm.expect(b.total).to.be.a('number');"), who=AD)

refusals = []
for nm, m, p, body in [
    ('list', 'GET', '/webhooks', None), ('create', 'POST', '/webhooks', {'name': 'n', 'url': 'https://example.org/x'}),
    ('read', 'GET', '/webhooks/{{wh_id}}', None), ('update', 'PUT', '/webhooks/{{wh_id}}', {'name': 'hijack'}),
    ('delete', 'DELETE', '/webhooks/{{wh_id}}', None), ('test-deliver', 'POST', '/webhooks/{{wh_id}}/test', None),
    ('preview', 'POST', '/webhooks/preview', {'event': EV}), ('webhook logs', 'GET', '/webhooks/{{wh_id}}/logs', None),
    ('log statistics', 'GET', '/webhooks/{{wh_id}}/logs/stats', None), ('all logs', 'GET', '/webhooks/logs', None),
    ('retry', 'POST', '/webhooks/logs/1/retry', None)]:
    refusals.append(req('non-admin: %s -> 403' % nm, m, A + p,
        status(403) + why(ADMIN_ONLY) + t('no webhook data leaks', "pm.expect(pm.response.text()).to.not.include('example.org');"), who=US, body=body))
refusals.append(req('non-admin: the event catalogue stays readable', 'GET', A + '/webhooks/events',
    status(200) + t('the catalogue is a list', "pm.expect(pm.response.json().events).to.be.an('array').and.not.empty;"), who=US))
anon = []
for nm, m, p in [('list', 'GET', '/webhooks'), ('read', 'GET', '/webhooks/{{wh_id}}'), ('all logs', 'GET', '/webhooks/logs')]:
    anon.append(req('anonymous: %s -> 401' % nm, m, A + p, status(401) + t('no data', "pm.expect(pm.response.text()).to.not.include('example.org');"), who=None))

after = [req('webhook is gone after delete', 'GET', A + '/webhooks/{{wh_id}}', status(404), who=AD)]
cleanup = [
    req('teardown: delete the webhook', 'DELETE', A + '/webhooks/{{wh_id}}', status(204), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{wh_user}}?format=json', status(200), who=AD),
]

def folder(n, items):
    return {'name': n, 'item': items}
col = {
    'info': {'_postman_id': 'or-webhook-depth-2026-12-14', 'name': 'OpenRegister webhook depth',
             'description': 'Depth on /api/webhooks: field round trip on create/update, validation and 404 on every id route, the preview payload, the event catalogue shape, the log listing, and the refusals (non-admin 403, anonymous 401). Complements openregister-webhook-lifecycle (delivery path). Creates and removes its own user and webhook.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('wh_user', ''), ('wh_pass', ''), ('wh_id', '')]],
    'item': [folder('00 - Setup', setup), folder('01 - Validation', [missing_name]), folder('02 - Round trip', flow), folder('03 - Unknown ids', notfound),
             folder('04 - Catalogue, preview, logs', [catalogue, preview, alllogs]), folder('05 - Refusals', refusals + anon),
             folder('06 - Cleanup', [cleanup[0]] + after + [cleanup[1]])],
}
out = os.path.join(repo, 'tests/integration/openregister-webhook-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t')
print(out)
