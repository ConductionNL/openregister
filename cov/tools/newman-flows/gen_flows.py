"""Generate tests/integration/opencatalogi-api-flows.postman_collection.json (cov-newman-2, 7 Dec 2026)."""
import json, sys, uuid
from urllib.parse import urlsplit

REPO = sys.argv[1]
src = json.load(open(f'{REPO}/tests/integration/opencatalogi-api-read.postman_collection.json'))
SETUP, TEARDOWN = src['item'][0], src['item'][-1]

ADMIN = ('{{admin_user}}', '{{admin_token}}')
USER = ('{{user_name}}', '{{user_token}}')
OC = '/index.php/apps/opencatalogi/api'
OR = '/index.php/apps/openregister/api'


def req(name, method, path, tests, who=ADMIN, body=None, pre=None):
    raw = '{{base_url}}' + path
    parts = urlsplit('http://x' + path)
    url = {'raw': raw, 'host': ['{{base_url}}'], 'path': [p for p in parts.path.split('/') if p]}
    if parts.query:
        url['query'] = [dict(zip(('key', 'value'), q.split('=', 1))) for q in parts.query.split('&')]
    headers = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    r = {'method': method, 'header': headers, 'url': url}
    if body is not None:
        headers.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': body if isinstance(body, str) else json.dumps(body)}
    if who is None:
        r['auth'] = {'type': 'noauth'}
    else:
        r['auth'] = {'type': 'basic', 'basic': [
            {'key': 'username', 'value': who[0], 'type': 'string'},
            {'key': 'password', 'value': who[1], 'type': 'string'}]}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip('\n').split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip('\n').split('\n')}})
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r, 'event': ev}


def t(title, *lines):
    return "pm.test(%s, function () {\n%s\n});\n" % (json.dumps(title), '\n'.join('    ' + l for l in lines))


def status(*codes):
    if len(codes) == 1:
        return t(f'answers {codes[0]}', f'pm.response.to.have.status({codes[0]});')
    return t(f'answers one of {", ".join(map(str, codes))}', f'pm.expect(pm.response.code).to.be.oneOf({list(codes)});')


REFUSED_ADMIN = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")
REFUSED_ANON = status(401, 403)

folders = []

# 10 catalogue ---------------------------------------------------------------
folders.append({'name': '10 seeded catalogue', 'item': [
    req('look up the publication register', 'GET', f'{OR}/registers/publication', status(200) + t(
        'the register is OpenCatalogi\'s publication register',
        "const b = pm.response.json();",
        "pm.expect(b.slug).to.eql('publication');",
        "pm.collectionVariables.set('register_id', String(b.id));"), pre="pm.collectionVariables.set('run', String(Date.now()));"),
    req('look up the publication schema', 'GET', f'{OR}/schemas/publication', status(200) + t(
        'the schema is the publication schema',
        "const b = pm.response.json();",
        "pm.expect(b.slug).to.eql('publication');",
        "pm.collectionVariables.set('publication_schema_id', String(b.id));")),
    req('create a catalogue for this run', 'POST', f'{OR}/objects/publication/catalog', status(201) + t(
        'the catalogue is stored with its slug',
        "const b = pm.response.json();",
        "pm.expect(b.id).to.be.a('string').and.not.empty;",
        "pm.expect(b.slug).to.eql('newman-flow-' + pm.collectionVariables.get('run'));",
        "pm.collectionVariables.set('catalog_id', b.id);",
        "pm.collectionVariables.set('catalog_slug', b.slug);"),
        body='{"title": "Newman flow catalogue {{run}}", "slug": "newman-flow-{{run}}", "summary": "Seeded by the flows collection", "registers": ["{{register_id}}"], "schemas": ["{{publication_schema_id}}"], "listed": true, "published": "2026-01-01T00:00:00+00:00"}'),
    req('GET /api/catalogi lists the new catalogue (anonymous)', 'GET', f'{OC}/catalogi?_limit=200', status(200) + t(
        'the new catalogue (published in the past) is in the public list',
        "const ids = pm.response.json().results.map(c => c.id);",
        "pm.expect(ids).to.include(pm.collectionVariables.get('catalog_id'));"), who=None),
    req('GET /api/catalogi/{slug} answers the new catalogue (anonymous)', 'GET', f'{OC}/catalogi/{{{{catalog_slug}}}}', status(200) + t(
        'an empty publication listing of the catalogue',
        "const b = pm.response.json();",
        "pm.expect(b.results).to.be.an('array');",
        "pm.expect(b.total).to.eql(0);"), who=None),
]})

