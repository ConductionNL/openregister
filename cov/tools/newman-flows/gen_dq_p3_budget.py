#!/usr/bin/env python3
"""Generate decidiq tests/integration/decidiq-p3-participatory-budget.postman_collection.json.
p3-citizen-participation: Budget proposal submission, Budget proposal voting (window, validation, tally)."""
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
setup = [
    req("create the citizen (a plain Nextcloud user, no governance body)", "POST", "{{baseUrl}}/ocs/v2.php/cloud/users?format=json", ADMIN,
        {"userid": "{{citizenUser}}", "password": "{{citizenPass}}"}, """
pm.test('the citizen exists (created now or by an earlier run)', function () {
    pm.expect(pm.response.code).to.be.oneOf([200, 400]);
    pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);
});
""", pre="""
const day = 24 * 60 * 60 * 1000;
const iso = (t) => new Date(t).toISOString().replace(/\\.\\d{3}Z$/, 'Z');
pm.collectionVariables.set('submissionDeadline', iso(Date.now() + 20 * day));
pm.collectionVariables.set('votingDeadline', iso(Date.now() + 40 * day));
pm.collectionVariables.set('runTag', String(Date.now()));
"""),
    req("seed a draft budget round of 10000 EUR (OpenRegister object API)", "POST", OR + "/participatory-budget", ADMIN,
        {"name": "Newman p3 round {{runTag}}", "totalAmount": 10000, "currency": "EUR", "status": "draft",
         "submissionDeadline": "{{submissionDeadline}}", "votingDeadline": "{{votingDeadline}}"}, """
pm.test('201', () => pm.response.to.have.status(201));
const b = pm.response.json();
const id = (b['@self'] && b['@self'].id) || b.id;
pm.test('the round has an id and starts as draft', () => {
  pm.expect(id).to.be.a('string').and.not.empty;
  pm.expect(b.status).to.eql('draft');
});
pm.collectionVariables.set('budgetId', id);
"""),
]
items.append({"name": "00 setup", "item": setup})

