#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-52: Pillar 2 safe harbour and QDMTT
(POST /api/cbcr/entities/{id}/safe-harbour, /api/cbcr/computations/{id}/qdmtt,
/api/cbcr/minimum-tax-returns/{id}/safe-harbour).
Usage: gen_sq_safeharbour.py <out.json>
"""
import json
import sys

OR = "{{base_url}}/index.php/apps/openregister/api/objects/shillinq"
CB = "{{base_url}}/index.php/apps/shillinq/api/cbcr"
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


def entity(name, var):
    return item(name, "POST", OR + "/GroupEntityRegistry", seeded(var), body={
        "entityName": "Parent BV", "jurisdiction": "NL", "consolidationMethod": "full",
        "state": "approved", "administrationId": "{{adm}}"})


def scope(name, ent, revenue, tests, year=2025):
    return item(name, "POST", CB + "/entities/{{%s}}/assess-scope" % ent, tests,
                body={"fiscalYear": year, "enteredRevenue": revenue})


def summary(name, ent, country, **figures):
    body = {"ultimateParentEntity": "{{%s}}" % ent, "period": "FY2025", "jurisdiction": country, "state": "draft"}
    body.update(figures)
    return item(name, "POST", OR + "/CbcrJurisdictionSummary", seeded(), body=body)


def sh(name, ent, tests, who="admin", year=2025, body="default"):
    if body == "default":
        body = {"fiscalYear": year}
    return item(name, "POST", CB + "/entities/{{%s}}/safe-harbour" % ent, tests, body=body, who=who)


def pick(country):
    return "var j = pm.response.json().jurisdictions['%s'];" % country


BIG = {"2023": 800000000, "2024": 900000000}
items = [
    item("seed: outsider user", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','shb'+s);",
        "pm.collectionVariables.set('outsider_user','shbo'+s);",
        "pm.collectionVariables.set('member_password','Shb-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: membership of the admin", "POST", OR + "/AdministrationMembership", seeded(),
         body={"userId": "{{admin_user}}", "administrationId": "{{adm}}", "role": "eigenaar"}),
    entity("seed: group with five jurisdictions", "ent"),
    entity("seed: group never assessed", "ent2"),
    entity("seed: Dutch group that fails every test", "ent3"),
    entity("seed: Dutch group above the minimum rate", "ent4"),
    scope("seed: scope of the first group", "ent", BIG, [st(200), js("Pillar 2 applies", "pm.expect(pm.response.json().pillar2InScope).to.eql(true);")]),
    scope("seed: scope of the Dutch group", "ent3", BIG, [st(200)]),
    scope("seed: scope of the group above the minimum rate", "ent4", BIG, [st(200)]),
    summary("seed: NL, under both de minimis limits", "ent", "NL", unrelatedPartyRevenue=4000000, relatedPartyRevenue=1000000, profitBeforeTax=500000, incomeTaxAccrued=0),
    summary("seed: DE, fails every test", "ent", "DE", unrelatedPartyRevenue=50000000, relatedPartyRevenue=0, profitBeforeTax=5000000, incomeTaxAccrued=500000),
    summary("seed: FR, passes only the simplified ETR", "ent", "FR", unrelatedPartyRevenue=50000000, relatedPartyRevenue=0, profitBeforeTax=10000000, incomeTaxAccrued=1700000),
    summary("seed: JP, passes only routine profits", "ent", "JP", unrelatedPartyRevenue=20000000, relatedPartyRevenue=0, profitBeforeTax=100000, incomeTaxAccrued=0, eligiblePayroll=10000000),
    summary("seed: BE, profit exactly at the substance-based exclusion", "ent", "BE", unrelatedPartyRevenue=20000000, relatedPartyRevenue=0, profitBeforeTax=940000, incomeTaxAccrued=0, eligiblePayroll=10000000),
    summary("seed: IT, ETR exactly at the simplified rate", "ent", "IT", unrelatedPartyRevenue=50000000, relatedPartyRevenue=0, profitBeforeTax=10000000, incomeTaxAccrued=1600000),
    summary("seed: ES, revenue exactly at the de minimis limit", "ent", "ES", unrelatedPartyRevenue=5000000, relatedPartyRevenue=5000000, profitBeforeTax=500000, incomeTaxAccrued=0),
    summary("seed: SE, profit exactly at the de minimis limit", "ent", "SE", unrelatedPartyRevenue=9999999, relatedPartyRevenue=0, profitBeforeTax=1000000, incomeTaxAccrued=0),
    summary("seed: NL of the Dutch group, fails every test", "ent3", "NL", unrelatedPartyRevenue=50000000, relatedPartyRevenue=0, profitBeforeTax=5000000, incomeTaxAccrued=500000, eligiblePayroll=1000000),
    summary("seed: NL at exactly the 15 percent minimum rate, under the simplified one", "ent4", "NL", unrelatedPartyRevenue=50000000, relatedPartyRevenue=0, profitBeforeTax=5000000, incomeTaxAccrued=750000),
    sh("safe harbour: every jurisdiction of the group is tested", "ent", [
        st(200),
        js("the jurisdictions are sorted", "pm.expect(Object.keys(pm.response.json().jurisdictions)).to.eql(['BE','DE','ES','FR','IT','JP','NL','SE']);"),
        js("NL passes the de minimis test only", pick("NL") + " pm.expect(j.passed).to.eql(['de-minimis']); pm.expect(j.computation).to.eql(null);"),
        js("FR passes the simplified ETR test only", pick("FR") + " pm.expect(j.passed).to.eql(['simplified-etr']); pm.expect(j.computation).to.eql(null);"),
        js("JP passes the routine profits test only", pick("JP") + " pm.expect(j.passed).to.eql(['routine-profits']); pm.expect(j.computation).to.eql(null);"),
        js("BE passes routine profits at exactly the exclusion", pick("BE") + " pm.expect(j.passed).to.eql(['routine-profits']);"),
        js("IT passes the simplified ETR at exactly the rate", pick("IT") + " pm.expect(j.passed).to.eql(['simplified-etr']);"),
        js("ES fails de minimis at exactly the revenue limit", pick("ES") + " pm.expect(j.passed).to.eql([]); pm.expect(j.computation).to.be.a('string');"),
        js("SE fails de minimis at exactly the profit limit", pick("SE") + " pm.expect(j.passed).to.eql([]); pm.expect(j.computation).to.be.a('string');"),
        js("DE passes nothing and gets a draft computation", pick("DE") + " pm.expect(j.passed).to.eql([]); pm.expect(j.computation).to.be.a('string').and.not.empty; pm.collectionVariables.set('comp_de', j.computation);")]),
    sh("safe harbour: a second run keeps the same draft computation", "ent", [
        st(200),
        js("DE still has the first computation", pick("DE") + " pm.expect(j.computation).to.eql(pm.collectionVariables.get('comp_de'));"),
        js("the outcomes did not change", "var r = pm.response.json().jurisdictions; pm.expect(r.NL.passed).to.eql(['de-minimis']); pm.expect(r.FR.passed).to.eql(['simplified-etr']); pm.expect(r.JP.passed).to.eql(['routine-profits']);")]),
    item("safe harbour: the draft computation carries the figures of the summary", "GET", OR + "/Pillar2JurisdictionComputation/{{comp_de}}", [
        st(200),
        js("jurisdiction, period and state", "var j = pm.response.json(); pm.expect(j.jurisdiction).to.eql('DE'); pm.expect(j.period).to.eql('FY2025'); pm.expect(j.state).to.eql('draft');"),
        js("profit and covered taxes come from the summary", "var j = pm.response.json(); pm.expect(j.commercialProfitBeforeTax).to.eql(5000000); pm.expect(j.adjustedCoveredTaxes).to.eql(500000); pm.expect(j.minimumRate).to.eql(0.15);"),
        js("the 2025 carve-out rates apply", "var j = pm.response.json(); pm.expect(j.carveOutRatePayroll).to.eql(0.094); pm.expect(j.carveOutRateTangible).to.eql(0.074); pm.expect(j.safeHarbourApplied).to.eql(false);")]),
    sh("safe harbour: a year that was never assessed is 422 although the group is assessed for 2025", "ent", [
        st(422),
        js("a year without a scope assessment is refused", "pm.expect(pm.response.json().error).to.contain('assess its scope first');")], year=2026),
    sh("safe harbour: a group that was never assessed is 422", "ent2", [
        st(422),
        js("says to assess the scope first", "pm.expect(pm.response.json().error).to.eql('The minimum tax does not apply to 2025 for this group; assess its scope first.');")]),
    sh("safe harbour: no fiscal year is 400", "ent", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('Give the fiscal year, for example 2026.');")], body={}),
    sh("safe harbour: a year before 2000 is 400", "ent", [st(400)], year=1999),
    sh("safe harbour: a year after 2100 is 400", "ent", [st(400)], year=2101),
    item("safe harbour: an unknown entity is 404", "POST", CB + "/entities/no-such-entity/safe-harbour", [
        st(404), js("says not found", "pm.expect(pm.response.json().error).to.eql('Not found');")], body={"fiscalYear": 2025}),
    sh("safe harbour: an administration the caller is not in is 404", "ent", [st(404)], who="outsider"),
    sh("safe harbour: an anonymous call is 401", "ent", [st(401)], who="anon"),
    item("qdmtt: the Dutch group's computation is found", "POST", CB + "/entities/{{ent3}}/safe-harbour", [
        st(200),
        js("NL passes nothing", pick("NL") + " pm.expect(j.passed).to.eql([]); pm.expect(j.computation).to.be.a('string').and.not.empty; pm.collectionVariables.set('comp_nl', j.computation);")],
        body={"fiscalYear": 2025}),
    item("qdmtt: an ETR of 10 percent leaves a domestic top-up tax net of the carve-out", "POST", CB + "/computations/{{comp_nl}}/qdmtt", [
        st(200),
        js("a QDMTT return is drafted", "var r = pm.response.json().qdmttReturn; pm.expect(r.period).to.eql('FY2025'); pm.expect(r.state).to.eql('draft'); pm.expect(r.entity).to.eql(pm.collectionVariables.get('ent3')); pm.collectionVariables.set('qdmtt_id', r.id);"),
        js("income, ETR and payable follow the formula", "var r = pm.response.json().qdmttReturn; pm.expect(r.taxableGlobeIncome).to.eql(5000000); pm.expect(r.qualifyingDomesticEtr).to.eql(0.1); pm.expect(r.qdmttPayable).to.eql(245300);"),
        js("the due dates are those of the scope assessment", "var r = pm.response.json().qdmttReturn; pm.expect(r.filingDueDate).to.eql('2027-08-31'); pm.expect(r.paymentDueDate).to.eql('2027-08-31');")]),
    item("qdmtt: the computation is marked as subject to the QDMTT", "GET", OR + "/Pillar2JurisdictionComputation/{{comp_nl}}", [
        st(200),
        js("applicable with the same amount", "var j = pm.response.json(); pm.expect(j.qdmttApplicable).to.eql(true); pm.expect(j.qdmttAmount).to.eql(245300);")]),
    item("qdmtt: applying it again updates the same return", "POST", CB + "/computations/{{comp_nl}}/qdmtt", [
        st(200),
        js("same return, same amount", "var r = pm.response.json().qdmttReturn; pm.expect(r.id).to.eql(pm.collectionVariables.get('qdmtt_id')); pm.expect(r.qdmttPayable).to.eql(245300);")]),
    item("qdmtt: a computation outside the Netherlands has no QDMTT", "POST", CB + "/computations/{{comp_de}}/qdmtt", [
        st(200), js("the return is null", "pm.expect(pm.response.json().qdmttReturn).to.eql(null);")]),
    item("qdmtt: an ETR of exactly 15 percent has no top-up", "POST", CB + "/entities/{{ent4}}/safe-harbour", [
        st(200),
        js("NL fails all three tests", pick("NL") + " pm.expect(j.passed).to.eql([]); pm.collectionVariables.set('comp_nl4', j.computation);")],
        body={"fiscalYear": 2025}),
    item("qdmtt: so no return is written", "POST", CB + "/computations/{{comp_nl4}}/qdmtt", [
        st(200), js("the return is null", "pm.expect(pm.response.json().qdmttReturn).to.eql(null);")]),
    item("qdmtt: an unknown computation is 404", "POST", CB + "/computations/no-such-computation/qdmtt", [
        st(404), js("says not found", "pm.expect(pm.response.json().error).to.eql('Not found');")]),
    item("qdmtt: an outsider is 404", "POST", CB + "/computations/{{comp_nl}}/qdmtt", [st(404)], who="outsider"),
    item("qdmtt: an anonymous call is 401", "POST", CB + "/computations/{{comp_nl}}/qdmtt", [st(401)], who="anon"),
    item("seed: a GloBE return of the first group", "POST", OR + "/GlobeInformationReturn", seeded("gir"),
         body={"period": "FY2025", "ultimateParent": "{{ent}}", "state": "draft"}),
    item("seed: a GloBE return without a year in its period", "POST", OR + "/GlobeInformationReturn", seeded("gir_noyear"),
         body={"period": "none", "ultimateParent": "{{ent}}", "state": "draft"}),
    item("seed: a GloBE return of an unknown parent", "POST", OR + "/GlobeInformationReturn", seeded("gir_orphan"),
         body={"period": "FY2025", "ultimateParent": "no-such-parent", "state": "draft"}),
    item("return: the safe harbour of a GloBE return takes the year from its period", "POST", CB + "/minimum-tax-returns/{{gir}}/safe-harbour", [
        st(200),
        js("the same outcome as the entity route", "var r = pm.response.json().jurisdictions; pm.expect(Object.keys(r)).to.eql(['BE','DE','ES','FR','IT','JP','NL','SE']); pm.expect(r.NL.passed).to.eql(['de-minimis']); pm.expect(r.FR.passed).to.eql(['simplified-etr']); pm.expect(r.JP.passed).to.eql(['routine-profits']); pm.expect(r.DE.computation).to.eql(pm.collectionVariables.get('comp_de'));")]),
    item("return: a period without a year is 400", "POST", CB + "/minimum-tax-returns/{{gir_noyear}}/safe-harbour", [
        st(400), js("asks for the fiscal year", "pm.expect(pm.response.json().error).to.eql('Give the fiscal year, for example 2026.');")]),
    item("return: a return of an unknown parent is 404", "POST", CB + "/minimum-tax-returns/{{gir_orphan}}/safe-harbour", [st(404)]),
    item("return: an unknown return is 404", "POST", CB + "/minimum-tax-returns/no-such-return/safe-harbour", [st(404)]),
    item("return: an outsider is 404", "POST", CB + "/minimum-tax-returns/{{gir}}/safe-harbour", [st(404)], who="outsider"),
    item("return: an anonymous call is 401", "POST", CB + "/minimum-tax-returns/{{gir}}/safe-harbour", [st(401)], who="anon"),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-52",
                "description": "Pillar 2 safe harbour and QDMTT (POST /api/cbcr/entities/{id}/safe-harbour, /api/cbcr/computations/{id}/qdmtt, /api/cbcr/minimum-tax-returns/{id}/safe-harbour): the three transitional tests per jurisdiction, the draft computation of a jurisdiction that passes none, the domestic top-up tax formula and its return, 400 for a missing fiscal year, 422 for an unassessed group, 404 for an unknown record or an administration the caller is not in, 401 anonymous.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "outsider_user", "member_password", "ent", "ent2", "ent3", "ent4", "comp_de", "comp_nl", "comp_nl4", "qdmtt_id", "gir", "gir_noyear", "gir_orphan"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
