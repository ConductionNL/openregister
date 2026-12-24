#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-18: the AI feature register (acknowledge, enable, disable, binding policy ceiling and residency,
residency overview, publish readiness gate, withdraw, run-on-document input check); admin-only 403 for a second user, 404, anonymous 401.
Usage: gen_hq_ai_features.py <out.json>   (cov-newman-4, 19 Dec 2026)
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














FT = API + "/ai-features"
F = FT + "/{{hq_fid}}"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-c18');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-C18-2026x');"]),
    item("find the form-fill feature", "GET", FT, T(200, *J(chk("registered with a slug and a risk category", "const f = b.results.find(r => r.slug === 'form-fill'); pm.expect(f).to.be.an('object'); pm.expect(f.id).to.be.a('string').and.not.empty; pm.expect(f.riskCategory).to.be.a('string'); pm.expect(b.total).to.eql(b.results.length); pm.collectionVariables.set('hq_fid', f.id);"))))]})
A = []
A.append(item("the owner of the action acknowledges the feature", "POST", FT + "/form-fill/acknowledge", T(200, *J(chk("stamped with who and when", "pm.expect(b.slug).to.eql('form-fill'); pm.expect(b.dpoAckBy).to.eql('admin'); pm.expect(b.dpoAckAt).to.be.a('string').and.not.empty; pm.expect(b.id).to.eql(pm.collectionVariables.get('hq_fid'));")))))
A.append(item("acknowledging again keeps the stamp", "POST", FT + "/form-fill/acknowledge", T(200, *J(chk("still admin", "pm.expect(b.dpoAckBy).to.eql('admin');")))))
A.append(item("an unknown slug is 404", "POST", FT + "/newman-no-such-feature/acknowledge", T(404, *J(chk("says why", "pm.expect(b.error).to.eql('AI feature not found');")))))
A.append(item("enable turns the feature on", "POST", F + "/enable", T(200, *J(chk("enabled", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hq_fid')); pm.expect(b.lifecycle).to.eql('enabled');")))))
A.append(item("the register shows it enabled", "GET", FT, T(200, *J(chk("lifecycle enabled and acknowledged", "const f = b.results.find(r => r.slug === 'form-fill'); pm.expect(f.lifecycle).to.eql('enabled'); pm.expect(f.dpoAckBy).to.eql('admin');")))))
A.append(item("disable turns it off", "POST", F + "/disable", T(200, *J(chk("disabled", "pm.expect(b.lifecycle).to.eql('disabled');")))))
A.append(item("the register shows it disabled", "GET", FT, T(200, *J(chk("lifecycle disabled", "pm.expect(b.results.find(r => r.slug === 'form-fill').lifecycle).to.eql('disabled');")))))
A.append(item("an unknown feature cannot be enabled", "POST", FT + "/" + NONE + "/enable", T(404)))
A.append(item("a second user cannot enable", "POST", F + "/enable", T(403, *J(chk("says why", "pm.expect(b.error).to.eql(\"Action 'aifeature.enable' requires admin rights\");"))), who="user"))
A.append(item("a second user cannot acknowledge", "POST", FT + "/form-fill/acknowledge", T(403), who="user"))
A.append(item("anonymous cannot enable", "POST", F + "/enable", T(401), who="anon"))
items.append({"name": "01 acknowledge, enable, disable", "item": A})
B = []
B.append(item("a binding outside the model policy is refused", "PUT", F + "/binding", T(422, *J(chk("names the policy", "pm.expect(b.error).to.include('model-policy check'); pm.expect(b.error).to.include('newman-nonexistent');"))), {"provider": "newman-nonexistent", "model": "x"}))
B.append(item("a required residency is stored with an empty binding", "PUT", F + "/binding", T(200, *J(chk("residency eu, no provider", "pm.expect(b.requiredResidency).to.eql('eu'); pm.expect(b.provider).to.eql(null); pm.expect(b.model).to.eql(null);"))), {"provider": "", "model": "", "requiredResidency": "eu"}))
B.append(item("the overview lists the residency the feature requires", "GET", FT + "/residency", T(200, *J(chk("requiredResidency eu", "const f = b.results.find(r => r.slug === 'form-fill'); pm.expect(f.requiredResidency).to.eql('eu'); pm.expect(f.source).to.be.a('string');")))))
B.append(item("an empty binding clears the residency", "PUT", F + "/binding", T(200, *J(chk("cleared", "pm.expect(b.requiredResidency).to.eql(null); pm.expect(b.provider).to.eql(null);"))), {"provider": "", "model": "", "requiredResidency": ""}))
B.append(item("the overview shows it cleared", "GET", FT + "/residency", T(200, *J(chk("no required residency", "pm.expect(b.results.find(r => r.slug === 'form-fill').requiredResidency).to.eql(null);")))))
B.append(item("an unknown feature cannot be bound", "PUT", FT + "/" + NONE + "/binding", T(404), {"provider": "", "model": ""}))
B.append(item("a second user cannot bind", "PUT", F + "/binding", T(403), {"provider": "", "model": ""}, who="user"))
B.append(item("a second user reads the overview", "GET", FT + "/residency", T(200, *J(chk("all features", "pm.expect(b.results.length).to.be.above(0);"))), who="user"))
B.append(item("anonymous cannot read the overview", "GET", FT + "/residency", T(401), who="anon"))
items.append({"name": "02 binding and residency", "item": B})
C = []
C.append(item("publishing an unready feature names what is missing", "POST", F + "/publish", T(422, *J(chk("fail-closed with the missing fields", "pm.expect(b.error).to.eql('Not ready to publish to the Algoritmeregister.'); pm.expect(b.missing).to.include.members(['lifecycle', 'statutoryBasis', 'impactAssessments', 'responsible', 'publicatiecategorie']);")))))
C.append(item("enable the feature again", "POST", F + "/enable", T(200)))
C.append(item("an enabled feature no longer lacks the lifecycle", "POST", F + "/publish", T(422, *J(chk("lifecycle off the list, the rest still missing", "pm.expect(b.missing).to.not.include('lifecycle'); pm.expect(b.missing).to.include.members(['statutoryBasis', 'impactAssessments']);")))))
C.append(item("disable the feature again", "POST", F + "/disable", T(200)))
C.append(item("the failed publish stores nothing", "GET", FT, T(200, *J(chk("still no reference", "pm.expect(b.results.find(r => r.slug === 'form-fill').algoritmeregisterRef).to.eql(null);")))))
C.append(item("an unknown feature cannot be published", "POST", FT + "/" + NONE + "/publish", T(404)))
C.append(item("withdraw marks the feature withdrawn", "POST", F + "/withdraw", T(200, *J(chk("ingetrokken and no reference", "pm.expect(b.algoritmeregisterStatus).to.eql('ingetrokken'); pm.expect(b.algoritmeregisterRef).to.eql(null); pm.expect(b.slug).to.eql('form-fill');")))))
C.append(item("an unknown feature cannot be withdrawn", "POST", FT + "/" + NONE + "/withdraw", T(404)))
C.append(item("a second user cannot publish", "POST", F + "/publish", T(403), who="user"))
C.append(item("a second user cannot withdraw", "POST", F + "/withdraw", T(403), who="user"))
C.append(item("run-on-document needs the document reference", "POST", FT + "/form-fill/run-on-document", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('A feature run on a document needs the document reference');"))), {}))
C.append(item("anonymous cannot publish", "POST", F + "/publish", T(401), who="anon"))
items.append({"name": "03 publish, withdraw, run", "item": C})
items.append({"name": "99 cleanup", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-18", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"}, "item": items,
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}]}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
