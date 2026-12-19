#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-13: tool oversight on an agent the collection creates: tool catalogue,
grant editor (grant, read back, clear, refusals), invocation log, marking a call as misuse, resolving an access
request, other user (agent hidden as 404) and anonymous.
Usage: gen_hq_tool_oversight.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqo_user}}"}, {"key": "password", "value": "{{hqo_password}}"}]}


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









AG = API + "/agents"
G = AG + "/{{hqo_agent}}"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqo_user}}", "password": "{{hqo_password}}"},
         pre=["pm.collectionVariables.set('hqo_user', 'newman-hq-to2');", "pm.collectionVariables.set('hqo_password', 'Newman-Hq-To2-2026x');"]),
    item("create an agent", "POST", AG, T(201, *J("pm.collectionVariables.set('hqo_agent', b.id);")), {"name": "Newman grant agent", "systemPrompt": "x"}),
    item("create an agent the second user can see", "POST", AG, T(201, *J("pm.collectionVariables.set('hqo_shared', b.id);")), {"name": "Newman shared agent", "systemPrompt": "x", "isPrivate": False})]})
C = []
C.append(item("GET tool-catalog lists the tools, none granted", "GET", G + "/tool-catalog",
    T(200, *J(chk("catalogue", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqo_agent')); pm.expect(b.tools.length).to.be.above(0); pm.expect(b.disclosureThreshold).to.be.a('number'); pm.expect(b.tools[0]).to.have.keys('id', 'name', 'description', 'scope', 'reach', 'destructiveHint', 'granted', 'grantedBy', 'requiresExplicitGrant');"),
              chk("write tools need an explicit grant", "const w = b.tools.filter(t => t.id === 'list_registers')[0]; pm.expect(w.granted).to.eql(false); pm.expect(w.requiresExplicitGrant).to.eql(true);")))))
C.append(item("PUT tool-grants stores two grants", "PUT", G + "/tool-grants",
    T(200, *J(chk("stored", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqo_agent')); pm.expect(b.tools).to.eql(['list_registers', 'get_register']);"))), {"grants": ["list_registers", "get_register"]}))
C.append(item("GET tool-catalog shows them granted", "GET", G + "/tool-catalog",
    T(200, *J(chk("granted", "const g = b.tools.filter(t => t.granted).map(t => t.id); pm.expect(g).to.eql(['list_registers', 'get_register']); pm.expect(b.tools.filter(t => t.id === 'list_registers')[0].grantedBy).to.eql('list_registers');")))))
C.append(item("PUT tool-grants without a list is 400", "PUT", G + "/tool-grants", T(400, *J(chk("names the shape", "pm.expect(b.error).to.eql('grants must be an array or a grant structure');"))), {}))
C.append(item("PUT tool-grants with text is 400", "PUT", G + "/tool-grants", T(400, *J(chk("names the shape", "pm.expect(b.error).to.eql('grants must be an array or a grant structure');"))), {"grants": "list_registers"}))
C.append(item("the refused grants left both granted", "GET", G + "/tool-catalog",
    T(200, *J(chk("unchanged", "pm.expect(b.tools.filter(t => t.granted).length).to.eql(2);")))))
C.append(item("PUT tool-grants with an empty list clears them", "PUT", G + "/tool-grants", T(200, *J(chk("cleared", "pm.expect(b.tools).to.eql([]);"))), {"grants": []}))
C.append(item("GET tool-catalog shows nothing granted", "GET", G + "/tool-catalog", T(200, *J(chk("none", "pm.expect(b.tools.filter(t => t.granted).length).to.eql(0);")))))
C.append(item("GET tool-invocations of an agent without calls is empty", "GET", G + "/tool-invocations",
    T(200, *J(chk("empty", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqo_agent')); pm.expect(b.available).to.eql(true); pm.expect(b.rows).to.eql([]); pm.expect(b.source).to.eql('or-mcp-invocation-audit');")))))
C.append(item("POST mark without a reason is 400", "POST", G + "/tool-invocations/call-newman-1/mark", T(400, *J(chk("reason", "pm.expect(b.error).to.eql('A mark needs a reason.');"))), {}))
C.append(item("POST mark records the misuse with a reason and the marker", "POST", G + "/tool-invocations/call-newman-1/mark",
    T(201, *J(chk("mark", "pm.expect(b.callId).to.eql('call-newman-1'); pm.expect(b.label).to.eql('misuse'); pm.expect(b.reason).to.eql('leaked data'); pm.expect(b.markedBy).to.eql('admin'); pm.expect(new Date(b.markedAt).getTime()).to.be.above(0);"))),
    {"reason": "leaked data", "label": "misuse"}))
C.append(item("POST resolve of an access request with an unknown decision is 400", "POST", G + "/tool-access-requests/request-newman-1",
    T(400, *J(chk("decision", "pm.expect(b.error).to.eql(\"decision must be 'granted' or 'refused'\");"))), {"decision": "maybe"}))
C.append(item("POST resolve of an unknown access request is 404", "POST", G + "/tool-access-requests/request-newman-1",
    T(404, *J(chk("not found", "pm.expect(b.error).to.eql('Not found');"))), {"decision": "granted"}))
items.append({"name": "01 catalogue, grants, invocations", "item": C})
X = []
X.append(item("GET tool-catalog of an unknown agent is 404", "GET", AG + "/" + NONE + "/tool-catalog", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');")))))
X.append(item("PUT tool-grants of an unknown agent is 404", "PUT", AG + "/" + NONE + "/tool-grants", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');"))), {"grants": []}))
X.append(item("GET tool-invocations of an unknown agent is 404", "GET", AG + "/" + NONE + "/tool-invocations", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');")))))
items.append({"name": "02 unknown agent", "item": X})
R = []
R.append(item("another user cannot read the catalogue", "GET", G + "/tool-catalog", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');"))), who="user"))
R.append(item("another user cannot change the grants", "PUT", G + "/tool-grants", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');"))), {"grants": ["list_registers"]}, who="user"))
R.append(item("another user cannot read the invocations", "GET", G + "/tool-invocations", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');"))), who="user"))
R.append(item("another user cannot mark a call", "POST", G + "/tool-invocations/call-newman-1/mark", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Agent not found');"))), {"reason": "x"}, who="user"))
R.append(item("another user cannot resolve an access request", "POST", G + "/tool-access-requests/request-newman-1", T(404, *J(chk("hidden", "pm.expect(b.error).to.eql('Not found');"))), {"decision": "granted"}, who="user"))
SH = AG + "/{{hqo_shared}}"
R.append(item("another user can read the catalogue of an agent that is not private", "GET", SH + "/tool-catalog", T(200, *J(chk("readable", "pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hqo_shared')); pm.expect(b.tools.length).to.be.above(0);"))), who="user"))
R.append(item("another user can read the invocations of an agent that is not private", "GET", SH + "/tool-invocations", T(200, *J(chk("readable", "pm.expect(b.available).to.eql(true); pm.expect(b.rows).to.eql([]);"))), who="user"))
R.append(item("another user cannot change the grants of an agent that is not private", "PUT", SH + "/tool-grants", T(403, *J(chk("owner only", "pm.expect(b.error).to.eql('You do not have permission to modify this agent');"))), {"grants": ["list_registers"]}, who="user"))
R.append(item("another user cannot mark a call of an agent that is not private", "POST", SH + "/tool-invocations/call-newman-2/mark", T(403, *J(chk("owner only", "pm.expect(b.error).to.eql('You do not have permission to modify this agent');"))), {"reason": "x"}, who="user"))
R.append(item("another user cannot resolve an access request of an agent that is not private", "POST", SH + "/tool-access-requests/request-newman-1", T(404, *J(chk("owner only, as not found", "pm.expect(b.error).to.eql('Not found');"))), {"decision": "granted"}, who="user"))
R.append(item("the shared agent was not granted the refused tool", "GET", SH + "/tool-catalog", T(200, *J(chk("not granted", "pm.expect(b.tools.filter(t => t.id === 'list_registers')[0].granted).to.eql(false);")))))
R.append(item("the agent still has no grants", "GET", G + "/tool-catalog", T(200, *J(chk("none", "pm.expect(b.tools.filter(t => t.granted).length).to.eql(0);")))))
R.append(item("anonymous cannot read the catalogue", "GET", G + "/tool-catalog", T(401), who="anon"))
R.append(item("anonymous cannot change the grants", "PUT", G + "/tool-grants", T(401), {"grants": []}, who="anon"))
R.append(item("anonymous cannot mark a call", "POST", G + "/tool-invocations/call-newman-1/mark", T(401), {"reason": "x"}, who="anon"))
items.append({"name": "03 refusals", "item": R})
items.append({"name": "99 teardown", "item": [
    item("delete the agent", "DELETE", G, T(200)),
    item("delete the shared agent", "DELETE", AG + "/{{hqo_shared}}", T(200)),
    item("delete the second user", "DELETE", OCS + "/users/{{hqo_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-13", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
