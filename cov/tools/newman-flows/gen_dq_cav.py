#!/usr/bin/env python3
"""Generate decidiq tests/integration/decidiq-citizen-advice-on-motions.postman_collection.json.
p3-citizen-participation: REQ-CAV-001..003 residents advisory vote on motions."""
import json, sys
OUT = sys.argv[1]
H = [{"key": "Content-Type", "value": "application/json"}, {"key": "Accept", "value": "application/json"}, {"key": "OCS-APIRequest", "value": "true"}]
ADMIN = {"type": "basic", "basic": [{"key": "username", "value": "{{adminUser}}", "type": "string"}, {"key": "password", "value": "{{adminPass}}", "type": "string"}]}
CIT = {"type": "basic", "basic": [{"key": "username", "value": "{{citizenUser}}", "type": "string"}, {"key": "password", "value": "{{citizenPass}}", "type": "string"}]}
NOAUTH = {"type": "noauth"}
DQ = "{{baseUrl}}/index.php/apps/decidiq/api/participation"
OR = "{{baseUrl}}/index.php/apps/openregister/api/objects/decidiq"

def req(name, method, url, auth, body=None, test="", pre=None):
    r = {"method": method, "header": H, "url": url, "auth": auth}
    if body is not None:
        r["body"] = {"mode": "raw", "raw": json.dumps(body, indent=2), "options": {"raw": {"language": "json"}}}
    it = {"name": name, "request": r, "event": [{"listen": "test", "script": {"type": "text/javascript", "exec": test.strip("\n").split("\n")}}]}
    if pre:
        it["event"].insert(0, {"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre.strip("\n").split("\n")}})
    return it

def msg(status, text):
    return f"""
pm.test('{status}', () => pm.response.to.have.status({status}));
pm.test('the body is only the message "{text}"', () => {{
  const b = pm.response.json();
  pm.expect(Object.keys(b)).to.eql(['message']);
  pm.expect(b.message).to.eql({json.dumps(text)});
}});
"""

def tally(f, a):
    return f"""
pm.test('200', () => pm.response.to.have.status(200));
pm.test('the stored tally is {f} for, {a} against', () => {{
  const b = pm.response.json();
  pm.expect(b.votesFor).to.eql({f});
  pm.expect(b.votesAgainst).to.eql({a});
}});
"""


items = []
DM = "{{baseUrl}}/index.php/apps/decidiq/api/motions"
def motion(name, var, extra):
    b = {"title": "Motie meer groen {{runTag}}", "text": "De raad verzoekt het college meer groen aan te leggen.", "decisionType": "motion", "lifecycle": "draft"}
    b.update(extra)
    return req(name, "POST", OR + "/decision", ADMIN, b, f"""
pm.test('201', () => pm.response.to.have.status(201));
const b = pm.response.json();
pm.test('a motion whose advisory vote is not open', () => {{
  pm.expect(b.id).to.be.a('string').and.not.empty;
  pm.expect(b.decisionType).to.eql('motion');
  pm.expect(b.citizenVotingStatus).to.eql('not-open');
}});
pm.collectionVariables.set('{var}', b.id);
""")
def vote(name, auth, voter, value, test):
    return req(name, "POST", OR + "/citizen-vote", auth, {"voteValue": value, "voterId": voter, "motionId": "{{motionId}}", "castAt": "{{castAt}}"}, test)
def refused(text):
    return f"""
pm.test('422', () => pm.response.to.have.status(422));
pm.test({json.dumps('refused with: ' + text)}, () => pm.expect(pm.response.json().detail).to.eql({json.dumps(text)}));
"""
def motionmsg(code, text):
    return f"""
pm.test('{code}', () => pm.response.to.have.status({code}));
pm.test('the body is only the message', () => {{
  const b = pm.response.json();
  pm.expect(Object.keys(b)).to.eql(['message']);
  pm.expect(b.message).to.eql({json.dumps(text)});
}});
"""
setup = [
    req("create the resident (a plain Nextcloud user)", "POST", "{{baseUrl}}/ocs/v2.php/cloud/users?format=json", ADMIN,
        {"userid": "{{citizenUser}}", "password": "{{citizenPass}}"}, """
pm.test('the resident exists (created now or by an earlier run)', function () {
    pm.expect(pm.response.code).to.be.oneOf([200, 400]);
    pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);
});
""", pre="""
pm.collectionVariables.set('runTag', String(Date.now()));
pm.collectionVariables.set('castAt', new Date().toISOString().replace(/\\.\\d{3}Z$/, 'Z'));
"""),
    motion("seed a published motion that allows citizen voting", "motionId", {"isPublished": "public", "citizenVotingAllowed": True}),
    motion("seed an unpublished motion", "internalId", {"isPublished": "internal", "citizenVotingAllowed": True}),
    motion("seed a published motion without citizen voting", "closedToId", {"isPublished": "public"}),
    motion("seed a published motion with the weighted method", "weightedId", {"isPublished": "public", "citizenVotingAllowed": True, "citizenVotingMethod": "weighted"}),
]
items.append({"name": "00 setup", "item": setup})
opn = [
    req("A motion that residents cannot read: opening is refused (422)", "POST", DM + "/{{internalId}}/citizen-advice/open", ADMIN, {}, motionmsg(422, "The motion must be published before residents can give their advice")),
    req("a motion without citizen voting cannot open (422)", "POST", DM + "/{{closedToId}}/citizen-advice/open", ADMIN, {}, motionmsg(422, "Citizen voting is not allowed on this motion")),
    req("only the simple method opens (422)", "POST", DM + "/{{weightedId}}/citizen-advice/open", ADMIN, {}, motionmsg(422, "An advisory vote by residents supports the simple method only")),
    req("a resident cannot open the advisory vote (403)", "POST", DM + "/{{motionId}}/citizen-advice/open", CIT, {}, motionmsg(403, "Only the secretariat, or the chair or secretary of this motion's meeting, can open or close the advisory vote")),
    req("anonymous cannot open it (401)", "POST", DM + "/{{motionId}}/citizen-advice/open", NOAUTH, {}, "pm.test('401', () => pm.response.to.have.status(401));\npm.test('no motion in the body', () => pm.expect(pm.response.text()).to.not.include('citizenVotingStatus'));"),
    req("a made-up motion is not found (404)", "POST", DM + "/00000000-0000-4000-8000-000000000000/citizen-advice/open", ADMIN, {}, "pm.test('404', () => pm.response.to.have.status(404));\npm.test('a message', () => pm.expect(pm.response.json().message).to.be.a('string').and.not.empty);"),
    vote("a vote before the round opens is refused (422)", CIT, "{{citizenUser}}", "voor", refused("citizen-vote requires the parent decision to have citizenVotingStatus == 'open'")),
    req("closing a round that is not open is refused (422)", "POST", DM + "/{{motionId}}/citizen-advice/close", ADMIN, {}, motionmsg(422, "The advisory vote on this motion is not open")),
    req("The griffier opens the advice round", "POST", DM + "/{{motionId}}/citizen-advice/open", ADMIN, {}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('the advisory vote is open', () => pm.expect(pm.response.json().motion.citizenVotingStatus).to.eql('open'));
"""),
    req("opening twice is refused (422)", "POST", DM + "/{{motionId}}/citizen-advice/open", ADMIN, {}, motionmsg(422, "The advisory vote on this motion is already open")),
]
items.append({"name": "01 REQ-CAV-001 open and close", "item": opn})
vts = [
    vote("A resident advises for (201, as herself)", CIT, "{{citizenUser}}", "voor", """
pm.test('201', () => pm.response.to.have.status(201));
pm.test('recorded for this resident and motion', () => {
  const b = pm.response.json();
  pm.expect(b.voteValue).to.eql('voor');
  pm.expect(b.voterId).to.eql(pm.collectionVariables.get('citizenUser'));
  pm.expect(b.motionId).to.eql(pm.collectionVariables.get('motionId'));
});
pm.collectionVariables.set('voteId', pm.response.json().id);
"""),
    vote("Voting twice is refused", CIT, "{{citizenUser}}", "tegen", refused("You have already given your advice on this motion")),
    vote("a resident cannot vote under another voterId (422)", CIT, "someone-else-{{runTag}}", "voor", refused("You can only give your advice on a motion as yourself")),
    vote("a value outside voor/tegen/onthoud is refused (422)", ADMIN, "paper-{{runTag}}", "misschien", refused("Your advice on a motion must be voor, tegen or onthoud")),
    vote("a paper vote entered by an admin for a resident (201)", ADMIN, "paper-{{runTag}}", "onthoud", "pm.test('201', () => pm.response.to.have.status(201));\npm.test('onthoud', () => pm.expect(pm.response.json().voteValue).to.eql('onthoud'));\npm.collectionVariables.set('paperVoteId', pm.response.json().id);"),
    vote("anonymous cannot vote (403 from OpenRegister's create rule)", NOAUTH, "anon-{{runTag}}", "voor", "pm.test('403', () => pm.response.to.have.status(403));\npm.test('refused for the anonymous user', () => pm.expect(pm.response.json().detail).to.eql(\"User 'Anonymous' does not have permission to 'create' objects in schema 'Citizen vote'\"));"),
    req("a resident cannot close the vote (403)", "POST", DM + "/{{motionId}}/citizen-advice/close", CIT, {}, motionmsg(403, "Only the secretariat, or the chair or secretary of this motion's meeting, can open or close the advisory vote")),
    req("The griffie closes the round: the counts are stored apart from the council's vote", "POST", DM + "/{{motionId}}/citizen-advice/close", ADMIN, {}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('closed with 1 voor, 0 tegen, 1 onthoud (the refused votes are not counted)', () => {
  const m = pm.response.json().motion;
  pm.expect(m.citizenVotingStatus).to.eql('closed');
  pm.expect(m.citizenAdviceFor).to.eql(1);
  pm.expect(m.citizenAdviceAgainst).to.eql(0);
  pm.expect(m.citizenAdviceAbstain).to.eql(1);
});
"""),
    vote("Too late: a vote after closing is refused (422)", ADMIN, "late-{{runTag}}", "voor", refused("citizen-vote requires the parent decision to have citizenVotingStatus == 'open'")),
    req("a closed round cannot open again (422)", "POST", DM + "/{{motionId}}/citizen-advice/open", ADMIN, {}, motionmsg(422, "The advisory vote on this motion has closed and cannot open again")),
]
items.append({"name": "02 REQ-CAV-002/003 votes and the result", "item": vts})
td = [req(f"delete {v}", "DELETE", OR + f"/{s}/{{{{{v}}}}}", ADMIN, None, "pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));")
      for v, s in [("voteId", "citizen-vote"), ("paperVoteId", "citizen-vote"), ("motionId", "decision"), ("internalId", "decision"), ("closedToId", "decision"), ("weightedId", "decision")]]
td.append(req("delete the resident", "DELETE", "{{baseUrl}}/ocs/v2.php/cloud/users/{{citizenUser}}?format=json", ADMIN, None, "pm.test('deleted', () => pm.response.to.have.status(200));"))
items.append({"name": "99 teardown", "item": td})
jar = """// cookie jar: a non-admin request must not ride the admin session (Newman keeps the oc_session cookie of earlier admin basic-auth calls and Nextcloud prefers the session).
(function () {
    const auth = pm.request.auth;
    const user = auth && auth.type === 'basic' ? (auth.parameters().get('username') || '') : null;
    const admin = pm.variables.get('adminUser') || 'admin';
    if (auth && auth.type === 'basic' && pm.variables.replaceIn(user) === admin) { return; }
    const url = pm.variables.replaceIn(pm.request.url.toString());
    pm.cookies.jar().clear(url, function () {});
})();"""
col = {
    "info": {"name": "decidiq-citizen-advice-on-motions", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json",
             "description": "citizen-participation REQ-CAV-001..003 and p3 'Citizen voting configuration on motions': the griffie opens and closes a residents' advisory vote (unpublished, no citizen voting, weighted method, already open, not open, closed for good: 422 with the reason; resident 403, anonymous 401, unknown motion 404); residents vote through OpenRegister's citizen-vote objects (before opening and after closing refused, one vote per resident, never under another voterId, only voor/tegen/onthoud, admin paper votes allowed, anonymous 403); closing stores the counts on the motion. Seeds its own motions and resident; generated by cov/tools/newman-flows/gen_dq_cav.py on sig-pipeline/state."},
    "event": [{"listen": "prerequest", "script": {"type": "text/javascript", "exec": jar.split("\n")}}],
    "variable": [{"key": k, "value": v} for k, v in [("baseUrl", "http://localhost:8080"), ("adminUser", "admin"), ("adminPass", "admin"),
        ("citizenUser", "newman-cav-resident"), ("citizenPass", "Newman-Cav-Resident-2026!"), ("motionId", ""), ("internalId", ""), ("closedToId", ""),
        ("weightedId", ""), ("voteId", ""), ("paperVoteId", ""), ("castAt", ""), ("runTag", "")]],
    "item": items,
}
json.dump(col, open(OUT, "w"), indent=2, ensure_ascii=False)
open(OUT, "a").write("\n")
print("written", OUT, sum(len(g["item"]) for g in items), "requests")
