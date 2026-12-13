#!/usr/bin/env python3
"""Generate decidiq tests/integration/decidiq-p3-consultation-feedback.postman_collection.json.
p3-citizen-participation: Consultation feedback submission, in-context reaction moderation."""
import json, sys
OUT = sys.argv[1]
H = [{"key": "Content-Type", "value": "application/json"}, {"key": "Accept", "value": "application/json"}, {"key": "OCS-APIRequest", "value": "true"}]
ADMIN = {"type": "basic", "basic": [{"key": "username", "value": "{{adminUser}}", "type": "string"}, {"key": "password", "value": "{{adminPass}}", "type": "string"}]}
CIT = {"type": "basic", "basic": [{"key": "username", "value": "{{citizenUser}}", "type": "string"}, {"key": "password", "value": "{{citizenPass}}", "type": "string"}]}
NOAUTH = {"type": "noauth"}
CHAIR = {"type": "basic", "basic": [{"key": "username", "value": "{{chairUser}}", "type": "string"}, {"key": "password", "value": "{{chairPass}}", "type": "string"}]}
CFG = "{{baseUrl}}/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/decidiq/chair_group?format=json"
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
PRE = """
const day = 24 * 60 * 60 * 1000;
const iso = (t) => new Date(t).toISOString().replace(/\\.\\d{3}Z$/, 'Z');
pm.collectionVariables.set('openUntil', iso(Date.now() + 20 * day));
pm.collectionVariables.set('closedSince', iso(Date.now() - 2 * day));
pm.collectionVariables.set('publishedAt', iso(Date.now() - 10 * day));
pm.collectionVariables.set('runTag', String(Date.now()));
"""
def seed(name, var, body):
    return req(name, "POST", OR + "/public-consultation", ADMIN, body, f"""
pm.test('201', () => pm.response.to.have.status(201));
const b = pm.response.json();
const id = (b['@self'] && b['@self'].id) || b.id;
pm.test('the consultation has an id and is open', () => {{
  pm.expect(id).to.be.a('string').and.not.empty;
  pm.expect(b.status).to.eql('open');
}});
pm.collectionVariables.set('{var}', id);
""")
setup = [
    req("create the citizen (a plain Nextcloud user, no governance body)", "POST", "{{baseUrl}}/ocs/v2.php/cloud/users?format=json", ADMIN,
        {"userid": "{{citizenUser}}", "password": "{{citizenPass}}"}, """
pm.test('the citizen exists (created now or by an earlier run)', function () {
    pm.expect(pm.response.code).to.be.oneOf([200, 400]);
    pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);
});
""", pre=PRE),
    req("remember the chair group setting", "GET", CFG, ADMIN, None, """
pm.test('200', () => pm.response.to.have.status(200));
const v = pm.response.json().ocs.data.data;
pm.test('the setting reads as a string', () => pm.expect(v).to.be.a('string'));
pm.collectionVariables.set('prevChairGroup', v || '');
"""),
    req("create the chair group", "POST", "{{baseUrl}}/ocs/v2.php/cloud/groups?format=json", ADMIN, {"groupid": "{{chairGroup}}"}, """
pm.test('the group exists (created now or by an earlier run)', () => {
  pm.expect(pm.response.code).to.be.oneOf([200, 400]);
  pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);
});
"""),
    req("create the staff member (a chair, not a Nextcloud admin)", "POST", "{{baseUrl}}/ocs/v2.php/cloud/users?format=json", ADMIN,
        {"userid": "{{chairUser}}", "password": "{{chairPass}}", "groups": ["{{chairGroup}}"]}, """
pm.test('the staff member exists (created now or by an earlier run)', () => {
  pm.expect(pm.response.code).to.be.oneOf([200, 400]);
  pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);
});
"""),
    req("decidiq treats that group as staff (chair_group)", "POST", CFG, ADMIN, {"value": "{{chairGroup}}"}, "pm.test('200', () => pm.response.to.have.status(200));"),
    seed("seed an open consultation that takes anonymous reactions (pre-moderation)", "consultationId",
         {"title": "Newman p3 consultatie {{runTag}}", "description": "Open voor reacties.", "status": "open", "submissionDeadline": "{{openUntil}}", "publicationDate": "{{publishedAt}}",
          "anonymousReactionsAllowed": True, "moderationPolicy": "pre-moderation", "submissionCount": 0}),
    seed("seed a consultation whose deadline passed", "closedId",
         {"title": "Newman p3 verlopen {{runTag}}", "description": "Termijn verstreken.", "status": "open", "submissionDeadline": "{{closedSince}}", "publicationDate": "{{publishedAt}}",
          "anonymousReactionsAllowed": True, "moderationPolicy": "pre-moderation", "submissionCount": 0}),
]
items.append({"name": "00 setup", "item": setup})