# 20 listings ------------------------------------------------------------------
L = f'{OC}/listings'
folders.append({'name': '20 listing: create, read, update, delete', 'item': [
    req('POST /api/listings refuses a listing without a uuid catalogusId', 'POST', L, status(400) + t(
        'the schema refusal names the field', "pm.expect(pm.response.json().error).to.include('catalogusId');"),
        body={'title': 'Newman listing', 'summary': 'x', 'catalogusId': 'not-a-uuid'}),
    req('POST /api/listings (anonymous) is refused', 'POST', L, REFUSED_ANON, who=None,
        body={'title': 'Newman listing', 'summary': 'x', 'catalogusId': '7d0b1f3e-5a0c-4b8e-9f00-00000000a001'}),
    req('POST /api/listings (non-admin) is refused', 'POST', L, REFUSED_ADMIN, who=USER,
        body={'title': 'Newman listing', 'summary': 'x', 'catalogusId': '7d0b1f3e-5a0c-4b8e-9f00-00000000a001'}),
    req('POST /api/listings creates a listing', 'POST', L, status(200) + t(
        'the listing comes back with the fields sent and the allow-list applied',
        "const b = pm.response.json();",
        "pm.expect(b.id).to.be.a('string').and.not.empty;",
        "pm.expect(b.title).to.eql('Newman listing {{run}}'.replace('{{run}}', pm.collectionVariables.get('run')));",
        "pm.expect(b.catalogusId).to.eql('7d0b1f3e-5a0c-4b8e-9f00-00000000a001');",
        "pm.expect(b.integrationLevel).to.eql('search');",
        "pm.expect(b).to.not.have.property('lastError', 'injected');",
        "pm.collectionVariables.set('listing_id', b.id);"),
        body='{"title": "Newman listing {{run}}", "summary": "Seeded listing", "catalogusId": "7d0b1f3e-5a0c-4b8e-9f00-00000000a001", "integrationLevel": "search", "lastError": "injected"}'),
    req('GET /api/listings/{id} reads it back', 'GET', f'{L}/{{{{listing_id}}}}', status(200) + t(
        'the stored listing',
        "const b = pm.response.json();",
        "pm.expect(b.id).to.eql(pm.collectionVariables.get('listing_id'));",
        "pm.expect(b.summary).to.eql('Seeded listing');",
        "pm.expect(b.lastError).to.not.eql('injected');")),
    req('PUT /api/listings/{id} (non-admin) is refused', 'PUT', f'{L}/{{{{listing_id}}}}', REFUSED_ADMIN, who=USER, body={'title': 'hijacked'}),
    req('PUT /api/listings/{id} (anonymous) is refused', 'PUT', f'{L}/{{{{listing_id}}}}', REFUSED_ANON, who=None, body={'title': 'hijacked'}),
    req('PUT /api/listings/{id} updates it', 'PUT', f'{L}/{{{{listing_id}}}}', status(200) + t(
        'the update is applied',
        "const b = pm.response.json();",
        "pm.expect(b.title).to.eql('Newman listing renamed');",
        "pm.expect(b.integrationLevel).to.eql('none');",
        "pm.expect(b.catalogusId).to.eql('7d0b1f3e-5a0c-4b8e-9f00-00000000a001');"),
        body={'title': 'Newman listing renamed', 'summary': 'Changed', 'integrationLevel': 'none', 'catalogusId': '7d0b1f3e-5a0c-4b8e-9f00-00000000a002'}),
    req('GET /api/listings shows the update', 'GET', f'{L}?_limit=200', status(200) + t(
        'the renamed listing is in the list, not hijacked',
        "const hit = pm.response.json().results.find(l => l.id === pm.collectionVariables.get('listing_id'));",
        "pm.expect(hit, 'listing in list').to.be.an('object');",
        "pm.expect(hit.title).to.eql('Newman listing renamed');",
        "pm.expect(hit.summary).to.eql('Changed');")),
    req('DELETE /api/listings/{id} (non-admin) is refused', 'DELETE', f'{L}/{{{{listing_id}}}}', REFUSED_ADMIN, who=USER),
    req('DELETE /api/listings/{id} removes it', 'DELETE', f'{L}/{{{{listing_id}}}}', status(200) + t(
        'the removal is confirmed', "pm.expect(pm.response.json().success).to.eql(true);")),
    req('GET /api/listings/{id} after the delete is 404', 'GET', f'{L}/{{{{listing_id}}}}', status(404) + t(
        'not found', "pm.expect(pm.response.json().success).to.eql(false);")),
]})

