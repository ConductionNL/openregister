#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-20: the validated-tag setting (create reuses the tag, choose, groups, 422s), the action matrix
(a group is granted an action and the second user then passes the gate, restored afterwards), run compare 404, chat history 400.
Usage: gen_hq_matrix_tag.py <out.json>   (cov-newman-4, 19 Dec 2026)
"""
import json, sys

API = "{{base_url}}/index.php/apps/hermiq/api"
OCS = "{{base_url}}/ocs/v2.php/cloud"
HDR = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"},
       {"key": "Content-Type", "value": "application/json"}]
NONE = "00000000-0000-4000-8000-000000000000"


def auth(who):
    if who == "admin":
        return {"type": "basic", "basic": [{"key": "username", "value": "{{admin_user}}"}, {"key": "password", "value": "{{admin_password}}"}]}
    if who == "anon":
        return {"type": "noauth"}
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqw_user}}"}, {"key": "password", "value": "{{hqw_password}}"}]}


def item(name, method, url, tests, body=None, who="admin", pre=None):
    ev = []
    if pre:
        ev.append({"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre}})
    ev.append({"listen": "test", "script": {"type": "text/javascript", "exec": tests}})
    req = {"method": method, "header": HDR, "url": url, "auth": auth(who)}
    if body is not None:
        req["body"] = {"mode": "raw", "raw": body if isinstance(body, str) else json.dumps(body)}
    return {"name": name, "protocolProfileBehavior": {"disableCookies": True}, "event": ev, "request": req}


def T(code, *extra):
    return ["pm.test('status %s', () => pm.response.to.have.status(%s));" % (code, code)] + list(extra)


def J(*lines):
    return ["const b = pm.response.json();"] + list(lines)


def chk(label, expr):
    return "pm.test(%s, () => { %s });" % (json.dumps(label), expr)















ST = API + "/settings/validated-tag"
AC = API + "/actions"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-c20');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-C20-2026x');", "pm.collectionVariables.set('hq_group', 'newman-hq-c20-grp');"]),
    item("create a group", "POST", OCS + "/groups?format=json", ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"], {"groupid": "{{hq_group}}"}),
    item("put the second user in it", "POST", OCS + "/users/{{hqw_user}}/groups?format=json", ["pm.test('status 200', () => pm.response.to.have.status(200));"], {"groupid": "{{hq_group}}"}),
]})
V = []
V.append(item("creating a tag without a name takes the default", "POST", ST, T(200, *J(chk("a tag id and the default name", "pm.expect(b.tagId).to.be.a('string').and.not.empty; pm.expect(b.name).to.eql('Validated'); pm.expect(b.groups).to.be.an('array');"))), {}))
V.append(item("a named tag is created with its groups", "POST", ST, T(200, *J(chk("named, groups kept", "pm.expect(b.name).to.eql('Newman validated'); pm.expect(b.groups).to.eql(['admin']); pm.collectionVariables.set('hq_tag', b.tagId);"))), {"name": "Newman validated", "groups": ["admin"]}))
V.append(item("creating it again reuses the tag", "POST", ST, T(200, *J(chk("same id", "pm.expect(b.tagId).to.eql(pm.collectionVariables.get('hq_tag'));"))), {"name": "Newman validated", "groups": ["admin"]}))
V.append(item("a blank name is 422", "POST", ST, T(422, *J(chk("says why", "pm.expect(b.error).to.eql('The tag needs a name.');"))), {"name": "   "}))
V.append(item("the setting reads back", "GET", ST, T(200, *J(chk("the chosen tag", "pm.expect(b.tagId).to.eql(pm.collectionVariables.get('hq_tag')); pm.expect(b.name).to.eql('Newman validated'); pm.expect(b.groups).to.eql(['admin']);")))))
V.append(item("choosing needs a tag", "PUT", ST, T(422, *J(chk("says why", "pm.expect(b.error).to.eql('Choose a tag.');"))), {}))
V.append(item("an unknown tag id is 422", "PUT", ST, T(422, *J(chk("says why", "pm.expect(b.error).to.eql('No system tag with this id exists.');"))), {"tagId": "999999999"}))
V.append(item("choosing a tag with new groups stores them", "PUT", ST, T(200, *J(chk("groups replaced", "pm.expect(b.tagId).to.eql(pm.collectionVariables.get('hq_tag')); pm.expect(b.groups).to.include(pm.collectionVariables.get('hq_group')); pm.expect(b.groups).to.include('admin');"))), {"tagId": "{{hq_tag}}", "groups": ["admin", "{{hq_group}}"]}))
V.append(item("choosing without groups leaves them", "PUT", ST, T(200, *J(chk("groups kept", "pm.expect(b.groups).to.include(pm.collectionVariables.get('hq_group'));"))), {"tagId": "{{hq_tag}}"}))
V.append(item("the groups are put back", "PUT", ST, T(200, *J(chk("admin only", "pm.expect(b.groups).to.eql(['admin']);"))), {"tagId": "{{hq_tag}}", "groups": ["admin"]}))
V.append(item("a second user cannot read the setting", "GET", ST, T(403), who="user"))
V.append(item("a second user cannot change it", "PUT", ST, T(403), {"tagId": "{{hq_tag}}"}, who="user"))
V.append(item("anonymous cannot read it", "GET", ST, T(401), who="anon"))
items.append({"name": "01 validated tag", "item": V})
M = []
M.append(item("the matrix lists every action with its seeded groups", "GET", AC, T(200, *J(chk("rows and groups", "pm.expect(b.actions.length).to.be.above(5); const r = b.actions.find(a => a.action === 'aifeature.disable'); pm.expect(r).to.be.an('object'); pm.expect(r.groups).to.include('admin'); pm.expect(r.seeded).to.include('admin'); pm.expect(r.label).to.be.a('string').and.not.empty; pm.expect(b.groups).to.include(pm.collectionVariables.get('hq_group'));")))))
M.append(item("before the grant the second user cannot disable a feature", "POST", API + "/ai-features/" + NONE + "/disable", T(403), who="user"))
M.append(item("an unknown action is 404", "PUT", AC + "/newman.no-such-action", T(404, *J(chk("names it", "pm.expect(b.message).to.eql('Unknown action \"newman.no-such-action\".');"))), {"groups": []}))
M.append(item("groups must be a list", "PUT", AC + "/aifeature.disable", T(400, *J(chk("says why", "pm.expect(b.message).to.eql('groups must be a list of group ids.');"))), {"groups": "everyone"}))
M.append(item("a blank group id is 400", "PUT", AC + "/aifeature.disable", T(400), {"groups": [""]}))
M.append(item("a group that does not exist is 400", "PUT", AC + "/aifeature.disable", T(400, *J(chk("names the group", "pm.expect(b.message).to.eql('Group \"newman-no-such-group\" does not exist.'); pm.expect(b.group).to.eql('newman-no-such-group');"))), {"groups": ["newman-no-such-group"]}))
M.append(item("granting a group keeps admin and marks the row changed", "PUT", AC + "/aifeature.disable", T(200, *J(chk("admin and the group", "pm.expect(b.action).to.eql('aifeature.disable'); pm.expect(b.groups.slice().sort()).to.eql(['admin', pm.collectionVariables.get('hq_group')].sort()); pm.expect(b.changed).to.eql(true); pm.expect(b.seeded).to.eql(['admin']);"))), {"groups": ["{{hq_group}}"]}))
M.append(item("the grant reads back", "GET", AC, T(200, *J(chk("changed", "const r = b.actions.find(a => a.action === 'aifeature.disable'); pm.expect(r.changed).to.eql(true); pm.expect(r.groups).to.include(pm.collectionVariables.get('hq_group'));")))))
M.append(item("the second user now passes the action gate", "POST", API + "/ai-features/" + NONE + "/disable", T(404), who="user"))
M.append(item("a second user still cannot change the matrix", "PUT", AC + "/aifeature.disable", T(403), {"groups": []}, who="user"))
M.append(item("an empty list takes the grant back, admin stays", "PUT", AC + "/aifeature.disable", T(200, *J(chk("admin only, unchanged", "pm.expect(b.groups).to.eql(['admin']); pm.expect(b.changed).to.eql(false);"))), {"groups": []}))
M.append(item("the second user is refused again", "POST", API + "/ai-features/" + NONE + "/disable", T(403), who="user"))
M.append(item("anonymous cannot read the matrix", "GET", AC, T(401), who="anon"))
items.append({"name": "02 action matrix", "item": M})
O = []
O.append(item("comparing unknown runs is 404 and names both sides", "GET", API + "/runs/compare?a=newman-x&b=newman-y", T(404, *J(chk("left and right missing", "pm.expect(b.error).to.eql('Run not found'); pm.expect(b.missing).to.eql(['left', 'right']);")))))
O.append(item("anonymous cannot compare runs", "GET", API + "/runs/compare?a=x&b=y", T(401), who="anon"))
O.append(item("clearing chat history needs the conversation", "DELETE", API + "/chat/history", T(400, *J(chk("says why", "pm.expect(b.message).to.eql('conversationId is required');")))))
O.append(item("warming the chat answers not warmed without a model", "POST", API + "/chat/warm", T(200, *J(chk("a boolean", "pm.expect(b.warmed).to.be.a('boolean');"))), {}))
items.append({"name": "03 runs and chat", "item": O})
items.append({"name": "99 cleanup", "item": [
    item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"]),
    item("delete the group", "DELETE", OCS + "/groups/{{hq_group}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"]),
]})
col = {"info": {"name": "hermiq-api-success-paths-20", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"}, "item": items,
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}]}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
