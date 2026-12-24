#!/usr/bin/env python3
"""Generate launchpad-api-kiosk-widget-depth.postman_collection.json.

Usage: gen_lp_kiosk_widget.py <out-path>
Depth for GET /kiosk/{token}/placements/{placementId}, the anonymous live-widget read of
a kiosk playlist's dashboards: the news widget lists only published news aimed at
everyone, a tile, another dashboard's placement and an unknown placement are not found,
a revoked playlist stops answering. Public calls send no credentials.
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






PRE_STAMP = ["pm.collectionVariables.set('stamp', String(Date.now()));",
             "pm.collectionVariables.set('expiry', new Date(Date.now() + 30 * 864e5).toISOString().replace(/\\.\\d{3}Z$/, 'Z'));"]
P = "{{baseUrl}}/index.php/apps/launchpad"
K = P + "/kiosk/{{ktoken}}"
S2 = P + "/s/{{token2}}"
PW = "Newman-Share-Pw-1"

def hdr(r, **h):
    for k, v in h.items():
        r["request"]["header"].append({"key": k.replace("_", "-"), "value": v})
    return r

def pub(name, method, path, tests, body=None, pre=None):
    return req(name, method, path, tests, body=body, anon=True, pre=pre)

def announcement(label, groups, uuid_var, kind="news"):
    return req("create news " + label, "POST", "/announcements", [
        status(201), js("is a draft", "  var b = pm.response.json();\n  pm.expect(b.status).to.equal('draft');\n  " + setvar(uuid_var, "b.uuid"))],
        body={"kind": kind, "title": "NewmanPub {{stamp}} " + label, "body": "text", "language": "en",
              "targetGroups": groups, "expiresAt": "2030-01-01 00:00:00"}, pre=PRE_STAMP if label == "open" else None)

def publish(label, uuid_var):
    return req("publish news " + label, "POST", "/announcements/{{%s}}/publish" % uuid_var, [
        status(200), js("is published", "  pm.expect(pm.response.json().status).to.equal('published');")], body={})

def titles():
    return "  var stamp = pm.collectionVariables.get('stamp');\n  var items = pm.response.json().data.announcements.filter(function (a) { return a.title.indexOf('NewmanPub ' + stamp) === 0; });\n"

OK_WIDGET = [status(200), js("answers the announcements widget with only the open news", titles() +
    "  pm.expect(pm.response.json().widget).to.equal('announcements');\n  pm.expect(items.length).to.equal(1);\n  pm.expect(items[0].title).to.contain('open');\n  pm.expect(items[0].uuid).to.equal(pm.collectionVariables.get('openNews'));\n  ['uuid', 'kind', 'title', 'body', 'category', 'level', 'publishAt', 'language', 'isFallback'].forEach(function (k) { pm.expect(items[0]).to.have.property(k); });\n  pm.expect(items[0]).to.not.have.property('targetGroups');")]

NOT_FOUND = lambda why: [status(404), js(why, "  pm.expect(pm.response.json().error).to.equal('Not found');\n  pm.expect(pm.response.json().widget).to.equal(undefined);")]

items = [
    req("create a dashboard", "POST", "/dashboard", [
        status(201), js("answers the dashboard", "  var b = pm.response.json().dashboard;\n  " + setvar("dashId", "b.id") + "\n  " + setvar("dashUuid", "b.uuid"))],
        body={"name": "NewmanKiosk {{stamp}}"}, pre=PRE_STAMP),
    req("create a second dashboard outside the playlist", "POST", "/dashboard", [
        status(201), js("answers the dashboard", "  " + setvar("otherId", "pm.response.json().dashboard.id"))], body={"name": "NewmanKioskOther {{stamp}}"}),
    req("put a news widget on the playlist dashboard", "POST", "/dashboard/{{dashId}}/widgets", [
        status(201), js("is the announcements widget", "  var b = pm.response.json();\n  pm.expect(b.widgetId).to.equal('announcements');\n  " + setvar("newsPlacement", "b.id"))],
        body={"widgetId": "announcements", "gridX": 0, "gridY": 0, "gridWidth": 4, "gridHeight": 3, "content": {"limit": 5}}),
    req("put a link tile on the playlist dashboard", "POST", "/dashboard/{{dashId}}/tile", [
        status(201), js("is a tile", "  " + setvar("tilePlacement", "pm.response.json().id"))], body={"title": "Newman tile", "url": "https://example.com"}),
    req("put a news widget on the other dashboard", "POST", "/dashboard/{{otherId}}/widgets", [
        status(201), js("is a placement", "  " + setvar("otherPlacement", "pm.response.json().id"))],
        body={"widgetId": "announcements", "gridX": 0, "gridY": 0, "gridWidth": 4, "gridHeight": 3}),
    announcement("open", [], "openNews"),
    announcement("group only", ["newman-no-such-group"], "groupNews"),
    announcement("unpublished", [], "draftNews"),
    announcement("notice", [], "noticeNews", kind="notice"),
    publish("open", "openNews"),
    publish("group only", "groupNews"),
    publish("notice", "noticeNews"),
    req("create a kiosk playlist with the dashboard", "POST", "/kiosk/playlists", [
        status(201), js("answers the token and the entry", "  var b = pm.response.json();\n  pm.expect(b.token).to.match(/^[A-Za-z0-9]+$/);\n  pm.expect(b.entries.length).to.equal(1);\n  pm.expect(b.entries[0].dashboardUuid).to.equal(pm.collectionVariables.get('dashUuid'));\n  pm.expect(b.revokedAt).to.equal(null);\n  " + setvar("ktoken", "b.token") + "\n  " + setvar("playlistId", "b.id"))],
        body={"name": "NewmanKiosk {{stamp}}", "entries": [{"dashboardUuid": "{{dashUuid}}", "dwellSeconds": 20}]}),
    pub("the kiosk news widget lists only published news aimed at everyone", "GET", K + "/placements/{{newsPlacement}}", OK_WIDGET),
    pub("the reader language is honoured", "GET", K + "/placements/{{newsPlacement}}?lang=nl", OK_WIDGET),
    pub("a tile is not a live widget", "GET", K + "/placements/{{tilePlacement}}", NOT_FOUND("a tile placement is not found")),
    pub("a placement of a dashboard outside the playlist is not found", "GET", K + "/placements/{{otherPlacement}}", NOT_FOUND("another dashboard's placement is not found")),
    pub("an unknown placement is not found", "GET", K + "/placements/999999999", NOT_FOUND("an unknown placement is not found")),
    req("revoke the playlist", "DELETE", "/kiosk/playlists/{{playlistId}}", [status(204)]),
    pub("a revoked playlist stops answering", "GET", K + "/placements/{{newsPlacement}}", NOT_FOUND("a revoked token is not found")),
    req("the revoked playlist is gone from the list", "GET", "/kiosk/playlists", [
        status(200), js("does not list it", "  pm.expect(pm.response.json().filter(function (p) { return p.id === pm.collectionVariables.get('playlistId'); })).to.eql([]);")]),
    req("clean up the playlist dashboard", "DELETE", "/dashboard/{{dashId}}", [status(200)]),
    req("clean up the other dashboard", "DELETE", "/dashboard/{{otherId}}", [status(200)]),
    req("clean up the open news", "DELETE", "/announcements/{{openNews}}", [status(200)]),
    req("clean up the group news", "DELETE", "/announcements/{{groupNews}}", [status(200)]),
    req("clean up the notice", "DELETE", "/announcements/{{noticeNews}}", [status(200)]),
    req("clean up the draft news", "DELETE", "/announcements/{{draftNews}}", [status(200)]),
]

col = {
    "info": {"name": "launchpad-api-kiosk-widget-depth",
             "description": "Depth for the anonymous live-widget read of a kiosk playlist (GET /kiosk/{token}/placements/{placementId}): only published news aimed at everyone is listed, tiles, placements outside the playlist and unknown placements are not found, a revoked playlist stops answering.",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"},
                 {"key": "regularUser", "value": "newman-regular"}, {"key": "regularPassword", "value": "Newman-Regular-Pw-123"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
