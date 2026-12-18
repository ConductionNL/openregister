#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-1: agent lifecycle success paths
(create/patch/put/delete, availability, versions, webhook secret, answer cache,
shared memory, read-only listings) plus refusals for another user and anonymous.
Usage: gen_hq_agent_lifecycle.py <out.json>   (cov-newman-4, 18 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqs_user}}"}, {"key": "password", "value": "{{hqs_password}}"}]}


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


A = API + "/agents/{{hqs_agent}}"
items = []
S = []
S.append(item("create the second user", "POST", OCS + "/users?format=json",
              ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
              {"userid": "{{hqs_user}}", "password": "{{hqs_password}}"},
              pre=["pm.collectionVariables.set('hqs_user', 'newman-hq-success');",
                   "pm.collectionVariables.set('hqs_password', 'Newman-Hq-Success-2026x');"]))
items.append({"name": "00 setup", "item": S})

C = []
C.append(item("POST /api/agents creates an agent with defaults", "POST", API + "/agents",
              T(201, *J(chk("id and name", "pm.expect(b.id).to.be.a('string'); pm.expect(b.name).to.eql('Newman success agent');"),
                        chk("private, active, default meta-tools", "pm.expect(b.isPrivate).to.eql(true); pm.expect(b.active).to.eql(true); pm.expect(b.tools).to.eql(['hermiq.searchTools','hermiq.listAvailableTools','hermiq.requestToolAccess']);"),
                        "pm.collectionVariables.set('hqs_agent', b.id);")),
              {"name": "Newman success agent", "prompt": "Say hi"}))
C.append(item("POST /api/agents with explicit empty tools is respected", "POST", API + "/agents",
              T(201, *J(chk("no tools", "pm.expect(b.tools).to.eql([]);"), chk("not private when asked", "pm.expect(b.isPrivate).to.eql(false);"),
                        "pm.collectionVariables.set('hqs_agent2', b.id);")),
              {"name": "Newman no tools", "prompt": "x", "tools": [], "isPrivate": False}))
C.append(item("POST /api/agents without a name is 400", "POST", API + "/agents",
              T(400, *J(chk("error names the name", "pm.expect(b.error).to.include('name');"))), {}))
C.append(item("GET /api/agents/{id} reads it back", "GET", A,
              T(200, *J(chk("same agent", "pm.expect(b.id).to.eql(pm.collectionVariables.get('hqs_agent')); pm.expect(b.name).to.eql('Newman success agent');")))))
C.append(item("PATCH /api/agents/{id} renames", "PATCH", A,
              T(200, *J(chk("renamed", "pm.expect(b.name).to.eql('Newman renamed');"), chk("instructions kept", "pm.expect(b.prompt).to.eql('Say hi');"))),
              {"name": "Newman renamed"}))
C.append(item("PUT /api/agents/{id} replaces name and prompt", "PUT", A,
              T(200, *J(chk("name and prompt", "pm.expect(b.name).to.eql('Newman replaced'); pm.expect(b.prompt).to.eql('Say bye');"))),
              {"name": "Newman replaced", "prompt": "Say bye"}))
C.append(item("GET /api/agents/{id} shows the PUT", "GET", A,
              T(200, *J(chk("replaced name", "pm.expect(b.name).to.eql('Newman replaced');")))))
C.append(item("PUT /api/agents/{unknown} is 400", "PUT", API + "/agents/" + NONE, T(400, *J(chk("error text", "pm.expect(b.error).to.be.a('string');"))), {"name": "x"}))
C.append(item("GET /api/agents/{unknown} is 404", "GET", API + "/agents/" + NONE, T(404, *J(chk("error", "pm.expect(b.error).to.eql('Agent not found');")))))
items.append({"name": "01 agent create, patch, put", "item": C})

V = []
V.append(item("GET versions lists the create and the edits", "GET", A + "/versions",
              T(200, *J(chk("results and total", "pm.expect(b.results).to.be.an('array'); pm.expect(b.total).to.be.at.least(3); pm.expect(b.results.length).to.eql(b.total);"),
                        chk("each version names user and action", "b.results.forEach(v => { pm.expect(v.id).to.be.a('string'); pm.expect(v.user).to.eql('admin'); pm.expect(v.action).to.be.a('string'); pm.expect(v.changedFields).to.be.an('array'); });"),
                        chk("create is present", "pm.expect(b.results.map(v => v.action)).to.include('create');")))))
