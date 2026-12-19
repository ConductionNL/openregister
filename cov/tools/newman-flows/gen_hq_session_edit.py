#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-19: editing a session (PATCH keeps owner and agent, participant 403, unknown 404), the
entity-link removal refusals and the start values answer; anonymous 401.
Usage: gen_hq_session_edit.py <out.json>   (cov-newman-4, 19 Dec 2026)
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














SES = API + "/sessions"
S = SES + "/{{hq_ses}}"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-c19');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-C19-2026x');"]),
    item("find an agent", "GET", API + "/agents", T(200, *J(chk("one to start a session with", "pm.expect(b.results.length).to.be.above(0); pm.collectionVariables.set('hq_agent', b.results[0].id);")))),
    item("start a session", "POST", SES, T(201, *J(chk("owned by the admin", "pm.expect(b.userId).to.eql('admin'); pm.collectionVariables.set('hq_ses', b.uuid);"))),
         {"agentId": "{{hq_agent}}", "title": "newman edit"}),
    item("invite the second user", "POST", S + "/participants", T(200), {"uid": "{{hqw_user}}"}),
]})
E_ = []
E_.append(item("the owner renames the session", "PATCH", S, T(200, *J(chk("new title, same owner and agent", "pm.expect(b.title).to.eql('newman renamed'); pm.expect(b.userId).to.eql('admin'); pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hq_agent')); pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hq_ses')); pm.expect(b.role).to.eql('owner');"))), {"title": "newman renamed"}))
E_.append(item("the new title reads back", "GET", S, T(200, *J(chk("renamed, roster kept", "pm.expect(b.title).to.eql('newman renamed'); pm.expect(b.participants).to.eql([pm.collectionVariables.get('hqw_user')]);")))))
E_.append(item("the list shows the new title", "GET", SES, T(200, *J(chk("found by uuid", "const s = b.results.find(r => r.uuid === pm.collectionVariables.get('hq_ses')); pm.expect(s).to.be.an('object'); pm.expect(s.title).to.eql('newman renamed');")))))
E_.append(item("a body naming another owner and agent changes neither", "PATCH", S, T(200, *J(chk("owner and agent unchanged, title changed", "pm.expect(b.userId).to.eql('admin'); pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hq_agent')); pm.expect(b.title).to.eql('newman renamed twice');"))), {"title": "newman renamed twice", "userId": "{{hqw_user}}", "agentId": "00000000-0000-4000-8000-000000000001"}))
E_.append(item("a participant cannot edit the session", "PATCH", S, T(403, *J(chk("says why", "pm.expect(b.error).to.eql('Access denied'); pm.expect(b.message).to.eql('You do not have permission to modify this conversation');"))), {"title": "hijack"}, who="user"))
E_.append(item("the title survived the refused edit", "GET", S, T(200, *J(chk("unchanged", "pm.expect(b.title).to.eql('newman renamed twice');")))))
E_.append(item("an unknown session is 404", "PATCH", SES + "/" + NONE, T(404, *J(chk("says why", "pm.expect(b.error).to.eql('Conversation not found');"))), {"title": "x"}))
E_.append(item("anonymous cannot edit", "PATCH", S, T(401), {"title": "x"}, who="anon"))
items.append({"name": "01 edit a session", "item": E_})
L = []
L.append(item("removing a link needs type and id", "DELETE", S + "/links", T(400, *J(chk("says why", "pm.expect(b.message).to.eql('Name the link to remove with type and id.');")))))
L.append(item("a link the session does not have is 404", "DELETE", S + "/links?type=case&id=newman-not-linked", T(404, *J(chk("says why", "pm.expect(b.message).to.eql('This session has no such link.');")))))
L.append(item("a participant cannot remove a link", "DELETE", S + "/links?type=case&id=newman-not-linked", T(403), who="user"))
L.append(item("an unknown session is 404", "DELETE", SES + "/" + NONE + "/links?type=case&id=x", T(404)))
L.append(item("anonymous cannot remove a link", "DELETE", S + "/links?type=case&id=x", T(401), who="anon"))
L.append(item("the start values answer keeps the session and an empty list", "PUT", S + "/start-values", T(200, *J(chk("uuid and startValues", "pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hq_ses')); pm.expect(b.startValues).to.be.an('array');"))), {"values": {"name": "Newman"}}))
L.append(item("a participant cannot answer the start values", "PUT", S + "/start-values", T(404), {"values": {"name": "x"}}, who="user"))
L.append(item("the start values of an unknown session are 404", "PUT", SES + "/" + NONE + "/start-values", T(404), {"values": {}}))
items.append({"name": "02 links and start values", "item": L})
items.append({"name": "99 cleanup", "item": [
    item("delete the session", "DELETE", S, T(200)),
    item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"]),
]})
col = {"info": {"name": "hermiq-api-success-paths-19", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"}, "item": items,
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}]}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
