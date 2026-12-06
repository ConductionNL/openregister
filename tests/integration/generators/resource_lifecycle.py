import json, sys
API = '{{baseUrl}}/index.php/apps/openregister/api'
H = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"}, {"key": "Content-Type", "value": "application/json"}]

def req(name, method, url, body=None, tests=(), pre=()):
    r = {"method": method, "header": H, "url": url}
    if body is not None:
        r["body"] = {"mode": "raw", "raw": body if isinstance(body, str) else json.dumps(body)}
    ev = [{"listen": "test", "script": {"type": "text/javascript", "exec": list(tests)}}]
    if pre:
        ev.insert(0, {"listen": "prerequest", "script": {"type": "text/javascript", "exec": list(pre)}})
    return {"name": name, "event": ev, "request": r}

# unwrap: views answer {view: {...}}
UNWRAP = "const unwrap = (b) => (b && typeof b === 'object' && !Array.isArray(b) && b.view && b.view.id !== undefined) ? b.view : b;"
LIST = "const rows = (b) => Array.isArray(b) ? b : (b.results || b.views || b.items || b.data || []);"

# group: key, path, label field, create body, update body (strings with {{vars}}), create statuses
GROUPS = [
    ("register", "registers", "title", '{"title": "Lifecycle register {{runId}}", "slug": "lifecycle-reg-{{runId}}"}', '{"title": "Lifecycle register {{runId}} renamed", "slug": "lifecycle-reg-{{runId}}"}', [201]),
    ("schema", "schemas", "title", '{"title": "Lifecycle schema {{runId}}", "slug": "lifecycle-sch-{{runId}}", "properties": {"name": {"type": "string"}}}', '{"title": "Lifecycle schema {{runId}} renamed", "slug": "lifecycle-sch-{{runId}}", "properties": {"name": {"type": "string"}}}', [201]),
    ("source", "sources", "title", '{"title": "Lifecycle source {{runId}}", "type": "api"}', '{"title": "Lifecycle source {{runId}} renamed", "type": "api"}', [200, 201]),
    ("configuration", "configurations", "title", '{"title": "Lifecycle configuration {{runId}}"}', '{"title": "Lifecycle configuration {{runId}} renamed"}', [201]),
    ("application", "applications", "name", '{"name": "Lifecycle application {{runId}}"}', '{"name": "Lifecycle application {{runId}} renamed"}', [201]),
    ("agent", "agents", "name", '{"name": "Lifecycle agent {{runId}}"}', '{"name": "Lifecycle agent {{runId}} renamed"}', [201]),
    ("endpoint", "endpoints", "name", '{"name": "Lifecycle endpoint {{runId}}", "endpoint": "lifecycle/{{runId}}"}', '{"name": "Lifecycle endpoint {{runId}} renamed", "endpoint": "lifecycle/{{runId}}"}', [201]),
    ("mapping", "mappings", "name", '{"name": "Lifecycle mapping {{runId}}"}', '{"name": "Lifecycle mapping {{runId}} renamed"}', [201]),
    ("consumer", "consumers", "name", '{"name": "Lifecycle consumer {{runId}}"}', '{"name": "Lifecycle consumer {{runId}} renamed"}', [201]),
    ("view", "views", "name", '{"name": "Lifecycle view {{runId}}", "query": {"registers": [{{registerId}}]}}', '{"name": "Lifecycle view {{runId}} renamed", "query": {"registers": [{{registerId}}]}}', [201]),
    ("recordTemplate", "record-templates", "name", '{"name": "Lifecycle template {{runId}}", "register": {{registerId}}, "schema": {{schemaId}}}', '{"name": "Lifecycle template {{runId}} renamed", "register": {{registerId}}, "schema": {{schemaId}}}', [201], "uuid"),
    ("exportProfile", "export-profiles", "name", '{"name": "Lifecycle export {{runId}}", "registerId": {{registerId}}, "schemaId": {{schemaId}}, "fields": ["name"]}', '{"name": "Lifecycle export {{runId}} renamed", "registerId": {{registerId}}, "schemaId": {{schemaId}}, "fields": ["name"]}', [201]),
]

