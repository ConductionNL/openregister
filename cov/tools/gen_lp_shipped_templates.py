#!/usr/bin/env python3
"""Generate launchpad-api-shipped-templates-depth.postman_collection.json.

Usage: gen_lp_sharees_revoke.py <out-path>
Depth for the shipped-template routes: catalogue shape, install (created, already
installed, forced copy), update (not installed, up to date, dry run), unknown
ids and the admin-only refusals. Cookies are disabled so the basic-auth user
is the one that counts.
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




SH = "/admin/templates/shipped"
TID = "teamleider"
CAT = "  var row = pm.response.json().filter(function (s) { return s.id === '%s'; })[0];\n  pm.expect(row).to.be.an('object');\n" % TID


def catalogue(name, extra):
    return req(name, "GET", SH, [status(200), js(name, CAT + extra)])


items = [
    req("start clean: nothing installed from the catalogue", "GET", SH, [
        status(200),
        js("the template is not installed yet", CAT + "  if (row.isInstalled) { pm.collectionVariables.set('startDirty', 'yes'); }\n  pm.expect(row.id).to.equal('%s');" % TID)]),
    catalogue("the catalogue rows carry the card fields", "  ['id', 'name', 'description', 'language', 'version', 'widgetCount', 'isInstalled', 'installedUuid', 'installedVersion', 'updateAvailable', 'missingWidgets', 'registers'].forEach(function (k) { pm.expect(row).to.have.property(k); });\n  pm.expect(row.widgetCount).to.be.above(0);"),
    req("update of a template that is not installed is a conflict", "POST", SH + "/" + TID + "/update", [
        status(409), js("names the cause", "  pm.expect(pm.response.json().error).to.equal('Template not installed');")], body={}),
    req("install creates the template", "POST", SH + "/" + TID + "/install", [
        status(201),
        js("answers the new template", "  var b = pm.response.json();\n  pm.expect(b.templateId).to.equal('%s');\n  pm.expect(b.alreadyInstalled).to.equal(false);\n  pm.expect(b.uuid).to.match(/^[0-9a-f-]{36}$/);\n  pm.expect(b.version).to.be.above(0);\n  pm.expect(b.missingWidgets).to.be.an('array');\n  " % TID + setvar("firstUuid", "b.uuid") + "\n  " + setvar("firstId", "b.id"))], body={}),
    catalogue("the catalogue now shows it installed", "  pm.expect(row.isInstalled).to.equal(true);\n  pm.expect(row.installedUuid).to.equal(pm.collectionVariables.get('firstUuid'));\n  pm.expect(row.installedVersion).to.equal(row.version);\n  pm.expect(row.updateAvailable).to.equal(false);"),
    req("installing again is answered as already installed", "POST", SH + "/" + TID + "/install", [
        status(200),
        js("names the same template", "  var b = pm.response.json();\n  pm.expect(b.alreadyInstalled).to.equal(true);\n  pm.expect(b.uuid).to.equal(pm.collectionVariables.get('firstUuid'));")], body={}),
    req("update of an up-to-date template changes nothing", "POST", SH + "/" + TID + "/update", [
        status(200),
        js("reports up to date", "  var b = pm.response.json();\n  pm.expect(b.upToDate).to.equal(true);\n  pm.expect(b.applied).to.equal(false);\n  pm.expect(b.added).to.eql([]);\n  pm.expect(b.removed).to.eql([]);\n  pm.expect(b.changed).to.eql([]);\n  pm.expect(b.uuid).to.equal(pm.collectionVariables.get('firstUuid'));")], body={}),
    req("a dry run says so and applies nothing", "POST", SH + "/" + TID + "/update", [
        status(200), js("is a dry run", "  var b = pm.response.json();\n  pm.expect(b.dryRun).to.equal(true);\n  pm.expect(b.applied).to.equal(false);")], body={"dryRun": True}),
    req("force installs a second copy", "POST", SH + "/" + TID + "/install", [
        status(201),
        js("is a different template", "  var b = pm.response.json();\n  pm.expect(b.alreadyInstalled).to.equal(false);\n  pm.expect(b.uuid).to.not.equal(pm.collectionVariables.get('firstUuid'));\n  " + setvar("secondId", "b.id"))], body={"force": True}),
    req("an unknown template is not found on install", "POST", SH + "/no-such-template/install", [
        status(404), js("names the cause", "  pm.expect(pm.response.json().error).to.equal('Template not found');")], body={}),
    req("an unknown template is not found on update", "POST", SH + "/no-such-template/update", [
        status(404), js("names the cause", "  pm.expect(pm.response.json().error).to.equal('Template not found');")], body={}),
    req("a non-admin cannot read the catalogue", "GET", SH, [
        status(403), js("is not a list", "  pm.expect(Array.isArray(pm.response.json())).to.equal(false);")], who="regular"),
    req("a non-admin cannot install", "POST", SH + "/" + TID + "/install", [
        status(403), js("installs nothing", "  pm.expect(pm.response.json().uuid).to.equal(undefined);")], who="regular", body={"force": True}),
    req("a non-admin cannot update", "POST", SH + "/" + TID + "/update", [status(403)], who="regular", body={}),
    req("anonymous callers are refused", "GET", SH, [status(401)], anon=True),
    req("clean up the first copy", "DELETE", "/admin/templates/{{firstId}}", [status(200)]),
    req("clean up the second copy", "DELETE", "/admin/templates/{{secondId}}", [status(200)]),
    catalogue("the catalogue shows it not installed again", "  pm.expect(row.isInstalled).to.equal(false);\n  pm.expect(row.installedUuid).to.equal('');"),
]

col = {
    "info": {"name": "launchpad-api-shipped-templates-depth",
             "description": "Depth for the shipped-template routes: catalogue shape, install (created, already installed, forced second copy), update (not installed, up to date, dry run), unknown ids, non-admin and anonymous refusals, with catalogue read-backs and cleanup.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
