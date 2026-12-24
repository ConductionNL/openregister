#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-53: CbC return correction and prepare
(POST /api/cbcr/returns/{id}/correction, /api/cbcr/returns/{id}/prepare).
Usage: gen_sq_cbcr_returns.py <out.json>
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



def ret(name, var, **fields):
    body = {"period": "FY2025", "reportingEntity": "{{ent}}", "state": "submitted"}
    body.update(fields)
    return item(name, "POST", OR + "/CbcrReturn", seeded(var), body=body)


def corr(name, rid, tests, who="admin"):
    return item(name, "POST", CB + "/returns/%s/correction" % rid, tests, who=who)


def prep(name, rid, tests, who="admin"):
    return item(name, "POST", CB + "/returns/%s/prepare" % rid, tests, who=who)


items = [
    item("seed: outsider user", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','cbr'+s);",
        "pm.collectionVariables.set('adm2','cbq'+s);",
        "pm.collectionVariables.set('outsider_user','cbro'+s);",
        "pm.collectionVariables.set('member_password','Cbr-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: membership of the admin", "POST", OR + "/AdministrationMembership", seeded(),
         body={"userId": "{{admin_user}}", "administrationId": "{{adm}}", "role": "eigenaar"}),
    entity("seed: the reporting parent", "ent"),
    item("seed: a subsidiary of an administration the caller is not in", "POST", OR + "/GroupEntityRegistry", seeded("sub"), body={
        "entityName": "Sub BV", "jurisdiction": "DE", "consolidationMethod": "full", "state": "approved",
        "administrationId": "{{adm2}}", "ultimateParentEntity": "{{ent}}"}),
    ret("seed: a submitted return", "ret_sub", reportingRole="CBC701", submissionDeadline="2026-12-31", mcaaPartnerJurisdictions=["DE", "FR"]),
    ret("seed: a locked return", "ret_locked", state="locked", reportingRole="CBC702"),
    ret("seed: a draft return", "ret_draft", state="draft"),
    ret("seed: a reconciled return", "ret_recon", state="reconciled"),
    ret("seed: a return without a year in its period", "ret_noyear", period="none", state="draft"),
    ret("seed: a return reported by the subsidiary", "ret_subent", reportingEntity="{{sub}}", state="draft"),
    ret("seed: a return for the year 2101", "ret_far", period="FY2101", state="draft"),
    ret("seed: a return of an unknown entity", "ret_orphan", reportingEntity="no-such-entity"),
    corr("correction: a submitted return gets a draft correction that carries its filing data", "{{ret_sub}}", [
        st(201),
        js("it points at the corrected return and starts as draft", "var j = pm.response.json(); pm.expect(j.correctsReturn).to.eql(pm.collectionVariables.get('ret_sub')); pm.expect(j.state).to.eql('draft'); pm.expect(j.id).to.be.a('string').and.not.empty; pm.collectionVariables.set('corr_1', j.id);"),
        js("period, entity, role, deadline and partners are carried over", "var j = pm.response.json(); pm.expect(j.period).to.eql('FY2025'); pm.expect(j.reportingEntity).to.eql(pm.collectionVariables.get('ent')); pm.expect(j.reportingRole).to.eql('CBC701'); pm.expect(j.submissionDeadline).to.eql('2026-12-31'); pm.expect(j.mcaaPartnerJurisdictions).to.eql(['DE','FR']);")]),
    corr("correction: asking again returns the open correction with 200", "{{ret_sub}}", [
        st(200),
        js("the same correction", "pm.expect(pm.response.json().id).to.eql(pm.collectionVariables.get('corr_1'));")]),
    item("correction: the first correction is reconciled", "PUT", OR + "/CbcrReturn/{{corr_1}}", [st(200)],
         body={"period": "FY2025", "reportingEntity": "{{ent}}", "correctsReturn": "{{ret_sub}}", "state": "reconciled"}),
    corr("correction: a reconciled correction still counts as open", "{{ret_sub}}", [
        st(200), js("the same correction", "pm.expect(pm.response.json().id).to.eql(pm.collectionVariables.get('corr_1'));")]),
    ret("seed: a second submitted return", "ret_two", reportingRole="CBC703"),
    item("seed: its correction was already filed", "POST", OR + "/CbcrReturn", seeded("corr_filed"),
         body={"period": "FY2025", "reportingEntity": "{{ent}}", "correctsReturn": "{{ret_two}}", "state": "submitted"}),
    corr("correction: a filed correction does not count as open, a new one is drafted", "{{ret_two}}", [
        st(201),
        js("a different correction in draft", "var j = pm.response.json(); pm.expect(j.id).to.not.eql(pm.collectionVariables.get('corr_filed')); pm.expect(j.state).to.eql('draft'); pm.expect(j.correctsReturn).to.eql(pm.collectionVariables.get('ret_two')); pm.expect(j.reportingRole).to.eql('CBC703');")]),
    corr("correction: a locked return can be corrected", "{{ret_locked}}", [
        st(201), js("the role is carried over", "var j = pm.response.json(); pm.expect(j.reportingRole).to.eql('CBC702'); pm.expect(j.state).to.eql('draft');")]),
    corr("correction: a draft return cannot be corrected", "{{ret_draft}}", [
        st(422), js("says only a submitted report", "pm.expect(pm.response.json().error).to.eql('Only a submitted country-by-country report can be corrected.');")]),
    corr("correction: a reconciled return cannot be corrected", "{{ret_recon}}", [st(422)]),
    corr("correction: an unknown return is 404", "no-such-return", [st(404), js("says not found", "pm.expect(pm.response.json().error).to.eql('Not found');")]),
    corr("correction: a return of an unknown entity is 404", "{{ret_orphan}}", [st(404)]),
    corr("correction: an outsider is 404", "{{ret_sub}}", [st(404)], who="outsider"),
    corr("correction: an anonymous call is 401", "{{ret_sub}}", [st(401)], who="anon"),
    prep("prepare: an outsider is 404", "{{ret_sub}}", [st(404)], who="outsider"),
    prep("prepare: the year comes from the period of the return", "{{ret_sub}}", [
        st(200),
        js("the readable entity gets a draft NL summary for FY2025 of the group", "var j = pm.response.json(); pm.expect(j.summaries.map(function (x) { return x.jurisdiction + ':' + x.period; }).sort()).to.include('NL:FY2025'); var s = j.summaries.filter(function (x) { return x.jurisdiction === 'NL'; })[0]; pm.expect(s.period).to.eql('FY2025'); pm.expect(s.state).to.eql('draft'); pm.expect(s.ultimateParentEntity).to.eql(pm.collectionVariables.get('ent'));"),
        js("the subsidiary of another administration is named with the reason, not read", "var n = pm.response.json().notRead; pm.expect(Object.keys(n)).to.eql([pm.collectionVariables.get('sub')]); pm.expect(n[pm.collectionVariables.get('sub')]).to.eql(\"You have no access to this entity's administration.\");")]),
    prep("prepare: a return reported by a subsidiary is authorised through its parent", "{{ret_subent}}", [
        st(200), js("the group's summaries are prepared", "pm.expect(pm.response.json().summaries.map(function (x) { return x.jurisdiction; })).to.include('NL');")]),
    prep("prepare: a year after 2100 is 400", "{{ret_far}}", [st(400)]),
    prep("prepare: a period without a year is 400", "{{ret_noyear}}", [
        st(400), js("asks for the fiscal year", "pm.expect(pm.response.json().error).to.eql('Give the fiscal year, for example 2026.');")]),
    prep("prepare: an unknown return is 404", "no-such-return", [st(404)]),
    prep("prepare: a return of an unknown entity is 404", "{{ret_orphan}}", [st(404)]),
    prep("prepare: an anonymous call is 401", "{{ret_sub}}", [st(401)], who="anon"),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-53",
                "description": "Country-by-country return actions (POST /api/cbcr/returns/{id}/correction and /prepare): a correction of a submitted or locked report that carries its filing data, the open correction that is reused until it is filed, 422 for a report that is not yet filed, the figures of the return's year per jurisdiction with the entities the caller cannot read reported, 400 for a period without a year, 404 for an unknown record or an administration the caller is not in, 401 anonymous.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "adm2", "outsider_user", "member_password", "ent", "sub", "ret_sub", "ret_locked", "ret_draft", "ret_recon", "ret_noyear", "ret_orphan", "ret_subent", "ret_far", "ret_two", "corr_1", "corr_filed"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
