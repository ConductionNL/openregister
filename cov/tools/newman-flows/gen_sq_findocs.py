#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-49: financial documents on any object
(/api/financial-documents/invoices, quotes, payouts, invoices/{id}/credit, invoices/{id}/payment-request).
Usage: gen_sq_findocs.py <out.json>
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



FD = "{{base_url}}/index.php/apps/shillinq/api/financial-documents"
HOST = {"register": "shillinq", "schema": "DBAOpdracht", "objectId": "obj-{{adm}}"}
DEBTOR = {"name": "Piet Jansen", "email": "piet@example.nl"}


def inv(**kw):
    d = dict(HOST, amount=121.5, description="Leges", administrationId="{{adm}}", debtor=DEBTOR)
    d.update(kw)
    return d


items = [
    item("seed: outsider user and ids", "POST", OCS + "/users?format=json", ["pm.test('created', function () { pm.response.to.have.status(200); });"],
         body='{"userid":"x","password":"x"}', pre=[
        "var s = Date.now().toString(36);",
        "pm.collectionVariables.set('adm','fd'+s);",
        "pm.collectionVariables.set('outsider_user','fdo'+s);",
        "pm.collectionVariables.set('member_password','Fd-'+s+'-Pass!9x');",
        "pm.request.body.raw = JSON.stringify({userid: pm.collectionVariables.get('outsider_user'), password: pm.collectionVariables.get('member_password')});"]),
    item("seed: the administration", "POST", OR + "/Administration", seeded(), body={
        "administrationCode": "{{adm}}", "name": "Newman FD B.V.", "legalForm": "bv", "kvkNumber": "12345678", "jurisdiction": "NL"}),
    item("seed: membership of the admin", "POST", OR + "/AdministrationMembership", seeded(), body={
        "userId": "{{admin_user}}", "administrationId": "{{adm}}", "role": "eigenaar", "mayPostJournalEntries": True}),
    # ---- issue invoice
    item("invoice: a missing host object is 400", "POST", FD + "/invoices", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('Name the register, the schema and the object to invoice.');")],
         body={"amount": 10, "administrationId": "{{adm}}", "debtor": DEBTOR}),
    item("invoice: an amount of zero is 400", "POST", FD + "/invoices", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('An invoice needs an amount above zero.');")], body=inv(amount=0)),
    item("invoice: a debtor without an email is 400", "POST", FD + "/invoices", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.contain('needs a debtor');")], body=inv(debtor={"name": "Piet"})),
    item("invoice: an administration the caller does not work in is 403", "POST", FD + "/invoices", [
        st(403), js("says so", "pm.expect(pm.response.json().error).to.eql('You do not work in the administration this money belongs to.');")],
         body=inv(administrationId="{{adm}}-other")),
    item("invoice: an outsider is refused (403)", "POST", FD + "/invoices", [st(403)], body=inv(), who="outsider"),
    item("invoice: an anonymous call is 401", "POST", FD + "/invoices", [st(401)], body=inv(), who="anon"),
    item("invoice: issues an invoice on the host object", "POST", FD + "/invoices", [
        st(201),
        "pm.collectionVariables.set('inv', pm.response.json().invoice.id);",
        js("an id", "pm.expect(pm.response.json().invoice.id).to.be.a('string').that.is.not.empty;"),
    ], body=inv(objectType="assignment")),
    item("invoice: the stored invoice is issued, linked and carries the amount", "GET", OR + "/ARInvoice/{{inv}}", [
        st(200),
        js("issued with the amount", "var j = pm.response.json(); pm.expect(j.lifecycleState).to.eql('issued'); pm.expect(j.grossAmount).to.eql(121.5); pm.expect(j.currency).to.eql('EUR'); pm.expect(j.administrationId).to.eql(pm.collectionVariables.get('adm')); pm.expect(j.invoiceNumber).to.be.a('string').that.is.not.empty;"),
        js("linked to the host object", "var l = pm.response.json().linkedObjects; pm.expect(l.length).to.eql(1); pm.expect(l[0].register).to.eql('shillinq'); pm.expect(l[0].schema).to.eql('DBAOpdracht'); pm.expect(l[0].id).to.eql('obj-' + pm.collectionVariables.get('adm')); pm.expect(l[0].type).to.eql('assignment');"),
    ]),
    # ---- payment request
    item("payment request: an unknown invoice is 404", "POST", FD + "/invoices/" + NONE + "/payment-request", [
        st(404), js("says so", "pm.expect(pm.response.json().error).to.eql('No invoice with that id is readable.');")], body={}),
    item("payment request: an outsider cannot read the invoice (403 or 404)", "POST", FD + "/invoices/{{inv}}/payment-request", [
        js("refused", "pm.expect(pm.response.code).to.be.oneOf([403, 404]);")], body={}, who="outsider"),
    item("payment request: an anonymous call is 401", "POST", FD + "/invoices/{{inv}}/payment-request", [st(401)], body={}, who="anon"),
    item("payment request: asks for payment of the issued invoice", "POST", FD + "/invoices/{{inv}}/payment-request", [
        st(201),
        "pm.collectionVariables.set('req', pm.response.json().request.id);",
        js("the request carries the invoice, amount and objects", "var r = pm.response.json().request; pm.expect(r.subjectKind).to.eql('invoice'); pm.expect(r.invoiceReference).to.eql(pm.collectionVariables.get('inv')); pm.expect(r.amount).to.eql(121.5); pm.expect(r.state).to.eql('pending'); pm.expect(r.requestedBy).to.eql(pm.collectionVariables.get('admin_user')); pm.expect(r.linkedObjects[0].id).to.eql('obj-' + pm.collectionVariables.get('adm'));"),
        js("it names its gateway", "pm.expect(pm.response.json().request.paymentGateway).to.eql('mollie');"),
    ], body={}),
    item("payment request: the request is stored pending with its gateway", "GET", OR + "/PaymentRequest/{{req}}", [
        st(200),
        js("stored", "var j = pm.response.json(); pm.expect(j.state).to.eql('pending'); pm.expect(j.paymentGateway).to.eql('mollie'); pm.expect(j.invoiceReference).to.eql(pm.collectionVariables.get('inv')); pm.expect(j.description).to.contain('Invoice ');"),
    ]),
    item("payment request: a second request while one is open is 409", "POST", FD + "/invoices/{{inv}}/payment-request", [
        st(409), js("says so", "pm.expect(pm.response.json().error).to.eql('This invoice already has an open payment request.');")], body={}),
    # ---- credit
    item("credit: an unknown invoice is 404", "POST", FD + "/invoices/" + NONE + "/credit", [st(404)], body={}),
    item("credit: an anonymous call is 401", "POST", FD + "/invoices/{{inv}}/credit", [st(401)], body={}, who="anon"),
    item("credit: an outsider is refused (403 or 404)", "POST", FD + "/invoices/{{inv}}/credit", [
        js("refused", "pm.expect(pm.response.code).to.be.oneOf([403, 404]);")], body={}, who="outsider"),
    item("credit: credits the whole invoice", "POST", FD + "/invoices/{{inv}}/credit", [
        st(201),
        "pm.collectionVariables.set('crn', pm.response.json().creditNote.id);",
        js("an id", "pm.expect(pm.response.json().creditNote.id).to.be.a('string').that.is.not.empty;"),
    ], body={}),
    item("credit: the credit note is the negative of the invoice and refers back to it", "GET", OR + "/ARInvoice/{{crn}}", [
        st(200),
        "var j = pm.response.json();",
        js("a negative credit note, issued", "pm.expect(j.invoiceType).to.eql('credit-note'); pm.expect(j.lifecycleState).to.eql('issued'); pm.expect(j.grossAmount).to.eql(-121.5); pm.expect(j.administrationId).to.eql(pm.collectionVariables.get('adm')); pm.expect(j.invoiceNumber).to.match(/^CRN-/);"),
        js("refers to the invoice as an object (BG-3)", "pm.expect(j.precedingInvoiceReferences.length).to.eql(1); pm.expect(j.precedingInvoiceReferences[0]).to.be.an('object'); pm.expect(j.precedingInvoiceReferences[0].reference).to.be.a('string').that.is.not.empty;"),
        js("same host object", "pm.expect(j.linkedObjects[0].id).to.eql('obj-' + pm.collectionVariables.get('adm'));"),
    ]),
    item("credit: a credit note cannot be credited", "POST", FD + "/invoices/{{crn}}/credit", [
        st(409), js("says so", "pm.expect(pm.response.json().error).to.eql('Only an issued invoice can be credited.');")], body={}),
    item("payment request: a credit note cannot be paid", "POST", FD + "/invoices/{{crn}}/payment-request", [
        st(409), js("says so", "pm.expect(pm.response.json().error).to.eql('Only an issued invoice that is not paid can be paid.');")], body={}),
    # ---- quote
    item("quote: a missing host object is 400", "POST", FD + "/quotes", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('Name the register, the schema and the object to quote for.');")],
         body={"amount": 10, "administrationId": "{{adm}}"}),
    item("quote: an anonymous call is 401", "POST", FD + "/quotes", [st(401)], body=inv(amount=50), who="anon"),
    item("quote: an administration the caller does not work in is 403", "POST", FD + "/quotes", [st(403)], body=inv(amount=50, administrationId="{{adm}}-other")),
    item("quote: starts a quote on the host object", "POST", FD + "/quotes", [
        st(201), js("an id", "pm.expect(pm.response.json().quote.id).to.be.a('string').that.is.not.empty;")], body=inv(amount=50, description="Offer")),
    # ---- payout
    item("payout: a missing host object is 400", "POST", FD + "/payouts", [
        st(400), js("says so", "pm.expect(pm.response.json().error).to.eql('Name the register, the schema and the object the payout is for.');")],
         body={"amount": 10}),
    item("payout: an anonymous call is 401", "POST", FD + "/payouts", [st(401)], body=dict(HOST, amount=30), who="anon"),
    item("payout: an administration the caller does not work in is 403", "POST", FD + "/payouts", [st(403)],
         body=dict(HOST, amount=30, payeeName="Jan", iban="NL91ABNA0417164300", administrationId="{{adm}}-other")),
    item("payout: raises a payout to a payee", "POST", FD + "/payouts", [
        st(201),
        js("requested with an id", "var p = pm.response.json().payout; pm.expect(p.state).to.eql('requested'); pm.expect(p.payableId).to.be.a('string').that.is.not.empty;"),
    ], body=dict(HOST, amount=30, payeeName="Jan de Vries", iban="NL91ABNA0417164300", description="Refund", dueOn="2027-02-01", administrationId="{{adm}}")),
    item("cleanup: delete the outsider", "DELETE", OCS + "/users/{{outsider_user}}?format=json",
         ["pm.test('removed', function () { pm.response.to.have.status(200); });"]),
]
col = {"info": {"name": "shillinq-api-success-paths-49",
                "description": "Financial documents on any object: issue an invoice, ask for payment (request carries invoice, amount, objects and gateway), credit an invoice (negative note with BG-3 reference objects), start a quote, raise a payout; 400/401/403/404/409 per route.",
                "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": k, "value": v} for k, v in [("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
       + [{"key": k, "value": ""} for k in ["adm", "outsider_user", "member_password", "inv", "req", "crn"]],
       "item": items}
with open(sys.argv[1], "w") as fh:
    json.dump(col, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
