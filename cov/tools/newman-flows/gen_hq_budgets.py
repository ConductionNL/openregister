#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-7: cost budgets (create, update, delete, status, estimate)
for the organisation scope, with validation refusals, an unknown id, another user and anonymous.
Usage: gen_hq_budgets.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqb_user}}"}, {"key": "password", "value": "{{hqb_password}}"}]}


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



B = API + "/budgets"
V = B + "/{{hqb_budget}}"
ORG = "{{hqb_org}}"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqb_user}}", "password": "{{hqb_password}}"},
         pre=["pm.collectionVariables.set('hqb_user', 'newman-hq-bud2');", "pm.collectionVariables.set('hqb_password', 'Newman-Hq-Bud2-2026x');"]),
    item("read the active organisation", "GET", "{{base_url}}/index.php/apps/openregister/api/organisations/active",
         T(200, *J("pm.collectionVariables.set('hqb_org', b.activeOrganisation.uuid);")))]})
C = []
C.append(item("POST /api/budgets creates a daily organisation budget", "POST", B,
    T(200, *J(chk("fields stored", "pm.expect(b.scope).to.eql('organisation'); pm.expect(b.period).to.eql('daily'); pm.expect(b.tokenLimit).to.eql(500); pm.expect(b.eurLimit).to.eql(null);"),
              chk("defaults", "pm.expect(b.softThresholdPercent).to.eql(80); pm.expect(b.enabled).to.eql(true); pm.expect(b.agentId).to.eql(null);"),
              "pm.collectionVariables.set('hqb_budget', b.id);")),
    {"organisation": ORG, "scope": "organisation", "period": "daily", "tokenLimit": 500}))
C.append(item("GET /api/budgets lists it", "GET", B,
    T(200, *J(chk("budgets hold it", "const m = b.budgets.filter(x => x.id === pm.collectionVariables.get('hqb_budget')); pm.expect(m.length).to.eql(1); pm.expect(m[0].tokenLimit).to.eql(500); pm.expect(m[0].period).to.eql('daily');")))))
C.append(item("PUT /api/budgets/{id} changes the limit and the threshold, keeps the rest", "PUT", V,
    T(200, *J(chk("changed", "pm.expect(b.tokenLimit).to.eql(900); pm.expect(b.softThresholdPercent).to.eql(60);"),
              chk("kept", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hqb_budget')); pm.expect(b.scope).to.eql('organisation'); pm.expect(b.period).to.eql('daily'); pm.expect(b.enabled).to.eql(true);"))),
    {"tokenLimit": 900, "softThresholdPercent": 60}))
C.append(item("GET /api/budgets shows the change", "GET", B,
    T(200, *J(chk("stored", "const m = b.budgets.filter(x => x.id === pm.collectionVariables.get('hqb_budget')); pm.expect(m[0].tokenLimit).to.eql(900); pm.expect(m[0].softThresholdPercent).to.eql(60);")))))
C.append(item("GET /api/budgets/status reports the budget of the scope", "GET", B + "/status",
    T(200, *J(chk("shape", "pm.expect(b.scope).to.eql('organisation'); pm.expect(b.period).to.be.oneOf(['daily', 'weekly', 'monthly']); pm.expect(b.periodKey).to.be.a('string'); pm.expect(b.tokens).to.have.keys('used', 'limit', 'percent'); pm.expect(b.eur.available).to.eql(false); pm.expect(b.configured).to.eql(true);"),
              chk("not blocked on zero use", "pm.expect(b.hardCapReached).to.eql(false); pm.expect(b.softThresholdReached).to.eql(false);")))))
C.append(item("GET /api/agents/{id}/budget-estimate of an agent without runs says so", "GET", API + "/agents/" + NONE + "/budget-estimate",
    T(200, *J(chk("no history", "pm.expect(b.agentId).to.eql('" + NONE + "'); pm.expect(b.available).to.eql(false); pm.expect(b.sampleSize).to.eql(0); pm.expect(b.avgTotalTokens).to.eql(null);")))))
items.append({"name": "01 budget lifecycle", "item": C})
V_ = []
V_.append(item("POST /api/budgets with an unknown scope is 400", "POST", B,
    T(400, *J(chk("names the scope", "pm.expect(b.error).to.include('scope must be');"))), {"organisation": ORG, "scope": "everyone", "period": "daily", "tokenLimit": 1}))
V_.append(item("POST /api/budgets with an agent scope and no agent is 400", "POST", B,
    T(400, *J(chk("names the agent", "pm.expect(b.error).to.include('agentId is required');"))), {"organisation": ORG, "scope": "agent", "period": "daily", "tokenLimit": 1}))
V_.append(item("POST /api/budgets with an unknown period is 400", "POST", B,
    T(400, *J(chk("names the period", "pm.expect(b.error).to.include('period must be');"))), {"organisation": ORG, "scope": "organisation", "period": "yearly", "tokenLimit": 1}))
V_.append(item("POST /api/budgets without a limit is 400", "POST", B,
    T(400, *J(chk("names the limits", "pm.expect(b.error).to.include('tokenLimit or eurLimit');"))), {"organisation": ORG, "scope": "organisation", "period": "daily"}))
V_.append(item("POST /api/budgets without an organisation is 403", "POST", B,
    T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))), {"scope": "organisation", "period": "daily", "tokenLimit": 1}))
