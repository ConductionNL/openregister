#!/usr/bin/env python3
"""Generate launchpad-api-config-saves-depth.postman_collection.json.

Usage: gen_lp_config_puts.py <out-path>
Depth for the three thinnest admin saves: PUT /api/store/config (partial update, clear,
the token is never echoed), PUT /api/profile-fields/definitions (round trip, every
validation refusal, replace with an empty list) and POST /api/setup/config (dataset
choice, unknown and non-string datasets refused, no key leaves the config unchanged).
Cookies are disabled so the basic-auth user is the one that counts.
"""
import json
import sys

BASE = "{{baseUrl}}/index.php/apps/launchpad/api"
ZERO = "00000000-0000-0000-0000-000000000000"


def auth(user):
    return {"type": "basic", "basic": [
        {"key": "username", "value": "{{%sUser}}" % user},
        {"key": "password", "value": "{{%sPassword}}" % user}]}


def req(name, method, path, tests, body=None, who="admin", anon=False, pre=None):
    r = {"method": method,
         "header": [{"key": "OCS-APIRequest", "value": "true"},
                    {"key": "Accept", "value": "application/json"},
                    {"key": "Content-Type", "value": "application/json"}],
         "url": path if path.startswith("{{baseUrl}}") else BASE + path}
    if body is not None:
        r["body"] = {"mode": "raw", "raw": json.dumps(body)}
    if not anon:
        r["auth"] = auth(who)
    ev = [{"listen": "test", "script": {"type": "text/javascript", "exec": tests}}]
    if pre:
        ev.insert(0, {"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre}})
    return {"name": name, "request": r, "event": ev,
            "protocolProfileBehavior": {"disableCookies": True}}


def status(code):
    return 'pm.test("answers %d", function () {\n  pm.response.to.have.status(%d);\n});' % (code, code)


def js(name, body):
    return 'pm.test(%s, function () {\n%s\n});' % (json.dumps(name), body)


def setvar(var, expr):
    return 'pm.collectionVariables.set(%s, %s);' % (json.dumps(var), expr)


def folder(name, items):
    return {"name": name, "item": items}


def refused(name, method, path, body=None, who="regular", code=403, anon=False):
    return req(name, method, path, [status(code), js("answers a refusal and no dashboard", "  var b = pm.response.json();\n  pm.expect(b.dashboard).to.equal(undefined);\n  pm.expect(b.translation).to.equal(undefined);")], body=body, who=who, anon=anon)





ST = "/store/config"
PF = "/profile-fields/definitions"
SU = "/setup/config"

def store_put(name, body, tests):
    return req(name, "PUT", ST, [status(200), js(name, tests)], body=body)

def store_get(name, tests):
    return req(name, "GET", ST, [status(200), js(name, tests)])

def pf_refused(name, fields, message):
    return req(name, "PUT", PF, [status(400), js("names the cause", "  pm.expect(pm.response.json().error).to.equal(%s);\n  pm.expect(pm.response.json().fields).to.equal(undefined);" % json.dumps(message))], body={"fields": fields})

def field(key="nmk1", label="Newman field", type="text", **more):
    d = {"key": key, "label": label, "type": type}
    d.update(more)
    return d

items = [
    folder("store config", [
        store_put("saving every registry field answers the stored config", {"registryUrl": "https://example.org/newman-registry", "registryToken": "tok-newman-secret", "registryRegister": "newman-r1", "registryName": "Newman registry"},
                  "  var b = pm.response.json();\n  pm.expect(b.registryUrl).to.equal('https://example.org/newman-registry');\n  pm.expect(b.registryRegister).to.equal('newman-r1');\n  pm.expect(b.registryName).to.equal('Newman registry');\n  pm.expect(b.tokenConfigured).to.equal(true);\n  pm.expect(JSON.stringify(b)).to.not.contain('tok-newman-secret');"),
        store_get("the read back never contains the token", "  var b = pm.response.json();\n  pm.expect(b.registryName).to.equal('Newman registry');\n  pm.expect(b.tokenConfigured).to.equal(true);\n  pm.expect(JSON.stringify(b)).to.not.contain('tok-newman-secret');"),
        store_put("a partial save changes only the sent field", {"registryName": "Newman registry two"},
                  "  var b = pm.response.json();\n  pm.expect(b.registryName).to.equal('Newman registry two');\n  pm.expect(b.registryUrl).to.equal('https://example.org/newman-registry');\n  pm.expect(b.registryRegister).to.equal('newman-r1');\n  pm.expect(b.tokenConfigured).to.equal(true);"),
        store_put("a non-string value is ignored, not stored", {"registryName": 42, "registryUrl": ["x"]},
                  "  var b = pm.response.json();\n  pm.expect(b.registryName).to.equal('Newman registry two');\n  pm.expect(b.registryUrl).to.equal('https://example.org/newman-registry');"),
        store_put("empty strings clear the config and the token", {"registryUrl": "", "registryToken": "", "registryRegister": "", "registryName": ""},
                  "  var b = pm.response.json();\n  pm.expect(b.registryUrl).to.equal('');\n  pm.expect(b.registryRegister).to.equal('');\n  pm.expect(b.registryName).to.equal('');\n  pm.expect(b.tokenConfigured).to.equal(false);"),
        store_get("the cleared config reads back empty", "  var b = pm.response.json();\n  pm.expect(b.registryUrl).to.equal('');\n  pm.expect(b.registryName).to.equal('');\n  pm.expect(b.tokenConfigured).to.equal(false);"),
        req("a non-admin cannot save the store config", "PUT", ST, [status(403), js("changes nothing", "  pm.expect(pm.response.json().registryName).to.equal(undefined);")], body={"registryName": "hacked"}, who="regular"),
        req("an anonymous caller cannot save the store config", "PUT", ST, [status(401)], body={"registryName": "hacked"}, anon=True),
        store_get("the refused saves changed nothing", "  pm.expect(pm.response.json().registryName).to.equal('');"),
    ]),
    folder("profile field definitions", [
        req("saving a field answers the normalised definition", "PUT", PF, [
            status(200), js("fills the defaults", "  var f = pm.response.json().fields;\n  pm.expect(f.length).to.equal(1);\n  pm.expect(f[0].key).to.equal('nmk1');\n  pm.expect(f[0].label).to.equal('Newman field');\n  pm.expect(f[0].type).to.equal('text');\n  pm.expect(f[0].source).to.equal('self');\n  pm.expect(f[0].visibility).to.equal('everyone');\n  pm.expect(f[0].searchable).to.equal(false);\n  pm.expect(f[0].shownInWidget).to.equal(true);")], body={"fields": [field()]}),
        req("the definition reads back", "GET", PF, [
            status(200), js("is the saved field", "  var f = pm.response.json().fields;\n  pm.expect(f.map(function (x) { return x.key; })).to.eql(['nmk1']);")]),
        req("a second save replaces the list and keeps the order", "PUT", PF, [
            status(200), js("answers both fields in order", "  var f = pm.response.json().fields;\n  pm.expect(f.map(function (x) { return x.key; })).to.eql(['nmk_b', 'nmk_a']);\n  pm.expect(f[0].type).to.equal('tags');\n  pm.expect(f[1].type).to.equal('date');\n  pm.expect(f[1].searchable).to.equal(true);\n  pm.expect(f[1].visibility).to.equal('groups');")],
            body={"fields": [field("nmk_b", "B", "tags"), field("nmk_a", "A", "date", searchable=True, visibility="groups")]}),
        pf_refused("a key with a bad character is refused", [field("bad key!")], "Field key must be lower case letters, digits or _: bad key!"),
        pf_refused("an upper-case key is refused", [field("Upper")], "Field key must be lower case letters, digits or _: Upper"),
        pf_refused("a duplicate key is refused", [field("dup"), field("dup", "other")], "Duplicate field key: dup"),
        pf_refused("an unknown type is refused", [field("typed", "T", "number")], "Field type must be one of text, tags, date"),
        pf_refused("an empty label is refused", [field("nolabel", "")], "Field label must be 1 to 64 characters: nolabel"),
        pf_refused("an unknown visibility is refused", [field("vis", "V", "text", visibility="nobody")], "Field visibility must be one of everyone, groups"),
        req("the refused saves left the list as it was", "GET", PF, [
            status(200), js("still the two fields", "  pm.expect(pm.response.json().fields.map(function (x) { return x.key; })).to.eql(['nmk_b', 'nmk_a']);")]),
        req("a non-admin cannot save definitions", "PUT", PF, [status(403), js("stores nothing", "  pm.expect(pm.response.json().fields).to.equal(undefined);")], body={"fields": []}, who="regular"),
        req("an anonymous caller cannot save definitions", "PUT", PF, [status(401)], body={"fields": []}, anon=True),
        req("an empty list clears every definition", "PUT", PF, [
            status(200), js("answers an empty list", "  pm.expect(pm.response.json().fields).to.eql([]);")], body={"fields": []}),
        req("the cleared list reads back empty", "GET", PF, [status(200), js("is empty", "  pm.expect(pm.response.json().fields).to.eql([]);")]),
    ]),
    folder("setup config", [
        req("a list with a known dataset is accepted by its first element", "POST", SU, [
            status(200), js("stores the dataset", "  var b = pm.response.json();\n  pm.expect(b.success).to.equal(true);\n  pm.expect(b.config.demo_dataset).to.equal('none');")], body={"demo_dataset": ["none"]}),
        req("a known template dataset is stored", "POST", SU, [
            status(200), js("stores the dataset", "  pm.expect(pm.response.json().config.demo_dataset).to.equal('template:teamleider');")], body={"demo_dataset": "template:teamleider"}),
        req("an unknown dataset is refused and names itself", "POST", SU, [
            status(400), js("names the cause", "  var b = pm.response.json();\n  pm.expect(b.success).to.equal(false);\n  pm.expect(b.message).to.equal('No dataset is called \"nonsense\".');")], body={"demo_dataset": "nonsense"}),
        req("a non-string dataset is refused", "POST", SU, [
            status(400), js("names the cause", "  var b = pm.response.json();\n  pm.expect(b.success).to.equal(false);\n  pm.expect(b.message).to.equal('A dataset is named by a string.');")], body={"demo_dataset": {"a": 1}}),
        req("another key is never written", "POST", SU, [
            status(200), js("changes no config", "  var b = pm.response.json();\n  pm.expect(b.success).to.equal(true);\n  pm.expect(b.config).to.eql([]);")], body={"some_other_setting": "x"}),
        req("the refusals left the stored choice alone", "POST", SU, [
            status(200), js("keeps the dataset it is told", "  pm.expect(pm.response.json().config.demo_dataset).to.equal('none');")], body={"demo_dataset": "none"}),
        req("a non-admin cannot save the setup config", "POST", SU, [status(403), js("stores nothing", "  pm.expect(pm.response.json().success).to.equal(undefined);")], body={"demo_dataset": "none"}, who="regular"),
        req("an anonymous caller cannot save the setup config", "POST", SU, [status(401)], body={"demo_dataset": "none"}, anon=True),
    ]),
]

col = {
    "info": {"name": "launchpad-api-config-saves-depth",
             "description": "Depth for the thinnest admin saves: store config (partial update, clear, token never echoed), profile field definitions (round trip, every validation refusal) and setup config (dataset choice, unknown and non-string datasets, other keys never written), each with the non-admin and anonymous refusals.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