# 30 harvest feeds -------------------------------------------------------------
F = f'{OC}/harvest/feeds'
folders.append({'name': '30 harvest feed: create, read, update, delete', 'item': [
    req('POST /api/harvest/feeds without a catalogue is 422', 'POST', F, status(422) + t(
        'the refusal names targetCatalog', "pm.expect(pm.response.json().field).to.eql('targetCatalog');"),
        body={'title': 'Newman feed', 'config': {'sourceUrl': 'https://data.example.nl/catalog.jsonld'}, 'targetSchema': '{{publication_schema_id}}'}),
    req('POST /api/harvest/feeds without a schema is 422', 'POST', F, status(422) + t(
        'the refusal names targetSchema', "pm.expect(pm.response.json().field).to.eql('targetSchema');"),
        body='{"title": "Newman feed", "config": {"targetCatalog": "{{catalog_id}}", "sourceUrl": "https://data.example.nl/catalog.jsonld"}}'),
    req('POST /api/harvest/feeds (non-admin) is refused', 'POST', F, REFUSED_ADMIN, who=USER,
        body='{"title": "Newman feed", "config": {"targetCatalog": "{{catalog_id}}"}, "targetSchema": "{{publication_schema_id}}"}'),
    req('POST /api/harvest/feeds creates a feed on the catalogue', 'POST', F, status(201) + t(
        'the feed targets the catalogue\'s register and schema',
        "const b = pm.response.json();",
        "pm.expect(b.id).to.be.a('number');",
        "pm.expect(b.title).to.eql('Newman flow feed');",
        "pm.expect(b.type).to.eql('opencatalogi.dcat-jsonld');",
        "pm.expect(b.application).to.eql('opencatalogi');",
        "pm.expect(b.syncEnabled).to.eql(false);",
        "pm.expect(String(b.targetRegister)).to.eql(pm.collectionVariables.get('register_id'));",
        "pm.expect(String(b.targetSchema)).to.eql(pm.collectionVariables.get('publication_schema_id'));",
        "pm.expect(b.config.targetCatalog).to.eql(pm.collectionVariables.get('catalog_id'));",
        "pm.collectionVariables.set('feed_id', String(b.id));"),
        body='{"title": "Newman flow feed", "config": {"targetCatalog": "{{catalog_id}}", "sourceUrl": "https://data.example.nl/catalog.jsonld"}, "targetSchema": "{{publication_schema_id}}", "syncEnabled": false}'),
    req('GET /api/harvest/feeds lists it', 'GET', F, status(200) + t(
        'the new feed is in the list',
        "const ids = pm.response.json().results.map(f => String(f.id));",
        "pm.expect(ids).to.include(pm.collectionVariables.get('feed_id'));")),
    req('GET /api/harvest/feeds/{id}/status', 'GET', f'{F}/{{{{feed_id}}}}/status', status(200) + t(
        'the status carries the feed',
        "const b = pm.response.json();",
        "pm.expect(String(b.feed.id)).to.eql(pm.collectionVariables.get('feed_id'));",
        "pm.expect(b.feed.title).to.eql('Newman flow feed');")),
    req('PUT /api/harvest/feeds/{id} (non-admin) is refused', 'PUT', f'{F}/{{{{feed_id}}}}', REFUSED_ADMIN, who=USER, body={'title': 'hijacked'}),
    req('PUT /api/harvest/feeds/{id} renames it and keeps the target', 'PUT', f'{F}/{{{{feed_id}}}}', status(200) + t(
        'the change is stored, the target untouched',
        "const b = pm.response.json();",
        "pm.expect(b.title).to.eql('Newman flow feed renamed');",
        "pm.expect(b.description).to.eql('Changed by Newman');",
        "pm.expect(b.config.targetCatalog).to.eql(pm.collectionVariables.get('catalog_id'));",
        "pm.expect(String(b.targetSchema)).to.eql(pm.collectionVariables.get('publication_schema_id'));"),
        body={'title': 'Newman flow feed renamed', 'description': 'Changed by Newman'}),
    req('DELETE /api/harvest/feeds/{id} (non-admin) is refused', 'DELETE', f'{F}/{{{{feed_id}}}}', REFUSED_ADMIN, who=USER),
    req('DELETE /api/harvest/feeds/{id} removes it', 'DELETE', f'{F}/{{{{feed_id}}}}', status(204)),
    req('GET /api/harvest/feeds/{id}/status after the delete is 404', 'GET', f'{F}/{{{{feed_id}}}}/status', status(404) + t(
        'the error names the feed', "pm.expect(pm.response.json().error).to.include('does not exist');")),
    req('DELETE /api/harvest/feeds/{id} again is 404', 'DELETE', f'{F}/{{{{feed_id}}}}', status(404)),
]})

