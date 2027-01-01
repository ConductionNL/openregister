"""Generate openregister-performance-baseline.postman_collection.json.

Response-time thresholds from openspec/specs/api-test-coverage/spec.md
(Requirement: Performance baseline tests with response time thresholds).
Every measured request is sent once untimed first, so a cold cache or
opcache compile is not what the threshold judges.

Usage: python3 performance_baseline.py <output.json>
"""
import json
import sys

API = '{{baseUrl}}/index.php/apps/openregister/api'
H = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"}, {"key": "Content-Type", "value": "application/json"}]
SETTINGS_READS = [
    "", "/integrations", "/action-rights", "/stats", "/search-backend", "/translation", "/search", "/rbac",
    "/multitenancy", "/organisation", "/llm", "/database", "/files", "/files/stats", "/objects/vectorize",
    "/objects", "/retention", "/audit-aggregation", "/load-shedding", "/load", "/version", "/api-tokens",
    "/statistics", "/cache", "/cache/warmup-interval", "/api-versions", "/archival", "/edepot",
]


def req(name, method, url, body=None, tests=(), pre=()):
    r = {"method": method, "header": H, "url": url}
    if body is not None:
        r["body"] = {"mode": "raw", "raw": body}
    ev = [{"listen": "test", "script": {"type": "text/javascript", "exec": list(tests)}}]
    if pre:
        ev.insert(0, {"listen": "prerequest", "script": {"type": "text/javascript", "exec": list(pre)}})
    return {"name": name, "event": ev, "request": r}


def timed(name, url, limit_ms, extra=()):
    """A warm-up request, then the same request under its threshold."""
    return [
        req(f"warm-up: {name}", "GET", url, None, [
            f"pm.test('warm-up: {name} answers 200', () => pm.response.to.have.status(200));"]),
        req(name, "GET", url, None, [
            f"pm.test('{name}: answers 200', () => pm.response.to.have.status(200));",
            f"pm.test('{name}: under {limit_ms} ms', () => pm.expect(pm.response.responseTime).to.be.below({limit_ms}));",
            f"console.log('baseline', '{name}', pm.response.responseTime + ' ms (threshold {limit_ms})');",
        ] + list(extra)),
    ]


OBJ = f"{API}/objects/{{{{registerId}}}}"
setup = {"name": "00 - setUp", "item": [
    req("setUp: a register", "POST", f"{API}/registers",
        '{"title": "Performance baseline {{runId}}", "slug": "perf-baseline-{{runId}}"}',
        ["pm.test('register created', () => pm.response.to.have.status(201));",
         "pm.collectionVariables.set('registerId', pm.response.json().id);"],
        pre=["pm.collectionVariables.set('runId', String(Date.now()));"]),
    req("setUp: a person schema", "POST", f"{API}/schemas",
        '{"title": "Performance person {{runId}}", "slug": "perf-person-{{runId}}", "properties": {"name": {"type": "string"}}}',
        ["pm.test('person schema created', () => pm.response.to.have.status(201));",
         "pm.collectionVariables.set('personSchemaId', pm.response.json().id);"]),
    req("setUp: a case schema that refers to a person", "POST", f"{API}/schemas",
        '{"title": "Performance case {{runId}}", "slug": "perf-case-{{runId}}", "properties": {"title": {"type": "string"}, "contact": {"type": "string", "format": "uuid", "$ref": "perf-person-{{runId}}", "objectConfiguration": {"handling": "related-object"}}}}',
        ["pm.test('case schema created', () => pm.response.to.have.status(201));",
         "pm.collectionVariables.set('caseSchemaId', pm.response.json().id);"]),
    req("setUp: link both schemas", "PUT", f"{API}/registers/{{{{registerId}}}}",
        '{"title": "Performance baseline {{runId}}", "slug": "perf-baseline-{{runId}}", "schemas": [{{personSchemaId}}, {{caseSchemaId}}]}',
        ["pm.test('schemas linked', () => pm.expect(pm.response.json().schemas.length).to.eql(2));"]),
    req("setUp: a person", "POST", f"{OBJ}/{{{{personSchemaId}}}}", '{"name": "Noor Yilmaz"}',
        ["pm.test('person created', () => pm.response.to.have.status(201));",
         "pm.collectionVariables.set('personId', pm.response.json().id);"]),
    req("setUp: twelve cases with a contact", "POST", f"{API}/bulk/{{{{registerId}}}}/{{{{caseSchemaId}}}}/save", "{{bulkBody}}",
        ["pm.test('twelve cases saved', () => { pm.expect([200, 201]).to.include(pm.response.code); });"],
        pre=["const objects = [];",
             "for (let i = 1; i <= 12; i++) { objects.push({ title: 'baseline case ' + String(i).padStart(2, '0'), contact: pm.collectionVariables.get('personId') }); }",
             "pm.collectionVariables.set('bulkBody', JSON.stringify({ objects }));"]),
    req("setUp: find one case", "GET", f"{OBJ}/{{{{caseSchemaId}}}}?_limit=1", None,
        ["pm.test('a case to read', () => pm.expect(pm.response.json().results.length).to.eql(1));",
         "pm.collectionVariables.set('caseId', pm.response.json().results[0].id);"]),
]}

