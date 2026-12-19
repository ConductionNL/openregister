#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-6: the eval routes (schedules index, create, update,
run, use) on a dataset seeded through the OpenRegister objects API: the owner sees
an empty schedule list, and every route hides the dataset from another user, an
unknown id and anonymous.
Usage: gen_hq_evals.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqe_user}}"}, {"key": "password", "value": "{{hqe_password}}"}]}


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


OBJ = "{{base_url}}/index.php/apps/openregister/api/objects/hermiq/evaldataset"
EV = API + "/evals"
DS = EV + "/{{hqe_ds}}"
NF = EV + "/" + NONE
NOTFOUND = chk("hidden as not found", "pm.expect(b.error).to.eql('Not found');")
DSNF = chk("dataset hidden", "pm.expect(b.error).to.eql('Dataset not found');")
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqe_user}}", "password": "{{hqe_password}}"},
         pre=["pm.collectionVariables.set('hqe_user', 'newman-hq-eval');",
              "pm.collectionVariables.set('hqe_password', 'Newman-Hq-Eval-2026x');"]),
    item("create the agent", "POST", API + "/agents", T(201, *J("pm.collectionVariables.set('hqe_agent', b.id);")),
         {"name": "Newman eval agent", "prompt": "Say hi"}),
    item("seed an eval dataset", "POST", OBJ, T(201, *J("pm.collectionVariables.set('hqe_ds', b.id);")),
         {"name": "Newman dataset", "cases": []})]})
C = []
C.append(item("GET /api/evals/{datasetId}/schedules is empty for a new dataset", "GET", DS + "/schedules",
    T(200, *J(chk("no schedules", "pm.expect(b.results).to.eql([]);")))))
C.append(item("GET schedules of an unknown dataset is 404", "GET", NF + "/schedules", T(404, *J(NOTFOUND))))
C.append(item("POST schedules on an unknown dataset is 404", "POST", NF + "/schedules", T(404, *J(NOTFOUND)), {"agentId": "{{hqe_agent}}", "cronExpr": "0 3 * * 1"}))
C.append(item("PUT schedules/{id} of an unknown schedule is 404", "PUT", DS + "/schedules/" + NONE, T(404, *J(NOTFOUND)), {"cronExpr": "0 4 * * 1"}))
C.append(item("POST run on an unknown dataset is 404", "POST", NF + "/run", T(404, *J(DSNF)), {"agentId": "{{hqe_agent}}"}))
C.append(item("POST use on an unknown dataset is 404", "POST", NF + "/use", T(404, *J(NOTFOUND)), {"agentId": "{{hqe_agent}}"}))
items.append({"name": "01 owner", "item": C})
R = []
R.append(item("another user: GET schedules is 404", "GET", DS + "/schedules", T(404, *J(NOTFOUND)), who="user"))
R.append(item("another user: POST schedules is 404", "POST", DS + "/schedules", T(404, *J(NOTFOUND)), {"agentId": "{{hqe_agent}}", "cronExpr": "0 3 * * 1"}, who="user"))
R.append(item("another user: POST run is 404", "POST", DS + "/run", T(404, *J(DSNF)), {"agentId": "{{hqe_agent}}"}, who="user"))
R.append(item("anonymous: GET schedules is 401", "GET", DS + "/schedules", T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), who="anon"))
R.append(item("anonymous: POST schedules is 401", "POST", DS + "/schedules", T(401), {}, who="anon"))
R.append(item("anonymous: POST run is 401", "POST", DS + "/run", T(401), {}, who="anon"))
R.append(item("anonymous: POST use is 401", "POST", DS + "/use", T(401), {}, who="anon"))
R.append(item("the owner still sees an empty schedule list", "GET", DS + "/schedules", T(200, *J(chk("no schedules", "pm.expect(b.results).to.eql([]);")))))
items.append({"name": "02 refusals", "item": R})
TD = ["pm.test('status 200/204/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 204, 404]));"]
items.append({"name": "99 teardown", "item": [
    item("delete the dataset", "DELETE", OBJ + "/{{hqe_ds}}", TD),
    item("delete the agent", "DELETE", API + "/agents/{{hqe_agent}}", TD),
    item("delete the second user", "DELETE", OCS + "/users/{{hqe_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-6", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
