#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-17: a session's standing goal (set, clamps, one active, read back, stop), its participants and
its shares (add, roster, refusals, revoke), the fork refusal; owner-only for a second user, anonymous 401.
Usage: gen_hq_session_collab.py <out.json>   (cov-newman-4, 19 Dec 2026)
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













SES = API + "/sessions"
S = SES + "/{{hq_ses}}"
JUDGE = {"kind": "judge", "question": "  Is the inbox empty? "}
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-c17');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-C17-2026x');"]),
    item("find an agent", "GET", API + "/agents", T(200, *J(chk("one to start a session with", "pm.expect(b.results.length).to.be.above(0); pm.collectionVariables.set('hq_agent', b.results[0].id);")))),
    item("start a session", "POST", SES, T(201, *J(chk("owned by the admin", "pm.expect(b.userId).to.eql('admin'); pm.expect(b.role).to.eql('owner'); pm.expect(b.participants).to.eql([]); pm.expect(b.shareCount).to.eql(0); pm.collectionVariables.set('hq_ses', b.uuid);"))),
         {"agentId": "{{hq_agent}}", "title": "newman collaboration"}),
]})
G = []
G.append(item("no goal yet", "GET", S + "/goal", T(200, *J(chk("null", "pm.expect(b.goal).to.eql(null);")))))
G.append(item("a goal needs a statement", "POST", S + "/goal", T(422, *J(chk("says why", "pm.expect(b.error).to.eql('A goal needs a statement and a check.');"))), {"statement": "", "check": JUDGE}))
G.append(item("a goal needs a check", "POST", S + "/goal", T(422), {"statement": "Keep the inbox empty"}))
G.append(item("a check of an unknown kind is 422", "POST", S + "/goal", T(422), {"statement": "Keep the inbox empty", "check": {"kind": "magic"}}))
G.append(item("a judge check needs a question", "POST", S + "/goal", T(422), {"statement": "Keep the inbox empty", "check": {"kind": "judge", "question": "   "}}))
G.append(item("an objectCount check needs a register and schema", "POST", S + "/goal", T(422), {"statement": "Count them", "check": {"kind": "objectCount", "register": "r"}}))
G.append(item("a goal is set, its interval and turns clamped", "POST", S + "/goal", T(200, *J(
    chk("active, trimmed question, interval 15 and turns 50", "pm.expect(b.status).to.eql('active'); pm.expect(b.statement).to.eql('Keep the inbox empty'); pm.expect(b.check).to.eql({kind: 'judge', question: 'Is the inbox empty?'}); pm.expect(b.intervalMinutes).to.eql(15); pm.expect(b.maxTurns).to.eql(50); pm.expect(b.turnsUsed).to.eql(0); pm.expect(b.setBy).to.eql('admin'); pm.expect(b.sessionId).to.eql(pm.collectionVariables.get('hq_ses')); pm.expect(b.agentId).to.eql(pm.collectionVariables.get('hq_agent')); pm.collectionVariables.set('hq_goal', b.id);"))),
    {"statement": "Keep the inbox empty", "check": JUDGE, "intervalMinutes": 5, "maxTurns": 999}))