V.append(item("POST builds without a session id is 400", "POST", A + "/builds", T(400, *J(chk("error", "pm.expect(b.error).to.eql('sessionId is required');"))), {}))
V.append(item("GET acting-user resolves", "GET", A + "/acting-user", T(200, *J(chk("shape", "pm.expect(b.resolves).to.eql(true); pm.expect(b.actingUser).to.be.a('string');")))))
V.append(item("DELETE answer-cache reports what it removed", "DELETE", A + "/answer-cache", T(200, *J(chk("removed is a number", "pm.expect(b.removed).to.be.a('number').and.to.eql(0);")))))
items.append({"name": "02 versions, builds, acting user, answer cache", "item": V})

AV = []
AV.append(item("GET availability of a new agent", "GET", A + "/availability",
                T(200, *J(chk("on, switchable, no schedule", "pm.expect(b.active).to.eql(true); pm.expect(b.canSwitch).to.eql(true); pm.expect(b.scheduleCount).to.eql(0); pm.expect(b.reason).to.eql(null);")))))
AV.append(item("POST availability off without a reason is 400", "POST", A + "/availability", T(400, *J(chk("error", "pm.expect(b.error).to.eql('Give a reason to switch the agent off.');"))), {"active": False}))
AV.append(item("POST availability off with a reason", "POST", A + "/availability",
                T(200, *J(chk("off, by admin, with reason", "pm.expect(b.active).to.eql(false); pm.expect(b.changedBy).to.eql('admin'); pm.expect(b.reason).to.eql('maintenance'); pm.expect(b.changedAt).to.be.a('string');"))),
                {"active": False, "reason": "maintenance"}))
AV.append(item("GET availability shows it off", "GET", A + "/availability",
                T(200, *J(chk("off with the reason", "pm.expect(b.active).to.eql(false); pm.expect(b.reason).to.eql('maintenance');")))))
AV.append(item("POST availability on clears the reason", "POST", A + "/availability",
                T(200, *J(chk("on again", "pm.expect(b.active).to.eql(true); pm.expect(b.reason).to.eql(null);"))), {"active": True}))
AV.append(item("POST availability by the other user is 403", "POST", A + "/availability",
                T(403, *J(chk("error", "pm.expect(b.error).to.include('agent owner');"))), {"active": False, "reason": "x"}, who="user"))
items.append({"name": "03 availability", "item": AV})

W = []
W.append(item("GET webhook-secret before one exists", "GET", A + "/webhook-secret", T(200, *J(chk("not configured", "pm.expect(b.configured).to.eql(false);")))))
W.append(item("POST webhook-secret creates one and shows it once", "POST", A + "/webhook-secret",
              T(201, *J(chk("secret, prefix and flags", "pm.expect(b.secret).to.match(/^hwh_[0-9a-f]{64}$/); pm.expect(b.secretPrefix).to.eql(b.secret.substring(0, 8)); pm.expect(b.configured).to.eql(true); pm.expect(b.enabled).to.eql(true); pm.expect(b.rotatedAt).to.eql(null);"),
                        "pm.collectionVariables.set('hqs_secret', b.secret);")), {}))
W.append(item("GET webhook-secret hides the secret", "GET", A + "/webhook-secret",
              T(200, *J(chk("configured without the secret", "pm.expect(b.configured).to.eql(true); pm.expect(b.enabled).to.eql(true); pm.expect(b).to.not.have.property('secret'); pm.expect(b.secretPrefix).to.eql(pm.collectionVariables.get('hqs_secret').substring(0, 8));")))))
W.append(item("POST webhook-secret/rotate issues a new secret", "POST", A + "/webhook-secret/rotate",
              T(200, *J(chk("new secret, rotatedAt set", "pm.expect(b.secret).to.match(/^hwh_[0-9a-f]{64}$/); pm.expect(b.secret).to.not.eql(pm.collectionVariables.get('hqs_secret')); pm.expect(b.rotatedAt).to.be.a('string'); pm.expect(b.enabled).to.eql(true);"))), {}))
W.append(item("PATCH webhook-secret keeps it enabled and does not show it", "PATCH", A + "/webhook-secret",
              T(200, *J(chk("no secret in the answer", "pm.expect(b).to.not.have.property('secret'); pm.expect(b.configured).to.eql(true); pm.expect(b.enabled).to.eql(true);"))), {}))
