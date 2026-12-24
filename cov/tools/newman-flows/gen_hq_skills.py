#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-4: skills catalogue success paths (import a SKILL.md
package, list, export, update, install on and uninstall from an agent, version
history) plus refusals for another user and anonymous.
Usage: gen_hq_skills.py <out.json>   (cov-newman-4, 19 Dec 2026)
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


SK = API + "/skills"
ONE = SK + "/{{hqk_skill}}"
PKG = "---\nname: newman-skill\ndescription: A newman skill\nversion: 0.1.0\n---\n# Newman\nDo the thing.\n"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqk_user}}", "password": "{{hqk_password}}"},
         pre=["pm.collectionVariables.set('hqk_user', 'newman-hq-skill');",
              "pm.collectionVariables.set('hqk_password', 'Newman-Hq-Skill-2026x');"]),
    item("create the agent", "POST", API + "/agents",
         T(201, *J("pm.collectionVariables.set('hqk_agent', b.id);")), {"name": "Newman skill agent", "prompt": "Say hi"})]})
C = []
C.append(item("POST /api/skills without a package is 400", "POST", SK,
    T(400, *J(chk("error", "pm.expect(b.error).to.include('non-empty package');"))), {}))
C.append(item("POST /api/skills imports a SKILL.md package", "POST", SK,
    T(200, *J(chk("name, description and body from the package", "pm.expect(b.name).to.eql('newman-skill'); pm.expect(b.description).to.eql('A newman skill'); pm.expect(b.body).to.eql('# Newman\\nDo the thing.\\n');"),
              chk("local, active, unmatured, owned", "pm.expect(b.source).to.eql('local'); pm.expect(b.state).to.eql('active'); pm.expect(b.maturityLevel).to.eql(0); pm.expect(b.createdBy).to.eql('admin'); pm.expect(b.installedOn).to.eql([]);"),
              "pm.collectionVariables.set('hqk_skill', b.id);")),
    {"package": PKG}))
C.append(item("GET /api/skills lists it", "GET", SK,
    T(200, *J(chk("results hold the skill", "pm.expect(b.results.map(r => r.id)).to.include(pm.collectionVariables.get('hqk_skill'));")))))
C.append(item("GET /api/skills/{id}/export returns the package", "GET", ONE + "/export",
    T(200, *J(chk("package carries name, description and body", "pm.expect(b.package).to.include('name: newman-skill'); pm.expect(b.package).to.include('description: A newman skill'); pm.expect(b.package).to.include('Do the thing.');")))))
C.append(item("GET /api/skills/{id}/export of an unknown id is 404", "GET", SK + "/" + NONE + "/export",
    T(404, *J(chk("message", "pm.expect(b.message).to.include('does not exist');")))))
C.append(item("PUT /api/skills/{id} changes the description", "PUT", ONE,
    T(200, *J(chk("changed", "pm.expect(b.description).to.eql('changed by newman'); pm.expect(b.name).to.eql('newman-skill'); pm.expect(b.id).to.eql(pm.collectionVariables.get('hqk_skill'));"),
              chk("maturity is not client writable", "pm.expect(b.maturityLevel).to.eql(0);"))),
    {"name": "newman-skill", "description": "changed by newman", "maturityLevel": 4}))
C.append(item("PUT /api/skills/{id} of an unknown id is 404", "PUT", SK + "/" + NONE,
    T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Not found');"))), {"name": "x"}))
C.append(item("POST /api/skills/{id}/install without an agent is 400", "POST", ONE + "/install",
    T(400, *J(chk("error", "pm.expect(b.error).to.include('agentId is required');"))), {}))
C.append(item("POST /api/skills/{id}/install records the agent", "POST", ONE + "/install",
    T(200, *J(chk("installed on the agent", "pm.expect(b.installedOn).to.eql([pm.collectionVariables.get('hqk_agent')]);"))), {"agentId": "{{hqk_agent}}"}))
C.append(item("DELETE /api/skills/{id}/install/{agentId} removes it", "DELETE", ONE + "/install/{{hqk_agent}}",
    T(200, *J(chk("no longer installed", "pm.expect(b.installedOn).to.eql([]);")))))
C.append(item("DELETE /api/skills/{id}/install/{agentId} again changes nothing", "DELETE", ONE + "/install/{{hqk_agent}}",
    T(200, *J(chk("still empty", "pm.expect(b.installedOn).to.eql([]);")))))
C.append(item("GET /api/skills/{id}/versions records the create and the updates", "GET", ONE + "/versions",
    T(200, *J(chk("history", "pm.expect(b.results).to.be.an('array'); pm.expect(b.results.length).to.be.above(1); pm.expect(b.results.map(r => r.action)).to.include('create'); pm.expect(b.results.map(r => r.action)).to.include('update'); pm.expect(b.results[0].user).to.eql('admin');")))))
C.append(item("GET /api/skills/{id}/versions/diff without versions is 400", "GET", ONE + "/versions/diff",
    T(400, *J(chk("error", "pm.expect(b.error).to.include('from and to version ids');")))))
C.append(item("GET /api/skills/{id}/drafts is empty for a new skill", "GET", ONE + "/drafts",
    T(200, *J(chk("empty", "pm.expect(b.results).to.eql([]);")))))
items.append({"name": "01 skills catalogue", "item": C})
R = []
R.append(item("another user sees the catalogue", "GET", SK, T(200, *J(chk("results array", "pm.expect(b.results).to.be.an('array');"))), who="user"))
R.append(item("another user cannot change the skill", "PUT", ONE, T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Not found');"))), {"description": "hijack"}, who="user"))
R.append(item("another user cannot install it on an agent", "POST", ONE + "/install", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Not found');"))), {"agentId": "{{hqk_agent}}"}, who="user"))
R.append(item("another user exports no skill content", "GET", ONE + "/export", T(200, *J(chk("empty package", "pm.expect(b.package).to.not.include('newman-skill');"))), who="user"))
R.append(item("the skill is unchanged after the refusals", "GET", SK,
    T(200, *J("const s = b.results.find(r => r.id === pm.collectionVariables.get('hqk_skill'));",
              chk("same description, not installed", "pm.expect(s.description).to.eql('changed by newman'); pm.expect(s.installedOn).to.eql([]);")))))
R.append(item("anonymous cannot list", "GET", SK, T(401, *J(chk("not logged in", "pm.expect(b.message).to.include('not logged in');"))), who="anon"))
R.append(item("anonymous cannot import", "POST", SK, T(401), {"package": PKG}, who="anon"))
R.append(item("anonymous cannot export", "GET", ONE + "/export", T(401), who="anon"))
items.append({"name": "02 refusals", "item": R})
items.append({"name": "99 teardown", "item": [
    item("delete the skill", "DELETE", "{{base_url}}/index.php/apps/openregister/api/objects/hermiq/skill/{{hqk_skill}}", ["pm.test('status 200/204/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 204, 404]));"]),
    item("delete the agent", "DELETE", API + "/agents/{{hqk_agent}}", ["pm.test('status 200/204/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 204, 404]));"]),
    item("delete the second user", "DELETE", OCS + "/users/{{hqk_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-4", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