G.append(item("a second goal on the session is 409", "POST", S + "/goal", T(409, *J(chk("says why", "pm.expect(b.error).to.eql('This session already has an active goal.');"))), {"statement": "Another", "check": JUDGE}))
G.append(item("the goal reads back", "GET", S + "/goal", T(200, *J(chk("the same goal", "pm.expect(b.goal.id).to.eql(pm.collectionVariables.get('hq_goal')); pm.expect(b.goal.status).to.eql('active'); pm.expect(b.goal.lastCheckResult).to.eql(null);")))))
G.append(item("another user cannot read the goal", "GET", S + "/goal", T(404), who="user"))
G.append(item("another user cannot set a goal", "POST", S + "/goal", T(404), {"statement": "Mine", "check": JUDGE}, who="user"))
G.append(item("another user cannot stop the goal", "POST", API + "/goals/{{hq_goal}}/stop", T(404, *J(chk("says why", "pm.expect(b.error).to.eql('Goal not found');"))), who="user"))
G.append(item("an unknown goal is 404", "POST", API + "/goals/" + NONE + "/stop", T(404)))
G.append(item("the owner stops the goal", "POST", API + "/goals/{{hq_goal}}/stop", T(200, *J(chk("stopped", "pm.expect(b.status).to.eql('stopped'); pm.expect(b.id).to.eql(pm.collectionVariables.get('hq_goal'));")))))
G.append(item("stopping again keeps it stopped", "POST", API + "/goals/{{hq_goal}}/stop", T(200, *J(chk("still stopped", "pm.expect(b.status).to.eql('stopped');")))))
G.append(item("the session shows no active goal to block a new one", "POST", S + "/goal", T(200, *J(chk("a new active goal with the defaults", "pm.expect(b.status).to.eql('active'); pm.expect(b.id).to.not.eql(pm.collectionVariables.get('hq_goal')); pm.expect(b.intervalMinutes).to.eql(60); pm.expect(b.maxTurns).to.eql(10); pm.collectionVariables.set('hq_goal2', b.id);"))), {"statement": "Second goal", "check": JUDGE}))
G.append(item("the newest goal is the one read", "GET", S + "/goal", T(200, *J(chk("the second", "pm.expect(b.goal.id).to.eql(pm.collectionVariables.get('hq_goal2'));")))))
G.append(item("the owner stops the second goal", "POST", API + "/goals/{{hq_goal2}}/stop", T(200, *J(chk("stopped", "pm.expect(b.status).to.eql('stopped');")))))
G.append(item("anonymous cannot read a goal", "GET", S + "/goal", T(401), who="anon"))
items.append({"name": "01 standing goal", "item": G})