def group_folder(i, g):
    key, path, label, create, update, cstat = g[:6]
    addr = g[6] if len(g) > 6 else 'id'  # record templates are addressed by uuid
    var = 'lc' + key[0].upper() + key[1:] + 'Id'
    url = f"{API}/{path}"
    one = f"{url}/{{{{{var}}}}}"
    items = []
    items.append(req(f"{path}: create", "POST", url, create, [
        UNWRAP,
        f"pm.test('{path}: create answers {' or '.join(map(str,cstat))}', () => pm.expect({cstat}).to.include(pm.response.code));",
        "const created = unwrap(pm.response.json());",
        f"pm.test('{path}: create answers an id and the {label}', () => {{ pm.expect(created.id).to.not.be.undefined; pm.expect(created.{label}).to.include('Lifecycle'); }});",
        f"pm.collectionVariables.set('{var}', created.{addr});",
    ]))
    items.append(req(f"{path}: read", "GET", one, None, [
        UNWRAP,
        f"pm.test('{path}: read answers 200', () => pm.response.to.have.status(200));",
        f"pm.test('{path}: read answers the created record', () => {{ const b = unwrap(pm.response.json()); pm.expect(String(b.{addr})).to.eql(String(pm.collectionVariables.get('{var}'))); pm.expect(b.{label}).to.not.include('renamed'); }});",
    ]))
    items.append(req(f"{path}: list", "GET", url + "?_limit=1000&limit=1000", None, [
        LIST,
        f"pm.test('{path}: list answers 200', () => pm.response.to.have.status(200));",
        f"pm.test('{path}: list holds the created record', () => pm.expect(rows(pm.response.json()).map(r => String(r.{addr}))).to.include(String(pm.collectionVariables.get('{var}'))));",
    ]))
    items.append(req(f"{path}: update", "PUT", one, update, [
        UNWRAP,
        f"pm.test('{path}: update answers 200', () => pm.response.to.have.status(200));",
        f"pm.test('{path}: update answers the new {label}', () => pm.expect(unwrap(pm.response.json()).{label}).to.include('renamed'));",
    ]))
    items.append(req(f"{path}: read after update", "GET", one, None, [
        UNWRAP,
        f"pm.test('{path}: the update is stored', () => pm.expect(unwrap(pm.response.json()).{label}).to.include('renamed'));",
    ]))
    items.append(req(f"{path}: delete", "DELETE", one, None, [
        f"pm.test('{path}: delete answers 200 or 204', () => pm.expect([200, 204]).to.include(pm.response.code));",
    ]))
    items.append(req(f"{path}: read after delete", "GET", one, None, [
        f"pm.test('{path}: a deleted record answers 404', () => pm.response.to.have.status(404));",
    ]))
    items.append(req(f"{path}: list after delete", "GET", url + "?_limit=1000&limit=1000", None, [
        LIST,
        f"pm.test('{path}: list no longer holds the record', () => pm.expect(rows(pm.response.json()).map(r => String(r.{addr}))).to.not.include(String(pm.collectionVariables.get('{var}'))));",
    ]))
    return {"name": f"{i:02d} - {path}", "item": items}

setup = {"name": "00 - setUp", "item": [
    req("setUp: a register for the dependent groups", "POST", f"{API}/registers",
        '{"title": "Lifecycle fixture register {{runId}}", "slug": "lifecycle-fixture-{{runId}}"}',
        ["pm.test('fixture register created', () => pm.response.to.have.status(201));",
         "pm.collectionVariables.set('registerId', pm.response.json().id);"],
        pre=["pm.collectionVariables.set('runId', String(Date.now()));"]),
    req("setUp: a schema for the dependent groups", "POST", f"{API}/schemas",
        '{"title": "Lifecycle fixture schema {{runId}}", "slug": "lifecycle-fixture-sch-{{runId}}", "properties": {"name": {"type": "string"}, "note": {"type": "string"}}}',
        ["pm.test('fixture schema created', () => pm.response.to.have.status(201));",
         "pm.collectionVariables.set('schemaId', pm.response.json().id);"]),
    req("setUp: link the schema to the register", "PUT", f"{API}/registers/{{{{registerId}}}}",
        '{"title": "Lifecycle fixture register {{runId}}", "slug": "lifecycle-fixture-{{runId}}", "schemas": [{{schemaId}}]}',
        ["pm.test('schema linked', () => { pm.response.to.have.status(200); pm.expect(pm.response.json().schemas.map(String)).to.include(String(pm.collectionVariables.get('schemaId'))); });"]),
]}

