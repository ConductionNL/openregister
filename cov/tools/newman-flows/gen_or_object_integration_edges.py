"""openregister-api-object-integration-edges-depth (ag-1, 15 Dec 2026): the once-hit object-level routes: deck, talk, emails,
time-tracker, analytics (501 APP_NOT_AVAILABLE when the companion app is not installed, so the check accepts the installed case),
links + shares (create a link share, the permission ceiling, delete, delete again), derive (needs an "object" body), relation-references
delete, and an unregistered integration id. Seeds its own register, schema and object and removes them.
usage: python3 gen_or_object_integration_edges.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}')
A = '/index.php/apps/openregister'
O = A + '/api/objects/{{oe_reg}}/{{oe_sch}}/{{oe_obj}}'
KEYS = "pm.collectionVariables.set('oe_slug', 'objedge' + Date.now());"
setup = [
    req('setup: register', 'POST', A + '/api/registers', status(200, 201) + t('id', "const b = pm.response.json();", "pm.collectionVariables.set('oe_reg', String(b.id));"),
        who=AD, pre=KEYS, body={'title': 'Object edge {{oe_slug}}', 'slug': '{{oe_slug}}'}),
    req('setup: schema', 'POST', A + '/api/schemas', status(200, 201) + t('id', "const b = pm.response.json();", "pm.collectionVariables.set('oe_sch', String(b.id));"),
        who=AD, body={'title': 'Object edge {{oe_slug}}', 'slug': '{{oe_slug}}', 'properties': {'name': {'type': 'string'}}}),
    req('setup: attach the schema to the register', 'PUT', A + '/api/registers/{{oe_reg}}', status(200), who=AD,
        body='{"title":"Object edge {{oe_slug}}","slug":"{{oe_slug}}","schemas":[{{oe_sch}}]}'),
    req('setup: object', 'POST', A + '/api/objects/{{oe_reg}}/{{oe_sch}}', status(200, 201) + t('id', "const b = pm.response.json();", "pm.collectionVariables.set('oe_obj', b.id);"),
        who=AD, body={'name': 'x'}),
]
APPS = [
    ('deck read', 'GET', '/deck', None, 'Deck'), ('deck cards', 'GET', '/deck/cards', None, 'Deck'), ('deck link', 'POST', '/deck', {}, 'Deck'),
    ('deck unlink', 'DELETE', '/deck/1', None, 'Deck'), ('talk read', 'GET', '/talk', None, 'Talk'), ('talk link', 'POST', '/talk', {}, 'Talk'),
    ('talk new', 'POST', '/talk/new', {}, 'Talk'), ('talk unlink', 'DELETE', '/talk/tok', None, 'Talk'),
    ('emails list', 'GET', '/emails/list', None, 'Mail'), ('emails link', 'POST', '/emails', {}, 'Mail'), ('emails send', 'POST', '/emails/send', {}, 'Mail'),
    ('emails direct delete', 'DELETE', '/emails/direct/1', None, 'Mail'),
    ('time tracker delete', 'DELETE', '/time-tracker/1', None, 'TimeManager'), ('analytics delete', 'DELETE', '/analytics/1', None, 'Analytics'),
]
AUTHED = APPS + [('links create', 'POST', '/links', {}, None), ('shares delete', 'DELETE', '/shares/ocinternal:1', None, None), ('derive', 'POST', '/derive', {}, None),
                 ('relation reference delete', 'DELETE', '/relation-references/x', None, None)]
anon = [req('%s: anonymous -> 401' % n, m, O + p, status(401), who=None, body=b) for n, m, p, b, _ in AUTHED]
probe = lambda app: t('installed or not', "const b = pm.response.json();",
    "if (pm.response.code === 501) { pm.expect(b.code).to.eql('APP_NOT_AVAILABLE'); pm.expect(b.error).to.match(/is not installed$/); pm.expect(b.status).to.eql(501); }",
    "else { pm.expect(pm.response.code).to.be.oneOf([200, 201, 204, 400, 404]); }")
admin = [req('%s: 501 APP_NOT_AVAILABLE when %s is missing' % (n, app), m, O + p, status(200, 201, 204, 400, 404, 501) + probe(app), who=AD, body=b) for n, m, p, b, app in APPS]
admin += [
    req('links: create a read link share', 'POST', O + '/links', status(201) + t('shape', "const b = pm.response.json();", "pm.expect(b.type).to.eql('link');",
        "pm.expect(b.token).to.be.a('string').and.not.empty;", "pm.expect(b.permissions).to.eql(1);", "pm.expect(b.hasPassword).to.eql(false);",
        "pm.collectionVariables.set('oe_share', b.id);"), who=AD, body={'permissions': 1}),
    req('links: more permissions than the caller holds -> 403', 'POST', O + '/links', status(403) + t('says why',
        "pm.expect(pm.response.json().message).to.eql('A share cannot carry more than you may do with this object');"), who=AD, body={'permissions': 99}),
    req('links: unknown object -> 404', 'POST', A + '/api/objects/nope/nope/nope/links', status(404) + t('says why', "pm.expect(pm.response.json().message).to.eql('Object not found');"), who=AD, body={}),
    req('shares: delete the link share -> 204', 'DELETE', O + '/shares/{{oe_share}}', status(204), who=AD),
    req('shares: delete it again -> 400 No such grant', 'DELETE', O + '/shares/{{oe_share}}', status(400) + t('says why', "pm.expect(pm.response.json().message).to.eql('No such grant');"), who=AD),
    req('derive: no object body -> 422', 'POST', O + '/derive', status(422) + t('says why', "pm.expect(pm.response.json().detail).to.include('needs an \"object\" body');"), who=AD, body={}),
    req('derive: with a body returns the derived object', 'POST', O + '/derive', status(200, 201) + t('shape', "const b = pm.response.json();", "pm.expect(b.object.name).to.eql('d');",
        "pm.expect(b.object.id).to.be.a('string').and.not.empty;", "pm.collectionVariables.set('oe_derived', b.object.id);"), who=AD, body={'object': {'name': 'd'}}),
    req('relation references: removing an unknown anchor removes nothing', 'DELETE', O + '/relation-references/x', status(200) + t('count', "pm.expect(pm.response.json().removed).to.eql(0);"), who=AD),
    req('integration route: an unregistered integration id -> 404 naming the registry', 'GET', O + '/integrations/foo/1', status(404) + t('says why',
        "pm.expect(pm.response.json().message).to.include(\"Integration 'foo' is not registered. Registered: \");", "pm.expect(pm.response.json().message).to.include('deck');"), who=AD),
]
clean = [
    req('teardown: derived object', 'DELETE', A + '/api/objects/{{oe_reg}}/{{oe_sch}}/{{oe_derived}}', status(200, 204, 404), who=AD),
    req('teardown: object', 'DELETE', A + '/api/objects/{{oe_reg}}/{{oe_sch}}/{{oe_obj}}', status(200, 204), who=AD),
    req('teardown: schema', 'DELETE', A + '/api/schemas/{{oe_sch}}', status(200, 204, 409), who=AD),
    req('teardown: register', 'DELETE', A + '/api/registers/{{oe_reg}}', status(200, 204, 409), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-object-integration-edges-depth-2026-12-15', 'name': 'OpenRegister object integration edge depth',
        'description': 'Object-level Deck, Talk, Mail, TimeManager and Analytics routes (501 APP_NOT_AVAILABLE when missing), link shares and their permission ceiling, derive, relation references and an unregistered integration id. Seeds and removes its own register, schema and object.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'),
                 ('oe_slug', ''), ('oe_reg', ''), ('oe_sch', ''), ('oe_obj', ''), ('oe_share', ''), ('oe_derived', '')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Admin', admin), F('03 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-object-integration-edges-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
