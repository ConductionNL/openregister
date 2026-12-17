#!/usr/bin/env python3
"""Generate shillinq-api-success-paths-45: the public booking widget API
(GET /api/widget/services, GET /api/widget/slots, POST /api/widget/appointments,
OPTIONS preflight) called the way an embed calls it: anonymous, with a bearer key.

Usage: gen_sq_widget_public.py <out.json>
"""
import json
import sys

OR = "{{base_url}}/index.php/apps/openregister/api/objects/shillinq"
APP = "{{base_url}}/index.php/apps/shillinq"
W = APP + "/api/widget"
Q = "businessId={{biz}}"
HDR = [
    {"key": "OCS-APIRequest", "value": "true"},
    {"key": "Accept", "value": "application/json"},
    {"key": "Content-Type", "value": "application/json"},
]


def admin_auth():
    return {"type": "basic", "basic": [
        {"key": "username", "value": "{{admin_user}}"},
        {"key": "password", "value": "{{admin_password}}"}]}


def bearer(var="key"):
    return {"key": "Authorization", "value": "Bearer {{%s}}" % var}


def item(name, method, url, tests, body=None, pre=None, admin=False, headers=None, extra=None):
    hdr = list(HDR) + (headers or [])
    req = {"method": method, "header": hdr, "url": url}
    if admin:
        req["auth"] = admin_auth()
    else:
        req["auth"] = {"type": "noauth"}
    if body is not None:
        req["body"] = {"mode": "raw", "raw": json.dumps(body) if not isinstance(body, str) else body}
    events = []
    if pre:
        events.append({"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre}})
    events.append({"listen": "test", "script": {"type": "text/javascript", "exec": tests}})
    return {"name": name, "protocolProfileBehavior": {"disableCookies": True},
            "request": req, "event": events}


def status(code, label=None):
    return "pm.test('%s', function () { pm.response.to.have.status(%d); });" % (label or "answers %d" % code, code)


def js(label, body):
    return "pm.test(%s, function () { %s });" % (json.dumps(label), body)


def appt(extra=None, **over):
    b = {"serviceId": "{{svc_pub}}", "resourceId": "{{res}}",
         "startTime": "2027-09-07T09:00:00Z", "endTime": "2027-09-07T09:30:00Z",
         "customerName": "Jan Jansen", "email": "jan@example.com"}
    b.update(over)
    for k in [k for k, v in b.items() if v is None]:
        del b[k]
    return b


def seed_service(var, sid, name, price, visible, public):
    body = {"serviceId": "{{%s}}" % var, "code": "wsp-%s" % sid, "serviceCategory": "cat", "name": name,
            "description": "d", "duration": 30, "basePrice": price, "priceVisible": visible,
            "isPublic": public, "status": "active", "administrationId": "{{adm}}" if sid != "oth" else "{{adm_other}}"}
    return item("seed: service %s" % name, "POST", OR + "/Service",
                ["pm.test('seeded', function () { pm.expect(pm.response.code).to.be.oneOf([200,201]); });"],
                body=body, admin=True)


items = []
items.append(item("seed: business key", "POST", APP + "/api/widget/admin/keys/create", [
    status(200),
    "var j = pm.response.json(); pm.collectionVariables.set('key', j.apiKey);",
    js("a live key was minted", "pm.expect(j.apiKey).to.match(/^bk_live_/);"),
], body='{"businessId":"x","administrationId":"x"}', admin=True, pre=[
    "var s = Date.now().toString(36);",
    "pm.collectionVariables.set('biz','wsp'+s);",
    "pm.collectionVariables.set('adm','wspadm'+s);",
    "pm.collectionVariables.set('adm_other','wspoth'+s);",
    "pm.collectionVariables.set('svc_pub','wsp-pub-'+s);",
    "pm.collectionVariables.set('svc_hid','wsp-hid-'+s);",
    "pm.collectionVariables.set('svc_priv','wsp-priv-'+s);",
    "pm.collectionVariables.set('svc_oth','wsp-oth-'+s);",
    "pm.collectionVariables.set('res','wsp-res-'+s);",
    "pm.request.body.raw = JSON.stringify({businessId: pm.collectionVariables.get('biz'), administrationId: pm.collectionVariables.get('adm')});",
]))
items.append(seed_service("svc_pub", "pub", "Public cut", 2500, True, True))
items.append(seed_service("svc_hid", "hid", "Hidden price", 700, False, True))
items.append(seed_service("svc_priv", "priv", "Private treatment", 900, True, False))
items.append(seed_service("svc_oth", "oth", "Other administration", 100, True, True))
items.append(item("seed: resource", "POST", OR + "/Resource",
                  ["pm.test('seeded', function () { pm.expect(pm.response.code).to.be.oneOf([200,201]); });"],
                  body={"resourceId": "{{res}}", "name": "Chair 1", "administrationId": "{{adm}}", "status": "active"},
                  admin=True))

# --- services -------------------------------------------------------------
items.append(item("services: lists only the public services of the key's administration", "GET",
                  W + "/services?" + Q, [
    status(200),
    "var j = pm.response.json(); var ids = j.services.map(function (s) { return s.serviceId; }).sort();",
    js("exactly the two public services of this administration",
       "pm.expect(ids).to.eql([pm.collectionVariables.get('svc_hid'), pm.collectionVariables.get('svc_pub')].sort());"),
    js("a private service and another administration's service are withheld",
       "pm.expect(ids).to.not.include(pm.collectionVariables.get('svc_priv')); pm.expect(ids).to.not.include(pm.collectionVariables.get('svc_oth'));"),
    js("the visible price is published",
       "var p = j.services.filter(function (s) { return s.serviceId === pm.collectionVariables.get('svc_pub'); })[0]; pm.expect(p.price).to.eql(2500); pm.expect(p.name).to.eql('Public cut'); pm.expect(p.duration).to.eql(30); pm.expect(p.currency).to.eql('EUR');"),
    js("a hidden price is not published",
       "var h = j.services.filter(function (s) { return s.serviceId === pm.collectionVariables.get('svc_hid'); })[0]; pm.expect(h).to.not.have.property('price');"),
    js("no internal field leaks",
       "j.services.forEach(function (s) { pm.expect(s).to.not.have.any.keys('administrationId', 'status', 'basePrice', 'isPublic', 'id', '@self'); });"),
], headers=[bearer()]))
items.append(item("services: no key is 401", "GET", W + "/services?" + Q, [
    status(401),
    js("says unauthorised", "pm.expect(pm.response.json().error).to.eql('unauthorised');"),
]))
items.append(item("services: a wrong key is 401", "GET", W + "/services?" + Q, [
    status(401),
    js("says unauthorised", "pm.expect(pm.response.json().error).to.eql('unauthorised');"),
], headers=[{"key": "Authorization", "value": "Bearer bk_live_not-the-key"}]))
items.append(item("services: no businessId is 401", "GET", W + "/services", [
    status(401),
], headers=[bearer()]))
items.append(item("services: another business id with this key is 401", "GET", W + "/services?businessId=nobody-{{biz}}", [
    status(401),
], headers=[bearer()]))

# --- slots ----------------------------------------------------------------
SLOTQ = "&serviceId={{svc_pub}}&resourceId={{res}}&date=2027-09-07"
items.append(item("slots: a free day lists the day's slots with an ETag", "GET", W + "/slots?" + Q + SLOTQ, [
    status(200),
    "var j = pm.response.json(); pm.collectionVariables.set('etag', pm.response.headers.get('ETag'));",
    js("the date is echoed and the answer is fresh", "pm.expect(j.date).to.eql('2027-09-07'); pm.expect(j.cached).to.eql(false);"),
    js("slots are UTC windows as long as the service", "pm.expect(j.slots.length).to.be.above(0); var f = j.slots[0]; pm.expect(f.startTime).to.eql('2027-09-07T09:00:00Z'); pm.expect(f.endTime).to.eql('2027-09-07T09:30:00Z');"),
    js("every slot ends 30 minutes after it starts", "j.slots.forEach(function (s) { pm.expect(Date.parse(s.endTime) - Date.parse(s.startTime)).to.eql(30 * 60000); });"),
    js("an ETag and a Cache-Control are sent", "pm.expect(pm.response.headers.get('ETag')).to.be.a('string').that.is.not.empty; pm.expect(pm.response.headers.get('Cache-Control')).to.contain('max-age');"),
], headers=[bearer()]))
items.append(item("slots: the same query again is served from cache with the same ETag", "GET", W + "/slots?" + Q + SLOTQ, [
    status(200),
    js("cached and the same ETag", "var j = pm.response.json(); pm.expect(j.cached).to.eql(true); pm.expect(pm.response.headers.get('ETag')).to.eql(pm.collectionVariables.get('etag'));"),
], headers=[bearer()]))
items.append(item("slots: a current If-None-Match is 304", "GET", W + "/slots?" + Q + SLOTQ, [
    status(304),
    js("the ETag is repeated", "pm.expect(pm.response.headers.get('ETag')).to.eql(pm.collectionVariables.get('etag'));"),
], headers=[bearer(), {"key": "If-None-Match", "value": "{{etag}}"}]))
items.append(item("slots: a stale If-None-Match gets the full list", "GET", W + "/slots?" + Q + SLOTQ, [
    status(200),
    js("slots are returned", "pm.expect(pm.response.json().slots).to.be.an('array').that.is.not.empty;"),
], headers=[bearer(), {"key": "If-None-Match", "value": "\"stale\""}]))
items.append(item("slots: missing resourceId and date is 400", "GET", W + "/slots?" + Q + "&serviceId={{svc_pub}}", [
    status(400),
    js("says what is required", "pm.expect(pm.response.json().message).to.eql('serviceId, resourceId and date are required.');"),
], headers=[bearer()]))
items.append(item("slots: a date that is not ISO is 400", "GET", W + "/slots?" + Q + "&serviceId={{svc_pub}}&resourceId={{res}}&date=07-09-2027", [
    status(400),
    js("says the format", "pm.expect(pm.response.json().message).to.eql('date must be ISO YYYY-MM-DD.');"),
], headers=[bearer()]))
items.append(item("slots: a private service is 404, not 403", "GET", W + "/slots?" + Q + "&serviceId={{svc_priv}}&resourceId={{res}}&date=2027-09-07", [
    status(404),
    js("names no reason that would confirm the service exists", "pm.expect(pm.response.json()).to.eql({error: 'service_not_found'});"),
], headers=[bearer()]))
items.append(item("slots: a service of another administration is 404", "GET", W + "/slots?" + Q + "&serviceId={{svc_oth}}&resourceId={{res}}&date=2027-09-07", [
    status(404),
], headers=[bearer()]))
items.append(item("slots: an unknown service is 404", "GET", W + "/slots?" + Q + "&serviceId=no-such-service&resourceId={{res}}&date=2027-09-07", [
    status(404),
], headers=[bearer()]))
items.append(item("slots: no key is 401", "GET", W + "/slots?" + Q + SLOTQ, [
    status(401),
]))

# --- appointments ---------------------------------------------------------
APPQ = W + "/appointments?" + Q
items.append(item("appointments: a free slot is booked and answers 201 without echoing the customer", "POST", APPQ, [
    status(201),
    "var j = pm.response.json(); pm.collectionVariables.set('appt', j.appointmentId);",
    js("an id, a pending status and a message", "pm.expect(j.appointmentId).to.match(/^wsw-/); pm.expect(j.status).to.eql('pending_confirmation'); pm.expect(j.confirmationMessage).to.be.a('string').that.is.not.empty;"),
    js("no customer data is echoed", "var raw = pm.response.text(); pm.expect(raw).to.not.contain('Jan Jansen'); pm.expect(raw).to.not.contain('jan@example.com');"),
], body=appt(), headers=[bearer()]))
items.append(item("appointments: the booking is stored with the customer and the key's administration", "GET",
                  OR + "/Appointment?appointmentId={{appt}}", [
    status(200),
    "var j = pm.response.json(); var r = (j.results || j)[0];",
    js("one appointment", "pm.expect((j.results || j).length).to.eql(1);"),
    js("it belongs to the key's administration and carries the slot", "pm.expect(r.administrationId).to.eql(pm.collectionVariables.get('adm')); pm.expect(r.serviceId).to.eql(pm.collectionVariables.get('svc_pub')); pm.expect(r.resourceId).to.eql(pm.collectionVariables.get('res')); pm.expect(Date.parse(r.startTime)).to.eql(Date.parse('2027-09-07T09:00:00Z')); pm.expect(Date.parse(r.endTime)).to.eql(Date.parse('2027-09-07T09:30:00Z'));"),
    js("the customer's name and email are kept", "pm.expect(r.customerName).to.eql('Jan Jansen'); pm.expect(r.customerEmail).to.eql('jan@example.com');"),
], admin=True))
items.append(item("appointments: the booked slot is gone from the slot list (cache invalidated)", "GET", W + "/slots?" + Q + SLOTQ, [
    status(200),
    "var j = pm.response.json(); var starts = j.slots.map(function (s) { return s.startTime; });",
    js("09:00 and the overlapping 09:15 are taken", "pm.expect(starts).to.not.include('2027-09-07T09:00:00Z'); pm.expect(starts).to.not.include('2027-09-07T09:15:00Z');"),
    js("09:30 is the next free slot", "pm.expect(starts[0]).to.eql('2027-09-07T09:30:00Z');"),
], headers=[bearer()]))
items.append(item("appointments: the same slot again is 409", "POST", APPQ, [
    status(409),
    js("tells the visitor to pick another time", "var j = pm.response.json(); pm.expect(j.error).to.eql('slot-unavailable'); pm.expect(j.message).to.contain('select another time');"),
], body=appt(customerName="Piet Pietersen", email="piet@example.com"), headers=[bearer()]))
items.append(item("appointments: an overlapping slot is 409", "POST", APPQ, [
    status(409),
], body=appt(startTime="2027-09-07T09:15:00Z", endTime="2027-09-07T09:45:00Z"), headers=[bearer()]))
items.append(item("appointments: the next free slot is booked", "POST", APPQ, [
    status(201),
], body=appt(startTime="2027-09-07T09:30:00Z", endTime="2027-09-07T10:00:00Z", customerName="Piet Pietersen", email="piet@example.com"), headers=[bearer()]))
for label, over, msg in [
    ("a name with digits", {"customerName": "J4n"}, "customerName contains invalid characters."),
    ("an empty name", {"customerName": ""}, "customerName must be 1-255 characters."),
    ("an invalid email", {"email": "not-an-email"}, "Please enter a valid email address."),
    ("a missing email", {"email": None}, "Please enter a valid email address."),
    ("a start time that is not ISO UTC", {"startTime": "2027-09-07 11:00"}, "startTime and endTime must be ISO 8601 UTC (YYYY-MM-DDTHH:MM:SSZ)."),
    ("a missing resourceId", {"resourceId": None}, "serviceId, resourceId, startTime and endTime are required."),
]:
    items.append(item("appointments: %s is 400" % label, "POST", APPQ, [
        status(400),
        js("says why", "pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(msg)),
    ], body=appt(**dict({"startTime": "2027-09-07T11:00:00Z", "endTime": "2027-09-07T11:30:00Z"}, **over)), headers=[bearer()]))
items.append(item("appointments: a private service is 404", "POST", APPQ, [
    status(404),
    js("explains it is not bookable online", "pm.expect(pm.response.json().error).to.eql('service-not-found');"),
], body=appt(serviceId="{{svc_priv}}", startTime="2027-09-07T11:00:00Z", endTime="2027-09-07T11:30:00Z"), headers=[bearer()]))
items.append(item("appointments: a service of another administration is 404", "POST", APPQ, [
    status(404),
], body=appt(serviceId="{{svc_oth}}", startTime="2027-09-07T11:00:00Z", endTime="2027-09-07T11:30:00Z"), headers=[bearer()]))
items.append(item("appointments: no key is 401 and books nothing", "POST", APPQ, [
    status(401),
], body=appt(startTime="2027-09-07T12:00:00Z", endTime="2027-09-07T12:30:00Z")))
items.append(item("appointments: a refused booking left no appointment behind", "GET",
                  OR + "/Appointment?administrationId={{adm}}&_limit=50", [
    status(200),
    "var j = pm.response.json(); var rows = (j.results || j);",
    js("exactly the two accepted bookings exist", "pm.expect(rows.length).to.eql(2); var starts = rows.map(function (r) { return Date.parse(r.startTime); }).sort(); pm.expect(starts).to.eql([Date.parse('2027-09-07T09:00:00Z'), Date.parse('2027-09-07T09:30:00Z')]);"),
], admin=True))

# --- CORS preflight ---------------------------------------------------------
items.append(item("preflight: an origin nobody allowed is 403", "OPTIONS", W + "/services?" + Q, [
    status(403),
], headers=[{"key": "Origin", "value": "https://shop.example"}]))
items.append(item("preflight: allow an origin for the key", "POST", APP + "/api/widget/admin/keys/origins", [
    status(200),
    js("stored", "pm.expect(pm.response.json().allowedOrigins).to.eql(['https://shop.example']);"),
], body='{"businessId":"x","allowedOrigins":["https://shop.example"]}', admin=True, pre=[
    "pm.request.body.raw = JSON.stringify({businessId: pm.collectionVariables.get('biz'), allowedOrigins: ['https://shop.example']});",
]))
for ep in ("services", "slots", "appointments"):
    items.append(item("preflight: the allowed origin gets 204 and the CORS headers on /%s" % ep, "OPTIONS",
                      W + "/%s?" % ep + Q, [
        status(204),
        js("origin, methods, headers and max-age", "var h = pm.response.headers; pm.expect(h.get('Access-Control-Allow-Origin')).to.eql('https://shop.example'); pm.expect(h.get('Access-Control-Allow-Methods')).to.eql('GET, POST, OPTIONS'); pm.expect(h.get('Access-Control-Allow-Headers')).to.eql('Authorization, Content-Type'); pm.expect(h.get('Access-Control-Max-Age')).to.eql('600'); pm.expect(h.get('Vary')).to.contain('Origin');"),
    ], headers=[{"key": "Origin", "value": "https://shop.example"}]))
items.append(item("preflight: a different origin is still 403", "OPTIONS", W + "/services?" + Q, [
    status(403),
], headers=[{"key": "Origin", "value": "https://evil.example"}]))
items.append(item("cors: a real call from the allowed origin carries the allow-origin header", "GET", W + "/services?" + Q, [
    status(200),
    js("allow-origin echoes the origin", "pm.expect(pm.response.headers.get('Access-Control-Allow-Origin')).to.eql('https://shop.example');"),
], headers=[bearer(), {"key": "Origin", "value": "https://shop.example"}]))
items.append(item("cors: a call from another origin carries no allow-origin header", "GET", W + "/services?" + Q, [
    status(200),
    js("no allow-origin", "pm.expect(pm.response.headers.has('Access-Control-Allow-Origin')).to.eql(false);"),
], headers=[bearer(), {"key": "Origin", "value": "https://evil.example"}]))

# --- key lifecycle: rotate, revoke ----------------------------------------
items.append(item("rotate: mint a new key", "POST", APP + "/api/widget/admin/keys/rotate", [
    status(200),
    "var j = pm.response.json(); pm.collectionVariables.set('key_old', pm.collectionVariables.get('key')); pm.collectionVariables.set('key', j.apiKey);",
], body='{"businessId":"x"}', admin=True, pre=[
    "pm.request.body.raw = JSON.stringify({businessId: pm.collectionVariables.get('biz')});"]))
items.append(item("rotate: the new key works", "GET", W + "/services?" + Q, [
    status(200),
], headers=[bearer()]))
items.append(item("rotate: the old key is still honoured during the grace period", "GET", W + "/services?" + Q, [
    status(200),
], headers=[bearer("key_old")]))
items.append(item("revoke: end the key", "POST", APP + "/api/widget/admin/keys/revoke", [
    status(200),
], body='{"businessId":"x"}', admin=True, pre=[
    "pm.request.body.raw = JSON.stringify({businessId: pm.collectionVariables.get('biz')});"]))
items.append(item("revoke: the revoked key is refused on services", "GET", W + "/services?" + Q, [
    status(401),
], headers=[bearer()]))
items.append(item("revoke: the key kept through the grace period is refused too", "GET", W + "/services?" + Q, [
    status(401),
], headers=[bearer("key_old")]))
items.append(item("revoke: the revoked key cannot book either", "POST", APPQ, [
    status(401),
], body=appt(startTime="2027-09-07T13:00:00Z", endTime="2027-09-07T13:30:00Z"), headers=[bearer()]))

collection = {
    "info": {
        "name": "shillinq-api-success-paths-45",
        "description": "Public booking widget API (GET /api/widget/services, GET /api/widget/slots, POST /api/widget/appointments and the CORS preflight) called anonymously with a bearer key: only public services of the key's administration are listed, price visibility, slot list with ETag/304 and cache, booking stored with the customer, double booking and overlap 409, validation 400s, private and foreign services 404, per-key CORS origins, rotate (old key honoured during grace) and revoke (both refused).",
        "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json",
    },
    "variable": [{"key": k, "value": v} for k, v in [
        ("base_url", "http://localhost:8080"), ("admin_user", "admin"), ("admin_password", "admin")]]
    + [{"key": k, "value": ""} for k in [
        "biz", "adm", "adm_other", "svc_pub", "svc_hid", "svc_priv", "svc_oth", "res", "key", "key_old", "etag", "appt"]],
    "item": items,
}
with open(sys.argv[1], "w") as fh:
    json.dump(collection, fh, indent=2)
    fh.write("\n")
print("wrote", sys.argv[1], len(items), "requests")