measured = {"name": "01 - thresholds", "item":
    timed("single object read", f"{OBJ}/{{{{caseSchemaId}}}}/{{{{caseId}}}}", 500)
    + timed("list of 10", f"{OBJ}/{{{{caseSchemaId}}}}?_limit=10", 2000,
            ["pm.test('list of 10: ten results', () => pm.expect(pm.response.json().results.length).to.eql(10));"])
    + timed("list of 10 with extends", f"{OBJ}/{{{{caseSchemaId}}}}?_limit=10&_extend=contact", 5000,
            ["pm.test('list of 10 with extends: the contact is expanded', () => pm.expect(pm.response.json().results[0].contact.name).to.eql('Noor Yilmaz'));"])
    + timed("search", f"{API}/search?query=baseline", 3000)
    + [r for path in SETTINGS_READS for r in timed(f"settings read {('/api/settings' + path)}", f"{API}/settings{path}", 1000)]
}

teardown = {"name": "99 - tearDown", "item": [
    req("tearDown: the cases", "POST", f"{API}/bulk/{{{{registerId}}}}/{{{{caseSchemaId}}}}/delete", "{{deleteBody}}",
        ["pm.test('cases removed', () => pm.expect([200, 204]).to.include(pm.response.code));"],
        pre=["pm.sendRequest({ url: pm.variables.replaceIn('{{baseUrl}}/index.php/apps/openregister/api/objects/{{registerId}}/{{caseSchemaId}}?_limit=100'), method: 'GET', header: { 'OCS-APIRequest': 'true', Accept: 'application/json' }, auth: { type: 'basic', basic: [{ key: 'username', value: pm.variables.get('username') }, { key: 'password', value: pm.variables.get('password') }] } }, (err, res) => {",
             "  const uuids = err ? [] : res.json().results.map(r => r.id);",
             "  pm.collectionVariables.set('deleteBody', JSON.stringify({ uuids }));",
             "});"]),
    req("tearDown: the person", "DELETE", f"{OBJ}/{{{{personSchemaId}}}}/{{{{personId}}}}", None,
        ["pm.test('person removed', () => pm.expect([200, 204, 404]).to.include(pm.response.code));"]),
    req("tearDown: the case schema", "DELETE", f"{API}/schemas/{{{{caseSchemaId}}}}", None,
        ["pm.test('case schema removed', () => pm.expect([200, 204, 404]).to.include(pm.response.code));"]),
    req("tearDown: the person schema", "DELETE", f"{API}/schemas/{{{{personSchemaId}}}}", None,
        ["pm.test('person schema removed', () => pm.expect([200, 204, 404]).to.include(pm.response.code));"]),
    req("tearDown: the register", "DELETE", f"{API}/registers/{{{{registerId}}}}", None,
        ["pm.test('register removed', () => pm.expect([200, 204, 404]).to.include(pm.response.code));"]),
]}

coll = {
    "info": {"name": "OpenRegister performance baseline", "_postman_id": "5d0e8b9a-7c1f-4e22-a3b6-perf-baseline",
             "description": "Response-time thresholds from the api-test-coverage spec: a single object read under 500 ms, a list of 10 under 2 s, a list of 10 with a related object expanded under 5 s, search under 3 s and every settings read under 1 s. Each measured request is sent once untimed first. Numbers count on a production-like stack (nginx, php-fpm with opcache, MariaDB or PostgreSQL, APCu and Redis), not on php -S. Generated by tests/integration/generators/performance_baseline.py.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "auth": {"type": "basic", "basic": [{"key": "username", "value": "{{username}}", "type": "string"}, {"key": "password", "value": "{{password}}", "type": "string"}]},
    "variable": [{"key": "baseUrl", "value": "http://localhost", "type": "string"}, {"key": "username", "value": "admin", "type": "string"}, {"key": "password", "value": "admin", "type": "string"}],
    "item": [setup, measured, teardown],
}
with open(sys.argv[1], 'w') as out:
    json.dump(coll, out, indent='\t')
    out.write('\n')
