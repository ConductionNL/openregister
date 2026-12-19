#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-5: the approval inbox (list, approve, deny, resolve,
answer a question, release, verify) on approvals seeded through the OpenRegister
objects API, plus refusals for another user, an unknown id and anonymous.
Usage: gen_hq_approvals.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqa_user}}"}, {"key": "password", "value": "{{hqa_password}}"}]}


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


OBJ = "{{base_url}}/index.php/apps/openregister/api/objects/hermiq/approval"
AP = API + "/approvals"
NAMES = ["a", "b", "c", "d", "e"]


def seed(name, kind, prompt, var):
    body = ('{"status": "pending", "sourceType": "%s", "agentId": "{{hqa_agent}}", "reviewer": "admin", "reviewerType": "user", '
            '"requestedAt": "2026-12-19T00:00:00+00:00", "prompt": "%s"}') % (kind, prompt)
    return item(name, "POST", OBJ, T(201, *J("pm.collectionVariables.set('%s', b.id);" % var)), body)


items = []
S = [item("create the second user", "POST", OCS + "/users?format=json",
          ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
          {"userid": "{{hqa_user}}", "password": "{{hqa_password}}"},
          pre=["pm.collectionVariables.set('hqa_user', 'newman-hq-appr');",
               "pm.collectionVariables.set('hqa_password', 'Newman-Hq-Appr-2026x');"]),
     item("create the agent", "POST", API + "/agents", T(201, *J("pm.collectionVariables.set('hqa_agent', b.id);")),
          {"name": "Newman approval agent", "prompt": "Say hi"})]
for n in NAMES:
    S.append(seed("seed pending approval " + n, "schedule", "newman approval " + n, "hqa_" + n))
S.append(seed("seed a question", "question", "what colour?", "hqa_q"))
items.append({"name": "00 setup", "item": S})
C = []
C.append(item("GET /api/approvals lists the pending approvals with a preview", "GET", AP,
    T(200, *J("const a = b.results.find(r => r.id === pm.collectionVariables.get('hqa_a'));",
              chk("listed and pending", "pm.expect(a).to.be.an('object'); pm.expect(a.status).to.eql('pending'); pm.expect(a.sourceType).to.eql('schedule'); pm.expect(a.reviewer).to.eql('admin');"),
              chk("preview says why it is held", "pm.expect(a.preview.heldBecause).to.be.a('string'); pm.expect(a.preview.kind).to.be.a('string');"),
              chk("total counts the results", "pm.expect(b.total).to.be.at.least(6); pm.expect(b.total).to.eql(b.results.length);")))))
C.append(item("POST approve decides it as approved", "POST", AP + "/{{hqa_a}}/approve",
    T(200, *J(chk("approved, nothing ran", "pm.expect(b.approvalId).to.eql(pm.collectionVariables.get('hqa_a')); pm.expect(b.status).to.eql('approved'); pm.expect(b.ran).to.eql(false);"))), {}))
C.append(item("POST approve again is 409", "POST", AP + "/{{hqa_a}}/approve",
    T(409, *J(chk("already decided", "pm.expect(b.error).to.eql('Approval already decided');"))), {}))
C.append(item("POST deny after an approval is 409", "POST", AP + "/{{hqa_a}}/deny",
    T(409, *J(chk("already decided", "pm.expect(b.error).to.eql('Approval already decided');"))), {"reason": "too late"}))
C.append(item("POST deny decides it as denied", "POST", AP + "/{{hqa_b}}/deny",
    T(200, *J(chk("denied", "pm.expect(b.approvalId).to.eql(pm.collectionVariables.get('hqa_b')); pm.expect(b.status).to.eql('denied');"))), {"reason": "not now"}))
C.append(item("POST resolve with an unknown decision is 400", "POST", AP + "/{{hqa_c}}/resolve",
    T(400, *J(chk("decision rule", "pm.expect(b.error).to.include(\"'granted' or 'refused'\");"))), {"decision": "maybe"}))