def created(var, who):
    chk = "pm.expect(r.submitterId).to.eql(pm.collectionVariables.get('citizenUser'));" if who == 'citizen' else \
          "pm.expect(r.submitterId).to.be.a('string').and.not.empty;\n  pm.expect(r.submitterId).to.not.eql(pm.collectionVariables.get('citizenUser'));"
    return f"""
pm.test('201', () => pm.response.to.have.status(201));
const r = pm.response.json().reaction;
pm.test('the reaction waits for moderation, with its submitter', () => {{
  pm.expect(r).to.be.an('object');
  pm.expect(r.moderationStatus).to.eql('pending');
  {chk}
  pm.expect(r.body).to.include(pm.collectionVariables.get('runTag'));
}});
const id = (r['@self'] && r['@self'].id) || r.id || r.uuid;
pm.test('the reaction has an id', () => pm.expect(id).to.be.a('string').and.not.empty);
pm.collectionVariables.set('{var}', id);
"""
C = DQ + "/consultations/{{consultationId}}/reactions"
P = DQ + "/public/consultations/{{consultationId}}/reactions"
sub = [
    req("a signed-in citizen submits feedback (201, pending)", "POST", C, CIT, {"body": "Meer groen in de wijk {{runTag}}"}, created("reactionA", "citizen")),
    req("Anonymous feedback submitted before deadline (201, enters moderation)", "POST", P, NOAUTH, {"body": "Anoniem: betere fietspaden {{runTag}}"}, created("reactionB", "anon")),
    req("a second signed-in reaction (to be rejected)", "POST", C, CIT, {"body": "Off-topic {{runTag}}"}, created("reactionC", "citizen")),
    req("an empty reaction is refused (400)", "POST", C, CIT, {"body": "   "}, msg(400, "Write your reaction before sending it.")),
    req("anonymous cannot use the signed-in intake (401)", "POST", C, NOAUTH, {"body": "x {{runTag}}"},
        "pm.test('401', () => pm.response.to.have.status(401));\npm.test('no reaction in the body', () => pm.expect(pm.response.text()).to.not.include('reaction'));"),
    req("Feedback submission rejected after deadline (signed in, 400)", "POST", DQ + "/consultations/{{closedId}}/reactions", CIT,
        {"body": "Te laat {{runTag}}"}, msg(400, "This consultation is not open for submissions")),
    # The anonymous intake answers a closed window with 409 on purpose (ParticipationAnonymousReactionTest:
    # a caller without an account gets the coarse status), so it is pinned as 409 here.
    req("Feedback submission rejected after deadline (anonymous intake, coarse 409)", "POST", DQ + "/public/consultations/{{closedId}}/reactions", NOAUTH,
        {"body": "Te laat anoniem {{runTag}}"}, msg(409, "This consultation is not open for submissions")),
]
items.append({"name": "01 Consultation feedback submission", "item": sub})

