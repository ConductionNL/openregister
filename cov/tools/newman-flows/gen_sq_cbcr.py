#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-51: CbCR scope, figures and prepare
(POST /api/cbcr/entities/{id}/assess-scope, read-figures, prepare).
Usage: gen_sq_cbcr.py <out.json>
"""
import json
import sys

OR = "{{base_url}}/index.php/apps/openregister/api/objects/shillinq"
CB = "{{base_url}}/index.php/apps/shillinq/api/cbcr/entities"
OCS = "{{base_url}}/ocs/v2.php/cloud"
HDR = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"},
       {"key": "Content-Type", "value": "application/json"}]


def item(name, method, url, tests, body=None, pre=None, who="admin"):
    req = {"method": method, "header": HDR, "url": url}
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



def seeded(var=None):
    t = "pm.test('seeded', function () { pm.expect(pm.response.code).to.be.oneOf([200,201]); });"
    if var:
        t += " pm.collectionVariables.set('%s', pm.response.json().id);" % var
    return [t]


def entity(name, var):
    return item(name, "POST", OR + "/GroupEntityRegistry", seeded(var), body={
        "entityName": "Parent BV", "jurisdiction": "NL", "consolidationMethod": "full",
        "state": "approved", "administrationId": "{{adm}}"})


def scope(name, revenue, tests, who="admin", ent="ent", year=2025):
    body = {"enteredRevenue": revenue}
    if year is not None:
        body["fiscalYear"] = year
    return item(name, "POST", CB + "/{{%s}}/assess-scope" % ent, tests, body=body, who=who)


items = [
    item("seed: outsider user", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','cbc'+s);",
        "pm.collectionVariables.set('outsider_user','cbco'+s);",
        "pm.collectionVariables.set('member_password','Cbc-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: membership of the admin", "POST", OR + "/AdministrationMembership", seeded(),
         body={"userId": "{{admin_user}}", "administrationId": "{{adm}}", "role": "eigenaar"}),
    entity("seed: the ultimate parent", "ent"),
    entity("seed: a second parent", "ent2"),
    entity("seed: a third parent", "ent3"),
    scope("scope: two years over the threshold bring CbC and Pillar 2 into scope", {"2023": 800000000, "2024": 900000000}, [
        st(200),
        js("both regimes apply", "var j = pm.response.json(); pm.expect(j.cbcrInScope).to.eql(true); pm.expect(j.pillar2InScope).to.eql(true);"),
        js("the group and year are echoed", "var j = pm.response.json(); pm.expect(j.ultimateParentEntity).to.eql(pm.collectionVariables.get('ent')); pm.expect(j.fiscalYear).to.eql(2025); pm.expect(j.fiscalYearStart).to.eql('2025-01-01'); pm.expect(j.fiscalYearEnd).to.eql('2025-12-31');"),
        js("the first years follow the revenue", "var j = pm.response.json(); pm.expect(j.firstCbcrYear).to.eql(2024); pm.expect(j.firstPillar2Year).to.eql(2025);"),
        js("the deadlines are set", "var j = pm.response.json(); pm.expect(j.cbcrFilingDeadline).to.eql('2026-12-31'); pm.expect(j.girFilingDeadline).to.eql('2027-06-30'); pm.expect(j.bijheffingReturnDeadline).to.eql('2027-08-31');"),
        js("entered revenue is marked entered, the rest none", "var r = pm.response.json().revenueByYear; var y = {}; r.forEach(function (e) { y[e.year] = e; }); pm.expect(y[2023].source).to.eql('entered'); pm.expect(y[2023].amount).to.eql(800000000); pm.expect(y[2024].amount).to.eql(900000000); pm.expect(y[2022].source).to.eql('none'); pm.expect(y[2022].amount).to.eql(null);"),
        js("the assessor is the caller", "pm.expect(pm.response.json().assessedBy).to.eql(pm.collectionVariables.get('admin_user'));")]),
    scope("scope: one cent-short year before stays out of CbC", {"2023": 800000000, "2024": 749999999}, [
        st(200),
        js("CbC does not apply", "pm.expect(pm.response.json().cbcrInScope).to.eql(false);"),
        js("Pillar 2 needs two of four years and has one", "pm.expect(pm.response.json().pillar2InScope).to.eql(false);")], ent="ent2"),
    scope("scope: exactly the threshold counts", {"2024": 750000000}, [
        st(200),
        js("CbC applies at exactly 750 million", "pm.expect(pm.response.json().cbcrInScope).to.eql(true);"),
        js("one year is not enough for Pillar 2", "pm.expect(pm.response.json().pillar2InScope).to.eql(false);")], ent="ent3"),
    scope("scope: the next year carries the assessment of the year before as previous", {"2024": 750000000}, [
        st(200),
        js("previous is the 2025 assessment", "var j = pm.response.json(); pm.expect(j.fiscalYear).to.eql(2026); pm.expect(j.previous.fiscalYear).to.eql(2025); pm.expect(j.previous.cbcrInScope).to.eql(true);")], ent="ent3", year=2026),
    scope("scope: assessing the same year again updates the stored assessment, the first year has no previous", {"2024": 750000000}, [
        st(200),
        js("previous stays empty for the first assessed year", "pm.expect(pm.response.json().previous).to.eql(null);")], ent="ent3"),
    scope("scope: no fiscal year is 400", {"2024": 750000000}, [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('Give the fiscal year, for example 2026.');")], year=None),
    scope("scope: a year before 2000 is 400", {}, [st(400)], year=1999),
    scope("scope: a year after 2100 is 400", {}, [st(400)], year=2101),
    scope("scope: an administration the caller is not in is 404", {"2024": 900000000}, [st(404)], who="outsider"),
    scope("scope: an anonymous call is 401", {"2024": 900000000}, [st(401)], who="anon"),
    item("figures: reading an empty set of books stores zero figures", "POST", CB + "/{{ent}}/read-figures", [
        st(200),
        js("the figures belong to the entity and year", "var j = pm.response.json(); pm.expect(j.entity).to.eql(pm.collectionVariables.get('ent')); pm.expect(j.fiscalYear).to.eql(2025); pm.expect(j.source).to.eql('books'); pm.expect(j.currency).to.eql('EUR');"),
        js("an empty ledger reads as zero, nothing unmapped", "var j = pm.response.json(); pm.expect(j.unrelatedPartyRevenue).to.eql(0); pm.expect(j.profitBeforeTax).to.eql(0); pm.expect(j.yearClosed).to.eql(false); pm.expect(j.unmappedAccounts).to.eql([]); pm.expect(j.topCounterparties).to.eql([]);"),
        js("the read is timestamped", "pm.expect(pm.response.json().computedAt).to.be.a('string').and.not.empty;")],
        body={"fiscalYear": 2025}),
    item("figures: no fiscal year is 400", "POST", CB + "/{{ent}}/read-figures", [st(400)], body={}),
    item("figures: an outsider is 404", "POST", CB + "/{{ent}}/read-figures", [st(404)], body={"fiscalYear": 2025}, who="outsider"),
    item("figures: an anonymous call is 401", "POST", CB + "/{{ent}}/read-figures", [st(401)], body={"fiscalYear": 2025}, who="anon"),
    item("prepare: one summary per jurisdiction of the group", "POST", CB + "/{{ent}}/prepare", [
        st(200),
        js("one NL summary in draft for FY2025", "var j = pm.response.json(); pm.expect(j.summaries.length).to.eql(1); var s = j.summaries[0]; pm.expect(s.jurisdiction).to.eql('NL'); pm.expect(s.period).to.eql('FY2025'); pm.expect(s.state).to.eql('draft'); pm.expect(s.ultimateParentEntity).to.eql(pm.collectionVariables.get('ent'));"),
        js("nothing is skipped or unreadable", "var j = pm.response.json(); pm.expect(j.skipped).to.eql([]); pm.expect(j.withoutFigures).to.eql([]); pm.expect(j.notRead).to.eql([]);")],
        body={"fiscalYear": 2025}),
    item("prepare: no fiscal year is 400", "POST", CB + "/{{ent}}/prepare", [st(400)], body={}),
    item("prepare: an outsider is 404", "POST", CB + "/{{ent}}/prepare", [st(404)], body={"fiscalYear": 2025}, who="outsider"),
    item("prepare: an anonymous call is 401", "POST", CB + "/{{ent}}/prepare", [st(401)], body={"fiscalYear": 2025}, who="anon"),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-51",
                "description": "CbCR (POST /api/cbcr/entities/{id}/assess-scope, read-figures, prepare): the 750 million threshold at the boundary, CbC and Pillar 2 scope, deadlines, the stored figures and the per-jurisdiction summary, 400 for a missing or out-of-range fiscal year, 404 for an administration the caller is not in, 401 anonymous.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "outsider_user", "member_password", "ent", "ent2", "ent3"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