OBJ = f"{API}/objects/{{{{registerId}}}}/{{{{schemaId}}}}"
objects = {"name": f"{len(GROUPS)+1:02d} - objects", "item": [
    req("objects: create", "POST", OBJ, '{"name": "Lifecycle object", "note": "first"}', [
        "pm.test('objects: create answers 201', () => pm.response.to.have.status(201));",
        "const o = pm.response.json();",
        "pm.test('objects: create answers the uuid and the values', () => { pm.expect(o.id).to.be.a('string'); pm.expect(o.name).to.eql('Lifecycle object'); });",
        "pm.collectionVariables.set('objectId', o.id);"]),
    req("objects: read", "GET", OBJ + "/{{objectId}}", None, [
        "pm.test('objects: read answers 200', () => pm.response.to.have.status(200));",
        "pm.test('objects: read answers the stored values', () => { const o = pm.response.json(); pm.expect(o.id).to.eql(pm.collectionVariables.get('objectId')); pm.expect(o.note).to.eql('first'); });"]),
    req("objects: list", "GET", OBJ + "?_limit=100", None, [
        "pm.test('objects: list answers 200', () => pm.response.to.have.status(200));",
        "pm.test('objects: list holds the object', () => pm.expect(pm.response.json().results.map(r => r.id)).to.include(pm.collectionVariables.get('objectId')));"]),
    req("objects: update", "PUT", OBJ + "/{{objectId}}", '{"name": "Lifecycle object", "note": "second"}', [
        "pm.test('objects: update answers 200', () => pm.response.to.have.status(200));",
        "pm.test('objects: update answers the new value', () => pm.expect(pm.response.json().note).to.eql('second'));"]),
    req("objects: patch", "PATCH", OBJ + "/{{objectId}}", '{"note": "third"}', [
        "pm.test('objects: patch answers 200', () => pm.response.to.have.status(200));",
        "pm.test('objects: patch changes only the sent property', () => { const o = pm.response.json(); pm.expect(o.note).to.eql('third'); pm.expect(o.name).to.eql('Lifecycle object'); });"]),
    req("objects: read after update", "GET", OBJ + "/{{objectId}}", None, [
        "pm.test('objects: the patch is stored', () => pm.expect(pm.response.json().note).to.eql('third'));"]),
    req("objects: delete", "DELETE", OBJ + "/{{objectId}}", None, [
        "pm.test('objects: delete answers 200 or 204', () => pm.expect([200, 204]).to.include(pm.response.code));"]),
    req("objects: read after delete", "GET", OBJ + "/{{objectId}}", None, [
        "pm.test('objects: a deleted object answers 404', () => pm.response.to.have.status(404));"]),
    req("objects: list after delete", "GET", OBJ + "?_limit=100", None, [
        "pm.test('objects: list no longer holds the object', () => pm.expect(pm.response.json().results.map(r => r.id)).to.not.include(pm.collectionVariables.get('objectId')));"]),
]}

checks = {"name": f"{len(GROUPS)+2:02d} - defects this collection found", "item": [
    req("sources: create without a type is refused, not a 500", "POST", f"{API}/sources", '{"title": "Lifecycle source without type"}', [
        "pm.test('answers 422 naming type', () => { pm.response.to.have.status(422); pm.expect(pm.response.json().field).to.eql('type'); });"]),
    req("sources: create without a title is refused, not a 500", "POST", f"{API}/sources", '{"type": "api"}', [
        "pm.test('answers 422 naming title', () => { pm.response.to.have.status(422); pm.expect(pm.response.json().field).to.eql('title'); });"]),
    req("views: create with an empty query is stored, not a 500", "POST", f"{API}/views", '{"name": "Lifecycle view with an empty query {{runId}}", "query": {}}', [
        "pm.test('answers 201', () => pm.response.to.have.status(201));",
        "pm.collectionVariables.set('lcEmptyViewId', pm.response.json().view.id);"]),
    req("views: delete the empty-query view", "DELETE", f"{API}/views/{{{{lcEmptyViewId}}}}", None, [
        "pm.test('answers 200 or 204', () => pm.expect([200, 204]).to.include(pm.response.code));"]),
] + [
    req(f"{path}: a paging or unknown parameter is no column", "GET", f"{API}/{path}?limit=5&_page=1&noSuchColumn=1", None, [
        f"pm.test('{path}: answers 200 with a list', () => {{ pm.response.to.have.status(200); pm.expect(pm.response.json().results).to.be.an('array'); }});"])
    for path in ["sources", "configurations", "applications", "consumers", "webhooks", "registers", "schemas", "organisations"]
]}

teardown = {"name": "99 - tearDown", "item": [
    req("tearDown: the fixture schema", "DELETE", f"{API}/schemas/{{{{schemaId}}}}", None,
        ["pm.test('fixture schema removed', () => pm.expect([200, 204, 404]).to.include(pm.response.code));"]),
    req("tearDown: the fixture register", "DELETE", f"{API}/registers/{{{{registerId}}}}", None,
        ["pm.test('fixture register removed', () => pm.expect([200, 204, 404]).to.include(pm.response.code));"]),
]}

coll = {
    "info": {"name": "OpenRegister resource lifecycle", "_postman_id": "8a1c0f6e-3d52-4c1b-9e47-resource-life",
             "description": "Full create, read, list, update, delete lifecycle per API resource group: registers, schemas, sources, configurations, applications, agents, endpoints, mappings, consumers, views, record templates, export profiles and objects. Each group creates one record, reads it, finds it in the list, updates it and reads the update back, deletes it, and then gets 404 and no list entry. The fixture register and schema are removed at the end. A last folder pins the three defects the first live run found: a source without title or type, a view with an empty query, and a list read whose query string names no column all answered 500. Generated by tests/integration/generators/resource_lifecycle.py.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "auth": {"type": "basic", "basic": [{"key": "username", "value": "{{username}}", "type": "string"}, {"key": "password", "value": "{{password}}", "type": "string"}]},
    "variable": [{"key": "baseUrl", "value": "http://localhost", "type": "string"}, {"key": "username", "value": "admin", "type": "string"}, {"key": "password", "value": "admin", "type": "string"}],
    "item": [setup] + [group_folder(i + 1, g) for i, g in enumerate(GROUPS)] + [objects, checks, teardown],
}
json.dump(coll, open(sys.argv[1], 'w'), indent='\t')
open(sys.argv[1], 'a').write('\n')
