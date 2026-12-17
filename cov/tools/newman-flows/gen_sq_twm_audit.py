#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-47: three-way-match audit trail
(GET /api/three-way-match/audit-trail, POST /api/three-way-match/audit-trail/export).
Usage: gen_sq_twm_audit.py <out.json>
"""
import json
import sys

OR = "{{base_url}}/index.php/apps/openregister/api/objects/shillinq"
TW = "{{base_url}}/index.php/apps/shillinq/api/three-way-match"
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


Q = "?administrationId={{adm}}&invoiceId={{inv}}"
items = [
    item("seed: outsider user", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','twa'+s);",
        "pm.collectionVariables.set('outsider_user','twao'+s);",
        "pm.collectionVariables.set('member_password','Twa-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: membership of the admin", "POST", OR + "/AdministrationMembership", seeded(),
         body={"userId": "{{admin_user}}", "administrationId": "{{adm}}", "role": "eigenaar"}),
    item("seed: an invoice in the administration", "POST", OR + "/SupplierInvoice", seeded("inv"), body={
        "invoiceNumber": "AUD-{{adm}}", "invoiceDate": "2027-01-05", "currency": "EUR", "statusCode": "exception",
        "administrationId": "{{adm}}", "supplierId": "11111111-1111-4111-8111-111111111111",
        "totalExclVat": 1000, "totalVat": 210, "totalInclVat": 1210}),
    item("seed: a second invoice without any match", "POST", OR + "/SupplierInvoice", seeded("inv_bare"), body={
        "invoiceNumber": "AUD-BARE-{{adm}}", "invoiceDate": "2027-01-05", "currency": "EUR", "statusCode": "received",
        "administrationId": "{{adm}}", "supplierId": "11111111-1111-4111-8111-111111111111",
        "totalExclVat": 100, "totalVat": 21, "totalInclVat": 121}),
    item("seed: an exception match", "POST", OR + "/ThreeWayMatch", seeded("m"), body={
        "invoiceId": "{{inv}}", "matchStatus": "exception_price", "createdAt": "2027-01-05T10:00:00Z", "administrationId": "{{adm}}"}),
    item("seed: reject the exception so a resolution exists", "POST", "{{base_url}}/index.php/apps/shillinq/api/three-way-match/exceptions/reject",
         ["pm.test('rejected', function () { pm.response.to.have.status(200); });"],
         body={"administrationId": "{{adm}}", "matchId": "{{m}}", "rejectionReason": "Not ordered"}),
    item("ledger: lists the evaluation, the resolution and the invoice state", "GET", TW + "/audit-trail" + Q, [
        st(200),
        "var j = pm.response.json(); var by = {}; j.events.forEach(function (e) { by[e.event] = e; });",
        js("three events", "pm.expect(j.events.length).to.eql(3);"),
        js("the engine's evaluation of the match", "var e = by.match_evaluated; pm.expect(e.actor).to.eql('matching_engine'); pm.expect(e.objectType).to.eql('ThreeWayMatch'); pm.expect(e.objectId).to.eql(pm.collectionVariables.get('m')); pm.expect(e.details.matchStatus).to.eql('exception_price');"),
        js("the resolution with its actor and notes", "var r = by.match_resolved; pm.expect(r.actor).to.eql(pm.collectionVariables.get('admin_user')); pm.expect(r.details.resolutionAction).to.eql('rejected'); pm.expect(r.details.resolutionNotes).to.eql('Not ordered'); pm.expect(r.timestamp).to.be.a('string').that.is.not.empty;"),
        js("the invoice lifecycle state", "var i = by.invoice_lifecycle_state; pm.expect(i.objectType).to.eql('SupplierInvoice'); pm.expect(i.objectId).to.eql(pm.collectionVariables.get('inv')); pm.expect(i.details.statusCode).to.eql('rejected');"),
    ]),
    item("ledger: an invoice without matches lists only its own state", "GET", TW + "/audit-trail?administrationId={{adm}}&invoiceId={{inv_bare}}", [
        st(200),
        js("one lifecycle event", "var j = pm.response.json(); pm.expect(j.events.length).to.eql(1); pm.expect(j.events[0].event).to.eql('invoice_lifecycle_state'); pm.expect(j.events[0].details.statusCode).to.eql('received');"),
    ]),
    item("ledger: a missing invoiceId is 400", "GET", TW + "/audit-trail?administrationId={{adm}}", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('invoiceId is required');")]),
    item("ledger: a missing administrationId is 400", "GET", TW + "/audit-trail?invoiceId={{inv}}", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('administrationId is required');")]),
    item("ledger: an unknown invoice is 404", "GET", TW + "/audit-trail?administrationId={{adm}}&invoiceId=00000000-0000-4000-8000-000000000000", [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('Supplier invoice not found');")]),
    item("ledger: an administration the caller is not in is 404", "GET", TW + "/audit-trail" + Q, [
        st(404), js("the same answer as an unknown invoice", "pm.expect(pm.response.json().error).to.eql('Supplier invoice not found');")], who="outsider"),
    item("ledger: an id with illegal characters is 400", "GET", TW + "/audit-trail?administrationId={{adm}}&invoiceId=..%2F..%2Fetc", [
        st(400)]),
    item("ledger: an anonymous call is 401", "GET", TW + "/audit-trail" + Q, [st(401)], who="anon"),
    item("export: builds a package for the invoice", "POST", TW + "/audit-trail/export", [
        st(200),
        "var j = pm.response.json(); pm.collectionVariables.set('pkg', j.packageId);",
        js("identity and counts", "pm.expect(j.packageId).to.match(/^audit-/); pm.expect(j.invoiceId).to.eql(pm.collectionVariables.get('inv')); pm.expect(j.invoiceNumber).to.eql('AUD-' + pm.collectionVariables.get('adm')); pm.expect(j.generatedBy).to.eql(pm.collectionVariables.get('admin_user')); pm.expect(j.eventCount).to.eql(3); pm.expect(j.attachmentCount).to.eql(0);"),
        js("a checksum and the retention period", "pm.expect(j.sha256).to.match(/^[0-9a-f]{64}$/); pm.expect(j.retentionYears).to.eql(7);"),
        js("the server path is not leaked", "pm.expect(j).to.not.have.property('zipPath');"),
    ], body={"administrationId": "{{adm}}", "invoiceId": "{{inv}}"}),
    item("export: exporting again builds a package with the same counts", "POST", TW + "/audit-trail/export", [
        st(200),
        js("a package for the same invoice with the same counts", "var j = pm.response.json(); pm.expect(j.packageId).to.match(/^audit-/); pm.expect(j.eventCount).to.eql(3); pm.expect(j.invoiceId).to.eql(pm.collectionVariables.get('inv'));"),
    ], body={"administrationId": "{{adm}}", "invoiceId": "{{inv}}"}),
    item("export: a missing invoiceId is 400", "POST", TW + "/audit-trail/export", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('invoiceId is required');")], body={"administrationId": "{{adm}}"}),
    item("export: an unknown invoice is 404", "POST", TW + "/audit-trail/export", [st(404)],
         body={"administrationId": "{{adm}}", "invoiceId": "00000000-0000-4000-8000-000000000000"}),
    item("export: an administration the caller is not in is 404", "POST", TW + "/audit-trail/export", [st(404)],
         body={"administrationId": "{{adm}}", "invoiceId": "{{inv}}"}, who="outsider"),
    item("export: an anonymous call is 401", "POST", TW + "/audit-trail/export", [st(401)],
         body={"administrationId": "{{adm}}", "invoiceId": "{{inv}}"}, who="anon"),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-47",
                "description": "Three-way-match audit trail (GET /api/three-way-match/audit-trail and POST .../export): the ledger of evaluation, resolution and invoice state, the exported package (id, checksum, counts, no server path), 400/404 shapes, membership scoping and anonymous refusals.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "outsider_user", "member_password", "inv", "inv_bare", "m", "pkg"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
