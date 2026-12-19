#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-12: the two AI switches: the per-organisation kill switch
(tenant-control: read, engage with a reason, release) and the per-department switch (department-control: list,
switch off and on, evidence download) on a department seeded through the OpenRegister objects API.
Usage: gen_hq_switches.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqk_user}}"}, {"key": "password", "value": "{{hqk_password}}"}]}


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








KORG = "newman-hq-kill-org"
TC = API + "/tenant-control/" + KORG
DC = API + "/department-control"
GRP = "newman-hq-dept"
OBJ = "{{base_url}}/index.php/apps/openregister/api/objects/hermiq/departmentcontrol"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqk_user}}", "password": "{{hqk_password}}"},
         pre=["pm.collectionVariables.set('hqk_user', 'newman-hq-sw2');", "pm.collectionVariables.set('hqk_password', 'Newman-Hq-Sw2-2026x');"]),
    item("seed a department through the objects API", "POST", OBJ, T(201, *J("pm.collectionVariables.set('hqk_dept', b.id);")),
         {"group": GRP, "label": "Newman dept", "aiOff": False}),
    item("release the kill switch of the test organisation", "POST", TC + "/toggle", T(200), {"engaged": False})]})
K = []
K.append(item("GET tenant-control reads a released switch", "GET", TC, T(200, *J(chk("released", "pm.expect(b.organisation).to.eql('" + KORG + "'); pm.expect(b.engaged).to.eql(false); pm.expect(b.reason).to.eql(null);")))))
K.append(item("POST toggle engages the kill switch with a reason", "POST", TC + "/toggle",
    T(200, *J(chk("engaged", "pm.expect(b.engaged).to.eql(true); pm.expect(b.reason).to.eql('newman drill'); pm.expect(b.engagedBy).to.eql('admin'); pm.expect(new Date(b.engagedAt).getTime()).to.be.above(0);"))),
    {"engaged": True, "reason": "newman drill"}))
K.append(item("GET tenant-control shows it engaged", "GET", TC, T(200, *J(chk("read back", "pm.expect(b.engaged).to.eql(true); pm.expect(b.reason).to.eql('newman drill'); pm.expect(b.engagedBy).to.eql('admin');")))))
K.append(item("POST toggle releases it with the text false and drops the reason", "POST", TC + "/toggle",
    T(200, *J(chk("released", "pm.expect(b.engaged).to.eql(false); pm.expect(b.reason).to.eql(null); pm.expect(b.engagedBy).to.eql('admin');"))), {"engaged": "false"}))
K.append(item("GET tenant-control shows it released", "GET", TC, T(200, *J(chk("read back", "pm.expect(b.engaged).to.eql(false);")))))
K.append(item("POST toggle without engaged releases (anything but true is off)", "POST", TC + "/toggle", T(200, *J(chk("off", "pm.expect(b.engaged).to.eql(false);"))), {"reason": "no flag"}))
items.append({"name": "01 organisation kill switch", "item": K})
D = []
D.append(item("GET department-control lists the seeded department", "GET", DC,
    T(200, *J(chk("listed", "const m = b.results.filter(x => x.group === '" + GRP + "'); pm.expect(m.length).to.eql(1); pm.expect(m[0].label).to.eql('Newman dept'); pm.expect(m[0].aiOff).to.eql(false); pm.expect(m[0].agentCount).to.eql(0); pm.expect(m[0].refusedRuns).to.eql(0);")))))
D.append(item("POST toggle switches the department off with a reason", "POST", DC + "/" + GRP + "/toggle",
    T(200, *J(chk("off", "pm.expect(b.group).to.eql('" + GRP + "'); pm.expect(b.aiOff).to.eql(true); pm.expect(b.switchedBy).to.eql('admin'); pm.expect(b.reason).to.eql('drill');"))), {"off": True, "reason": "drill"}))
