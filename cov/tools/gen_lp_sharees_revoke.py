#!/usr/bin/env python3
"""Generate launchpad-api-sharees-revoke-depth.postman_collection.json.

Usage: gen_lp_sharees_revoke.py <out-path>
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



SH = "/sharees"


def share_post(name, dash, typ, who, level, tests):
    return req(name, "POST", "/dashboard/{{%s}}/shares" % dash, tests,
               body={"shareType": typ, "shareWith": who, "permissionLevel": level})


def count_shares(name, dash, n, who="admin", code=200):
    return req(name, "GET", "/dashboard/{{%s}}/shares" % dash, [
        status(code),
        js("lists %d shares" % n, "  var b = pm.response.json();\n  var l = Array.isArray(b) ? b : b.shares;\n  pm.expect(l.length).to.equal(%d);" % n)], who=who)


items = [
    req("create dashboard A", "POST", "/dashboard", [
        status(201), js("is the caller's", "  var d = pm.response.json().dashboard;\n  " + setvar("dashA", "d.id"))],
        body={"name": "Newman sharees A"}),
    req("create dashboard B", "POST", "/dashboard", [
        status(201), js("is the caller's", "  var d = pm.response.json().dashboard;\n  " + setvar("dashB", "d.id"))],
        body={"name": "Newman sharees B"}),
    req("OCS create the regular user (200 new, 102 exists)", "POST", "{{baseUrl}}/ocs/v1.php/cloud/users?format=json",
        ['pm.test("user exists after this", function () {\n  pm.expect([100, 102]).to.include(pm.response.json().ocs.meta.statuscode);\n});'],
        body={"userid": "{{regularUser}}", "password": "{{regularPassword}}"}),
    share_post("share A with the regular user", "dashA", "user", "{{regularUser}}", "view_only", [status(201)]),
    share_post("share B with the regular user", "dashB", "user", "{{regularUser}}", "full", [status(201)]),
    share_post("share A with the admin group", "dashA", "group", "admin", "view_only", [status(201)]),
    count_shares("A has two shares", "dashA", 2),
    req("a user revoking for a recipient removes only their own shares", "DELETE", SH + "/user/admin", [
        status(200), js("deleted nothing", "  pm.expect(pm.response.json().deleted).to.equal(0);")], who="regular"),
    count_shares("A still has two shares", "dashA", 2),
    req("revoke the regular user's shares for the owner", "DELETE", SH + "/user/{{regularUser}}", [
        status(200), js("deleted both", "  pm.expect(pm.response.json().deleted).to.equal(2);")]),
    count_shares("A keeps only the group share", "dashA", 1),
    count_shares("B has no shares left", "dashB", 0),
    req("revoking again deletes nothing", "DELETE", SH + "/user/{{regularUser}}", [
        status(200), js("deleted nothing", "  pm.expect(pm.response.json().deleted).to.equal(0);")]),
    req("an unknown shareType is refused", "DELETE", SH + "/bogus/{{regularUser}}", [
        status(400), js("names the type", "  pm.expect(pm.response.json().error).to.equal('Invalid shareType: bogus');")]),
    req("a user type does not touch the group share of the same name", "DELETE", SH + "/user/admin", [
        status(200), js("deleted nothing", "  pm.expect(pm.response.json().deleted).to.equal(0);")]),
    count_shares("the group share is still there", "dashA", 1),
    req("revoke the group share", "DELETE", SH + "/group/admin", [
        status(200), js("deleted one", "  pm.expect(pm.response.json().deleted).to.equal(1);")]),
    count_shares("A has no shares left", "dashA", 0),
    req("anonymous callers are refused", "DELETE", SH + "/user/{{regularUser}}", [status(401)], anon=True),
    req("delete dashboard A", "DELETE", "/dashboard/{{dashA}}", [status(200)]),
    req("delete dashboard B", "DELETE", "/dashboard/{{dashB}}", [status(200)]),
]

col = {
    "info": {"name": "launchpad-api-sharees-revoke-depth",
             "description": "Depth for DELETE /api/sharees/{shareType}/{shareWith}: bulk revoke per recipient, scoped to the caller's own shares, user versus group type, idempotent repeat, invalid type and anonymous refusal, with read-backs of the share lists.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
