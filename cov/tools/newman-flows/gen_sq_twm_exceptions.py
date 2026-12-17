#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-46: three-way-match exception resolution
(POST /api/three-way-match/exceptions/accept | dispute | reject).

Usage: gen_sq_twm_exceptions.py <out.json>
"""
import json
import sys

OR = "{{base_url}}/index.php/apps/openregister/api/objects/shillinq"
EX = "{{base_url}}/index.php/apps/shillinq/api/three-way-match/exceptions"
OCS = "{{base_url}}/ocs/v2.php/cloud"
HDR = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"},
       {"key": "Content-Type", "value": "application/json"}]


def auth(user="admin_user", pw="admin_password"):
    return {"type": "basic", "basic": [{"key": "username", "value": "{{%s}}" % user},
                                       {"key": "password", "value": "{{%s}}" % pw}]}


def item(name, method, url, tests, body=None, pre=None, who="admin"):
    req = {"method": method, "header": HDR, "url": url}
    if who == "admin":
        req["auth"] = auth()
    elif who == "anon":
        req["auth"] = {"type": "noauth"}
    else:
        req["auth"] = auth("%s_user" % who, "member_password")
    if body is not None:
        req["body"] = {"mode": "raw", "raw": body if isinstance(body, str) else json.dumps(body)}
    ev = []
    if pre:
        ev.append({"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre}})
    ev.append({"listen": "test", "script": {"type": "text/javascript", "exec": tests}})
    return {"name": name, "protocolProfileBehavior": {"disableCookies": True}, "request": req, "event": ev}


def st(code):
    return "pm.test('answers %d', function () { pm.response.to.have.status(%d); });" % (code, code)


def js(label, body):
    return "pm.test(%s, function () { %s });" % (json.dumps(label), body)


def seeded(var=None):
    t = "pm.test('seeded', function () { pm.expect(pm.response.code).to.be.oneOf([200,201]); });"
    if var:
        t += " pm.collectionVariables.set('%s', pm.response.json().id);" % var
    return [t]


def body_for(match, key, text, adm="{{adm}}"):
    return {"administrationId": adm, "matchId": "{{%s}}" % match, key: text}


items = []
items.append(item("seed: two users", "POST", OCS + "/users?format=json", [
    "pm.test('created', function () { pm.response.to.have.status(200); });"],
    body='{"userid":"x","password":"x"}', pre=[
    "var s = Date.now().toString(36);",
    "['adm','m_acc','m_acc2','m_rej','m_dis','m_ok','inv_acc','inv_acc2','inv_rej','inv_dis'].forEach(function (k) { pm.collectionVariables.set(k, ''); });",
    "pm.collectionVariables.set('adm','twm'+s);",
    "pm.collectionVariables.set('u2_user','twa'+s);",
    "pm.collectionVariables.set('u3_user','twn'+s);",
    "pm.collectionVariables.set('member_password','Twm-'+s+'-Pass!9x');",
    "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('u2_user'), password: pm.collectionVariables.get('member_password')});"]))
items.append(item("seed: second user", "POST", OCS + "/users?format=json", [
    "pm.test('created', function () { pm.response.to.have.status(200); });"],
    body='{"userid":"x","password":"x"}', pre=[
    "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('u3_user'), password: pm.collectionVariables.get('member_password')});"]))
items.append(item("seed: approver group exists", "POST", OCS + "/groups?format=json", [
    "pm.test('created or already there', function () { pm.expect(pm.response.code).to.be.oneOf([200, 400, 409]); });"],
    body='{"groupid":"shillinq_approver"}'))
items.append(item("seed: first user is an approver", "POST", OCS + "/users/{{u2_user}}/groups?format=json", [
    "pm.test('added', function () { pm.response.to.have.status(200); });"], body='{"groupid":"shillinq_approver"}'))
for role_user, role in (("{{admin_user}}", "eigenaar"), ("{{admin_user}}", "crediteurenadmin"), ("{{u2_user}}", "crediteurenadmin")):
    items.append(item("seed: membership %s as %s" % (role_user.strip("{}"), role), "POST", OR + "/AdministrationMembership",
                      seeded(), body={"userId": role_user, "administrationId": "{{adm}}", "role": role}))
for key, status in (("acc", "exception_price"), ("acc2", "exception_price"), ("rej", "exception_quantity"), ("dis", "exception_date")):
    items.append(item("seed: invoice for %s" % key, "POST", OR + "/SupplierInvoice", seeded("inv_" + key), body={
        "invoiceNumber": "TWM-%s-{{adm}}" % key, "invoiceDate": "2027-01-05", "currency": "EUR", "statusCode": "exception",
        "administrationId": "{{adm}}", "supplierId": "11111111-1111-4111-8111-111111111111",
        "totalExclVat": 1000, "totalVat": 210, "totalInclVat": 1210}))
    items.append(item("seed: %s match for %s" % (status, key), "POST", OR + "/ThreeWayMatch", seeded("m_" + key), body={
        "invoiceId": "{{inv_%s}}" % key, "matchStatus": status, "createdAt": "2027-01-05T10:00:00Z", "administrationId": "{{adm}}"}))
items.append(item("seed: an auto approved match", "POST", OR + "/ThreeWayMatch", seeded("m_ok"), body={
    "invoiceId": "{{inv_acc}}", "matchStatus": "auto_approved", "createdAt": "2027-01-05T10:00:00Z", "administrationId": "{{adm}}"}))

# --- reject -----------------------------------------------------------------
items.append(item("reject: an exception is rejected and the payment blocked", "POST", EX + "/reject", [
    st(200),
    "var j = pm.response.json();",
    js("the resolution is stamped on the match", "pm.expect(j.resolutionAction).to.eql('rejected'); pm.expect(j.resolutionNotes).to.eql('Not ordered'); pm.expect(j.resolvedBy).to.eql(pm.collectionVariables.get('admin_user')); pm.expect(j.resolvedAt).to.be.a('string').that.is.not.empty; pm.expect(j.matchStatus).to.eql('exception_quantity');"),
], body=body_for("m_rej", "rejectionReason", "Not ordered")))
items.append(item("reject: the match is stored resolved", "GET", OR + "/ThreeWayMatch/{{m_rej}}", [
    st(200),
    js("action and notes kept", "var j = pm.response.json(); pm.expect(j.resolutionAction).to.eql('rejected'); pm.expect(j.resolutionNotes).to.eql('Not ordered');"),
]))
items.append(item("reject: the invoice is rejected", "GET", OR + "/SupplierInvoice/{{inv_rej}}", [
    st(200),
    js("status rejected", "pm.expect(pm.response.json().statusCode).to.eql('rejected');"),
]))
items.append(item("reject: a match that is not an exception is 400", "POST", EX + "/reject", [
    st(400), js("says why", "pm.expect(pm.response.json().error).to.eql('Match is not in an exception state');"),
], body=body_for("m_ok", "rejectionReason", "x")))
items.append(item("reject: a missing reason is 400", "POST", EX + "/reject", [
    st(400), js("names the field", "pm.expect(pm.response.json().error).to.eql('rejectionReason is required');"),
], body={"administrationId": "{{adm}}", "matchId": "{{m_acc2}}"}))
items.append(item("reject: an unknown match is 404", "POST", EX + "/reject", [
    st(404), js("says not found", "pm.expect(pm.response.json().error).to.contain('not found');"),
], body={"administrationId": "{{adm}}", "matchId": "00000000-0000-4000-8000-000000000000", "rejectionReason": "x"}))
items.append(item("reject: a missing administrationId is 400", "POST", EX + "/reject", [
    st(400), js("says what is required", "pm.expect(pm.response.json().error).to.eql('administrationId is required');"),
], body={"matchId": "{{m_acc2}}", "rejectionReason": "x"}))
items.append(item("reject: an administration the caller is not in is 404", "POST", EX + "/reject", [
    st(404), js("says not found", "pm.expect(pm.response.json().error).to.eql('Administration not found');"),
], body={"administrationId": "nobody-{{adm}}", "matchId": "{{m_acc2}}", "rejectionReason": "x"}))
items.append(item("reject: an anonymous call is refused", "POST", EX + "/reject", [
    "pm.test('refused', function () { pm.expect(pm.response.code).to.be.oneOf([401, 403]); });",
], body=body_for("m_acc2", "rejectionReason", "x"), who="anon"))

# --- dispute ----------------------------------------------------------------
items.append(item("dispute: a credit note is requested and the match stamped", "POST", EX + "/dispute", [
    st(200),
    "var j = pm.response.json();",
    js("the match carries the credit-note request", "pm.expect(j.match.resolutionAction).to.eql('credit_note_requested'); pm.expect(j.match.resolutionNotes).to.contain('Price differs'); pm.expect(j.match.resolvedBy).to.eql(pm.collectionVariables.get('admin_user'));"),
    js("a dispatch is returned and its id is in the notes", "pm.expect(j.dispatch).to.be.an('object'); if (j.dispatch.dispatchId) { pm.expect(j.match.resolutionNotes).to.contain('creditNoteDispatchId=' + j.dispatch.dispatchId); }"),
], body=body_for("m_dis", "disputeReason", "Price differs")))
items.append(item("dispute: the match is stored with the credit-note request", "GET", OR + "/ThreeWayMatch/{{m_dis}}", [
    st(200),
    js("action kept", "pm.expect(pm.response.json().resolutionAction).to.eql('credit_note_requested');"),
]))
items.append(item("dispute: a missing reason is 400", "POST", EX + "/dispute", [
    st(400), js("names the field", "pm.expect(pm.response.json().error).to.eql('disputeReason is required');"),
], body={"administrationId": "{{adm}}", "matchId": "{{m_acc2}}"}))
items.append(item("dispute: a matchId with illegal characters is 400", "POST", EX + "/dispute", [
    st(400), js("treated as missing", "pm.expect(pm.response.json().error).to.eql('matchId is required');"),
], body={"administrationId": "{{adm}}", "matchId": "../etc/passwd", "disputeReason": "x"}))
items.append(item("dispute: a match that is not an exception is 400", "POST", EX + "/dispute", [
    st(400),
], body=body_for("m_ok", "disputeReason", "x")))
items.append(item("dispute: an anonymous call is refused", "POST", EX + "/dispute", [
    "pm.test('refused', function () { pm.expect(pm.response.code).to.be.oneOf([401, 403]); });",
], body=body_for("m_acc2", "disputeReason", "x"), who="anon"))

# --- accept -----------------------------------------------------------------
items.append(item("accept: a user outside the approver groups is 403", "POST", EX + "/accept", [
    st(403), js("says only an approver", "pm.expect(pm.response.json().error).to.eql('Only an exception approver can accept a three-way-match exception');"),
], body=body_for("m_acc", "resolutionNotes", "fine"), who="u3"))
items.append(item("accept: the person who entered the invoice cannot accept it", "POST", EX + "/accept", [
    st(403), js("says so", "pm.expect(pm.response.json().error).to.eql('The person who entered the invoice cannot accept its exception.');"),
], body=body_for("m_acc", "resolutionNotes", "fine")))
items.append(item("accept: a missing motivation is 400", "POST", EX + "/accept", [
    st(400), js("names the field", "pm.expect(pm.response.json().error).to.eql('resolutionNotes is required');"),
], body={"administrationId": "{{adm}}", "matchId": "{{m_acc}}"}, who="u2"))
items.append(item("accept: the approver accepts with a motivation", "POST", EX + "/accept", [
    st(200),
    "var j = pm.response.json();",
    js("the acceptance is stamped", "pm.expect(j.resolutionAction).to.eql('accepted'); pm.expect(j.resolutionNotes).to.eql('Price within the agreed margin'); pm.expect(j.resolvedBy).to.eql(pm.collectionVariables.get('u2_user'));"),
], body=body_for("m_acc", "resolutionNotes", "Price within the agreed margin"), who="u2"))
items.append(item("accept: the invoice is approved", "GET", OR + "/SupplierInvoice/{{inv_acc}}", [
    st(200), js("status approved", "pm.expect(pm.response.json().statusCode).to.eql('approved');"),
]))
items.append(item("accept: an anonymous call is refused", "POST", EX + "/accept", [
    "pm.test('refused', function () { pm.expect(pm.response.code).to.be.oneOf([401, 403]); });",
], body=body_for("m_acc2", "resolutionNotes", "x"), who="anon"))
items.append(item("accept: the refused attempts left the other match unresolved", "GET", OR + "/ThreeWayMatch/{{m_acc2}}", [
    st(200), js("no resolution", "var j = pm.response.json(); pm.expect(j.resolutionAction == null || j.resolutionAction === '').to.eql(true);"),
]))
for u in ("u2_user", "u3_user"):
    items.append(item("cleanup: delete user %s" % u, "DELETE", OCS + "/users/{{%s}}?format=json" % u, [
        "pm.test('removed', function () { pm.response.to.have.status(200); });"]))

col = {"info": {"name": "shillinq-api-success-paths-46",
                "description": "Three-way-match exception resolution (POST /api/three-way-match/exceptions/accept, dispute and reject): the resolution stamped on the match, the invoice moved to approved or rejected, the credit-note dispatch of a dispute, the approver-group and four-eyes refusals, 400/404 shapes and anonymous refusals.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "u2_user", "u3_user", "member_password", "m_acc", "m_acc2", "m_rej", "m_dis", "m_ok", "inv_acc", "inv_acc2", "inv_rej", "inv_dis"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
