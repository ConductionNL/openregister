#!/usr/bin/env python3
"""Generate launchpad-api-gallery-preview-depth.postman_collection.json.

Usage: gen_lp_gallery_preview.py <out-path>
Depth for GET /api/templates/gallery (audience filter by target group, row shape,
category filter, sort) and POST /api/admin/templates/{uuid}/preview-image (payload
refusals, unknown uuid, PNG upload read back through the gallery and the resource
URL, SVG script stripping, admin-only refusals). Cookies are disabled so the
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





PNG = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=="
SVG = "data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyIiBoZWlnaHQ9IjIiPjxzY3JpcHQ+YWxlcnQoMSk8L3NjcmlwdD48cmVjdCB3aWR0aD0iMiIgaGVpZ2h0PSIyIi8+PC9zdmc+"
UP = "/admin/templates/{{openUuid}}/preview-image"
PRE = ["pm.collectionVariables.set('stamp', String(Date.now()));"]

def create(name, groups, uuid_var, id_var):
    return req("create template " + name, "POST", "/admin/templates", [
        status(201),
        js("answers the new template", "  var b = pm.response.json();\n  pm.expect(b.type).to.equal('admin_template');\n  pm.expect(b.uuid).to.match(/^[0-9a-f-]{36}$/);\n  " + setvar(uuid_var, "b.uuid") + "\n  " + setvar(id_var, "b.id"))],
        body={"name": "NewmanGal {{stamp}} " + name, "targetGroups": groups}, pre=PRE if name.startswith("A") else None)

def mine(expr_extra):
    return ("  var stamp = pm.collectionVariables.get('stamp');\n"
            "  var rows = pm.response.json().templates.filter(function (t) { return t.name.indexOf('NewmanGal ' + stamp) === 0; });\n" + expr_extra)

def gallery(name, path, extra, who="regular", code=200):
    return req(name, "GET", path, [status(code), js(name, mine(extra))], who=who)

items = [
    create("A open", [], "openUuid", "openId"),
    create("B default", ["default"], "defaultUuid", "defaultId"),
    create("C hidden", ["no-such-group-newman"], "hiddenUuid", "hiddenId"),
    gallery("a user sees the open and the default-group template, not the hidden one", "/templates/gallery",
            "  var names = rows.map(function (t) { return t.name.split(' ').pop(); });\n  pm.expect(names).to.include('open');\n  pm.expect(names).to.include('default');\n  pm.expect(names).to.not.include('hidden');\n  pm.expect(rows.length).to.equal(2);"),
    gallery("the audience filter applies to admins as well", "/templates/gallery",
            "  var uuids = rows.map(function (t) { return t.uuid; });\n  pm.expect(uuids).to.not.include(pm.collectionVariables.get('hiddenUuid'));\n  pm.expect(rows.length).to.equal(2);", who="admin"),
    gallery("a gallery row carries the card fields", "/templates/gallery",
            "  var row = rows[0];\n  ['uuid', 'name', 'description', 'category', 'previewImage', 'gridColumns', 'widgetCount', 'lastUpdatedAt'].forEach(function (k) { pm.expect(row).to.have.property(k); });\n  pm.expect(row.gridColumns).to.equal(12);\n  pm.expect(row.widgetCount).to.be.a('number');\n  pm.expect(row.previewImage).to.equal(null);"),
    gallery("the default sort is by name", "/templates/gallery?sort=name",
            "  pm.expect(rows.map(function (t) { return t.name.split(' ').pop(); })).to.eql(['open', 'default']);\n  pm.expect(rows[0].name < rows[1].name).to.equal(true);"),
    gallery("an unknown category matches nothing", "/templates/gallery?category=no-such-category-newman",
            "  pm.expect(pm.response.json().templates).to.eql([]);\n  pm.expect(pm.response.json().status).to.equal('success');"),
    refused("the gallery refuses anonymous callers", "GET", "/templates/gallery", who="admin", code=401, anon=True),
    # preview image refusals
    req("a missing base64 field is refused", "POST", UP, [
        status(400), js("names the cause", "  var b = pm.response.json();\n  pm.expect(b.status).to.equal('error');\n  pm.expect(b.error).to.equal('invalid_payload');")], body={}),
    req("an empty base64 field is refused", "POST", UP, [
        status(400), js("names the cause", "  pm.expect(pm.response.json().error).to.equal('invalid_payload');")], body={"base64": ""}),
    req("text that is not a data URL is refused", "POST", UP, [
        status(400), js("names the cause", "  var b = pm.response.json();\n  pm.expect(b.error).to.equal('invalid_image');\n  pm.expect(b.message).to.contain('base64 data URL');")], body={"base64": "nonsense"}),
    req("a data URL that is not an image is refused", "POST", UP, [
        status(400), js("names the cause", "  pm.expect(pm.response.json().error).to.equal('invalid_image');")], body={"base64": "data:text/plain;base64,aGVsbG8="}),
    req("an unknown template is not found", "POST", "/admin/templates/" + ZERO + "/preview-image", [
        status(404), js("names the cause", "  var b = pm.response.json();\n  pm.expect(b.error).to.equal('not_found');\n  pm.expect(b.message).to.equal('Template not found');")], body={"base64": PNG}),
    req("a non-admin cannot upload", "POST", UP, [
        status(403), js("stores nothing", "  pm.expect(pm.response.json().previewImage).to.equal(undefined);")], body={"base64": PNG}, who="regular"),
    req("an anonymous caller cannot upload", "POST", UP, [status(401)], body={"base64": PNG}, anon=True),
    gallery("the refused uploads left the preview empty", "/templates/gallery",
            "  rows.forEach(function (t) { pm.expect(t.previewImage).to.equal(null); });"),
    # happy path
    req("a PNG upload answers the stored URL", "POST", UP, [
        status(200), js("answers the resource URL", "  var b = pm.response.json();\n  pm.expect(b.status).to.equal('success');\n  pm.expect(b.previewImage).to.match(/^\\/apps\\/launchpad\\/resource\\/resource_[^\\/]+\\.png$/);\n  " + setvar("pngUrl", "b.previewImage"))], body={"base64": PNG}),
    gallery("the gallery shows the new preview on that template only", "/templates/gallery",
            "  var pngUrl = pm.collectionVariables.get('pngUrl');\n  var open = rows.filter(function (t) { return t.uuid === pm.collectionVariables.get('openUuid'); })[0];\n  pm.expect(open.previewImage).to.equal(pngUrl);\n  rows.filter(function (t) { return t !== open; }).forEach(function (t) { pm.expect(t.previewImage).to.equal(null); });"),
    gallery("sorting by update time puts the freshly updated template first", "/templates/gallery?sort=updatedAt",
            "  pm.expect(rows.length).to.equal(2);\n  pm.expect(rows[0].uuid).to.equal(pm.collectionVariables.get('openUuid'));"),
    req("the stored image is served to a signed-in user", "GET", "{{baseUrl}}/index.php{{pngUrl}}", [
        status(200), js("is a PNG", "  pm.expect(pm.response.headers.get('Content-Type')).to.contain('image/png');")]),
    req("the stored image is not served anonymously", "GET", "{{baseUrl}}/index.php{{pngUrl}}", [status(401)], anon=True),
    req("an SVG upload is accepted as an svg resource", "POST", UP, [
        status(200), js("answers an svg URL", "  var b = pm.response.json();\n  pm.expect(b.previewImage).to.match(/\\.svg$/);\n  pm.expect(b.previewImage).to.not.equal(pm.collectionVariables.get('pngUrl'));\n  " + setvar("svgUrl", "b.previewImage"))], body={"base64": SVG}),
    req("the stored SVG has its script removed", "GET", "{{baseUrl}}/index.php{{svgUrl}}", [
        status(200), js("keeps the shape and drops the script", "  var text = pm.response.text();\n  pm.expect(text).to.contain('<rect');\n  pm.expect(text.toLowerCase()).to.not.contain('<script');\n  pm.expect(text).to.not.contain('alert(1)');")]),
    gallery("a second upload replaces the preview", "/templates/gallery",
            "  var open = rows.filter(function (t) { return t.uuid === pm.collectionVariables.get('openUuid'); })[0];\n  pm.expect(open.previewImage).to.equal(pm.collectionVariables.get('svgUrl'));"),
    req("clean up the open template", "DELETE", "/admin/templates/{{openId}}", [status(200)]),
    req("clean up the default-group template", "DELETE", "/admin/templates/{{defaultId}}", [status(200)]),
    req("clean up the hidden template", "DELETE", "/admin/templates/{{hiddenId}}", [status(200)]),
    gallery("the gallery no longer lists them", "/templates/gallery",
            "  pm.expect(rows).to.eql([]);"),
]

col = {
    "info": {"name": "launchpad-api-gallery-preview-depth",
             "description": "Depth for the template gallery (audience filter by target group, row shape, category filter, sort order) and the admin preview-image upload (payload refusals, unknown template, PNG read back through the gallery and the resource URL, SVG script stripping, non-admin and anonymous refusals).",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