# 40 feed consumers ------------------------------------------------------------
C = f'{OC}/catalogs/{{{{catalog_slug}}}}/consumers'
CI = C + '/{{consumer_id}}'
folders.append({'name': '40 feed consumer: create, key, revoke, disable', 'item': [
    req('GET consumers of the new catalogue is empty', 'GET', C, status(200) + t(
        'no consumers yet', "pm.expect(pm.response.json().results).to.eql([]);")),
    req('POST consumers (non-admin) is refused', 'POST', C, REFUSED_ADMIN, who=USER, body={'name': 'x', 'contact': 'x@example.org'}),
    req('POST consumers creates one', 'POST', C, status(201) + t(
        'an enabled consumer without keys on this catalogue',
        "const b = pm.response.json();",
        "pm.expect(b.name).to.eql('Newman consumer');",
        "pm.expect(b.catalog).to.eql(pm.collectionVariables.get('catalog_id'));",
        "pm.expect(b.enabled).to.eql(true);",
        "pm.expect(b.keys).to.eql([]);",
        "pm.expect(b.account).to.match(/^feed-/);",
        "pm.collectionVariables.set('consumer_id', b.id);"),
        body={'name': 'Newman consumer', 'contact': 'feeds@example.org'}),
    req('POST consumers/{id}/keys (non-admin) is refused', 'POST', CI + '/keys', REFUSED_ADMIN, who=USER, body={'label': 'x'}),
    req('POST consumers/{id}/keys issues a key', 'POST', CI + '/keys', status(201) + t(
        'the secret is shown once, the stored key has a label and no secret',
        "const b = pm.response.json();",
        "pm.expect(b.key).to.match(new RegExp('^oc_' + pm.collectionVariables.get('consumer_id') + '\\\\.'));",
        "pm.expect(b.consumer.keys).to.have.lengthOf(1);",
        "const k = b.consumer.keys[0];",
        "pm.expect(k.label).to.eql('newman key');",
        "pm.expect(JSON.stringify(b.consumer)).to.not.include(b.key.split('.').pop());",
        "pm.collectionVariables.set('key_id', k.id);"),
        body={'label': 'newman key'}),
    req('GET consumers lists the consumer with its key', 'GET', C, status(200) + t(
        'one consumer, one key',
        "const r = pm.response.json().results;",
        "pm.expect(r).to.have.lengthOf(1);",
        "pm.expect(r[0].keys.map(k => k.id)).to.include(pm.collectionVariables.get('key_id'));")),
    req('PUT consumers/{id}/signed-in-readers switches it on', 'PUT', CI + '/signed-in-readers', status(200) + t(
        'the consumer acts for signed-in readers', "pm.expect(pm.response.json().actForSignedInReaders).to.eql(true);"),
        body={'actForSignedInReaders': True}),
    req('POST consumers/{id}/keys/{keyId}/revoke revokes the key', 'POST', CI + '/keys/{{key_id}}/revoke', status(200) + t(
        'the key is marked revoked',
        "const k = pm.response.json().keys.find(k => k.id === pm.collectionVariables.get('key_id'));",
        "pm.expect(k, 'key still listed').to.be.an('object');",
        "pm.expect(k.revokedAt, 'revokedAt').to.be.a('string').and.not.empty;")),
    req('POST consumers/{id}/disable (non-admin) is refused', 'POST', CI + '/disable', REFUSED_ADMIN, who=USER),
    req('POST consumers/{id}/disable disables it', 'POST', CI + '/disable', status(200) + t(
        'the consumer is disabled', "pm.expect(pm.response.json().enabled).to.eql(false);")),
]})

