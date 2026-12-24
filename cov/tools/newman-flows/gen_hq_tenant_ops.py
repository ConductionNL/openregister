#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-11: tenant ops (quota, audit export, incidents, periodic access review:
attest and reassign on an agent the collection creates). Incident records have no delete route, so each
run adds one incident; assertions look the new one up by its uuid.
Usage: gen_hq_tenant_ops.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqt_user}}"}, {"key": "password", "value": "{{hqt_password}}"}]}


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







TO = API + "/tenant-ops"
AG = API + "/agents"
AGV = "{{hqt_agent}}"
ADMIN = lambda act: chk("needs admin", "pm.expect(b.error).to.eql(\"Action '%s' requires admin rights\");" % act)
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqt_user}}", "password": "{{hqt_password}}"},
         pre=["pm.collectionVariables.set('hqt_user', 'newman-hq-ops2');", "pm.collectionVariables.set('hqt_password', 'Newman-Hq-Ops2-2026x');"]),
    item("create an agent to review", "POST", AG, T(201, *J("pm.collectionVariables.set('hqt_agent', b.id);")), {"name": "Newman review agent", "systemPrompt": "x"})]})
Q = []
Q.append(item("GET quota reports the limits", "GET", TO + "/quota",
    T(200, *J(chk("schedules", "pm.expect(b.schedules).to.have.keys('count', 'limit', 'atLimit'); pm.expect(b.schedules.limit).to.be.above(0); pm.expect(b.schedules.atLimit).to.eql(false);"),
              chk("agents", "pm.expect(b.agents).to.have.keys('count', 'limit', 'atLimit', 'note'); pm.expect(b.agents.limit).to.be.above(0);")))))
Q.append(item("POST an incident stores it", "POST", TO + "/incidents",
    T(201, *J(chk("fields", "pm.expect(b.description).to.eql('Newman outage'); pm.expect(b.impact).to.eql('low'); pm.expect(b.actionsTaken).to.eql('restarted'); pm.expect(b.createdBy).to.eql('admin'); pm.expect(b.linkedRunIds).to.eql(['r1', 'r2']); pm.expect(b.linkedAgentId).to.eql(null);"),
              chk("uuid and time", "pm.expect(b.uuid).to.match(/^[0-9a-f-]{36}$/); pm.expect(new Date(b.createdAt).getTime()).to.be.above(0);"),
              "pm.collectionVariables.set('hqt_incident', b.uuid);")),
    {"description": "Newman outage", "impact": "low", "actionsTaken": "restarted", "linkedRunIds": ["r1", "r2"]}))
Q.append(item("POST an incident linked to an agent keeps the link", "POST", TO + "/incidents",
    T(201, *J(chk("linked", "pm.expect(b.linkedAgentId).to.eql(pm.collectionVariables.get('hqt_agent')); pm.expect(b.linkedRunIds).to.eql([]);"),
              "pm.collectionVariables.set('hqt_incident2', b.uuid);")),
    {"description": "Newman agent outage", "impact": "none", "actionsTaken": "none needed", "linkedAgentId": "{{hqt_agent}}"}))
Q.append(item("GET incidents lists both", "GET", TO + "/incidents",
    T(200, *J(chk("both stored", "const ids = b.incidents.map(x => x.uuid); pm.expect(ids).to.include(pm.collectionVariables.get('hqt_incident')); pm.expect(ids).to.include(pm.collectionVariables.get('hqt_incident2'));")))))
for field in ["description", "impact", "actionsTaken"]:
    body = {"description": "d", "impact": "i", "actionsTaken": "a"}
    del body[field]
    Q.append(item("POST an incident without %s is 422" % field, "POST", TO + "/incidents",
        T(422, *J(chk("names the three", "pm.expect(b.error).to.eql('description, impact, and actionsTaken are required');"))), body))
Q.append(item("GET audit-export carries the incident", "GET", TO + "/audit-export",
    T(200, *J(chk("export shape", "pm.expect(b.export).to.eql('eu-ai-act-audit'); pm.expect(b.recordCount).to.eql(b.records.length);"),
              chk("incident record", "const r = b.records.filter(x => x.objectType === 'incident' && x.objectUuid === pm.collectionVariables.get('hqt_incident')); pm.expect(r.length).to.eql(1); pm.expect(r[0].action).to.eql('incident_recorded');")))))
