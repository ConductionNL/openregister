#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-50: payment request panel actions
(POST /api/payment-requests/{id}/send and /settle).
Usage: gen_sq_payreq.py <out.json>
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




PR = "{{base_url}}/index.php/apps/shillinq/api/payment-requests"


def req(amount, **kw):
    d = {"amount": amount, "currency": "EUR", "paymentGateway": "mollie", "state": "pending", "administrationId": "{{adm}}",
         "description": "Newman request"}
    d.update(kw)
    return d


def settle(label, var, body, tests, who="admin"):
    return item(label, "POST", PR + "/{{" + var + "}}/settle", tests, body=body, who=who)


items = [
    item("seed: outsider user and ids", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','pr'+s);",
        "pm.collectionVariables.set('outsider_user','pro'+s);",
        "pm.collectionVariables.set('member_password','Pr-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: request for a part and then full payment", "POST", OR + "/PaymentRequest", seeded("a"), body=req(100)),
    item("seed: request settled without an amount", "POST", OR + "/PaymentRequest", seeded("b"), body=req(100)),
    item("seed: request with a debtor email but no link", "POST", OR + "/PaymentRequest", seeded("c"), body=req(50, debtor={"name": "Piet", "email": "piet@example.nl"})),
    item("seed: request without a debtor", "POST", OR + "/PaymentRequest", seeded("d"), body=req(50)),
    item("seed: request to waive", "POST", OR + "/PaymentRequest", seeded("e"), body=req(25)),
    # ---- send
    item("send: an unknown request is 404", "POST", PR + "/" + NONE + "/send", [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('No payment request with that id.');")], body={}),
    item("send: a request without a debtor email is 400", "POST", PR + "/{{d}}/send", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('This request has no debtor email to send the link to.');")], body={}),
    item("send: a request without a payment link is 400", "POST", PR + "/{{c}}/send", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.contain('no payment link');")], body={}),
    item("send: a caller without the administer action is 403", "POST", PR + "/{{c}}/send", [
        st(403), js("says so", "pm.expect(pm.response.json().error).to.eql('Sending a payment link needs the payment.administer action.');")], body={}, who="outsider"),
    item("send: an anonymous call is 401", "POST", PR + "/{{c}}/send", [st(401)], body={}, who="anon"),
    # ---- settle refusals
    item("settle: an unknown request is 404", "POST", PR + "/" + NONE + "/settle", [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('No payment request with that id.');")], body={"settlementReference": "R"}),
    settle("settle: a settlement needs a bank reference", "a", {"method": "bank-transfer", "amount": 40}, [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('A settlement needs the reference a later bank reconciliation will match on.');")]),
    settle("settle: an unknown method is 400", "a", {"method": "barter", "amount": 40, "settlementReference": "R"}, [
        st(400), js("lists the methods", "pm.expect(pm.response.json().error).to.contain('Unknown settlement method \"barter\"').and.to.contain('bank-transfer');")]),
    settle("settle: a waiver needs a reason", "e", {"method": "waived"}, [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('A waived fee needs the reason it was waived.');")]),
    settle("settle: a caller without the administer action is 403", "a", {"settlementReference": "R", "method": "cash"}, [
        st(403), js("says so", "pm.expect(pm.response.json().error).to.eql('Settling a payment request needs the payment.administer action.');")], who="outsider"),
    settle("settle: an anonymous call is 401", "a", {"settlementReference": "R"}, [st(401)], who="anon"),
    item("settle: nothing is recorded by the refusals", "GET", OR + "/PaymentRequest/{{a}}", [
        st(200), js("no settlements", "var j = pm.response.json(); pm.expect(j.settlements === undefined || j.settlements === null || j.settlements.length === 0).to.eql(true); pm.expect(j.settledAt === undefined || j.settledAt === null).to.eql(true);")]),
    # ---- settle success
    settle("settle: a part payment reports partly paid", "a", {"method": "bank-transfer", "amount": 40, "settlementReference": "BANK-1"}, [
        st(200),
        "var j = pm.response.json();",
        js("settled with the entry", "pm.expect(j.settled).to.eql(true); pm.expect(j.settlement.method).to.eql('bank-transfer'); pm.expect(j.settlement.amount).to.eql(40); pm.expect(j.settlement.reference).to.eql('BANK-1'); pm.expect(j.settlement.actor).to.eql(pm.collectionVariables.get('admin_user'));"),
        js("the report says part paid", "pm.expect(j.report.state).to.eql('partly-paid'); pm.expect(j.report.settled).to.eql(40); pm.expect(j.report.due).to.eql(100); pm.expect(j.report.over).to.eql(0);"),
    ]),
    item("settle: a part payment does not stamp the request settled", "GET", OR + "/PaymentRequest/{{a}}", [
        st(200), js("one entry, not settled", "var j = pm.response.json(); pm.expect(j.settlements.length).to.eql(1); pm.expect(j.settledAt === undefined || j.settledAt === null).to.eql(true);")]),
    settle("settle: the rest completes the payment and stamps the request", "a", {"method": "pin", "amount": 60, "settlementReference": "PIN-9"}, [
        st(200),
        js("paid in full", "var r = pm.response.json().report; pm.expect(r.state).to.eql('paid'); pm.expect(r.settled).to.eql(100); pm.expect(r.over).to.eql(0);"),
    ]),
    item("settle: the stamp and the way it was settled are stored", "GET", OR + "/PaymentRequest/{{a}}", [
        st(200), js("stamped", "var j = pm.response.json(); pm.expect(j.settlements.length).to.eql(2); pm.expect(j.settledVia).to.eql('pin'); pm.expect(j.settledAt).to.be.a('string').that.is.not.empty;")]),
    settle("settle: more than was due reports an overpayment", "a", {"method": "cash", "amount": 10, "settlementReference": "CASH-1"}, [
        st(200), js("overpaid by 10", "var r = pm.response.json().report; pm.expect(r.state).to.eql('overpaid'); pm.expect(r.settled).to.eql(110); pm.expect(r.over).to.eql(10);")]),
    settle("settle: without an amount the request's own amount arrives", "b", {"method": "bank-transfer", "settlementReference": "BANK-2"}, [
        st(200), js("paid with the full amount", "var j = pm.response.json(); pm.expect(j.settlement.amount).to.eql(100); pm.expect(j.report.state).to.eql('paid');")]),
    settle("settle: the method defaults to other and still needs a reference", "b", {"settlementReference": "X-1", "amount": 1}, [
        st(200), js("method other, overpaid", "var j = pm.response.json(); pm.expect(j.settlement.method).to.eql('other'); pm.expect(j.report.state).to.eql('overpaid'); pm.expect(j.report.over).to.eql(1);")]),
    settle("settle: a waiver with a reason settles the fee", "e", {"method": "waived", "reason": "Hardship decision"}, [
        st(200), js("waived and paid", "var j = pm.response.json(); pm.expect(j.settlement.method).to.eql('waived'); pm.expect(j.settlement.reason).to.eql('Hardship decision'); pm.expect(j.report.state).to.eql('paid');")]),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-50",
                "description": "Payment request panel actions: sending the payment link (404/400/403/401 refusals; the mail itself needs an outbound mail server) and recording a settlement (bank reference, method, waiver reason, part payment, full payment stamp, overpayment, the request's own amount as the default).",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "outsider_user", "member_password", "a", "b", "c", "d", "e"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
