#!/usr/bin/env python3
"""Generate launchpad-api-reactions-disabled-depth.postman_collection.json.

Usage: gen_lp_group_translations.py <out-path>
Depth for the group dashboard routes (list, create, get, update, delete, set
default) and the per-language translation routes, each of which had one
request. Admin and a non-admin (newman-regular) are used; cookies are disabled
so the basic-auth user is the one that counts.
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


P = "{{personalDash}}"
R = "/dashboards/" + P + "/reactions"
EM = "%F0%9F%91%8D"

items = [
    req("create a personal dashboard", "POST", "/dashboard", [
        status(201),
        js("is the caller's", "  var d = pm.response.json().dashboard;\n  pm.expect(d.userId).to.equal('admin');\n  " + setvar("personalDash", "d.uuid") + "\n  " + setvar("personalId", "d.id"))],
        body={"name": "Newman reactions"}),
    req("OCS create the regular user (200 new, 102 exists)", "POST", "{{baseUrl}}/ocs/v1.php/cloud/users?format=json",
        ['pm.test("user exists after this", function () {\n  pm.expect([100, 102]).to.include(pm.response.json().ocs.meta.statuscode);\n});'],
        body={"userid": "{{regularUser}}", "password": "{{regularPassword}}"}),
    req("GET reactions of a new dashboard: empty and switched off", "GET", R, [
        status(200),
        js("has the three keys, no counts, enabled false", "  var b = pm.response.json();\n  pm.expect(b.counts).to.deep.equal({});\n  pm.expect(b.mine).to.deep.equal([]);\n  pm.expect(b.enabled).to.equal(false);")]),
    req("POST a reaction while reactions are off", "POST", R, [
        status(403),
        js("says reactions are disabled", "  pm.expect(pm.response.json().error).to.equal('Reactions are disabled');")],
        body={"emoji": "\ud83d\udc4d"}),
    req("POST without an emoji while reactions are off is refused the same way", "POST", R, [
        status(403),
        js("says reactions are disabled", "  pm.expect(pm.response.json().error).to.equal('Reactions are disabled');")],
        body={}),
    req("GET reactions still empty after the refused posts", "GET", R, [
        status(200),
        js("nothing was stored", "  var b = pm.response.json();\n  pm.expect(b.counts).to.deep.equal({});\n  pm.expect(b.mine).to.deep.equal([]);")]),
    req("GET the users of an emoji nobody used", "GET", R + "/" + EM + "/users", [
        status(200),
        js("is an empty page", "  var b = pm.response.json();\n  pm.expect(b.items).to.deep.equal([]);\n  pm.expect(b.total).to.equal(0);\n  pm.expect(b.nextCursor).to.equal(null);")]),
    req("DELETE a reaction that was never made is a no-op", "DELETE", R + "/" + EM, [
        status(204),
        js("has no body", "  pm.expect(pm.response.text()).to.equal('');")]),
    req("DELETE it again stays a no-op", "DELETE", R + "/" + EM, [status(204)]),
    req("GET reactions of an unknown dashboard", "GET", "/dashboards/" + ZERO + "/reactions", [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")]),
    req("POST a reaction on an unknown dashboard", "POST", "/dashboards/" + ZERO + "/reactions", [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")],
        body={"emoji": "\ud83d\udc4d"}),
    req("a user who cannot see the dashboard may not read its reactions", "GET", R, [
        status(403), js("says permission denied", "  pm.expect(pm.response.json().error).to.equal('Permission denied');")], who="regular"),
    req("a user who cannot see the dashboard may not react", "POST", R, [
        status(403), js("says permission denied", "  pm.expect(pm.response.json().error).to.equal('Permission denied');")],
        body={"emoji": "\ud83d\udc4d"}, who="regular"),
    req("anonymous callers are refused", "GET", R, [status(401)], anon=True),
    req("DELETE the personal dashboard", "DELETE", "{{baseUrl}}/index.php/apps/launchpad/api/dashboard/{{personalId}}", [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
]

col = {
    "info": {"name": "launchpad-api-reactions-disabled-depth",
             "description": "Depth for the dashboard reaction routes while reactions are switched off (the shipped default): the read shape, the refused writes, idempotent delete, unknown dashboard, and refusals for a user without access and for anonymous callers.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