C.append(item("POST resolve granted approves it", "POST", AP + "/{{hqa_c}}/resolve",
    T(200, *J(chk("approved", "pm.expect(b.status).to.eql('approved'); pm.expect(b.ran).to.eql(false);"))), {"decision": "granted"}))
C.append(item("POST resolve refused denies it", "POST", AP + "/{{hqa_d}}/resolve",
    T(200, *J(chk("denied", "pm.expect(b.status).to.eql('denied');"))), {"decision": "refused"}))
C.append(item("POST answer on an approval that is not a question is 422", "POST", AP + "/{{hqa_e}}/answer",
    T(422, *J(chk("not a question", "pm.expect(b.error).to.include('not a question');"))), {"answer": "blue"}))
C.append(item("POST answer without text is 400", "POST", AP + "/{{hqa_q}}/answer",
    T(400, *J(chk("text needed", "pm.expect(b.error).to.eql('answer must be text');"))), {}))
C.append(item("POST answer closes the question", "POST", AP + "/{{hqa_q}}/answer",
    T(200, *J(chk("approved with the answer", "pm.expect(b.approvalId).to.eql(pm.collectionVariables.get('hqa_q')); pm.expect(b.status).to.eql('approved');"))), {"answer": "blue"}))
C.append(item("POST answer again is 409", "POST", AP + "/{{hqa_q}}/answer",
    T(409, *J(chk("already decided", "pm.expect(b.error).to.eql('Approval already decided');"))), {"answer": "red"}))
C.append(item("POST release on an approval that is not a draft is 422", "POST", AP + "/{{hqa_e}}/release",
    T(422, *J(chk("not a draft", "pm.expect(b.error).to.include('not a draft');"))), {}))
C.append(item("POST verify without an approvalId is 400", "POST", AP + "/verify",
    T(400, *J(chk("approvalId", "pm.expect(b.error).to.include('approvalId');"))), {}))
C.append(item("POST approve of an unknown id is 404", "POST", AP + "/" + NONE + "/approve",
    T(404, *J(chk("message", "pm.expect(b.message).to.include('does not exist');"))), {}))
items.append({"name": "01 approval inbox", "item": C})
R = []
R.append(item("another user sees an empty inbox", "GET", AP, T(200, *J(chk("nothing to review", "pm.expect(b.results).to.eql([]); pm.expect(b.total).to.eql(0);"))), who="user"))
R.append(item("another user cannot approve", "POST", AP + "/{{hqa_e}}/approve", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Approval not found');"))), {}, who="user"))
R.append(item("another user cannot deny", "POST", AP + "/{{hqa_e}}/deny", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Approval not found');"))), {}, who="user"))
R.append(item("anonymous cannot approve", "POST", AP + "/{{hqa_e}}/approve", T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), {}, who="anon"))
R.append(item("anonymous cannot list", "GET", AP, T(401), who="anon"))
R.append(item("the refused attempts left the approval pending", "GET", AP,
    T(200, *J("const e = b.results.find(r => r.id === pm.collectionVariables.get('hqa_e'));",
              chk("still pending", "pm.expect(e).to.be.an('object'); pm.expect(e.status).to.eql('pending');"),
              chk("decided ones left the inbox", "pm.expect(b.results.map(r => r.id)).to.not.include(pm.collectionVariables.get('hqa_a'));")))))
items.append({"name": "02 refusals", "item": R})
TD = ["pm.test('status 200/204/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 204, 404]));"]
td = [item("delete approval " + n, "DELETE", OBJ + "/{{hqa_%s}}" % n, TD) for n in NAMES + ["q"]]
td.append(item("delete the agent", "DELETE", API + "/agents/{{hqa_agent}}", TD))
td.append(item("delete the second user", "DELETE", OCS + "/users/{{hqa_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"]))
items.append({"name": "99 teardown", "item": td})
col = {"info": {"name": "hermiq-api-success-paths-5", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