sub = [
    req("a draft round refuses a proposal (400, window closed)", "POST", DQ + "/budgets/{{budgetId}}/proposals", CIT,
        {"title": "Speeltuin {{runTag}}", "description": "Too early.", "amount": 1000}, msg(400, "This budget round is not open for proposal submission")),
    req("a citizen cannot open the round (403, staff only)", "POST", DQ + "/budgets/{{budgetId}}/transition", CIT,
        {"status": "submission"}, msg(403, "Governance-body authority required")),
    req("anonymous cannot open the round (401)", "POST", DQ + "/budgets/{{budgetId}}/transition", NOAUTH,
        {"status": "submission"}, "pm.test('401', () => pm.response.to.have.status(401));\npm.test('no round in the body', () => pm.expect(pm.response.text()).to.not.include('budgetRound'));"),
    req("staff skipping a phase is refused (draft -> voting, 400)", "POST", DQ + "/budgets/{{budgetId}}/transition", ADMIN,
        {"status": "voting"}, """
pm.test('400', () => pm.response.to.have.status(400));
pm.test('the message names the refused move', () => {
  const b = pm.response.json();
  pm.expect(Object.keys(b)).to.eql(['message']);
  pm.expect(b.message).to.be.a('string').and.match(/voting/);
});
"""),
    req("staff open the round for submission (draft -> submission)", "POST", DQ + "/budgets/{{budgetId}}/transition", ADMIN,
        {"status": "submission"}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('the round answers with status submission', () => {
  const r = pm.response.json().budgetRound;
  pm.expect(r).to.be.an('object');
  pm.expect(r.status).to.eql('submission');
  pm.expect(r.totalAmount).to.eql(10000);
});
"""),
    req("Citizen submits a valid proposal (201, submitted, citizen as submitter)", "POST", DQ + "/budgets/{{budgetId}}/proposals", CIT,
        {"title": "Speeltuin {{runTag}}", "description": "Een speeltuin in de wijk.", "amount": 2500, "category": "groen"}, """
pm.test('201', () => pm.response.to.have.status(201));
const p = pm.response.json().proposal;
pm.test('the proposal is submitted, by the citizen, for 2500, with an empty tally', () => {
  pm.expect(p).to.be.an('object');
  pm.expect(p.status).to.eql('submitted');
  pm.expect(p.submitter).to.eql(pm.collectionVariables.get('citizenUser'));
  pm.expect(p.requestedAmount).to.eql(2500);
  pm.expect(p.title).to.eql('Speeltuin ' + pm.collectionVariables.get('runTag'));
  pm.expect(p.category).to.eql('groen');
  pm.expect(p.votesFor).to.eql(0);
  pm.expect(p.votesAgainst).to.eql(0);
  pm.expect(p.participatoryBudget).to.eql(pm.collectionVariables.get('budgetId'));
});
const id = (p['@self'] && p['@self'].id) || p.id || p.uuid;
pm.test('the proposal has an id', () => pm.expect(id).to.be.a('string').and.not.empty);
pm.collectionVariables.set('proposalId', id);
"""),
    req("the proposal is stored as submitted (read back)", "GET", OR + "/budget-proposal/{{proposalId}}", ADMIN, None, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('stored: submitted, by the citizen, 2500', () => {
  const b = pm.response.json();
  pm.expect(b.status).to.eql('submitted');
  pm.expect(b.submitter).to.eql(pm.collectionVariables.get('citizenUser'));
  pm.expect(b.requestedAmount).to.eql(2500);
});
"""),
    req("Oversized proposal rejected (422 naming requestedAmount)", "POST", DQ + "/budgets/{{budgetId}}/proposals", CIT,
        {"title": "Zwembad {{runTag}}", "description": "Te duur.", "amount": 20000}, msg(422, "requestedAmount exceeds the round total amount")),
    req("a zero amount is rejected (422 naming requestedAmount)", "POST", DQ + "/budgets/{{budgetId}}/proposals", CIT,
        {"title": "Niets {{runTag}}", "amount": 0}, msg(422, "requestedAmount must be a positive number")),
    req("an empty title is rejected (400)", "POST", DQ + "/budgets/{{budgetId}}/proposals", CIT,
        {"title": "   ", "amount": 100}, msg(400, "Proposal title must not be empty")),
    req("anonymous cannot submit (401)", "POST", DQ + "/budgets/{{budgetId}}/proposals", NOAUTH,
        {"title": "Anoniem {{runTag}}", "amount": 100}, "pm.test('401', () => pm.response.to.have.status(401));\npm.test('no proposal in the body', () => pm.expect(pm.response.text()).to.not.include('proposal'));"),
    req("a made-up round is not found (404)", "POST", DQ + "/budgets/00000000-0000-4000-8000-000000000000/proposals", CIT,
        {"title": "Nergens {{runTag}}", "amount": 100}, msg(404, "Not found.")),
    req("only one proposal exists in the round (the refused ones created nothing)", "GET",
        OR + "/budget-proposal?participatoryBudget={{budgetId}}&_limit=50", ADMIN, None, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('exactly the one valid proposal', () => {
  const b = pm.response.json();
  const rows = (b.results || []).filter((r) => r.participatoryBudget === pm.collectionVariables.get('budgetId'));
  pm.expect(rows.map((r) => r.title)).to.eql(['Speeltuin ' + pm.collectionVariables.get('runTag')]);
});
"""),
]
items.append({"name": "01 Budget proposal submission", "item": sub})

vote = [
    req("a submitted (not yet validated) proposal cannot be voted on (409)", "POST", DQ + "/proposals/{{proposalId}}/vote", CIT,
        {"value": "voor"}, msg(409, "Only validated proposals can be voted on")),
    req("a citizen cannot validate a proposal (403)", "POST", DQ + "/proposals/{{proposalId}}/validate", CIT,
        {"approve": True}, msg(403, "Governance-body authority required")),
    req("staff validate the proposal (submitted -> validated)", "POST", DQ + "/proposals/{{proposalId}}/validate", ADMIN,
        {"approve": True}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('the proposal answers as validated', () => {
  const p = pm.response.json().proposal;
  pm.expect(p).to.be.an('object');
  pm.expect(p.status).to.eql('validated');
});
"""),
    req("a validated proposal cannot be validated again (400)", "POST", DQ + "/proposals/{{proposalId}}/validate", ADMIN,
        {"approve": True}, msg(400, "Only a submitted proposal can be validated or rejected")),
    req("Vote rejected outside voting phase (round still in submission, 400)", "POST", DQ + "/proposals/{{proposalId}}/vote", CIT,
        {"value": "voor"}, msg(400, "Voting is closed for this budget round")),
    req("the tally is unchanged after the refused votes", "GET", OR + "/budget-proposal/{{proposalId}}", ADMIN, None, tally(0, 0)),
    req("staff move the round to voting (submission -> voting)", "POST", DQ + "/budgets/{{budgetId}}/transition", ADMIN,
        {"status": "voting"}, """
pm.test('200', () => pm.response.to.have.status(200));
pm.test('the round answers with status voting', () => pm.expect(pm.response.json().budgetRound.status).to.eql('voting'));
"""),
    req("Submission rejected once voting started (400)", "POST", DQ + "/budgets/{{budgetId}}/proposals", CIT,
        {"title": "Te laat {{runTag}}", "amount": 100}, msg(400, "This budget round is not open for proposal submission")),
    req("anonymous cannot vote (401)", "POST", DQ + "/proposals/{{proposalId}}/vote", NOAUTH,
        {"value": "voor"}, "pm.test('401', () => pm.response.to.have.status(401));"),
    req("Citizen votes on a proposal (201)", "POST", DQ + "/proposals/{{proposalId}}/vote", CIT,
        {"value": "voor"}, """
pm.test('201', () => pm.response.to.have.status(201));
pm.test('the answer carries the new tally: 1 for, 0 against', () => {
  const b = pm.response.json();
  pm.expect(b.votesFor).to.eql(1);
  pm.expect(b.votesAgainst).to.eql(0);
});
"""),
    req("votesFor is incremented on the stored proposal", "GET", OR + "/budget-proposal/{{proposalId}}", ADMIN, None, tally(1, 0)),
    req("the same citizen cannot vote twice (409)", "POST", DQ + "/proposals/{{proposalId}}/vote", CIT,
        {"value": "tegen"}, """
pm.test('409', () => pm.response.to.have.status(409));
pm.test('a message-only body', () => {
  const b = pm.response.json();
  pm.expect(Object.keys(b)).to.eql(['message']);
  pm.expect(b.message).to.be.a('string').and.not.empty;
});
"""),
    req("staff close voting (voting -> tallying)", "POST", DQ + "/budgets/{{budgetId}}/transition", ADMIN,
        {"status": "tallying"}, "pm.test('200', () => pm.response.to.have.status(200));\npm.test('tallying', () => pm.expect(pm.response.json().budgetRound.status).to.eql('tallying'));"),
    req("Vote rejected once voting closed (tallying, 400)", "POST", DQ + "/proposals/{{proposalId}}/vote", ADMIN,
        {"value": "voor"}, msg(400, "Voting is closed for this budget round")),
    req("the tally is still 1 for, 0 against", "GET", OR + "/budget-proposal/{{proposalId}}", ADMIN, None, tally(1, 0)),
]
items.append({"name": "02 Budget proposal voting", "item": vote})

