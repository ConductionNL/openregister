#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-48: DBA compliance marker routes
(/api/dba/intake/score, intake, inhuur-intake, wba/upload, tussenkomst, mode, vbar/check,
evidence/consent, beeindiging, audit-report/{assignmentId}).
Usage: gen_sq_dba.py <out.json>
"""
import json
import sys

OR = "{{base_url}}/index.php/apps/openregister/api/objects/shillinq"
DB = "{{base_url}}/index.php/apps/shillinq/api/dba"
OCS = "{{base_url}}/ocs/v2.php/cloud"
HDR = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"},
       {"key": "Content-Type", "value": "application/json"}]
NONE = "00000000-0000-4000-8000-000000000000"


def item(name, method, url, tests, body=None, pre=None, who="admin", headers=None):
    req = {"method": method, "header": HDR + (headers or []), "url": url}
    if who == "admin":
        req["auth"] = {"type": "basic", "basic": [{"key": "username", "value": "{{admin_user}}"}, {"key": "password", "value": "{{admin_password}}"}]}
    elif who == "anon":
        req["auth"] = {"type": "noauth"}
    else:
        req["auth"] = {"type": "basic", "basic": [{"key": "username", "value": "{{outsider_user}}"}, {"key": "password", "value": "{{member_password}}"}]}
    if body is not None:
        req["body"] = {"mode": "raw", "raw": body if isinstance(body, str) else json.dumps(body)}
    ev = []
    if pre:
        ev.append({"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre}})
    ev.append({"listen": "test", "script": {"type": "text/javascript", "exec": tests}})
    return {"name": name, "protocolProfileBehavior": {"disableCookies": True}, "request": req, "event": ev}


def st(c):
    return "pm.test('answers %d', function () { pm.response.to.have.status(%d); });" % (c, c)


def js(label, body):
    return "pm.test(%s, function () { %s });" % (json.dumps(label), body)


def seeded(var=None):
    t = "pm.test('seeded', function () { pm.expect(pm.response.code).to.be.oneOf([200,201]); });"
    if var:
        t += " pm.collectionVariables.set('%s', pm.response.json().id);" % var
    return [t]


def opdracht(name, status):
    return {"administrationId": "{{adm}}", "enterpriseId": "ent", "customerId": "cust", "assignmentName": name,
            "startDate": "2027-01-01", "intakeStatus": status, "riskLevel": "LOW"}


INTAKE = {
    "assignmentId": "{{op}}",
    "authorityRelationship": {"kwaInstructiesScore": 5, "kwaResultFreeScore": 4, "participatesInTeamMeetingScore": 3},
    "personalLabour": {"replaceableScore": 2, "replacementActualScore": 8},
    "financialRisk": {"invoiceFrequencyScore": 1},
    "deliverooCriteria": {"excluding": True, "durationRelationship": "MEER_DAN_2_YEAR"},
    "filledOn": "2027-02-01",
}
SCORE_BODY = {k: v for k, v in INTAKE.items() if k not in ("assignmentId", "filledOn")}

items = [
    item("seed: outsider user and ids", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','dba'+s);",
        "pm.collectionVariables.set('outsider_user','dbao'+s);",
        "pm.collectionVariables.set('member_password','Dba-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: assignment awaiting intake", "POST", OR + "/DBAOpdracht", seeded("op"), body=opdracht("Full intake", "INTAKE_REQUIRED")),
    item("seed: second assignment awaiting intake", "POST", OR + "/DBAOpdracht", seeded("op2"), body=opdracht("Client intake", "INTAKE_REQUIRED")),
    item("seed: a draft assignment", "POST", OR + "/DBAOpdracht", seeded("op3"), body=opdracht("Draft", "DRAFT")),
    # ---- score
    item("score: weighs the four pillars and the exclusive-long booster", "POST", DB + "/intake/score", [
        st(200),
        "var j = pm.response.json();",
        js("subtotals per pillar", "pm.expect(j.authorityRelationship).to.eql(12); pm.expect(j.personalLabour).to.eql(10); pm.expect(j.financialRisk).to.eql(1); pm.expect(j.deliverooCriteria).to.eql(38);"),
        js("total includes the booster, band is MIDDEN_HIGH", "pm.expect(j.totalScore).to.eql(66); pm.expect(j.riskLevel).to.eql('MIDDEN_HIGH');"),
    ], body=SCORE_BODY),
    item("score: an empty intake only carries the default criteria points", "POST", DB + "/intake/score", [
        st(200),
        js("20 points, LOW", "var j = pm.response.json(); pm.expect(j.totalScore).to.eql(20); pm.expect(j.riskLevel).to.eql('LOW'); pm.expect(j.authorityRelationship).to.eql(0);"),
    ], body={}),
    item("score: the theoretical replacement booster lifts the total", "POST", DB + "/intake/score", [
        st(200),
        js("20 + 12 + booster 5, band MIDDEN_HIGH not HIGH", "var j = pm.response.json(); pm.expect(j.personalLabour).to.eql(12); pm.expect(j.totalScore).to.eql(37); pm.expect(j.riskLevel).to.eql('LOW_MIDDEN');"),
    ], body={"personalLabour": {"replaceableScore": 2, "replacementActualScore": 10}}),
    item("score: pillar subtotals are capped at 20", "POST", DB + "/intake/score", [
        st(200),
        js("capped", "var j = pm.response.json(); pm.expect(j.authorityRelationship).to.eql(20); pm.expect(j.financialRisk).to.eql(20);"),
    ], body={"authorityRelationship": {"kwaInstructiesScore": 10, "kwaResultFreeScore": 10, "participatesInTeamMeetingScore": 10},
             "financialRisk": {"invoiceFrequencyScore": 10, "paymentRiskScore": 10, "investmentOwnResourcesScore": 10}}),
    item("score: an anonymous call is 401", "POST", DB + "/intake/score", [st(401)], body={}, who="anon"),
    # ---- save intake
    item("intake: a missing assignmentId is 400", "POST", DB + "/intake", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('opdrachtId vereist');")], body={}),
    item("intake: an unknown assignment is 404", "POST", DB + "/intake", [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('Opdracht niet gevonden');")], body={"assignmentId": NONE}),
    item("intake: an assignment of another administration the caller cannot see is 404", "POST", DB + "/intake", [st(404)],
         body=INTAKE, who="outsider"),
    item("intake: stores the scored intake and completes the assignment", "POST", DB + "/intake", [
        st(200),
        "var j = pm.response.json();",
        js("the intake carries the computed score and the filler", "pm.expect(j.intake.totalScore).to.eql(66); pm.expect(j.intake.interpretation).to.eql('MIDDEN_HIGH'); pm.expect(j.intake.filledBy).to.eql(pm.collectionVariables.get('admin_user')); pm.expect(j.intake.administrationId).to.eql(pm.collectionVariables.get('adm')); pm.expect(j.intake.assignmentId).to.eql(pm.collectionVariables.get('op'));"),
        js("the assignment is returned completed with the score", "pm.expect(j.opdracht.intakeStatus).to.eql('INTAKE_COMPLETED'); pm.expect(j.opdracht.actueleRisicoscore).to.eql(66); pm.expect(j.opdracht.riskLevel).to.eql('MIDDEN_HIGH'); pm.expect(j.opdracht.intakeDate).to.eql('2027-02-01');"),
    ], body=INTAKE),
    item("intake: the assignment is completed in the register, not only in the answer", "GET", OR + "/DBAOpdracht/{{op}}", [
        st(200),
        js("stored state", "var j = pm.response.json(); pm.expect(j.intakeStatus).to.eql('INTAKE_COMPLETED'); pm.expect(j.actueleRisicoscore).to.eql(66); pm.expect(j.riskLevel).to.eql('MIDDEN_HIGH');"),
    ]),
    item("intake: an anonymous call is 401", "POST", DB + "/intake", [st(401)], body=INTAKE, who="anon"),
    # ---- inhuur intake
    item("inhuur-intake: a missing assignmentId is 400", "POST", DB + "/inhuur-intake", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('opdrachtId vereist');")], body={}),
    item("inhuur-intake: an unknown assignment is 404", "POST", DB + "/inhuur-intake", [st(404)], body={"assignmentId": NONE}),
    item("inhuur-intake: an abbreviated intake takes the client perspective and the low-threshold level", "POST", DB + "/inhuur-intake", [
        st(200),
        js("completed with the abbreviated level", "var j = pm.response.json(); pm.expect(j.opdracht.intakeStatus).to.eql('INTAKE_COMPLETED'); pm.expect(j.opdracht.riskLevel).to.eql('ABBREVIATED_LOW_THRESHOLD'); pm.expect(j.intake.abbreviatedType).to.eql(true);"),
    ], body={"assignmentId": "{{op2}}", "abbreviatedType": True, "filledOn": "2027-03-01"}),
    item("inhuur-intake: the perspective is stored as CLIENT", "GET", OR + "/DBAOpdracht/{{op2}}", [
        st(200),
        js("client perspective, completed", "var j = pm.response.json(); pm.expect(j.perspective).to.eql('CLIENT'); pm.expect(j.intakeStatus).to.eql('INTAKE_COMPLETED');"),
    ]),
    # ---- wba
    item("wba: both fields are required (400)", "POST", DB + "/wba/upload", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('opdrachtId + wbaBeoordelingResultaat vereist');")],
         body={"assignmentId": "{{op}}"}),
    item("wba: an unknown assignment is 404", "POST", DB + "/wba/upload", [st(404)],
         body={"assignmentId": NONE, "wbaAssessmentResult": "OUTSIDE_EMPLOYMENT"}),
    item("wba: stores the result and a validity of 365 days", "POST", DB + "/wba/upload", [
        st(200),
        js("result and a date a year ahead", "var j = pm.response.json().opdracht; pm.expect(j.wbaAssessmentResult).to.eql('OUTSIDE_EMPLOYMENT'); var d = new Date(); d.setUTCDate(d.getUTCDate() + 365); var want = d.toISOString().slice(0, 10); var got = new Date(j.wbaValidTo + 'T00:00:00Z'); var diff = Math.abs(got.getTime() - new Date(want + 'T00:00:00Z').getTime()) / 86400000; pm.expect(diff).to.be.at.most(1);"),
    ], body={"assignmentId": "{{op}}", "wbaAssessmentResult": "OUTSIDE_EMPLOYMENT"}),
    item("wba: an outsider is 404", "POST", DB + "/wba/upload", [st(404)],
         body={"assignmentId": "{{op}}", "wbaAssessmentResult": "OUTSIDE_EMPLOYMENT"}, who="outsider"),
    item("wba: an anonymous call is 401", "POST", DB + "/wba/upload", [st(401)], body={}, who="anon"),
    # ---- tussenkomst
    item("tussenkomst: a missing assignmentId is 400", "POST", DB + "/tussenkomst", [st(400)], body={"intermediaryMode": True}),
    item("tussenkomst: switches the intermediary mode on", "POST", DB + "/tussenkomst", [
        st(200), js("on", "pm.expect(pm.response.json().opdracht.intermediaryMode).to.eql(true);")],
         body={"assignmentId": "{{op}}", "intermediaryMode": True}),
    item("tussenkomst: the mode is stored", "GET", OR + "/DBAOpdracht/{{op}}", [
        st(200), js("on in the register", "pm.expect(pm.response.json().intermediaryMode).to.eql(true);")]),
    item("tussenkomst: switches it off again, an absent flag counts as off", "POST", DB + "/tussenkomst", [
        st(200), js("off", "pm.expect(pm.response.json().opdracht.intermediaryMode).to.eql(false);")],
         body={"assignmentId": "{{op}}"}),
    item("tussenkomst: an unknown assignment is 404", "POST", DB + "/tussenkomst", [st(404)], body={"assignmentId": NONE}),
    # ---- compliance mode and VBAR
    item("mode: an unknown mode is 400", "POST", DB + "/mode", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('Ongeldige compliance-mode');")],
         body={"mode": "strict", "administrationId": "{{adm}}"}),
    item("mode: an anonymous call is 401", "POST", DB + "/mode", [st(401)], body={"mode": "soft"}, who="anon"),
    item("mode: soft is stored per administration", "POST", DB + "/mode", [
        st(200), js("echoed", "var j = pm.response.json(); pm.expect(j.mode).to.eql('soft'); pm.expect(j.administrationId).to.eql(pm.collectionVariables.get('adm'));")],
         body={"mode": "soft", "administrationId": "{{adm}}"}),
    item("vbar: an hourly rate under the limit only warns in soft mode", "POST", DB + "/vbar/check", [
        st(200),
        js("WARN with rate and limit", "var j = pm.response.json(); pm.expect(j.result).to.eql('WARN'); pm.expect(j.uurtariefCents).to.eql(2000); pm.expect(j.vbarGrensCents).to.eql(3300); pm.expect(j.message).to.contain('onder VBAR');"),
    ], body={"bedragCents": 2000, "hours": 1, "administrationId": "{{adm}}"}),
    item("vbar: a rate at the limit passes", "POST", DB + "/vbar/check", [
        st(200),
        js("OK", "var j = pm.response.json(); pm.expect(j.result).to.eql('OK'); pm.expect(j.uurtariefCents).to.eql(3300); pm.expect(j.message).to.contain('voldoet');"),
    ], body={"bedragCents": 6600, "hours": 2, "administrationId": "{{adm}}"}),
    item("vbar: no hours is not enough data and passes", "POST", DB + "/vbar/check", [
        st(200),
        js("OK without a rate", "var j = pm.response.json(); pm.expect(j.result).to.eql('OK'); pm.expect(j.uurtariefCents).to.eql(null); pm.expect(j.message).to.contain('Onvoldoende data');"),
    ], body={"bedragCents": 6600, "hours": 0, "administrationId": "{{adm}}"}),
    item("vbar: an anonymous call is 401", "POST", DB + "/vbar/check", [st(401)], body={}, who="anon"),
    item("mode: hard is stored per administration", "POST", DB + "/mode", [
        st(200), js("echoed", "pm.expect(pm.response.json().mode).to.eql('hard');")],
         body={"mode": "hard", "administrationId": "{{adm}}"}),
    item("vbar: the same rate is blocked in hard mode and raises a flag", "POST", DB + "/vbar/check", [
        st(200),
        js("BLOCK", "var j = pm.response.json(); pm.expect(j.result).to.eql('BLOCK'); pm.expect(j.uurtariefCents).to.eql(2000);"),
    ], body={"bedragCents": 2000, "hours": 1, "administrationId": "{{adm}}", "assignmentId": "{{op}}", "invoiceId": "inv-1"}),
    item("vbar: a second check of the same invoice does not duplicate its open flag", "POST", DB + "/vbar/check", [
        st(200), js("BLOCK again", "pm.expect(pm.response.json().result).to.eql('BLOCK');")],
         body={"bedragCents": 2000, "hours": 1, "administrationId": "{{adm}}", "assignmentId": "{{op}}", "invoiceId": "inv-1"}),
    item("vbar: another invoice of the assignment gets its own flag", "POST", DB + "/vbar/check", [
        st(200), js("BLOCK", "pm.expect(pm.response.json().result).to.eql('BLOCK');")],
         body={"bedragCents": 2000, "hours": 1, "administrationId": "{{adm}}", "assignmentId": "{{op}}", "invoiceId": "inv-2"}),
    item("vbar: no flag without an invoice id", "POST", DB + "/vbar/check", [
        st(200), js("BLOCK", "pm.expect(pm.response.json().result).to.eql('BLOCK');")],
         body={"bedragCents": 2000, "hours": 1, "administrationId": "{{adm}}", "assignmentId": "{{op}}"}),
    item("mode: another administration keeps the default (WARN)", "POST", DB + "/vbar/check", [
        st(200), js("not blocked", "pm.expect(pm.response.json().result).to.eql('WARN');")],
         body={"bedragCents": 2000, "hours": 1, "administrationId": "{{adm}}-other"}),
    item("mode: intermediair is a valid mode", "POST", DB + "/mode", [
        st(200), js("echoed", "pm.expect(pm.response.json().mode).to.eql('intermediair');")],
         body={"mode": "intermediair", "administrationId": "{{adm}}"}),
    # ---- evidence consent
    item("seed: an evidence dossier on the assignment", "POST", OR + "/DBAEvidenceDossier", seeded("dos"),
         body={"administrationId": "{{adm}}", "assignmentId": "{{op}}", "retentionTerm": "7 years"}),
    item("seed: point the assignment at the dossier", "PUT", OR + "/DBAOpdracht/{{op}}", seeded(), body={
        "administrationId": "{{adm}}", "enterpriseId": "ent", "customerId": "cust", "assignmentName": "Full intake",
        "startDate": "2027-01-01", "intakeStatus": "INTAKE_COMPLETED", "riskLevel": "MIDDEN_HIGH", "evidenceDossierId": "{{dos}}"}),
    item("consent: a missing dossierId is 400", "POST", DB + "/evidence/consent", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('dossierId vereist');")], body={}),
    item("consent: an unknown dossier is 404", "POST", DB + "/evidence/consent", [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('Dossier niet gevonden');")], body={"dossierId": NONE}),
    item("consent: opting in stores the flag and the consent record", "POST", DB + "/evidence/consent", [
        st(200),
        js("opted in with the record", "var d = pm.response.json().dossier; pm.expect(d.emailArchiveOptIn).to.eql(true); pm.expect(d.emailArchiveConsentRecordId).to.eql('consent-1');"),
    ], body={"dossierId": "{{dos}}", "optIn": True, "consentRecordId": "consent-1"}),
    item("consent: opting out switches the flag off and keeps the record", "POST", DB + "/evidence/consent", [
        st(200),
        js("opted out", "var d = pm.response.json().dossier; pm.expect(d.emailArchiveOptIn).to.eql(false); pm.expect(d.emailArchiveConsentRecordId).to.eql('consent-1');"),
    ], body={"dossierId": "{{dos}}", "optIn": False, "consentRecordId": "consent-2"}),
    item("consent: an outsider is 404", "POST", DB + "/evidence/consent", [st(404)], body={"dossierId": "{{dos}}", "optIn": True}, who="outsider"),
    # ---- audit report
    item("audit: bundles the assignment, intake, flags and dossier with a digest", "GET", DB + "/audit-report/{{op}}", [
        st(200),
        "var j = pm.response.json();",
        js("the assignment and its intake", "pm.expect(j.opdracht.id).to.eql(pm.collectionVariables.get('op')); pm.expect(j.intake.totalScore).to.eql(66); pm.expect(j.intake.assignmentId).to.eql(pm.collectionVariables.get('op'));"),
        js("one open VBAR flag per invoice, none for the check without an invoice", "pm.expect(j.flags.length).to.eql(2); j.flags.forEach(function (f) { pm.expect(f.type).to.eql('VBAR_GRENS_BELOW_THRESHOLD'); pm.expect(f.status).to.eql('OPEN'); });"),
        js("the evidence dossier", "pm.expect(j.evidenceDossier.id).to.eql(pm.collectionVariables.get('dos')); pm.expect(j.evidenceDossier.emailArchiveOptIn).to.eql(false);"),
        js("digest, timestamp and legal basis", "pm.expect(j.sha256).to.match(/^[0-9a-f]{64}$/); pm.expect(j.generatedAt).to.be.a('string').that.is.not.empty; pm.expect(j.fiscaleGrondslag).to.contain('Wet DBA');"),
    ]),
    item("audit: an assignment without intake, flags or dossier lists them empty", "GET", DB + "/audit-report/{{op3}}", [
        st(200),
        js("empty parts", "var j = pm.response.json(); pm.expect(j.intake).to.eql(null); pm.expect(j.flags).to.eql([]); pm.expect(j.evidenceDossier).to.eql(null);"),
    ]),
    item("audit: asking for a PDF downloads the report as JSON", "GET", DB + "/audit-report/{{op}}", [
        st(200),
        js("a JSON download", "pm.expect(pm.response.headers.get('Content-Type')).to.contain('application/json'); pm.expect(pm.response.headers.get('Content-Disposition')).to.contain('dba-audit-' + pm.collectionVariables.get('op')); var j = JSON.parse(pm.response.text()); pm.expect(j.opdracht.id).to.eql(pm.collectionVariables.get('op'));"),
    ], headers=[{"key": "Accept", "value": "application/pdf"}]),
    item("audit: an unknown assignment is 404", "GET", DB + "/audit-report/" + NONE, [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('Opdracht niet gevonden');")]),
    item("audit: an outsider is 404", "GET", DB + "/audit-report/{{op}}", [st(404)], who="outsider"),
    item("audit: an anonymous call is 401", "GET", DB + "/audit-report/{{op}}", [st(401)], who="anon"),
    # ---- ending
    item("end: both fields are required (400)", "POST", DB + "/beeindiging", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('opdrachtId + feitelijkeEindDatum vereist');")],
         body={"assignmentId": "{{op}}"}),
    item("end: an unknown assignment is 404", "POST", DB + "/beeindiging", [st(404)], body={"assignmentId": NONE, "actualEndDate": "2027-06-30"}),
    item("end: an outsider is 404", "POST", DB + "/beeindiging", [st(404)], body={"assignmentId": "{{op}}", "actualEndDate": "2027-06-30"}, who="outsider"),
    item("end: ends a completed assignment and starts the 7 year retention clock", "POST", DB + "/beeindiging", [
        st(200),
        js("ended with the deadline", "var j = pm.response.json(); pm.expect(j.opdracht.intakeStatus).to.eql('ENDED'); pm.expect(j.opdracht.actualEndDate).to.eql('2027-06-30'); pm.expect(j.retentionDeadline).to.eql('2034-06-30'); pm.expect(j.opdracht.retentionDeadline).to.eql('2034-06-30');"),
    ], body={"assignmentId": "{{op}}", "actualEndDate": "2027-06-30"}),
    item("end: the ended state and deadline are stored", "GET", OR + "/DBAOpdracht/{{op}}", [
        st(200),
        js("stored", "var j = pm.response.json(); pm.expect(j.intakeStatus).to.eql('ENDED'); pm.expect(j.retentionDeadline).to.eql('2034-06-30');"),
    ]),
    item("end: a draft assignment can be ended too", "POST", DB + "/beeindiging", [
        st(200), js("ended", "var j = pm.response.json(); pm.expect(j.opdracht.intakeStatus).to.eql('ENDED'); pm.expect(j.retentionDeadline).to.eql('2036-01-15');")],
         body={"assignmentId": "{{op3}}", "actualEndDate": "2029-01-15"}),
    item("end: a later change of the mode keeps the assignment ended", "POST", DB + "/tussenkomst", [
        st(200), js("still ended", "pm.expect(pm.response.json().opdracht.intakeStatus).to.eql('ENDED');")],
         body={"assignmentId": "{{op}}", "intermediaryMode": True}),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-48",
                "description": "DBA compliance marker routes: intake scoring (pillars, caps, booster), saving an intake and completing the assignment, the client-side abbreviated intake, WBA result with 365 days validity, intermediary mode, soft/hard/intermediair compliance mode with the VBAR hourly-rate check and its single open flag, evidence consent, the audit report, and ending an assignment with the 7 year retention deadline; 400/404/401 per route.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "outsider_user", "member_password", "op", "op2", "op3", "dos"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
