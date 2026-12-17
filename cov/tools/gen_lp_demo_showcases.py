#!/usr/bin/env python3
"""Generate launchpad-api-demo-showcases-depth.postman_collection.json.

Usage: gen_lp_sharees_revoke.py <out-path>
Depth for the admin demo-showcase routes: list shape, install (created, then
already installed, then forced to a new dashboard), unknown and malformed ids,
uninstall (idempotent) and the admin-only refusals. Cookies are disabled so the
basic-auth user is the one that counts.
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




SC = "/admin/demo-showcases"
ID = "zuiddrecht-kcc"


def listed(name, tests):
    return req(name, "GET", SC, tests)


def row_test(name, expect_installed):
    return js(name, "  var row = pm.response.json().filter(function (s) { return s.id === '%s'; })[0];\n  pm.expect(row).to.be.an('object');\n  pm.expect(row.isInstalled).to.equal(%s);\n  pm.expect(row.installedDashboardUuid === null).to.equal(%s);" % (ID, "true" if expect_installed else "false", "false" if expect_installed else "true"))


items = [
    req("start clean: uninstall the showcase", "DELETE", SC + "/" + ID, [status(204)]),
    listed("the list names every showcase with its shape", [
        status(200),
        js("each row has the card fields", "  var l = pm.response.json();\n  pm.expect(l.length).to.be.above(0);\n  l.forEach(function (s) {\n    ['id', 'name', 'description', 'language', 'thumbnailUrl', 'dashboardCount', 'widgetCount', 'isInstalled', 'installedDashboardUuid'].forEach(function (k) { pm.expect(s).to.have.property(k); });\n  });"),
        row_test("the showcase starts not installed", False)]),
    req("install creates a dashboard", "POST", SC + "/" + ID + "/install", [
        status(201),
        js("answers the new dashboard and no skipped widgets", "  var b = pm.response.json();\n  pm.expect(b.alreadyInstalled).to.equal(false);\n  pm.expect(b.installedDashboardUuid).to.match(/^[0-9a-f-]{36}$/);\n  pm.expect(b.skippedWidgets).to.eql([]);\n  " + setvar("firstUuid", "b.installedDashboardUuid"))],
        body={"lang": "nl"}),
    listed("the list now shows it installed with that dashboard", [
        status(200),
        row_test("installed", True),
        js("points at the created dashboard", "  var row = pm.response.json().filter(function (s) { return s.id === '%s'; })[0];\n  pm.expect(row.installedDashboardUuid).to.equal(pm.collectionVariables.get('firstUuid'));" % ID)]),
    req("installing again is answered as already installed", "POST", SC + "/" + ID + "/install", [
        status(200),
        js("names the same dashboard", "  var b = pm.response.json();\n  pm.expect(b.alreadyInstalled).to.equal(true);\n  pm.expect(b.installedDashboardUuid).to.equal(pm.collectionVariables.get('firstUuid'));")],
        body={"lang": "nl"}),
    req("force installs a fresh dashboard", "POST", SC + "/" + ID + "/install", [
        status(201),
        js("is a new dashboard", "  var b = pm.response.json();\n  pm.expect(b.alreadyInstalled).to.equal(false);\n  pm.expect(b.installedDashboardUuid).to.not.equal(pm.collectionVariables.get('firstUuid'));\n  " + setvar("secondUuid", "b.installedDashboardUuid"))],
        body={"lang": "nl", "force": True}),
    listed("the list follows the forced dashboard", [
        status(200),
        js("points at the second dashboard", "  var row = pm.response.json().filter(function (s) { return s.id === '%s'; })[0];\n  pm.expect(row.isInstalled).to.equal(true);\n  pm.expect(row.installedDashboardUuid).to.equal(pm.collectionVariables.get('secondUuid'));" % ID)]),
    req("an unknown showcase is not found", "POST", SC + "/no-such-showcase/install", [
        status(404), js("names the cause", "  pm.expect(pm.response.json().error).to.equal('Showcase not found');")], body={}),
    req("an id outside the allowed characters never reaches the controller", "POST", SC + "/Bad_Id/install", [status(404)], body={}),
    req("a non-admin cannot list", "GET", SC, [
        status(403), js("is not a showcase list", "  pm.expect(Array.isArray(pm.response.json())).to.equal(false);")], who="regular"),
    req("a non-admin cannot install", "POST", SC + "/" + ID + "/install", [
        status(403), js("installs nothing", "  pm.expect(pm.response.json().installedDashboardUuid).to.equal(undefined);")], who="regular", body={}),
    req("a non-admin cannot uninstall", "DELETE", SC + "/" + ID, [status(403)], who="regular"),
    req("anonymous callers are refused", "GET", SC, [status(401)], anon=True),
    listed("the refused calls changed nothing", [status(200), row_test("still installed", True)]),
    req("uninstall removes it", "DELETE", SC + "/" + ID, [status(204)]),
    listed("the list shows it not installed", [status(200), row_test("not installed again", False)]),
    req("uninstall is idempotent", "DELETE", SC + "/" + ID, [status(204)]),
    req("uninstalling an unknown showcase is accepted as nothing to do", "DELETE", SC + "/no-such-showcase", [status(204)]),
]

col = {
    "info": {"name": "launchpad-api-demo-showcases-depth",
             "description": "Depth for the admin demo-showcase routes: list shape, install (created, already installed, forced to a new dashboard), unknown and malformed ids, idempotent uninstall, non-admin and anonymous refusals, with read-backs of the list.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
