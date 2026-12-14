"""openregister-api-object-social-depth (cb-4, 14 Dec 2026): per-object favourite (PUT/DELETE), watchers (PUT/GET/DELETE) and
ownership (GET, POST claim).
BEFORE: favourite PUT, watcher DELETE and ownership claim had one request each. Covers: anonymous 401, unknown object -> 404,
a schema whose read is admin-only is invisible to a non-admin (404 'Object not found' on every route), favourite rows per user
(star also watches, unstar removes both), a user's own watch added/listed/removed (idempotent delete), ownership show,
claim by the owner (changed false) and by another reader (changed true, ownership moves), claim back.
Creates a register, two schemas (one admin-read-only), two objects and one non-admin user; removes all of it again.
usage: python3 gen_or_social.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{sc_user}}', '{{sc_pass}}')
A = '/index.php/apps/openregister/api'
O = A + '/objects/{{sc_reg}}/{{sc_open}}/{{sc_o}}'
R = A + '/objects/{{sc_reg}}/{{sc_closed}}/{{sc_r}}'
U = A + '/objects/{{sc_reg}}/{{sc_open}}/no-such-object'
def keep(var, expr):
    return "pm.collectionVariables.set(%s, %s);" % (json.dumps(var), expr)
NF = status(404) + t('says why', "pm.expect(pm.response.json().message).to.eql('Object not found');")
ANON = status(401) + t('says why', "pm.expect(pm.response.json().message).to.eql('Current user is not logged in');")
def schema(label, slug, var, auth):
    body = {'title': 'social depth ' + label, 'slug': '{{sc_slug}}-' + slug, 'properties': {'name': {'type': 'string'}}}
    if auth:
        body['authorization'] = {k: ['admin'] for k in ('read', 'create', 'update', 'delete')}
    return req('setup: %s schema' % label, 'POST', A + '/schemas', status(201, 200) + t('stored', keep(var, "pm.response.json().id")), who=AD, body=body)
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD,
        pre="pm.collectionVariables.set('sc_user', 'scdepth' + Date.now());\npm.collectionVariables.set('sc_pass', 'Sc-' + Date.now() + '-Xy9!');\npm.collectionVariables.set('sc_slug', 'scdepth-' + Date.now());"),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{sc_user}}', 'password': '{{sc_pass}}'}),
    req('setup: register', 'POST', A + '/registers', status(201, 200) + t('stored', keep('sc_reg', "pm.response.json().id")), who=AD, body={'title': 'social depth', 'slug': '{{sc_slug}}'}),
    schema('open', 'open', 'sc_open', False), schema('admin-read-only', 'closed', 'sc_closed', True),
    req('setup: the register carries both schemas', 'PUT', A + '/registers/{{sc_reg}}', status(200), who=AD, body={'title': 'social depth', 'slug': '{{sc_slug}}', 'schemas': ['{{sc_open}}', '{{sc_closed}}']}),
    req('setup: an object in the open schema', 'POST', A + '/objects/{{sc_reg}}/{{sc_open}}', status(201, 200) + t('stored', keep('sc_o', "pm.response.json().id")), who=AD, body={'name': 'open one'}),
    req('setup: an object in the admin-read-only schema', 'POST', A + '/objects/{{sc_reg}}/{{sc_closed}}', status(201, 200) + t('stored', keep('sc_r', "pm.response.json().id")), who=AD, body={'name': 'closed one'}),
]
anon = []
for name, verb, path in [('favourite', 'PUT', '/favourite'), ('unfavourite', 'DELETE', '/favourite'), ('ownership claim', 'POST', '/ownership/claim'),
                         ('ownership show', 'GET', '/ownership'), ('watch', 'PUT', '/watchers/someone'), ('unwatch', 'DELETE', '/watchers/someone'), ('watchers list', 'GET', '/watchers')]:
    anon.append(req('%s: anonymous -> 401' % name, verb, O + path, ANON, who=None, body={} if verb in ('PUT', 'POST') else None))
unknown = [req('%s: unknown object -> 404' % n, v, U + p, NF, who=AD, body={} if v in ('PUT', 'POST') else None) for n, v, p in [
    ('favourite', 'PUT', '/favourite'), ('ownership claim', 'POST', '/ownership/claim'), ('ownership show', 'GET', '/ownership'), ('watch', 'PUT', '/watchers/{{sc_user}}')]]
closed = [req('%s: an object the user may not read is not found' % n, v, R + p, NF, who=US, body={} if v in ('PUT', 'POST') else None) for n, v, p in [
    ('favourite', 'PUT', '/favourite'), ('ownership claim', 'POST', '/ownership/claim'), ('ownership show', 'GET', '/ownership'), ('watch', 'PUT', '/watchers/{{sc_user}}')]]
closed.append(req('the refused claim left the owner alone', 'GET', R + '/ownership', status(200) + t('owner', "pm.expect(pm.response.json().owner).to.eql('admin');"), who=AD))
fav = [
    req('favourite: star an object, which also watches it', 'PUT', O + '/favourite', status(200) + t('the row', "const b = pm.response.json();", "pm.expect(b.userId).to.eql('admin');", "pm.expect(b.objectUuid).to.eql(pm.collectionVariables.get('sc_o'));",
        "pm.expect(b.favourite).to.eql(true);", "pm.expect(b.watching).to.eql(true);", "pm.expect(b.created).to.be.a('string').and.not.empty;"), who=AD, body={}),
    req('favourite: a second reader gets a row of their own', 'PUT', O + '/favourite', status(200) + t('own row', "const b = pm.response.json();", "pm.expect(b.userId).to.eql(pm.collectionVariables.get('sc_user'));", "pm.expect(b.favourite).to.eql(true);"), who=US, body={}),
    req('watchers: both stars show up as watchers', 'GET', O + '/watchers', status(200) + t('two watchers', "const b = pm.response.json();", "const ids = b.results.map(w => w.userId);", "pm.expect(ids).to.include.members(['admin', pm.collectionVariables.get('sc_user')]);", "pm.expect(b.total).to.eql(b.results.length);"), who=AD),
    req('favourite: unstar removes the star and the watch', 'DELETE', O + '/favourite', status(200) + t('removed', "const b = pm.response.json();", "pm.expect(b).to.eql({favourite: false, watching: false, removed: true});"), who=US),
    req('watchers: only the other reader is left', 'GET', O + '/watchers', status(200) + t('one watcher', "const ids = pm.response.json().results.map(w => w.userId);", "pm.expect(ids).to.include('admin');", "pm.expect(ids).to.not.include(pm.collectionVariables.get('sc_user'));"), who=AD),
]
WHY = "Only the owner or an administrator may change who follows this object"
watch = [
    req('watch: a reader who does not own the object cannot add a watcher -> 403', 'PUT', O + '/watchers/{{sc_user}}', status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(WHY)), who=US, body={}),
    req('unwatch: a reader who does not own the object cannot remove a watcher -> 403', 'DELETE', O + '/watchers/admin', status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(WHY)), who=US),
    req('watch: the owner adds a user as watcher', 'PUT', O + '/watchers/{{sc_user}}', status(200) + t('the watch', "const b = pm.response.json();", "pm.expect(b.userId).to.eql(pm.collectionVariables.get('sc_user'));", "pm.expect(b.objectUuid).to.eql(pm.collectionVariables.get('sc_o'));", "pm.expect(b.notify).to.be.a('boolean');"), who=AD, body={}),
    req('watchers: the user is listed', 'GET', O + '/watchers', status(200) + t('listed', "pm.expect(pm.response.json().results.map(w => w.userId)).to.include(pm.collectionVariables.get('sc_user'));"), who=AD),
    req('unwatch: the owner removes the watch -> 204', 'DELETE', O + '/watchers/{{sc_user}}', status(204), who=AD),
    req('unwatch: removing it again is idempotent -> 204', 'DELETE', O + '/watchers/{{sc_user}}', status(204), who=AD),
    req('watchers: the user is gone from the list', 'GET', O + '/watchers', status(200) + t('gone', "pm.expect(pm.response.json().results.map(w => w.userId)).to.not.include(pm.collectionVariables.get('sc_user'));"), who=AD),
]
own = [
    req('ownership: show names the owner and no owner group', 'GET', O + '/ownership', status(200) + t('owner', "pm.expect(pm.response.json()).to.eql({owner: 'admin', ownerGroup: null});"), who=US),
    req('claim by the owner changes nothing', 'POST', O + '/ownership/claim', status(200) + t('unchanged', "const b = pm.response.json();", "pm.expect(b.uuid).to.eql(pm.collectionVariables.get('sc_o'));", "pm.expect(b.previousOwner).to.eql('admin');", "pm.expect(b.newOwner).to.eql('admin');", "pm.expect(b.changed).to.eql(false);", "pm.expect(b.children).to.eql([]);"), who=AD, body={}),
    req('claim by another reader moves the ownership to them', 'POST', O + '/ownership/claim', status(200) + t('moved', "const b = pm.response.json();", "pm.expect(b.previousOwner).to.eql('admin');", "pm.expect(b.newOwner).to.eql(pm.collectionVariables.get('sc_user'));", "pm.expect(b.changed).to.eql(true);"), who=US, body={}),
    req('ownership: show now names the claimant', 'GET', O + '/ownership', status(200) + t('owner', "pm.expect(pm.response.json().owner).to.eql(pm.collectionVariables.get('sc_user'));"), who=AD),
    req('claim back as the admin', 'POST', O + '/ownership/claim', status(200) + t('moved back', "const b = pm.response.json();", "pm.expect(b.previousOwner).to.eql(pm.collectionVariables.get('sc_user'));", "pm.expect(b.newOwner).to.eql('admin');", "pm.expect(b.changed).to.eql(true);"), who=AD, body={}),
]
clean = [
    req('teardown: unstar as the admin', 'DELETE', O + '/favourite', status(200), who=AD),
    req('teardown: delete the open object', 'DELETE', O, status(200, 204), who=AD),
    req('teardown: delete the closed object', 'DELETE', R, status(200, 204), who=AD),
    req('teardown: delete the open schema', 'DELETE', A + '/schemas/{{sc_open}}', status(200, 204), who=AD),
    req('teardown: delete the closed schema', 'DELETE', A + '/schemas/{{sc_closed}}', status(200, 204), who=AD),
    req('teardown: delete the register', 'DELETE', A + '/registers/{{sc_reg}}', status(200, 204), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{sc_user}}?format=json', status(200), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-object-social-depth-2026-12-14', 'name': 'OpenRegister object favourite, watchers and ownership depth',
        'description': 'Per-object favourite, watchers and ownership claim: anonymous 401, unknown and unreadable objects 404, per-user rows, idempotent unwatch, claim by owner and by another reader. Creates and removes one register, two schemas, two objects and one non-admin user.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')] + [(k, '') for k in ('sc_user', 'sc_pass', 'sc_slug', 'sc_reg', 'sc_open', 'sc_closed', 'sc_o', 'sc_r')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Unknown object', unknown), F('03 - Unreadable object', closed), F('04 - Favourite', fav), F('05 - Watchers', watch), F('06 - Ownership', own), F('07 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-object-social-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
