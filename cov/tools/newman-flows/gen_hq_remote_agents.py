#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-10: remote agents (admin setting): a remote agent seeded through the
OpenRegister objects API is listed, switched on and off and renamed (name, description, enabled only; slug and
source are kept), registering is refused for a missing name or source, a taken or empty handle and an unknown
integriq source, delete answers 404 the second time; another user gets 403 and anonymous 401.
Usage: gen_hq_remote_agents.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqr_user}}"}, {"key": "password", "value": "{{hqr_password}}"}]}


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






RA = API + "/remote-agents"
OBJ = "{{base_url}}/index.php/apps/openregister/api/objects/hermiq/remoteagent"
V = RA + "/{{hqr_agent}}"
ADMIN_ONLY = chk("refused as not admin", "pm.expect(b.message).to.include('must be an admin');")
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqr_user}}", "password": "{{hqr_password}}"},
         pre=["pm.collectionVariables.set('hqr_user', 'newman-hq-ra2');", "pm.collectionVariables.set('hqr_password', 'Newman-Hq-Ra2-2026x');"]),
    item("seed a remote agent through the objects API", "POST", OBJ,
         T(201, *J("pm.collectionVariables.set('hqr_agent', b.id);")),
         {"name": "Newman remote", "slug": "newman-remote", "source": "newman-no-such-source", "enabled": False, "description": "seeded"})]})
C = []
C.append(item("GET /api/remote-agents lists the seeded agent, switched off", "GET", RA,
    T(200, *J(chk("listed", "const m = b.results.filter(x => x.id === pm.collectionVariables.get('hqr_agent')); pm.expect(m.length).to.eql(1); pm.expect(m[0].name).to.eql('Newman remote'); pm.expect(m[0].slug).to.eql('newman-remote'); pm.expect(m[0].source).to.eql('newman-no-such-source'); pm.expect(m[0].enabled).to.eql(false);")))))
C.append(item("PUT /api/remote-agents/{id} switches it on and renames it", "PUT", V,
    T(200, *J(chk("changed", "pm.expect(b.name).to.eql('Renamed remote'); pm.expect(b.enabled).to.eql(true); pm.expect(b.description).to.eql('now described');"))),
    {"name": "Renamed remote", "enabled": "true", "description": "now described"}))
C.append(item("PUT /api/remote-agents/{id} ignores the slug and the source", "PUT", V,
    T(200, *J(chk("kept", "pm.expect(b.slug).to.eql('newman-remote'); pm.expect(b.source).to.eql('newman-no-such-source'); pm.expect(b.name).to.eql('Renamed remote'); pm.expect(b.enabled).to.eql(true);"))),
    {"slug": "hijacked", "source": "other-source"}))
C.append(item("PUT /api/remote-agents/{id} switches it off with the text false", "PUT", V,
    T(200, *J(chk("off", "pm.expect(b.enabled).to.eql(false); pm.expect(b.name).to.eql('Renamed remote');"))), {"enabled": "false"}))
C.append(item("GET /api/remote-agents shows the change", "GET", RA,
    T(200, *J(chk("stored", "const m = b.results.filter(x => x.id === pm.collectionVariables.get('hqr_agent')); pm.expect(m[0].name).to.eql('Renamed remote'); pm.expect(m[0].enabled).to.eql(false); pm.expect(m[0].slug).to.eql('newman-remote');")))))
items.append({"name": "01 remote agent lifecycle", "item": C})
X = []
X.append(item("POST without a name is 400", "POST", RA, T(400, *J(chk("names both", "pm.expect(b.message).to.eql('A remote agent needs a name and an integriq source.');"))), {"source": "s", "slug": "free-handle"}))
X.append(item("POST without a source is 400", "POST", RA, T(400, *J(chk("names both", "pm.expect(b.message).to.eql('A remote agent needs a name and an integriq source.');"))), {"name": "Other", "slug": "free-handle"}))
X.append(item("POST with a handle that is taken is 400", "POST", RA, T(400, *J(chk("names the handle", "pm.expect(b.message).to.eql('The handle \\\"newman-remote\\\" is taken or empty.');"))), {"name": "Other", "slug": "newman-remote", "source": "s"}))
X.append(item("POST with a name that makes no handle is 400", "POST", RA, T(400, *J(chk("empty handle", "pm.expect(b.message).to.include('is taken or empty');"))), {"name": "Newman remote", "source": "s"}))
X.append(item("POST with an unknown integriq source is 404 and stores nothing", "POST", RA, T(404, *J(chk("source missing", "pm.expect(b.message).to.include('does not exist');"))), {"name": "Other", "slug": "free-handle", "source": "newman-no-such-source"}))
X.append(item("the refused registrations left one agent with that handle", "GET", RA,
    T(200, *J(chk("one", "pm.expect(b.results.filter(x => x.slug === 'newman-remote').length).to.eql(1); pm.expect(b.results.filter(x => x.slug === 'free-handle').length).to.eql(0);")))))
X.append(item("PUT of an unknown id is 404", "PUT", RA + "/" + NONE, T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');"))), {"name": "x"}))
X.append(item("DELETE of an unknown id is 404", "DELETE", RA + "/" + NONE, T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');")))))
items.append({"name": "02 validation and unknown ids", "item": X})
R = []
R.append(item("another user cannot list", "GET", RA, T(403, *J(ADMIN_ONLY)), who="user"))
R.append(item("another user cannot register", "POST", RA, T(403, *J(ADMIN_ONLY)), {"name": "Other", "slug": "free-handle", "source": "s"}, who="user"))
R.append(item("another user cannot change", "PUT", V, T(403, *J(ADMIN_ONLY)), {"enabled": "true"}, who="user"))
R.append(item("another user cannot delete", "DELETE", V, T(403, *J(ADMIN_ONLY)), who="user"))
R.append(item("the agent is still off after the refused change", "GET", RA,
    T(200, *J(chk("unchanged", "const m = b.results.filter(x => x.id === pm.collectionVariables.get('hqr_agent')); pm.expect(m.length).to.eql(1); pm.expect(m[0].enabled).to.eql(false);")))))
R.append(item("anonymous cannot list", "GET", RA, T(401), who="anon"))
R.append(item("anonymous cannot register", "POST", RA, T(401), {"name": "Other", "slug": "free-handle", "source": "s"}, who="anon"))
R.append(item("anonymous cannot change", "PUT", V, T(401), {"enabled": "true"}, who="anon"))
R.append(item("anonymous cannot delete", "DELETE", V, T(401), who="anon"))
items.append({"name": "03 refusals", "item": R})
D = []
D.append(item("DELETE /api/remote-agents/{id} removes it", "DELETE", V, T(200, *J(chk("empty answer", "pm.expect(b).to.eql([]);")))))
D.append(item("DELETE it again is 404", "DELETE", V, T(404, *J(chk("not found", "pm.expect(b.message).to.include('does not exist');")))))
D.append(item("the list no longer holds it", "GET", RA, T(200, *J(chk("gone", "pm.expect(b.results.map(x => x.id)).to.not.include(pm.collectionVariables.get('hqr_agent'));")))))
items.append({"name": "04 delete", "item": D})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqr_user}}?format=json",
    ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-10", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
