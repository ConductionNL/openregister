#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-2: agent template success paths (create, list,
update, export, import into quarantine, approve, delete) plus refusals for
another user and anonymous.
Usage: gen_hq_templates.py <out.json>   (cov-newman-4, 19 Dec 2026)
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


T_ = API + "/agent-templates"
V = "{{hqt_tpl}}"
items = []
items.append({"name": "00 setup", "item": [item("create the second user", "POST", OCS + "/users?format=json",
    ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
    {"userid": "{{hqt_user}}", "password": "{{hqt_password}}"},
    pre=["pm.collectionVariables.set('hqt_user', 'newman-hq-tpl2');",
         "pm.collectionVariables.set('hqt_password', 'Newman-Hq-Tpl2-2026x');"])]})
C = []
C.append(item("POST /api/agent-templates creates a template", "POST", T_,
    T(201, *J(chk("fields stored", "pm.expect(b.name).to.eql('Newman template'); pm.expect(b.category).to.eql('ops'); pm.expect(b.systemPrompt).to.eql('Be brief');"),
              chk("local, active, versioned", "pm.expect(b.source).to.eql('local'); pm.expect(b.state).to.eql('active'); pm.expect(b.version).to.eql('0.1.0'); pm.expect(b.createdBy).to.eql('admin');"),
              "pm.collectionVariables.set('hqt_tpl', b.id);")),
    {"name": "Newman template", "description": "first", "category": "ops", "systemPrompt": "Be brief", "tools": []}))
C.append(item("POST /api/agent-templates without a name is 400", "POST", T_,
    T(400, *J(chk("error names the property", "pm.expect(b.error).to.include('name');"))), {}))
C.append(item("GET /api/agent-templates lists it", "GET", T_,
    T(200, *J(chk("results hold the template", "pm.expect(b.results.map(r => r.id)).to.include(pm.collectionVariables.get('hqt_tpl'));")))))
C.append(item("PUT /api/agent-templates/{id} changes the description and keeps the rest", "PUT", T_ + "/" + V,
    T(200, *J(chk("changed", "pm.expect(b.description).to.eql('second');"), chk("kept", "pm.expect(b.name).to.eql('Newman template'); pm.expect(b.systemPrompt).to.eql('Be brief'); pm.expect(b.category).to.eql('ops');"))),
    {"description": "second"}))
C.append(item("PUT /api/agent-templates/{id} of an unknown id is 404", "PUT", T_ + "/" + NONE,
    T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Not found');"))), {"description": "x"}))
C.append(item("GET /api/agent-templates/{id}/export returns the package", "GET", T_ + "/" + V + "/export",
    T(200, *J("const p = JSON.parse(b.package);",
              chk("package carries the template", "pm.expect(p.name).to.eql('Newman template'); pm.expect(p.description).to.eql('second'); pm.expect(p.category).to.eql('ops'); pm.expect(p.systemPrompt).to.eql('Be brief'); pm.expect(p.tools).to.eql([]);"),
              "pm.collectionVariables.set('hqt_package', b.package);"))))
C.append(item("GET /api/agent-templates/{id}/export of an unknown id is 404", "GET", T_ + "/" + NONE + "/export",
    T(404, *J(chk("message", "pm.expect(b.message).to.include('does not exist');")))))
C.append(item("POST /api/agent-templates/import without a package is 400", "POST", T_ + "/import",
    T(400, *J(chk("error", "pm.expect(b.error).to.include('non-empty package');"))), {}))
C.append(item("POST /api/agent-templates/import puts the package in quarantine", "POST", T_ + "/import",
    T(201, *J(chk("copy of the package", "pm.expect(b.name).to.eql('Newman template'); pm.expect(b.systemPrompt).to.eql('Be brief'); pm.expect(b.id).to.not.eql(pm.collectionVariables.get('hqt_tpl'));"),
              chk("quarantined until reviewed", "pm.expect(b.state).to.eql('quarantined'); pm.expect(b.source).to.eql('org'); pm.expect(b.quarantineReason).to.include('awaiting review'); pm.expect(b.scanReport.safe).to.eql(true);"),
              "pm.collectionVariables.set('hqt_imported', b.id);")),
    "{\"package\": {{hqt_package_json}}}", pre=["pm.collectionVariables.set('hqt_package_json', JSON.stringify(pm.collectionVariables.get('hqt_package')));"]))
C.append(item("POST /api/agent-templates/{id}/approve activates the imported template", "POST", T_ + "/{{hqt_imported}}/approve",
    T(200, *J(chk("active", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hqt_imported'));"))), {}))
C.append(item("POST /api/agent-templates/{id}/approve of an unknown id is 404", "POST", T_ + "/" + NONE + "/approve",
    T(404, *J(chk("message", "pm.expect(b.message).to.include('does not exist');"))), {}))
items.append({"name": "01 agent templates", "item": C})
R = []
R.append(item("another user sees the list", "GET", T_, T(200, *J(chk("results array", "pm.expect(b.results).to.be.an('array');"))), who="user"))
R.append(item("another user cannot create a template", "POST", T_, T(400, *J(chk("permission error", "pm.expect(b.error).to.include('does not have permission');"))), {"name": "user template"}, who="user"))
R.append(item("another user cannot change a template", "PUT", T_ + "/" + V, T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Not found');"))), {"description": "hijack"}, who="user"))
R.append(item("another user cannot delete a template", "DELETE", T_ + "/" + V, T(404), who="user"))
R.append(item("anonymous cannot list", "GET", T_, T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), who="anon"))
R.append(item("anonymous cannot export", "GET", T_ + "/" + V + "/export", T(401), who="anon"))
items.append({"name": "02 refusals", "item": R})
D = []
D.append(item("DELETE the imported template", "DELETE", T_ + "/{{hqt_imported}}", T(200)))
D.append(item("DELETE the template", "DELETE", T_ + "/" + V, T(200)))
D.append(item("DELETE it again is 404", "DELETE", T_ + "/" + V, T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Not found');")))))
D.append(item("the list no longer holds it", "GET", T_, T(200, *J(chk("gone", "pm.expect(b.results.map(r => r.id)).to.not.include(pm.collectionVariables.get('hqt_tpl'));")))))
items.append({"name": "03 delete", "item": D})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqt_user}}?format=json",
    ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-2", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