P = []
P.append(item("the roster starts empty", "GET", S + "/participants", T(200, *J(chk("empty", "pm.expect(b.results).to.eql([]);")))))
P.append(item("a missing uid is 400", "POST", S + "/participants", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('There is no user with that name.');"))), {}))
P.append(item("an unknown user is 400", "POST", S + "/participants", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('There is no user with that name.');"))), {"uid": "newman-no-such-user"}))
P.append(item("the owner cannot invite themselves", "POST", S + "/participants", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('The owner is always part of the session.');"))), {"uid": "admin"}))
P.append(item("a colleague is added", "POST", S + "/participants", T(200, *J(chk("on the roster", "pm.expect(b.results.length).to.eql(1); pm.expect(b.results[0].uid).to.eql(pm.collectionVariables.get('hqw_user'));"))), {"uid": "{{hqw_user}}"}))
P.append(item("adding them twice keeps one entry", "POST", S + "/participants", T(200, *J(chk("one entry", "pm.expect(b.results.length).to.eql(1);"))), {"uid": "{{hqw_user}}"}))
P.append(item("the roster reads back", "GET", S + "/participants", T(200, *J(chk("one entry with a display name", "pm.expect(b.results.length).to.eql(1); pm.expect(b.results[0].displayName).to.be.a('string').and.not.empty;")))))
P.append(item("the colleague sees the session as a participant", "GET", S, T(200, *J(chk("role participant, owner admin", "pm.expect(b.role).to.eql('participant'); pm.expect(b.userId).to.eql('admin'); pm.expect(b.participants).to.include(pm.collectionVariables.get('hqw_user'));"))), who="user"))
P.append(item("a participant cannot read the roster", "GET", S + "/participants", T(404), who="user"))
P.append(item("a participant cannot invite anyone", "POST", S + "/participants", T(404), {"uid": "admin"}, who="user"))
P.append(item("a participant cannot read the shares", "GET", S + "/shares", T(404, *J(chk("session not found", "pm.expect(b.error).to.eql('Session not found.');"))), who="user"))
P.append(item("removing someone not on the roster keeps it", "DELETE", S + "/participants/newman-not-there", T(200, *J(chk("still one", "pm.expect(b.results.length).to.eql(1);")))))
P.append(item("the owner removes the colleague", "DELETE", S + "/participants/{{hqw_user}}", T(200, *J(chk("empty again", "pm.expect(b.results).to.eql([]);")))))
P.append(item("the removed colleague loses the session", "GET", S, T(404), who="user"))
P.append(item("anonymous cannot read the roster", "GET", S + "/participants", T(401), who="anon"))
items.append({"name": "02 participants", "item": P})

H = []
H.append(item("a share needs a user or a group type", "POST", S + "/shares", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('A share is with a user or a group.');"))), {"type": "team", "id": "a"}))
H.append(item("an unknown user is 400", "POST", S + "/shares", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('There is no user with that name.');"))), {"type": "user", "id": "newman-no-such-user"}))
H.append(item("an unknown group is 400", "POST", S + "/shares", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('There is no group with that name.');"))), {"type": "group", "id": "newman-no-such-group"}))
H.append(item("the owner cannot share with themselves", "POST", S + "/shares", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('You own this session already.');"))), {"type": "user", "id": "admin"}))
H.append(item("the session is shared with a user", "POST", S + "/shares", T(200, *J(chk("listed with who and when", "pm.expect(b.results.length).to.eql(1); pm.expect(b.results[0].type).to.eql('user'); pm.expect(b.results[0].id).to.eql(pm.collectionVariables.get('hqw_user')); pm.expect(b.results[0].sharedBy).to.eql('admin'); pm.expect(b.results[0].sharedAt).to.be.a('string').and.not.empty;"))), {"type": "user", "id": "{{hqw_user}}"}))
H.append(item("and with a group", "POST", S + "/shares", T(200, *J(chk("both listed", "pm.expect(b.results.length).to.eql(2); pm.expect(b.results.map(r => r.type + ':' + r.id).sort()).to.eql(['group:admin', 'user:' + pm.collectionVariables.get('hqw_user')].sort());"))), {"type": "group", "id": "admin"}))
H.append(item("sharing again keeps two", "POST", S + "/shares", T(200, *J(chk("two", "pm.expect(b.results.length).to.eql(2);"))), {"type": "user", "id": "{{hqw_user}}"}))
H.append(item("the shares read back", "GET", S + "/shares", T(200, *J(chk("two with display names", "pm.expect(b.results.length).to.eql(2); b.results.forEach(r => pm.expect(r.displayName).to.be.a('string').and.not.empty);")))))
H.append(item("the session counts its shares", "GET", S, T(200, *J(chk("shareCount two", "pm.expect(b.shareCount).to.eql(2);")))))
H.append(item("the shared user reads the session", "GET", S, T(200, *J(chk("the owner's session", "pm.expect(b.userId).to.eql('admin'); pm.expect(b.uuid).to.eql(pm.collectionVariables.get('hq_ses'));"))), who="user"))
H.append(item("the shared user cannot list the shares", "GET", S + "/shares", T(404), who="user"))
H.append(item("the owner revokes the user share", "DELETE", S + "/shares/user/{{hqw_user}}", T(200, *J(chk("only the group left", "pm.expect(b.results.length).to.eql(1); pm.expect(b.results[0].type).to.eql('group');")))))
H.append(item("revoking a share that is not there keeps the list", "DELETE", S + "/shares/user/{{hqw_user}}", T(200, *J(chk("still the group", "pm.expect(b.results.length).to.eql(1);")))))
H.append(item("the owner revokes the group share", "DELETE", S + "/shares/group/admin", T(200, *J(chk("none left", "pm.expect(b.results).to.eql([]);")))))
H.append(item("the session counts no shares", "GET", S, T(200, *J(chk("shareCount zero", "pm.expect(b.shareCount).to.eql(0);")))))
H.append(item("fork needs the answer to fork from", "POST", S + "/fork", T(400, *J(chk("says why", "pm.expect(b.error).to.eql('Choose the answer to fork from.');"))), {}))
H.append(item("anonymous cannot share", "POST", S + "/shares", T(401), {"type": "user", "id": "x"}, who="anon"))
items.append({"name": "03 shares and fork", "item": H})
items.append({"name": "99 cleanup", "item": [
    item("delete the session", "DELETE", S, T(200)),
    item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"]),
]})
col = {"info": {"name": "hermiq-api-success-paths-17", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"}, "item": items,
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}]}
json.dump(col, open(sys.argv[1], "w"), indent=2)
