#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-8: guardrail policies (upsert per organisation, update, effective read, validation
refusals, another user, unknown id, anonymous). A policy is kept per organisation id, so the
collection uses a fixed organisation id and reruns update the same row.
Usage: gen_hq_guardrails.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqg_user}}"}, {"key": "password", "value": "{{hqg_password}}"}]}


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




P = API + "/guardrail-policies"
V = P + "/{{hqg_policy}}"
ORG = "newman-hq-guardrail-org"
FULL = {"organisation": ORG, "inputFilters": {"piiAction": "block", "promptInjectionAction": "block"},
        "outputFilters": {"piiAction": "redact"},
        "toolPolicy": [{"toolId": "web.search", "classification": "deny"}, {"toolId": "mail.send", "classification": "confirm"}],
        "packageAllowlist": ["acme/tool"], "enabled": False}
items = []
items.append({"name": "00 setup", "item": [item("create the second user", "POST", OCS + "/users?format=json",
    ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
    {"userid": "{{hqg_user}}", "password": "{{hqg_password}}"},
    pre=["pm.collectionVariables.set('hqg_user', 'newman-hq-grd2');", "pm.collectionVariables.set('hqg_password', 'Newman-Hq-Grd2-2026x');"])]})
C = []
C.append(item("POST /api/guardrail-policies stores a policy for the organisation", "POST", P,
    T(200, *J(chk("organisation and source", "pm.expect(b.organisation).to.eql('" + ORG + "'); pm.expect(b.source).to.eql('organisation');"),
              chk("filters stored", "pm.expect(b.inputFilters).to.eql({piiAction: 'block', promptInjectionAction: 'block'}); pm.expect(b.outputFilters).to.eql({piiAction: 'redact'});"),
              chk("tool policy and allowlist stored", "pm.expect(b.toolPolicy).to.eql([{toolId: 'web.search', classification: 'deny'}, {toolId: 'mail.send', classification: 'confirm'}]); pm.expect(b.packageAllowlist).to.eql(['acme/tool']); pm.expect(b.enabled).to.eql(false);"),
              "pm.collectionVariables.set('hqg_policy', b.id);")), FULL))
