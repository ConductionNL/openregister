#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-16: the conversational intake (receive and append messages, read a conversation, owner-only
visibility, conclude into a handover, the refusal of a tool outside the intake surface, missing fields, anonymous).
Usage: gen_hq_intake.py <out.json>   (cov-newman-4, 19 Dec 2026)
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












IN = API + "/intake"
CV = IN + "/conversations/{{hq_conv}}"
SUB = ["pm.collectionVariables.set('hq_sub', 'sq-' + Date.now());", "pm.collectionVariables.set('hq_person', 'pq-newman');"]
MSG = {"person": "{{hq_person}}", "subject": "{{hq_sub}}", "text": "My bin was not emptied", "channel": "portal"}
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-i16');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-I16-2026x');"] + SUB)]})
C = []
C.append(item("a first message opens a conversation", "POST", IN + "/messages", T(200, *J(
    chk("open with the one message", "pm.expect(b.state).to.eql('open'); pm.expect(b.person).to.eql('pq-newman'); pm.expect(b.terminal).to.eql(false); pm.expect(b.messages.length).to.eql(1); pm.expect(b.messages[0].text).to.eql('My bin was not emptied'); pm.expect(b.messages[0].channel).to.eql('portal'); pm.expect(b.id).to.be.a('string').and.not.empty; pm.collectionVariables.set('hq_conv', b.id);"))), MSG))
C.append(item("a second message on the same person and subject joins it", "POST", IN + "/messages", T(200, *J(
    chk("same conversation, two messages, channel kept", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hq_conv')); pm.expect(b.messages.length).to.eql(2); pm.expect(b.messages[1].text).to.eql('And again today'); pm.expect(b.messages[1].channel).to.eql('email');"))),
    {"person": "{{hq_person}}", "subject": "{{hq_sub}}", "text": "And again today", "channel": "email"}))
C.append(item("show returns the conversation without a classification", "GET", CV, T(200, *J(
    chk("messages and empty outcome", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hq_conv')); pm.expect(b.subject).to.eql(pm.collectionVariables.get('hq_sub')); pm.expect(b.messages.length).to.eql(2); pm.expect(b.classification).to.eql(null); pm.expect(b.handover).to.eql(null); pm.expect(b.filed).to.eql(null); pm.expect(b.terminal).to.eql(false);")))))
C.append(item("a missing channel defaults to portal", "POST", IN + "/messages", T(200, *J(
    chk("portal", "pm.expect(b.messages[b.messages.length - 1].channel).to.eql('portal');"))), {"person": "{{hq_person}}", "subject": "{{hq_sub}}", "text": "third"}))
C.append(item("a missing person is 422", "POST", IN + "/messages", T(422, *J(chk("says why", "pm.expect(b.error).to.include('needs the person and the subject');"))), {"subject": "x", "text": "t"}))
C.append(item("a missing subject is 422", "POST", IN + "/messages", T(422, *J(chk("says why", "pm.expect(b.error).to.include('needs the person and the subject');"))), {"person": "x", "text": "t"}))
C.append(item("a blank person is 422", "POST", IN + "/messages", T(422), {"person": "   ", "subject": "x", "text": "t"}))
C.append(item("another user cannot read the conversation", "GET", CV, T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Conversation not found');"))), who="user"))
C.append(item("an unknown conversation is 404", "GET", IN + "/conversations/no-such-conversation", T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Conversation not found');")))))
C.append(item("anonymous cannot send a message", "POST", IN + "/messages", T(401), MSG, who="anon"))
C.append(item("anonymous cannot read a conversation", "GET", CV, T(401), who="anon"))
items.append({"name": "01 conversation", "item": C})
D = []
D.append(item("concluding without a classification is 422", "POST", CV + "/conclude", T(422, *J(chk("says what is needed", "pm.expect(b.error).to.include('needs a classification, the catalogue it came from, and the intake tool');"))), {}))
D.append(item("concluding an unknown conversation is 404", "POST", IN + "/conversations/no-such-conversation/conclude", T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Conversation not found');"))), {"classification": {"type": "x", "confidence": 0.9}, "catalogue": {"types": ["y"]}, "intakeTool": "t"}))
D.append(item("another user cannot conclude it", "POST", CV + "/conclude", T(404), {"classification": {"type": "x", "confidence": 0.9}, "catalogue": {"types": ["y"]}, "intakeTool": "t"}, who="user"))
D.append(item("a type outside the catalogue ends in a handover", "POST", CV + "/conclude", T(200, *J(
    chk("handover with a reason", "pm.expect(b.state).to.eql('handover'); pm.expect(b.handover.reason).to.eql('the proposed request type is not in the catalogue this municipality declares'); pm.expect(b.classification.threshold).to.be.a('number'); pm.expect(b.id).to.eql(pm.collectionVariables.get('hq_conv'));"))),
    {"classification": {"type": "x", "confidence": 0.9}, "catalogue": {"types": ["y"]}, "intakeTool": "t"}))
D.append(item("show reads the handover back", "GET", CV, T(200, *J(chk("handover", "pm.expect(b.state).to.eql('handover'); pm.expect(b.handover.reason).to.be.a('string').and.not.empty; pm.expect(b.filed).to.eql(null);")))))
D.append(item("a review with a tool outside the intake surface is 403", "POST", CV + "/review", T(403, *J(chk("says which tool", "pm.expect(b.error).to.include(\"may not call 'not-an-intake-tool'\");"))), {"tool": "not-an-intake-tool", "arguments": {}}))
D.append(item("a review of an unknown conversation is 404", "POST", IN + "/conversations/no-such-conversation/review", T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Conversation not found');"))), {"tool": "t", "arguments": {}}))
D.append(item("anonymous cannot conclude", "POST", CV + "/conclude", T(401), {}, who="anon"))
D.append(item("anonymous cannot review", "POST", CV + "/review", T(401), {}, who="anon"))
items.append({"name": "02 conclude and review", "item": D})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-16", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