D.append(item("GET department-control shows who and why", "GET", DC,
    T(200, *J(chk("off with the reason", "const m = b.results.filter(x => x.group === '" + GRP + "')[0]; pm.expect(m.aiOff).to.eql(true); pm.expect(m.switchedBy).to.eql('admin'); pm.expect(m.reason).to.eql('drill');")))))
D.append(item("POST toggle switches it on again with the text false", "POST", DC + "/" + GRP + "/toggle",
    T(200, *J(chk("on", "pm.expect(b.aiOff).to.eql(false); pm.expect(b.switchedBy).to.eql('admin');"))), {"off": "false"}))
D.append(item("GET evidence downloads both switches as a file", "GET", DC + "/" + GRP + "/evidence",
    T(200, *J(chk("file name", "pm.expect(pm.response.headers.get('Content-Disposition')).to.eql('attachment; filename=\"hermiq-department-" + GRP + "-evidence.json\"');"),
              chk("department", "pm.expect(b.department).to.eql({group: '" + GRP + "', label: 'Newman dept', aiOff: false});"),
              chk("switch history", "pm.expect(b.switches.length).to.eql(2); pm.expect(b.switches[0]).to.include({aiOff: true, by: 'admin', reason: 'drill'}); pm.expect(b.switches[1].aiOff).to.eql(false);"),
              chk("no refused runs", "pm.expect(b.refusedRuns).to.eql([]);")))))
D.append(item("POST toggle of a group that is not a department is 404", "POST", DC + "/newman-hq-no-dept/toggle", T(404, *J(chk("not marked", "pm.expect(b.error).to.eql('This group is not marked as a department.');"))), {"off": True}))
D.append(item("GET evidence of a group that is not a department is 404", "GET", DC + "/newman-hq-no-dept/evidence", T(404, *J(chk("not marked", "pm.expect(b.error).to.eql('This group is not marked as a department.');")))))
items.append({"name": "02 department switch", "item": D})
R = []
R.append(item("another user cannot read the kill switch", "GET", TC, T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Not found');"))), who="user"))
R.append(item("another user cannot engage the kill switch", "POST", TC + "/toggle", T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))), {"engaged": True, "reason": "hijack"}, who="user"))
R.append(item("the kill switch is still released", "GET", TC, T(200, *J(chk("released", "pm.expect(b.engaged).to.eql(false);")))))
R.append(item("another user cannot list the departments", "GET", DC, T(403, *J(chk("admin only", "pm.expect(b.message).to.include('must be an admin');"))), who="user"))
R.append(item("another user cannot switch a department", "POST", DC + "/" + GRP + "/toggle", T(403, *J(chk("admin only", "pm.expect(b.message).to.include('must be an admin');"))), {"off": True}, who="user"))
R.append(item("another user cannot download the evidence", "GET", DC + "/" + GRP + "/evidence", T(403, *J(chk("admin only", "pm.expect(b.message).to.include('must be an admin');"))), who="user"))
R.append(item("the department is still on", "GET", DC, T(200, *J(chk("on", "pm.expect(b.results.filter(x => x.group === '" + GRP + "')[0].aiOff).to.eql(false);")))))
R.append(item("anonymous cannot read the kill switch", "GET", TC, T(401), who="anon"))
R.append(item("anonymous cannot engage the kill switch", "POST", TC + "/toggle", T(401), {"engaged": True}, who="anon"))
R.append(item("anonymous cannot list the departments", "GET", DC, T(401), who="anon"))
R.append(item("anonymous cannot switch a department", "POST", DC + "/" + GRP + "/toggle", T(401), {"off": True}, who="anon"))
items.append({"name": "03 refusals", "item": R})
items.append({"name": "99 teardown", "item": [
    item("delete the seeded department", "DELETE", OBJ + "/{{hqk_dept}}", ["pm.test('status 204/200', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));"]),
    item("delete the second user", "DELETE", OCS + "/users/{{hqk_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-12", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