td = [
    req("delete the proposal", "DELETE", OR + "/budget-proposal/{{proposalId}}", ADMIN, None, "pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));"),
    req("delete the round", "DELETE", OR + "/participatory-budget/{{budgetId}}", ADMIN, None, "pm.test('deleted', () => pm.expect(pm.response.code).to.be.oneOf([200, 204]));"),
    req("delete the citizen", "DELETE", "{{baseUrl}}/ocs/v2.php/cloud/users/{{citizenUser}}?format=json", ADMIN, None, "pm.test('deleted', () => pm.response.to.have.status(200));"),
]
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
    "info": {"name": "decidiq-p3-participatory-budget", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json",
             "description": "p3-citizen-participation, the participatory budget over its own routes: Budget proposal submission (valid 201 as the session's citizen, closed window 400, oversized and non-positive 422 naming requestedAmount, empty title 400, nothing created by a refusal) and Budget proposal voting (staff validate and move the round, phases cannot be skipped, a vote outside the voting phase 400 with the tally unchanged, a vote 201 increments votesFor, one vote per citizen, anonymous 401, citizens 403 on staff actions). Seeds its own round, proposal and citizen; generated by cov/tools/newman-flows/gen_dq_p3_budget.py on sig-pipeline/state."},
    "event": [{"listen": "prerequest", "script": {"type": "text/javascript", "exec": jar.split("\n")}}],
    "variable": [{"key": k, "value": v} for k, v in [("baseUrl", "http://localhost:8080"), ("adminUser", "admin"), ("adminPass", "admin"),
        ("citizenUser", "newman-p3-citizen"), ("citizenPass", "Newman-P3-Citizen-2026!"), ("budgetId", ""), ("proposalId", ""),
        ("submissionDeadline", ""), ("votingDeadline", ""), ("runTag", "")]],
    "item": items,
}
json.dump(col, open(OUT, "w"), indent=2, ensure_ascii=False)
open(OUT, "a").write("\n")
print("written", OUT, sum(len(g["item"]) for g in items), "requests")