R = DQ + "/reactions"
mod = [
    req("a citizen cannot approve a reaction (403)", "POST", R + "/{{reactionA}}/approve", CIT, {}, msg(403, "Governance-body authority required")),
    req("anonymous cannot approve a reaction (401)", "POST", R + "/{{reactionA}}/approve", NOAUTH, {}, "pm.test('401', () => pm.response.to.have.status(401));"),
    req("a pending reaction cannot be published (409)", "POST", R + "/{{reactionA}}/publish", ADMIN, {}, msg(409, "Only approved reactions can be published.")),
    req("Reject requires a reason (400)", "POST", R + "/{{reactionC}}/reject", ADMIN, {}, msg(400, "A rejection reason is required.")),
    req("a made-up reaction is not found (404)", "POST", R + "/00000000-0000-4000-8000-000000000000/approve", ADMIN, {}, msg(404, "Not found.")),
    req("staff (a chair, not an admin) reject with a reason (stored on the reaction)", "POST", R + "/{{reactionC}}/reject", CHAIR, {"reason": "Niet over dit onderwerp."}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('rejected, with the reason', () => {
  const r = pm.response.json().reaction;
  pm.expect(r.moderationStatus).to.eql('rejected');
  pm.expect(r.moderationReason).to.eql('Niet over dit onderwerp.');
});
"""),
    req("Moderate a reaction from the consultation it belongs to (a chair approves A)", "POST", R + "/{{reactionA}}/approve", CHAIR, {}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('approved', () => pm.expect(pm.response.json().reaction.moderationStatus).to.eql('approved'));
"""),
    req("approve B (anonymous) too", "POST", R + "/{{reactionB}}/approve", CHAIR, {}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('approved', () => pm.expect(pm.response.json().reaction.moderationStatus).to.eql('approved'));
"""),
    req("the approved reactions count toward the consultation (submissionCount 2)", "GET", OR + "/public-consultation/{{consultationId}}", ADMIN, None, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('submissionCount counts the two approved reactions, not the rejected one', () => pm.expect(pm.response.json().submissionCount).to.eql(2));
"""),
    req("a chair publishes A", "POST", R + "/{{reactionA}}/publish", CHAIR, {}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('A carries a publication date', () => {
  const r = pm.response.json().reaction;
  pm.expect(r.moderationStatus).to.eql('approved');
  pm.expect(r.publicationDate).to.be.a('string').and.not.empty;
});
"""),
    req("Published feedback visible: the public reads A, not the unpublished B or rejected C", "GET", OR + "/consultation-reaction?_limit=200",
        NOAUTH, None, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('only the published reaction of this run', () => {
  const tag = pm.collectionVariables.get('runTag');
  const rows = (pm.response.json().results || []).filter((r) => String(r.body || '').includes(tag));
  pm.expect(rows.map((r) => r.body)).to.eql(['Meer groen in de wijk ' + tag]);
});
"""),
]
items.append({"name": "02 reaction moderation", "item": mod})

td = [req(f"delete {v}", "DELETE", OR + f"/{s}/{{{{{v}}}}}", ADMIN, None, "pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));")
      for v, s in [("reactionA", "consultation-reaction"), ("reactionB", "consultation-reaction"), ("reactionC", "consultation-reaction"),
                   ("consultationId", "public-consultation"), ("closedId", "public-consultation")]]
td.append(req("restore the chair group setting", "POST", CFG, ADMIN, {"value": "{{prevChairGroup}}"}, "pm.test('200', () => pm.response.to.have.status(200));"))
td.append(req("delete the staff member", "DELETE", "{{baseUrl}}/ocs/v2.php/cloud/users/{{chairUser}}?format=json", ADMIN, None, "pm.test('deleted', () => pm.response.to.have.status(200));"))
td.append(req("delete the chair group", "DELETE", "{{baseUrl}}/ocs/v2.php/cloud/groups/{{chairGroup}}?format=json", ADMIN, None, "pm.test('deleted', () => pm.response.to.have.status(200));"))
td.append(req("delete the citizen", "DELETE", "{{baseUrl}}/ocs/v2.php/cloud/users/{{citizenUser}}?format=json", ADMIN, None, "pm.test('deleted', () => pm.response.to.have.status(200));"))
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
    "info": {"name": "decidiq-p3-consultation-feedback", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json",
             "description": "p3-citizen-participation over its own routes: Consultation feedback submission (signed-in and anonymous intake 201 into moderation, empty 400, anonymous on the signed-in intake 401, after the deadline 400 on the signed-in intake and the coarse 409 on the anonymous one) and in-context reaction moderation (citizen 403 / anonymous 401 on staff actions, a pending reaction cannot be published, reject requires a reason and stores it, a chair-group staff member who is not a Nextcloud admin moderates and publishes, approved reactions count toward submissionCount, the public reads a published reaction and not an unpublished or rejected one). Seeds its own consultations and citizen; generated by cov/tools/newman-flows/gen_dq_p3_consult.py on sig-pipeline/state."},
    "event": [{"listen": "prerequest", "script": {"type": "text/javascript", "exec": jar.split("\n")}}],
    "variable": [{"key": k, "value": v} for k, v in [("baseUrl", "http://localhost:8080"), ("adminUser", "admin"), ("adminPass", "admin"),
        ("citizenUser", "newman-p3-reactor"), ("citizenPass", "Newman-P3-Reactor-2026!"), ("chairUser", "newman-p3-chair"), ("chairPass", "Newman-P3-Chair-2026!"), ("chairGroup", "newman-p3-chairs"), ("prevChairGroup", ""), ("consultationId", ""), ("closedId", ""),
        ("reactionA", ""), ("reactionB", ""), ("reactionC", ""), ("openUntil", ""), ("publishedAt", ""), ("closedSince", ""), ("runTag", "")]],
    "item": items,
}
json.dump(col, open(OUT, "w"), indent=2, ensure_ascii=False)
open(OUT, "a").write("\n")
print("written", OUT, sum(len(g["item"]) for g in items), "requests")
