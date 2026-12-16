#!/usr/bin/env python3
"""Generate launchpad-api-group-translations-depth.postman_collection.json.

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


G = "{{groupDash}}"
G2 = "{{groupDash2}}"
P = "{{personalDash}}"

setup = folder("00 setup", [
    req("OCS create the regular user (200 new, 102 exists)", "POST", "{{baseUrl}}/ocs/v1.php/cloud/users?format=json",
        ['pm.test("user exists after this", function () {\n  pm.expect([100, 102]).to.include(pm.response.json().ocs.meta.statuscode);\n});'],
        body={"userid": "{{regularUser}}", "password": "{{regularPassword}}"}),
    req("find the standing keeper dashboards", "GET", "/dashboards/group/newman-depth-group", [
        status(200),
        js("remembers a keeper when one exists", "  pm.collectionVariables.set('keeperDash', '');\n  pm.response.json().forEach(function (d) { if (d.name === 'Newman keeper') { pm.collectionVariables.set('keeperDash', d.uuid); } });")]),
    req("create the keeper of the depth group once", "POST", "/dashboards/group/newman-depth-group", [
        status(201),
        js("is a dashboard of the group", "  var d = pm.response.json().dashboard;\n  pm.expect(d.groupId).to.equal('newman-depth-group');\n  " + setvar("keeperDash", "d.uuid"))],
        body={"name": "Newman keeper"},
        pre=["if (pm.collectionVariables.get('keeperDash')) { pm.execution.skipRequest(); }"]),
    req("find the standing keeper of the other group", "GET", "/dashboards/group/newman-other-group", [
        status(200),
        js("remembers it when one exists", "  pm.collectionVariables.set('otherGroupDash', '');\n  pm.response.json().forEach(function (d) { if (d.name === 'Newman other keeper') { pm.collectionVariables.set('otherGroupDash', d.uuid); } });")]),
    req("create the keeper of the other group once", "POST", "/dashboards/group/newman-other-group", [
        status(201),
        js("belongs to the other group", "  var d = pm.response.json().dashboard;\n  pm.expect(d.groupId).to.equal('newman-other-group');\n  " + setvar("otherGroupDash", "d.uuid"))],
        body={"name": "Newman other keeper"},
        pre=["if (pm.collectionVariables.get('otherGroupDash')) { pm.execution.skipRequest(); }"]),
    req("create the first group dashboard", "POST", "/dashboards/group/newman-depth-group", [
        status(201),
        js("returns the new group dashboard", "  var d = pm.response.json().dashboard;\n  pm.expect(d.name).to.equal('Newman group one');\n  pm.expect(d.type).to.equal('group_shared');\n  pm.expect(d.groupId).to.equal('newman-depth-group');\n  pm.expect(d.uuid).to.match(/^[0-9a-f-]{36}$/);\n  pm.expect(d.slug).to.equal('newman-group-one');\n  pm.expect(d.publicationStatus).to.equal('draft');\n  " + setvar("groupDash", "d.uuid"))],
        body={"name": "Newman group one", "description": "first"}),
    req("create a group dashboard without a name", "POST", "/dashboards/group/newman-depth-group", [
        status(201),
        js("falls back to the default name and keeps the description", "  var d = pm.response.json().dashboard;\n  pm.expect(d.name).to.equal('My Dashboard');\n  pm.expect(d.description).to.equal('no name given');\n  pm.expect(d.groupId).to.equal('newman-depth-group');\n  " + setvar("groupDash2", "d.uuid"))],
        body={"description": "no name given"}),
    req("create a personal dashboard", "POST", "{{baseUrl}}/index.php/apps/launchpad/api/dashboard", [
        status(201),
        js("is owned by the caller", "  var d = pm.response.json().dashboard;\n  pm.expect(d.type).to.equal('user');\n  pm.expect(d.userId).to.equal('admin');\n  pm.expect(d.name).to.equal('Newman personal');\n  " + setvar("personalDash", "d.uuid") + "\n  " + setvar("personalId", "d.id"))],
        body={"name": "Newman personal"}),
])

group = folder("10 group dashboards", [
    req("GET list shows both dashboards with the group shape", "GET", "/dashboards/group/newman-depth-group", [
        status(200),
        js("lists both created dashboards", "  var l = pm.response.json();\n  pm.expect(l).to.be.an('array');\n  var by = {};\n  l.forEach(function (d) { by[d.uuid] = d; });\n  var one = by[pm.collectionVariables.get('groupDash')];\n  var two = by[pm.collectionVariables.get('groupDash2')];\n  pm.expect(one, 'first listed').to.be.an('object');\n  pm.expect(two, 'second listed').to.be.an('object');\n  pm.expect(one.name).to.equal('Newman group one');\n  pm.expect(one.type).to.equal('group_shared');\n  pm.expect(one.groupId).to.equal('newman-depth-group');\n  pm.expect(one.permissionLevel).to.equal('view_only');\n  pm.expect(one.gridColumns).to.equal(12);\n  l.forEach(function (d) { pm.expect(d.groupId).to.equal('newman-depth-group'); });")]),
    req("GET list of a group nobody has dashboards for is empty", "GET", "/dashboards/group/newman-no-such-group", [
        status(200),
        js("is an empty list", "  pm.expect(pm.response.json()).to.deep.equal([]);")]),
    req("GET one group dashboard", "GET", "/dashboards/group/newman-depth-group/" + G, [
        status(200),
        js("returns that dashboard", "  var d = pm.response.json().dashboard;\n  pm.expect(d.uuid).to.equal(pm.collectionVariables.get('groupDash'));\n  pm.expect(d.name).to.equal('Newman group one');\n  pm.expect(d.description).to.equal('first');\n  pm.expect(d.groupId).to.equal('newman-depth-group');")]),
    req("GET a group dashboard under the wrong group is not found", "GET", "/dashboards/group/newman-other-group/" + G, [
        status(404),
        js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")]),
    req("GET an unknown group dashboard", "GET", "/dashboards/group/newman-depth-group/" + ZERO, [
        status(404),
        js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")]),
    req("PUT renames and re-describes the dashboard", "PUT", "/dashboards/group/newman-depth-group/" + G, [
        status(200),
        js("answers the updated dashboard as a new draft version", "  var d = pm.response.json().dashboard;\n  pm.expect(d.uuid).to.equal(pm.collectionVariables.get('groupDash'));\n  pm.expect(d.name).to.equal('Newman group renamed');\n  pm.expect(d.description).to.equal('second');\n  pm.expect(d.hasDraft).to.equal(true);\n  pm.expect(d.draftVersion.versionNumber).to.be.above(1);\n  pm.expect(d.draftVersion.createdBy).to.equal('admin');")],
        body={"name": "Newman group renamed", "description": "second"}),
    req("GET reads the rename back", "GET", "/dashboards/group/newman-depth-group/" + G, [
        status(200),
        js("shows the stored name", "  var d = pm.response.json().dashboard;\n  pm.expect(d.name).to.equal('Newman group renamed');\n  pm.expect(d.description).to.equal('second');")]),
    req("PUT an unknown group dashboard", "PUT", "/dashboards/group/newman-depth-group/" + ZERO, [
        status(404),
        js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")],
        body={"name": "ghost"}),
    req("POST default with an unknown dashboard is refused", "POST", "/dashboards/group/newman-depth-group/default", [
        status(404),
        js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")],
        body={"uuid": ZERO}),
    req("POST default without a uuid is refused", "POST", "/dashboards/group/newman-depth-group/default", [
        status(400),
        js("says the operation failed", "  pm.expect(pm.response.json().error).to.equal('Operation failed');")],
        body={}),
    req("POST default marks the dashboard as the group default", "POST", "/dashboards/group/newman-depth-group/default", [
        status(200),
        js("echoes the group and dashboard", "  var b = pm.response.json();\n  pm.expect(b.status).to.equal('ok');\n  pm.expect(b.groupId).to.equal('newman-depth-group');\n  pm.expect(b.uuid).to.equal(pm.collectionVariables.get('groupDash'));")],
        body={"uuid": G}),
    req("GET list shows exactly one default", "GET", "/dashboards/group/newman-depth-group", [
        status(200),
        js("the chosen dashboard is the only default", "  var l = pm.response.json();\n  var defaults = l.filter(function (d) { return d.isDefault == 1; });\n  pm.expect(defaults.length).to.equal(1);\n  pm.expect(defaults[0].uuid).to.equal(pm.collectionVariables.get('groupDash'));")]),
    req("POST default moves the default to the other dashboard", "POST", "/dashboards/group/newman-depth-group/default", [
        status(200),
        js("echoes the other dashboard", "  pm.expect(pm.response.json().uuid).to.equal(pm.collectionVariables.get('groupDash2'));")],
        body={"uuid": G2}),
    req("POST default cannot pick a dashboard of another group", "POST", "/dashboards/group/newman-depth-group/default", [
        status(404),
        js("is refused as not in the group", "  pm.expect(pm.response.json().error).to.contain('not');")],
        body={"uuid": "{{otherGroupDash}}"}),
    req("GET list shows the default moved", "GET", "/dashboards/group/newman-depth-group", [
        status(200),
        js("only the second dashboard is default now, the refused call changed nothing", "  var defaults = pm.response.json().filter(function (d) { return d.isDefault == 1; });\n  pm.expect(defaults.length).to.equal(1);\n  pm.expect(defaults[0].uuid).to.equal(pm.collectionVariables.get('groupDash2'));")]),
])

refusals = folder("20 group dashboards refuse non-admins and anonymous", [
    refused("regular user cannot list group dashboards", "GET", "/dashboards/group/newman-depth-group"),
    refused("regular user cannot read one", "GET", "/dashboards/group/newman-depth-group/" + G),
    refused("regular user cannot create one", "POST", "/dashboards/group/newman-depth-group", body={"name": "x"}),
    refused("regular user cannot update one", "PUT", "/dashboards/group/newman-depth-group/" + G, body={"name": "hack"}),
    refused("regular user cannot delete one", "DELETE", "/dashboards/group/newman-depth-group/" + G),
    refused("regular user cannot set the default", "POST", "/dashboards/group/newman-depth-group/default", body={"uuid": G}),
    refused("anonymous cannot list group dashboards", "GET", "/dashboards/group/newman-depth-group", who="admin", code=401, anon=True),
    req("the refused update changed nothing", "GET", "/dashboards/group/newman-depth-group/" + G, [
        status(200),
        js("name is still the admin's", "  pm.expect(pm.response.json().dashboard.name).to.equal('Newman group renamed');")]),
])

tr = folder("30 translations", [
    req("GET list starts with the English primary variant", "GET", "/dashboards/" + P + "/translations", [
        status(200), js("a new personal dashboard has one primary en variant", "  var l = pm.response.json().translations;\n  pm.expect(l.length).to.equal(1);\n  pm.expect(l[0].languageCode).to.equal('en');\n  pm.expect(l[0].isPrimary).to.equal(1);")]),
    req("POST creates the nl variant", "POST", "/dashboards/" + P + "/translations", [
        status(201),
        js("returns the stored variant", "  var t = pm.response.json().translation;\n  pm.expect(t.languageCode).to.equal('nl');\n  pm.expect(t.name).to.equal('Nl naam');\n  pm.expect(t.description).to.equal('nl omschrijving');\n  pm.expect(t.dashboardUuid).to.equal(pm.collectionVariables.get('personalDash'));\n  pm.expect(t.isPrimary).to.equal(0);")],
        body={"languageCode": "nl", "name": "Nl naam", "description": "nl omschrijving"}),
    req("POST the same language again conflicts", "POST", "/dashboards/" + P + "/translations", [
        status(409),
        js("names the conflict", "  var b = pm.response.json();\n  pm.expect(b.error).to.equal('language_exists');\n  pm.expect(b.message).to.equal('Language variant already exists');")],
        body={"languageCode": "nl", "name": "dup"}),
    req("POST without a language code is refused", "POST", "/dashboards/" + P + "/translations", [
        status(400),
        js("names the missing field", "  var b = pm.response.json();\n  pm.expect(b.error).to.equal('invalid_argument');\n  pm.expect(b.message).to.equal('Language code is required');")],
        body={"name": "no language"}),
    req("POST copyFrom copies name and description of an existing variant", "POST", "/dashboards/" + P + "/translations", [
        status(201),
        js("carries the nl texts", "  var t = pm.response.json().translation;\n  pm.expect(t.languageCode).to.equal('de');\n  pm.expect(t.name).to.equal('Nl naam');\n  pm.expect(t.description).to.equal('nl omschrijving');")],
        body={"languageCode": "de", "copyFrom": "nl"}),
    req("POST copyFrom an unknown language creates an empty variant", "POST", "/dashboards/" + P + "/translations", [
        status(201),
        js("has no texts", "  var t = pm.response.json().translation;\n  pm.expect(t.languageCode).to.equal('fr');\n  pm.expect(t.name).to.equal(null);\n  pm.expect(t.description).to.equal(null);")],
        body={"languageCode": "fr", "copyFrom": "zz"}),
    req("GET list shows the four variants", "GET", "/dashboards/" + P + "/translations", [
        status(200),
        js("lists en, nl, de and fr with fill counters", "  var l = pm.response.json().translations;\n  pm.expect(l.map(function (t) { return t.languageCode; }).sort()).to.deep.equal(['de', 'en', 'fr', 'nl']);\n  l.forEach(function (t) {\n    pm.expect(t.textsFilled).to.be.a('number');\n    pm.expect(t.textsTotal).to.be.a('number');\n    pm.expect(t.dashboardUuid).to.equal(pm.collectionVariables.get('personalDash'));\n  });")]),
    req("PUT changes the name and keeps the description", "PUT", "/dashboards/" + P + "/translations/nl", [
        status(200),
        js("shows the new name only", "  var t = pm.response.json().translation;\n  pm.expect(t.name).to.equal('Nl naam 2');\n  pm.expect(t.description).to.equal('nl omschrijving');\n  pm.expect(t.languageCode).to.equal('nl');")],
        body={"name": "Nl naam 2"}),
    req("PUT an unknown language is not found", "PUT", "/dashboards/" + P + "/translations/es", [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('not_found');")],
        body={"name": "x"}),
    req("POST set-primary on an unknown language is not found", "POST", "/dashboards/" + P + "/translations/es/set-primary", [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('not_found');")]),
    req("POST set-primary makes nl the primary", "POST", "/dashboards/" + P + "/translations/nl/set-primary", [
        status(200),
        js("flags nl as primary", "  var t = pm.response.json().translation;\n  pm.expect(t.languageCode).to.equal('nl');\n  pm.expect(t.isPrimary).to.equal(1);")]),
    req("DELETE the primary variant is refused", "DELETE", "/dashboards/" + P + "/translations/nl", [
        status(400),
        js("asks for another primary first", "  var b = pm.response.json();\n  pm.expect(b.error).to.equal('primary_variant');\n  pm.expect(b.message).to.contain('promote another variant first');")]),
    req("DELETE a non-primary variant", "DELETE", "/dashboards/" + P + "/translations/de", [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
    req("DELETE the same variant again is not found", "DELETE", "/dashboards/" + P + "/translations/de", [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('not_found');")]),
    req("GET list keeps nl as the primary and no de", "GET", "/dashboards/" + P + "/translations", [
        status(200),
        js("de is gone, nl is the only primary", "  var l = pm.response.json().translations;\n  pm.expect(l.map(function (t) { return t.languageCode; }).sort()).to.deep.equal(['en', 'fr', 'nl']);\n  var nl = l.filter(function (t) { return t.languageCode === 'nl'; })[0];\n  pm.expect(nl.isPrimary).to.equal(1);\n  pm.expect(l.filter(function (t) { return t.isPrimary == 1; }).length).to.equal(1);\n  pm.expect(nl.name).to.equal('Nl naam 2');")]),
    req("DELETE the other non-primary variant", "DELETE", "/dashboards/" + P + "/translations/fr", [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
    req("DELETE the former primary variant now that another is primary", "DELETE", "/dashboards/" + P + "/translations/en", [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
    req("DELETE the only remaining variant is refused", "DELETE", "/dashboards/" + P + "/translations/nl", [
        status(400),
        js("is the last-variant refusal", "  var b = pm.response.json();\n  pm.expect(b.status).to.equal('error');\n  pm.expect(b.error).to.equal('last_variant');")]),
    req("GET list still has the only variant", "GET", "/dashboards/" + P + "/translations", [
        status(200),
        js("only nl is left", "  var l = pm.response.json().translations;\n  pm.expect(l.length).to.equal(1);\n  pm.expect(l[0].languageCode).to.equal('nl');")]),
    req("GET list of an unknown dashboard is not found", "GET", "/dashboards/" + ZERO + "/translations", [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('not_found');")]),
])

tr_ref = folder("40 translations refuse a user who does not own the dashboard", [
    refused("regular user cannot list", "GET", "/dashboards/" + P + "/translations"),
    refused("regular user cannot create", "POST", "/dashboards/" + P + "/translations", body={"languageCode": "it", "name": "x"}),
    refused("regular user cannot update", "PUT", "/dashboards/" + P + "/translations/nl", body={"name": "hack"}),
    refused("regular user cannot delete", "DELETE", "/dashboards/" + P + "/translations/nl"),
    refused("regular user cannot set the primary", "POST", "/dashboards/" + P + "/translations/nl/set-primary"),
    refused("anonymous cannot list", "GET", "/dashboards/" + P + "/translations", code=401, anon=True),
    req("admin does not own a group dashboard's translations either", "GET", "/dashboards/" + G + "/translations", [
        status(403), js("says access denied", "  pm.expect(pm.response.json().error).to.equal('Access denied');")]),
    req("the refused writes changed nothing", "GET", "/dashboards/" + P + "/translations", [
        status(200),
        js("still only nl, unchanged", "  var l = pm.response.json().translations;\n  pm.expect(l.map(function (t) { return t.languageCode; }).sort()).to.deep.equal(['nl']);\n  var nl = l.filter(function (t) { return t.languageCode === 'nl'; })[0];\n  pm.expect(nl.name).to.equal('Nl naam 2');")]),
])

cleanup = folder("90 cleanup", [
    req("DELETE the second group dashboard", "DELETE", "/dashboards/group/newman-depth-group/" + G2, [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
    req("DELETE the first group dashboard", "DELETE", "/dashboards/group/newman-depth-group/" + G, [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
    req("GET the deleted dashboard is gone", "GET", "/dashboards/group/newman-depth-group/" + G, [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")]),
    req("DELETE it again is not found", "DELETE", "/dashboards/group/newman-depth-group/" + G, [
        status(404), js("says not found", "  pm.expect(pm.response.json().error).to.equal('Dashboard not found');")]),
    req("DELETE the only dashboard left in the depth group is refused", "DELETE", "/dashboards/group/newman-depth-group/{{keeperDash}}", [
        status(400),
        js("names the rule", "  pm.expect(pm.response.json().error).to.equal('Cannot delete the only dashboard in the group');")]),
    req("DELETE the only dashboard of the other group is refused", "DELETE", "/dashboards/group/newman-other-group/{{otherGroupDash}}", [
        status(400),
        js("names the rule", "  pm.expect(pm.response.json().error).to.equal('Cannot delete the only dashboard in the group');")]),
    req("the keepers survive", "GET", "/dashboards/group/newman-depth-group/{{keeperDash}}", [
        status(200), js("is still there", "  pm.expect(pm.response.json().dashboard.name).to.equal('Newman keeper');")]),
    req("DELETE the personal dashboard", "DELETE", "{{baseUrl}}/index.php/apps/launchpad/api/dashboard/{{personalId}}", [
        status(200), js("says ok", "  pm.expect(pm.response.json().status).to.equal('ok');")]),
])

col = {
    "info": {"name": "launchpad-api-group-translations-depth",
             "description": "Depth for the group dashboard routes (list, create, get, update, delete, set default) and the per-language dashboard translation routes, which had one request each: shape, read-back, conflicts, primary rules, copyFrom, and refusals for a non-admin, a non-owner and anonymous callers.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": [setup, group, refusals, tr, tr_ref, cleanup],
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
