#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-3: schedule list and the outbound webhook signing
secret lifecycle (status, mint, mint twice, rotate, revoke, rotate after revoke)
plus refusals for another user, an unknown schedule and anonymous.
Usage: gen_hq_schedule_secret.py <out.json>   (cov-newman-4, 19 Dec 2026)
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


OBJ = "{{base_url}}/index.php/apps/openregister/api/objects/hermiq/schedule"
SC = API + "/schedules/{{hqw_sched}}"
WS = SC + "/webhook-secret"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-sched');",
              "pm.collectionVariables.set('hqw_password', 'Newman-Hq-Sched-2026x');"]),
    item("create the agent", "POST", API + "/agents",
         T(201, *J("pm.collectionVariables.set('hqw_agent', b.id);")), {"name": "Newman schedule agent", "prompt": "Say hi"}),
    item("create the schedule through the objects API", "POST", OBJ,
         T(201, *J("pm.collectionVariables.set('hqw_sched', b.id);")),
         '{"name": "Newman schedule", "agentId": "{{hqw_agent}}", "kind": "interval", "intervalMinutes": 60, "prompt": "hi", "deliver": "none", "enabled": false}')]})
C = []
C.append(item("GET /api/schedules lists the schedule with its agent and cadence", "GET", API + "/schedules",
    T(200, *J("const s = b.results.find(r => r.id === pm.collectionVariables.get('hqw_sched'));",
              chk("listed", "pm.expect(s).to.be.an('object');"),
              chk("agent, owner and cadence", "pm.expect(s.agentName).to.eql('Newman schedule agent'); pm.expect(s.owner).to.eql('admin'); pm.expect(s.when).to.eql('Every hour'); pm.expect(s.kind).to.eql('interval');"),
              chk("not failed, not enabled", "pm.expect(s.failed).to.eql(false); pm.expect(s.enabled).to.eql(false);")))))
C.append(item("GET webhook-secret before minting says not configured", "GET", WS,
    T(200, *J(chk("not configured", "pm.expect(b.configured).to.eql(false); pm.expect(b.rotatedAt).to.eql(null);")))))
C.append(item("POST webhook-secret mints a secret shown once", "POST", WS,
    T(201, *J(chk("secret and flag", "pm.expect(b.secret).to.match(/^hws_[0-9a-f]{64}$/); pm.expect(b.configured).to.eql(true); pm.expect(b.rotatedAt).to.be.a('string');"),
              "pm.collectionVariables.set('hqw_secret1', b.secret);")), {}))
C.append(item("GET webhook-secret after minting never shows the secret", "GET", WS,
    T(200, *J(chk("configured, no secret", "pm.expect(b.configured).to.eql(true); pm.expect(b).to.not.have.property('secret'); pm.expect(b.rotatedAt).to.be.a('string');")))))
C.append(item("POST webhook-secret twice is 409", "POST", WS,
    T(409, *J(chk("rotate instead", "pm.expect(b.error).to.include('rotate it instead');"))), {}))
C.append(item("POST webhook-secret/rotate replaces the secret", "POST", WS + "/rotate",
    T(200, *J(chk("a different secret", "pm.expect(b.secret).to.match(/^hws_[0-9a-f]{64}$/); pm.expect(b.secret).to.not.eql(pm.collectionVariables.get('hqw_secret1')); pm.expect(b.configured).to.eql(true);"))), {}))
C.append(item("POST webhook-secret/revoke clears it", "POST", WS + "/revoke",
    T(200, *J(chk("not configured, rotation stamp kept", "pm.expect(b.configured).to.eql(false); pm.expect(b.rotatedAt).to.be.a('string');"))), {}))
C.append(item("GET webhook-secret after revoking says not configured", "GET", WS,
    T(200, *J(chk("not configured", "pm.expect(b.configured).to.eql(false);")))))
C.append(item("POST webhook-secret/rotate after revoking is 404", "POST", WS + "/rotate",
    T(404, *J(chk("mint instead", "pm.expect(b.error).to.include('mint one instead');"))), {}))
C.append(item("POST webhook-secret mints again after a revoke", "POST", WS,
    T(201, *J(chk("fresh secret", "pm.expect(b.secret).to.match(/^hws_[0-9a-f]{64}$/); pm.expect(b.secret).to.not.eql(pm.collectionVariables.get('hqw_secret1'));"))), {}))
items.append({"name": "01 schedule webhook secret", "item": C})
R = []
for verb, path, tail in (("GET", WS, None), ("POST", WS, {}), ("POST", WS + "/rotate", {}), ("POST", WS + "/revoke", {})):
    R.append(item("another user: %s %s is 404" % (verb, path.replace(API, "")), verb, path,
        T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Schedule not found');"))), tail, who="user"))
N_WS = API + "/schedules/" + NONE + "/webhook-secret"
R.append(item("unknown schedule: GET webhook-secret is 404", "GET", N_WS, T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Schedule not found');")))))
R.append(item("unknown schedule: POST webhook-secret is 404", "POST", N_WS, T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Schedule not found');"))), {}))
R.append(item("unknown schedule: POST webhook-secret/revoke is 404", "POST", N_WS + "/revoke", T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Schedule not found');"))), {}))
R.append(item("another user does not see the schedule in the list", "GET", API + "/schedules",
    T(200, *J(chk("absent", "pm.expect(b.results.map(r => r.id)).to.not.include(pm.collectionVariables.get('hqw_sched'));"))), who="user"))
R.append(item("anonymous cannot read the status", "GET", WS, T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), who="anon"))
R.append(item("anonymous cannot mint", "POST", WS, T(401), {}, who="anon"))
R.append(item("anonymous cannot list", "GET", API + "/schedules", T(401), who="anon"))
items.append({"name": "02 refusals", "item": R})
items.append({"name": "99 teardown", "item": [
    item("delete the schedule", "DELETE", OBJ + "/{{hqw_sched}}", ["pm.test('status 200/204/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 204, 404]));"]),
    item("delete the agent", "DELETE", API + "/agents/{{hqw_agent}}", ["pm.test('status 200/204/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 204, 404]));"]),
    item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-3", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