# 50 publication state ---------------------------------------------------------
P = f'{OC}/publications/{{{{publication_id}}}}'
folders.append({'name': '50 publication: visibility, list, publish and withdraw guards, purge', 'item': [
    req('create a draft publication', 'POST', f'{OR}/objects/publication/publication', status(201) + t(
        'a draft', "const b = pm.response.json();", "pm.expect(b.status).to.eql('draft');",
        "pm.collectionVariables.set('publication_id', b.id);"),
        body={'title': 'Newman flow publication', 'summary': 'Seeded draft', 'description': 'Seeded by the flows collection'}),
    req('GET visibility (admin): a draft the admin may publish', 'GET', P + '/visibility', status(200) + t(
        'draft, publishable, listed, no documents',
        "const b = pm.response.json();",
        "pm.expect(b.state).to.eql('draft');",
        "pm.expect(b.canPublish).to.eql(true);",
        "pm.expect(b.unlisted).to.eql(false);",
        "pm.expect(b.documents).to.eql(0);")),
    req('GET visibility (non-admin): may not publish or change', 'GET', P + '/visibility', status(200) + t(
        'no rights for the non-admin',
        "const b = pm.response.json();",
        "pm.expect(b.canPublish).to.eql(false);",
        "pm.expect(b.canUpdate).to.eql(false);"), who=USER),
    req('POST publish (non-admin) is refused', 'POST', P + '/publish', status(403) + t(
        'forbidden', "pm.expect(pm.response.json().error).to.eql('forbidden');"), who=USER, body={}),
    req('POST publish without documents is 409 no-documents', 'POST', P + '/publish', status(409) + t(
        'publishing needs a document', "pm.expect(pm.response.json().error).to.eql('no-documents');"), body={}),
    req('POST unlist (non-admin) is refused', 'POST', P + '/unlist', status(403), who=USER, body={}),
    req('POST unlist hides it from lists', 'POST', P + '/unlist', status(200) + t(
        'unlisted', "pm.expect(pm.response.json().unlisted).to.eql(true);"), body={}),
    req('GET visibility shows it unlisted', 'GET', P + '/visibility', status(200) + t(
        'unlisted is stored', "pm.expect(pm.response.json().unlisted).to.eql(true);")),
    req('POST list lists it again', 'POST', P + '/list', status(200) + t(
        'listed', "pm.expect(pm.response.json().unlisted).to.eql(false);"), body={}),
    req('GET visibility shows it listed again', 'GET', P + '/visibility', status(200) + t(
        'listed is stored', "pm.expect(pm.response.json().unlisted).to.eql(false);")),
    req('POST withdraw without a reason is 400', 'POST', P + '/withdraw', status(400) + t(
        'reason-missing', "pm.expect(pm.response.json().error).to.eql('reason-missing');"), body={}),
    req('POST withdraw on a draft is 409 wrong-state', 'POST', P + '/withdraw', status(409) + t(
        'only a published publication can be withdrawn',
        "const b = pm.response.json();", "pm.expect(b.error).to.eql('wrong-state');", "pm.expect(b.state).to.eql('draft');"),
        body={'reason': 'Newman withdraw check'}),
    req('DELETE draft (non-admin) is refused', 'DELETE', P + '/draft', status(403) + t(
        'forbidden', "pm.expect(pm.response.json().error).to.eql('forbidden');"), who=USER),
    req('DELETE draft purges the draft', 'DELETE', P + '/draft', status(200) + t(
        'the publication is removed',
        "const r = pm.response.json().removed;",
        "pm.expect(r).to.have.lengthOf(1);",
        "pm.expect(r[0].kind).to.eql('publication');",
        "pm.expect(r[0].id).to.eql(pm.collectionVariables.get('publication_id'));")),
    req('DELETE draft again is 404', 'DELETE', P + '/draft', status(404) + t(
        'not-found', "pm.expect(pm.response.json().error).to.eql('not-found');")),
    req('GET visibility after the purge is 404', 'GET', P + '/visibility', status(404)),
]})