W.append(item("POST webhook-secret/revoke disables it", "POST", A + "/webhook-secret/revoke",
              T(200, *J(chk("disabled but still configured", "pm.expect(b.enabled).to.eql(false); pm.expect(b.configured).to.eql(true);"))), {}))
W.append(item("GET webhook-secret shows it disabled", "GET", A + "/webhook-secret", T(200, *J(chk("disabled", "pm.expect(b.enabled).to.eql(false);")))))
W.append(item("GET webhook-secret by the other user is 404", "GET", A + "/webhook-secret", T(404, *J(chk("error", "pm.expect(b.error).to.eql('Agent not found');"))), who="user"))
W.append(item("POST webhook-secret by the other user is 404", "POST", A + "/webhook-secret", T(404), {}, who="user"))
items.append({"name": "04 webhook secret", "item": W})

M = []
M.append(item("GET memory of a new agent is empty and shared", "GET", A + "/memory",
              T(200, *J(chk("empty shared layer", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqs_agent')); pm.expect(b.scope).to.eql('shared'); pm.expect(b.entries).to.eql([]); pm.expect(b.charBudget).to.eql(8000);")))))
M.append(item("POST memory without text is 400", "POST", A + "/memory", T(400, *J(chk("error", "pm.expect(b.error).to.eql('A non-empty text is required');"))), {"text": ""}))
M.append(item("POST memory adds an entry", "POST", A + "/memory",
              T(200, *J(chk("one entry with its text", "pm.expect(b.entries.length).to.eql(1); pm.expect(b.entries[0].text).to.eql('Likes tea'); pm.expect(b.entries[0].createdAt).to.be.a('string');"),
                        "pm.collectionVariables.set('hqs_entry', b.entries[0].id);")), {"text": "Likes tea"}))
M.append(item("PUT memory entry corrects it, the old one is marked deleted", "PUT", A + "/memory/entries/{{hqs_entry}}",
              T(200, *J(chk("old entry deleted, new one live", "const old = b.entries.find(e => e.id === pm.collectionVariables.get('hqs_entry')); pm.expect(old.deletedAt).to.be.a('string'); const live = b.entries.filter(e => !e.deletedAt); pm.expect(live.length).to.eql(1); pm.expect(live[0].text).to.eql('Likes coffee');"),
                        "pm.collectionVariables.set('hqs_entry2', b.entries.find(e => !e.deletedAt).id);")), {"text": "Likes coffee"}))
M.append(item("PUT memory entry with empty text is 400", "PUT", A + "/memory/entries/{{hqs_entry2}}", T(400, *J(chk("error", "pm.expect(b.error).to.eql('A non-empty text is required');"))), {"text": ""}))
M.append(item("PUT memory entry that does not exist is 404", "PUT", A + "/memory/entries/nope", T(404, *J(chk("error", "pm.expect(b.error).to.eql('Memory entry not found');"))), {"text": "z"}))
M.append(item("POST memory move to the same layer is 400", "POST", A + "/memory/entries/{{hqs_entry2}}/move", T(400, *J(chk("error", "pm.expect(b.error).to.eql('Choose another layer to move the entry to');"))), {"projectKey": "alpha", "projectName": "Alpha"}))
M.append(item("DELETE memory entry forgets it", "DELETE", A + "/memory/entries/{{hqs_entry2}}",
              T(200, *J(chk("nothing live left", "pm.expect(b.entries.filter(e => !e.deletedAt)).to.eql([]);")))))
M.append(item("POST memory/consolidate keeps the layer", "POST", A + "/memory/consolidate", T(200, *J(chk("same layer", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqs_agent')); pm.expect(b.entries).to.be.an('array');"))), {}))
M.append(item("GET memory/projects lists none", "GET", A + "/memory/projects", T(200, *J(chk("projects", "pm.expect(b.projects).to.eql([]);")))))
M.append(item("GET recall answers a result list", "GET", A + "/recall?query=coffee", T(200, *J(chk("results", "pm.expect(b.results).to.be.an('array');")))))
M.append(item("GET user-profiles answers a result list", "GET", A + "/user-profiles", T(200, *J(chk("results", "pm.expect(b.results).to.be.an('array');")))))
M.append(item("GET memory by the other user is 404", "GET", A + "/memory", T(404), who="user"))
items.append({"name": "05 shared memory", "item": M})

R = []
R.append(item("GET sessions of the agent", "GET", A + "/sessions", T(200, *J(chk("results", "pm.expect(b.results).to.be.an('array');")))))
R.append(item("GET tool-catalog lists tools with grant state", "GET", A + "/tool-catalog",
              T(200, *J(chk("catalogue shape", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqs_agent')); pm.expect(b.disclosureThreshold).to.be.a('number'); pm.expect(b.tools.length).to.be.at.least(1);"),
                        chk("every tool says granted and scope", "b.tools.forEach(t => { pm.expect(t.id).to.be.a('string'); pm.expect(t.granted).to.be.a('boolean'); pm.expect(t.scope).to.be.a('string'); });")))))
R.append(item("GET tool-invocations is an empty audit view", "GET", A + "/tool-invocations", T(200, *J(chk("shape", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqs_agent')); pm.expect(b.rows).to.eql([]);")))))
R.append(item("GET versions by the other user is 404", "GET", A + "/versions", T(404), who="user"))
R.append(item("GET sessions by the other user is 404", "GET", A + "/sessions", T(404), who="user"))
R.append(item("DELETE answer-cache by the other user is 404", "DELETE", A + "/answer-cache", T(404), who="user"))
items.append({"name": "06 read-only listings and the other user", "item": R})

X = []
X.append(item("PATCH another user's private agent is refused", "PATCH", A, ["pm.test('refused', () => pm.expect(pm.response.code).to.be.oneOf([400, 403, 404]));"], {"name": "hijacked"}, who="user"))
X.append(item("DELETE another user's private agent is refused", "DELETE", A, ["pm.test('refused', () => pm.expect(pm.response.code).to.be.oneOf([400, 403, 404]));"], who="user"))
X.append(item("the agent still has its name", "GET", A, T(200, *J(chk("unchanged", "pm.expect(b.name).to.eql('Newman replaced');")))))
for nm, m, u, bd in [("POST /api/agents", "POST", API + "/agents", {"name": "x", "prompt": "y"}), ("PATCH /api/agents/{id}", "PATCH", A, {"name": "x"}),
                     ("DELETE /api/agents/{id}", "DELETE", A, None), ("GET availability", "GET", A + "/availability", None),
                     ("POST webhook-secret", "POST", A + "/webhook-secret", {}), ("GET memory", "GET", A + "/memory", None)]:
    X.append(item(nm + " anonymous is 401", m, u, ["pm.test('refused with 401/403', () => pm.expect(pm.response.code).to.be.oneOf([401, 403]));"], bd, who="anon"))
items.append({"name": "07 refusals", "item": X})

D = []
D.append(item("DELETE /api/agents/{id} removes the agent", "DELETE", A, T(200, *J(chk("message", "pm.expect(b.message).to.eql('Agent deleted successfully');")))))
D.append(item("GET /api/agents/{id} after delete is 404", "GET", A, T(404)))
D.append(item("DELETE the second agent", "DELETE", API + "/agents/{{hqs_agent2}}", T(200)))
D.append(item("delete the second user", "DELETE", OCS + "/users/{{hqs_user}}?format=json", ["pm.test('status 200/404/101', () => pm.expect(pm.response.code).to.be.oneOf([200, 404, 400]));"]))
items.append({"name": "99 teardown", "item": D})

coll = {"info": {"name": "hermiq-api-success-paths-1", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json",
                 "description": "Agent lifecycle success paths for hermiq: create (defaults, explicit empty tools, missing name 400), read back, PATCH and PUT, versions, builds 400, acting-user, answer-cache, availability off/on with its reason rule and owner check, webhook secret create/show-once/rotate/patch/revoke, shared memory add/correct/forget/consolidate, read-only listings, plus refusals for another user and anonymous that change nothing. Seeds its own second user and agents; teardown removes them. Generated by gen_hq_agent_lifecycle.py (cov-newman-4)."},
        "variable": [{"key": k, "value": ""} for k in ["hqs_user", "hqs_password", "hqs_agent", "hqs_agent2", "hqs_secret", "hqs_entry", "hqs_entry2"]],
        "item": items}
json.dump(coll, open(sys.argv[1], "w"), indent=1)
