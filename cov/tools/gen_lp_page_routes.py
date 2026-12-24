#!/usr/bin/env python3
"""Generate launchpad-api-public-pages-depth.postman_collection.json.

Usage: gen_lp_page_routes.py <out-path>
Depth for the two HTML page routes still thin: GET /s/{token} (anonymous shell, any well-formed
token boots the page and carries no share data, a malformed token falls to the login catch-all) and GET /start
(signed-out visitor is sent to the login form with direct=1 while no start page is on, a
signed-in user gets the workspace, never the redirect). Redirects are not followed.
"""
import json
import sys

PAGES = "{{baseUrl}}/index.php/apps/launchpad"


def req(name, path, tests, user=None):
    r = {"method": "GET", "header": [{"key": "Accept", "value": "text/html"}],
         "url": PAGES + path}
    if user:
        r["auth"] = {"type": "basic", "basic": [
            {"key": "username", "value": "{{%sUser}}" % user},
            {"key": "password", "value": "{{%sPassword}}" % user}]}
    return {"name": name, "request": r,
            "event": [{"listen": "test", "script": {"type": "text/javascript", "exec": tests}}],
            "protocolProfileBehavior": {"disableCookies": True, "followRedirects": False}}


def status(code):
    return 'pm.test("answers %d", function () {\n  pm.response.to.have.status(%d);\n});' % (code, code)


def js(name, body):
    return 'pm.test(%s, function () {\n%s\n});' % (json.dumps(name), body)


HTML = js("is an HTML page", "  pm.expect(pm.response.headers.get('Content-Type')).to.include('text/html');")
items = [
    {"name": "public share page", "item": [
        req("an unknown but well-formed token boots the anonymous shell", "/s/newmanpagedepth9",
            [status(200), HTML, js("leaks no share data", "  var t = pm.response.text();\n  pm.expect(t).to.not.include('passwordRequired');")]),
        req("a token with a hyphen is not the share page: the signed-in catch-all asks for a login", "/s/not-a-token", [status(303), js("goes to the login form", "  pm.expect(pm.response.headers.get('Location')).to.include('/login');")]),
        req("an unknown suffix after the token is not the share page either", "/s/newmanpagedepth9/nothing", [status(303), js("goes to the login form", "  pm.expect(pm.response.headers.get('Location')).to.include('/login');")]),
        req("a signed-in user gets the same shell", "/s/newmanpagedepth9", [status(200), HTML], user="admin"),
    ]},
    {"name": "start page", "item": [
        req("signed out with no start page on: sent to the login form with direct=1", "/start", [
            status(303), js("redirects to the login form", "  var l = pm.response.headers.get('Location');\n  pm.expect(l).to.include('/login');\n  pm.expect(l).to.include('direct=1');"),
            js("renders no page body", "  pm.expect(pm.response.text()).to.not.include('launchpad');")]),
        req("a signed-in user gets the workspace, not a redirect", "/start", [
            status(200), HTML, js("boots the workspace", "  pm.expect(pm.response.headers.get('Location')).to.equal(undefined);")], user="admin"),
    ]},
]
col = {
    "info": {"name": "launchpad-api-public-pages-depth",
             "description": "Depth for GET /s/{token} (shell for any well-formed token, malformed tokens fall to the login catch-all) and GET /start (login redirect with direct=1 while off, workspace for a signed-in user).",
             "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
    "variable": [{"key": "baseUrl", "value": "http://localhost:8080"},
                 {"key": "adminUser", "value": "admin"}, {"key": "adminPassword", "value": "admin"}],
    "item": items,
}
json.dump(col, open(sys.argv[1], "w"), indent=2)
print("written", sys.argv[1])