# 60 public themes and glossary ------------------------------------------------
items = []
for schema, api, title in [('theme', 'themes', 'Newman theme'), ('glossary', 'glossary', 'Newman term')]:
    var = f'{schema}_id'
    items += [
        req(f'create a {schema}', 'POST', f'{OR}/objects/publication/{schema}', status(201) + t(
            'stored', f"pm.collectionVariables.set('{var}', pm.response.json().id);"),
            body={'title': title, 'summary': 'Seeded', 'description': 'Seeded by the flows collection'}),
        req(f'GET /api/{api}/{{id}} serves it to anonymous readers', 'GET', f'{OC}/{api}/{{{{{var}}}}}', status(200) + t(
            'the stored fields',
            "const b = pm.response.json();",
            f"pm.expect(b.id).to.eql(pm.collectionVariables.get('{var}'));",
            f"pm.expect(b.title).to.eql('{title}');",
            "pm.expect(b.summary).to.eql('Seeded');"), who=None),
        req(f'GET /api/{api} lists it', 'GET', f'{OC}/{api}?_limit=200', status(200) + t(
            'in the public list',
            f"pm.expect(pm.response.json().results.map(x => x.id)).to.include(pm.collectionVariables.get('{var}'));"), who=None),
    ]
    if schema == 'theme':
        items.append(req('GET /api/themes/{id}/publications is an empty page', 'GET', f'{OC}/themes/{{{{theme_id}}}}/publications', status(200) + t(
            'no publications in the new theme', "const b = pm.response.json();", "pm.expect(b.results).to.eql([]);", "pm.expect(b.total).to.eql(0);"), who=None))
    items += [
        req(f'delete the {schema}', 'DELETE', f'{OR}/objects/publication/{schema}/{{{{{var}}}}}', status(204)),
        req(f'GET /api/{api}/{{id}} after the delete is 404', 'GET', f'{OC}/{api}/{{{{{var}}}}}', status(404), who=None),
    ]
folders.append({'name': '60 public themes and glossary serve seeded objects', 'item': items})

# 70 retention defaults --------------------------------------------------------
R = f'{OC}/retention/defaults'
folders.append({'name': '70 retention defaults: read and write back', 'item': [
    req('GET retention defaults', 'GET', R, status(200) + t(
        'defaults and a warning window',
        "const b = pm.response.json();",
        "pm.expect(b.defaults).to.be.an('array');",
        "pm.expect(b.warningWindowDays).to.be.a('number');",
        "pm.collectionVariables.set('retention_defaults', JSON.stringify({defaults: b.defaults}));")),
    req('POST retention defaults (non-admin) is refused', 'POST', R, REFUSED_ADMIN, who=USER, body={'defaults': []}),
    req('POST retention defaults writes the same set back', 'POST', R, status(200) + t(
        'the stored set equals what was read',
        "const sent = JSON.parse(pm.collectionVariables.get('retention_defaults'));",
        "pm.expect(pm.response.json().defaults).to.eql(sent.defaults);"), body='{{retention_defaults}}'),
]})

# 90 cleanup -------------------------------------------------------------------
folders.append({'name': '90 cleanup', 'item': [
    req('delete the catalogue of this run', 'DELETE', f'{OR}/objects/publication/catalog/{{{{catalog_id}}}}', status(204)),
    req('GET /api/catalogi/{slug} after the delete is 404', 'GET', f'{OC}/catalogi/{{{{catalog_slug}}}}', status(404) + t(
        'catalog not found', "pm.expect(pm.response.json().message).to.eql('Catalog not found');"), who=None),
]})

coll = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'opencatalogi-api-flows')),
             'name': 'OpenCatalogi API: seeded success paths per resource',
             'description': 'Creates its own catalogue, listing, harvest feed, feed consumer, publication, theme and glossary term, walks each through read, update and delete (or its lifecycle moves) as admin, asserts the stored state after every write, and checks the non-admin and anonymous refusals on the real objects. 00 setup creates its own user and app passwords; 90 cleanup removes the catalogue; 99 teardown revokes the app passwords. Nothing depends on demo data.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in (
        'run', 'register_id', 'publication_schema_id', 'catalog_id', 'catalog_slug', 'listing_id', 'feed_id',
        'consumer_id', 'key_id', 'publication_id', 'theme_id', 'glossary_id', 'retention_defaults')],
}
out = f'{REPO}/tests/integration/opencatalogi-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in coll['item']), 'requests')