V_.append(item("PUT /api/budgets/{id} with an unknown period is 400", "PUT", V,
    T(400, *J(chk("names the period", "pm.expect(b.error).to.include('period must be');"))), {"period": "yearly"}))
V_.append(item("PUT /api/budgets/{id} that removes the only limit is 400", "PUT", V,
    T(400, *J(chk("names the limits", "pm.expect(b.error).to.include('tokenLimit or eurLimit');"))), {"tokenLimit": None}))
V_.append(item("the refused changes left the budget as it was", "GET", B,
    T(200, *J(chk("unchanged", "const m = b.budgets.filter(x => x.id === pm.collectionVariables.get('hqb_budget')); pm.expect(m[0].tokenLimit).to.eql(900); pm.expect(m[0].period).to.eql('daily');")))))
V_.append(item("PUT /api/budgets/{id} of an unknown id is 404", "PUT", B + "/" + NONE,
    T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');"))), {"tokenLimit": 1}))
V_.append(item("DELETE /api/budgets/{id} of an unknown id is 404", "DELETE", B + "/" + NONE,
    T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');")))))
items.append({"name": "02 validation and unknown ids", "item": V_})
R = []
R.append(item("another user sees the list", "GET", B, T(200, *J(chk("budgets array", "pm.expect(b.budgets).to.be.an('array');"))), who="user"))
R.append(item("another user cannot create a budget", "POST", B, T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))),
    {"organisation": ORG, "scope": "organisation", "period": "daily", "tokenLimit": 1}, who="user"))
R.append(item("another user cannot change a budget", "PUT", V, T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))), {"tokenLimit": 1}, who="user"))
R.append(item("another user cannot delete a budget", "DELETE", V, T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))), who="user"))
R.append(item("the budget is still as the admin left it", "GET", B,
    T(200, *J(chk("unchanged", "const m = b.budgets.filter(x => x.id === pm.collectionVariables.get('hqb_budget')); pm.expect(m.length).to.eql(1); pm.expect(m[0].tokenLimit).to.eql(900);")))))
R.append(item("anonymous cannot list", "GET", B, T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), who="anon"))
R.append(item("anonymous cannot read the status", "GET", B + "/status", T(401), who="anon"))
R.append(item("anonymous cannot estimate", "GET", API + "/agents/" + NONE + "/budget-estimate", T(401), who="anon"))
R.append(item("anonymous cannot create", "POST", B, T(401), {"organisation": ORG, "scope": "organisation", "period": "daily", "tokenLimit": 1}, who="anon"))
items.append({"name": "03 refusals", "item": R})
D = []
D.append(item("DELETE /api/budgets/{id} removes it", "DELETE", V, T(200, *J(chk("deleted", "pm.expect(b.deleted).to.eql(true);")))))
D.append(item("DELETE it again is 404", "DELETE", V, T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');")))))
D.append(item("the list no longer holds it", "GET", B, T(200, *J(chk("gone", "pm.expect(b.budgets.map(x => x.id)).to.not.include(pm.collectionVariables.get('hqb_budget'));")))))
items.append({"name": "04 delete", "item": D})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqb_user}}?format=json",
    ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-7", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