items.append({"name": "01 quota, incidents and audit export", "item": Q})
A = []
A.append(item("GET access-review lists the agent as never reviewed", "GET", TO + "/access-review",
    T(200, *J(chk("listed", "const m = b.agents.filter(x => x.uuid === pm.collectionVariables.get('hqt_agent')); pm.expect(m.length).to.eql(1); pm.expect(m[0].owner).to.eql('admin'); pm.expect(m[0].reviewedAt).to.eql(null); pm.expect(m[0].reviewedBy).to.eql(null); pm.expect(m[0].actingUser).to.eql(null);")))))
A.append(item("POST attest stamps the review", "POST", TO + "/access-review/" + AGV + "/attest",
    T(200, *J(chk("reviewed by the admin", "pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hqt_agent')); pm.expect(b.reviewedBy).to.eql('admin'); pm.expect(new Date(b.reviewedAt).getTime()).to.be.above(0);"))), {}))
A.append(item("GET access-review shows the attestation", "GET", TO + "/access-review",
    T(200, *J(chk("stored", "const m = b.agents.filter(x => x.uuid === pm.collectionVariables.get('hqt_agent')); pm.expect(m[0].reviewedBy).to.eql('admin'); pm.expect(m[0].reviewedAt).to.be.a('string');")))))
A.append(item("POST reassign without a user is 422", "POST", TO + "/access-review/" + AGV + "/reassign",
    T(422, *J(chk("required", "pm.expect(b.error).to.eql('actingUser is required');"))), {}))
A.append(item("POST reassign to an unknown user is 422", "POST", TO + "/access-review/" + AGV + "/reassign",
    T(422, *J(chk("unknown", "pm.expect(b.error).to.eql('Target user does not exist or is not active');"))), {"actingUser": "newman-no-such-user"}))
A.append(item("POST reassign to the second user sets the acting user", "POST", TO + "/access-review/" + AGV + "/reassign",
    T(200, *J(chk("reassigned", "pm.expect(b.actingUser).to.eql(pm.collectionVariables.get('hqt_user')); pm.expect(b.owner).to.eql('admin');"))), {"actingUser": "{{hqt_user}}"}))
A.append(item("GET access-review shows the acting user", "GET", TO + "/access-review",
    T(200, *J(chk("stored", "const m = b.agents.filter(x => x.uuid === pm.collectionVariables.get('hqt_agent')); pm.expect(m[0].actingUser).to.eql(pm.collectionVariables.get('hqt_user'));")))))
items.append({"name": "02 access review", "item": A})
R = []
R.append(item("another user can read the incidents", "GET", TO + "/incidents", T(200, *J(chk("list", "pm.expect(b.incidents).to.be.an('array');"))), who="user"))
R.append(item("another user can read the quota", "GET", TO + "/quota", T(200, *J(chk("shape", "pm.expect(b.schedules.limit).to.be.above(0);"))), who="user"))
R.append(item("another user cannot create an incident", "POST", TO + "/incidents", T(403, *J(ADMIN("tenantops.create-incident"))), {"description": "d", "impact": "i", "actionsTaken": "a"}, who="user"))
R.append(item("another user cannot attest a review", "POST", TO + "/access-review/" + AGV + "/attest", T(403, *J(ADMIN("tenantops.attest-review"))), {}, who="user"))
R.append(item("another user cannot reassign an agent", "POST", TO + "/access-review/" + AGV + "/reassign", T(403, *J(ADMIN("tenantops.reassign-agent"))), {"actingUser": "admin"}, who="user"))
R.append(item("the acting user is still the second user", "GET", TO + "/access-review",
    T(200, *J(chk("unchanged", "const m = b.agents.filter(x => x.uuid === pm.collectionVariables.get('hqt_agent')); pm.expect(m[0].actingUser).to.eql(pm.collectionVariables.get('hqt_user'));")))))
for label, method, url in [("quota", "GET", TO + "/quota"), ("incidents", "GET", TO + "/incidents"), ("audit export", "GET", TO + "/audit-export"), ("access review", "GET", TO + "/access-review")]:
    R.append(item("anonymous cannot read " + label, method, url, T(401), who="anon"))
R.append(item("anonymous cannot create an incident", "POST", TO + "/incidents", T(401), {"description": "d", "impact": "i", "actionsTaken": "a"}, who="anon"))
R.append(item("anonymous cannot attest", "POST", TO + "/access-review/" + AGV + "/attest", T(401), {}, who="anon"))
items.append({"name": "03 refusals", "item": R})
items.append({"name": "99 teardown", "item": [
    item("delete the agent", "DELETE", AG + "/" + AGV, T(200)),
    item("delete the second user", "DELETE", OCS + "/users/{{hqt_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-11", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