C.append(item("POST /api/guardrail-policies again updates the same row", "POST", P,
    T(200, *J(chk("same id", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hqg_policy'));"), chk("new values", "pm.expect(b.enabled).to.eql(true); pm.expect(b.inputFilters.piiAction).to.eql('redact');"))),
    dict(FULL, enabled=True, inputFilters={"piiAction": "redact", "promptInjectionAction": "off"})))
C.append(item("GET /api/guardrail-policies/effective of the organisation returns the stored policy", "GET", P + "/effective?organisation=" + ORG,
    T(200, *J(chk("stored policy", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hqg_policy')); pm.expect(b.source).to.eql('organisation'); pm.expect(b.inputFilters).to.eql({piiAction: 'redact', promptInjectionAction: 'off'}); pm.expect(b.toolPolicy.length).to.eql(2);")))))
C.append(item("GET /api/guardrail-policies/effective of an organisation without one falls back to the defaults", "GET", P + "/effective?organisation=newman-hq-no-policy-org",
    T(200, *J(chk("fallback", "pm.expect(b.source).to.eql('fallback'); pm.expect(b.enabled).to.eql(true); pm.expect(b.inputFilters).to.eql({piiAction: 'off', promptInjectionAction: 'off'}); pm.expect(b.toolPolicy).to.eql([]);")))))
C.append(item("GET /api/guardrail-policies lists it", "GET", P,
    T(200, *J(chk("list holds it", "const m = b.policies.filter(x => x.id === pm.collectionVariables.get('hqg_policy')); pm.expect(m.length).to.eql(1); pm.expect(m[0].organisation).to.eql('" + ORG + "');")))))
C.append(item("PUT /api/guardrail-policies/{id} replaces the policy with the new body", "PUT", V,
    T(200, *J(chk("new values", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hqg_policy')); pm.expect(b.outputFilters).to.eql({piiAction: 'block'}); pm.expect(b.enabled).to.eql(true);"),
              chk("fields of the body", "pm.expect(b.inputFilters).to.eql({piiAction: 'off', promptInjectionAction: 'block'}); pm.expect(b.toolPolicy).to.eql([{toolId: 'web.search', classification: 'auto'}]); pm.expect(b.packageAllowlist).to.eql(['acme/other']);"))),
    {"inputFilters": {"piiAction": "off", "promptInjectionAction": "block"}, "outputFilters": {"piiAction": "block"},
     "toolPolicy": [{"toolId": "web.search", "classification": "auto"}], "packageAllowlist": ["acme/other"], "enabled": True}))
C.append(item("the effective policy shows the PUT", "GET", P + "/effective?organisation=" + ORG,
    T(200, *J(chk("stored", "pm.expect(b.outputFilters.piiAction).to.eql('block'); pm.expect(b.packageAllowlist).to.eql(['acme/other']);")))))
items.append({"name": "01 policy lifecycle", "item": C})
X = []
X.append(item("POST with an unknown PII action is 400", "POST", P, T(400, *J(chk("names the value", "pm.expect(b.error).to.include('piiAction'); pm.expect(b.error).to.include('explode'); pm.expect(b.error).to.include('off, redact, block');"))),
    {"organisation": ORG, "inputFilters": {"piiAction": "explode"}}))
X.append(item("POST with an unknown injection action is 400", "POST", P, T(400, *J(chk("names the value", "pm.expect(b.error).to.include('promptInjectionAction'); pm.expect(b.error).to.include('off, block');"))),
    {"organisation": ORG, "inputFilters": {"promptInjectionAction": "flag"}}))
X.append(item("POST with an unknown output action is 400", "POST", P, T(400, *J(chk("names the value", "pm.expect(b.error).to.include('outputFilters');"))),
    {"organisation": ORG, "outputFilters": {"piiAction": "shout"}}))
X.append(item("POST with a tool policy that is not a list is 400", "POST", P, T(400, *J(chk("names the shape", "pm.expect(b.error).to.include('toolPolicy must be an array');"))),
    {"organisation": ORG, "toolPolicy": "nope"}))
X.append(item("POST with an unknown tool classification is 400", "POST", P, T(400, *J(chk("lists the allowed values", "pm.expect(b.error).to.include('classification'); pm.expect(b.error).to.include('auto, confirm, deny');"))),
    {"organisation": ORG, "toolPolicy": [{"toolId": "x", "classification": "weird"}]}))
X.append(item("POST with a package allowlist that is not a list is 400", "POST", P, T(400, *J(chk("names the shape", "pm.expect(b.error).to.include('packageAllowlist must be a list');"))),
    {"organisation": ORG, "packageAllowlist": "x"}))
X.append(item("PUT with an unknown classification is 400", "PUT", V, T(400, *J(chk("lists the allowed values", "pm.expect(b.error).to.include('auto, confirm, deny');"))),
    {"toolPolicy": [{"toolId": "x", "classification": "weird"}]}))
X.append(item("PUT of an unknown id is 404", "PUT", P + "/" + NONE, T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');"))), {}))
X.append(item("the refused requests left the policy as it was", "GET", P + "/effective?organisation=" + ORG,
    T(200, *J(chk("unchanged", "pm.expect(b.outputFilters.piiAction).to.eql('block'); pm.expect(b.toolPolicy).to.eql([{toolId: 'web.search', classification: 'auto'}]);")))))
items.append({"name": "02 validation and unknown ids", "item": X})
R = []
R.append(item("another user cannot create a policy", "POST", P, T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))), FULL, who="user"))
R.append(item("another user cannot change a policy", "PUT", V, T(403, *J(chk("forbidden", "pm.expect(b.error).to.eql('Forbidden');"))), {"enabled": False}, who="user"))
R.append(item("another user cannot read the policy of the organisation", "GET", P + "/effective?organisation=" + ORG,
    T(403, *J(chk("refused", "pm.expect(b.error).to.include('not allowed to read');"))), who="user"))
R.append(item("another user lists no policies of other organisations", "GET", P,
    T(200, *J(chk("hidden", "pm.expect(b.policies.map(x => x.id)).to.not.include(pm.collectionVariables.get('hqg_policy'));"))), who="user"))
R.append(item("the policy is still as the admin left it", "GET", P + "/effective?organisation=" + ORG,
    T(200, *J(chk("unchanged", "pm.expect(b.enabled).to.eql(true); pm.expect(b.packageAllowlist).to.eql(['acme/other']);")))))
R.append(item("anonymous cannot list", "GET", P, T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), who="anon"))
R.append(item("anonymous cannot read the effective policy", "GET", P + "/effective", T(401), who="anon"))
R.append(item("anonymous cannot create", "POST", P, T(401), FULL, who="anon"))
R.append(item("anonymous cannot update", "PUT", V, T(401), {"enabled": False}, who="anon"))
items.append({"name": "03 refusals", "item": R})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqg_user}}?format=json",
    ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-8", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
