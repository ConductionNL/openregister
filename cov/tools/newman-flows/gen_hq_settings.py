#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-9: admin settings (run retention, run concurrency, intake threshold,
report similarity, speech voices) and the tenant audit retention. Each is changed, read back, refused
with its message when out of range, and put back; another user gets 403 and anonymous 401.
Usage: gen_hq_settings.py <out.json>   (cov-newman-4, 19 Dec 2026)
"""
import json, sys

API = "{{base_url}}/index.php/apps/hermiq/api"
OCS = "{{base_url}}/ocs/v2.php/cloud"
HDR = [{"key": "OCS-APIRequest", "value": "true"}, {"key": "Accept", "value": "application/json"},
       {"key": "Content-Type", "value": "application/json"}]
NONE = "00000000-0000-4000-8000-000000000000"


def auth(who):
    if who == "admin":
        return {"type": "basic", "basic": [{"key": "username", "value": "{{admin_user}}"}, {"key": "password", "value": "{{admin_password}}"}]}
    if who == "anon":
        return {"type": "noauth"}
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqs_user}}"}, {"key": "password", "value": "{{hqs_password}}"}]}


def item(name, method, url, tests, body=None, who="admin", pre=None):
    ev = []
    if pre:
        ev.append({"listen": "prerequest", "script": {"type": "text/javascript", "exec": pre}})
    ev.append({"listen": "test", "script": {"type": "text/javascript", "exec": tests}})
    req = {"method": method, "header": HDR, "url": url, "auth": auth(who)}
    if body is not None:
        req["body"] = {"mode": "raw", "raw": body if isinstance(body, str) else json.dumps(body)}
    return {"name": name, "protocolProfileBehavior": {"disableCookies": True}, "event": ev, "request": req}


def T(code, *extra):
    return ["pm.test('status %s', () => pm.response.to.have.status(%s));" % (code, code)] + list(extra)


def J(*lines):
    return ["const b = pm.response.json();"] + list(lines)


def chk(label, expr):
    return "pm.test(%s, () => { %s });" % (json.dumps(label), expr)





S = API + "/settings"
TO = API + "/tenant-ops/retention"
ADMIN_ONLY = chk("refused as not admin", "pm.expect(b.message).to.include('must be an admin');")


def put422(name, url, body, msg):
    return item(name, "PUT", url, T(422, *J(chk("message", "pm.expect(b.error).to.include(%s);" % json.dumps(msg)))), body)


items = []
items.append({"name": "00 setup", "item": [item("create the second user", "POST", OCS + "/users?format=json",
    ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
    {"userid": "{{hqs_user}}", "password": "{{hqs_password}}"},
    pre=["pm.collectionVariables.set('hqs_user', 'newman-hq-set2');", "pm.collectionVariables.set('hqs_password', 'Newman-Hq-Set2-2026x');"])]})
C = []
C.append(item("GET run-retention shows the limits", "GET", S + "/run-retention", T(200, *J(chk("limits", "pm.expect(b.minimumDays).to.eql(1); pm.expect(b.maximumDays).to.eql(3650); pm.expect(b.defaultDays).to.be.within(1, 3650); pm.expect(b.lastCleanup).to.have.keys('ran', 'at', 'removed');")))))
C.append(item("PUT run-retention stores the days", "PUT", S + "/run-retention", T(200, *J(chk("stored", "pm.expect(b.defaultDays).to.eql(30);"))), {"defaultDays": 30}))
C.append(item("GET run-retention reads it back", "GET", S + "/run-retention", T(200, *J(chk("read back", "pm.expect(b.defaultDays).to.eql(30);")))))
C.append(put422("PUT run-retention of 0 days is 422", S + "/run-retention", {"defaultDays": 0}, "between 1 and 3650 days, and 0 is outside"))
C.append(put422("PUT run-retention above the maximum is 422", S + "/run-retention", {"defaultDays": 3651}, "3651 is outside"))
C.append(put422("PUT run-retention of text is 422", S + "/run-retention", {"defaultDays": "x"}, "is a number of days"))
C.append(item("the refused retentions left 30 days", "GET", S + "/run-retention", T(200, *J(chk("unchanged", "pm.expect(b.defaultDays).to.eql(30);")))))
C.append(item("PUT run-concurrency stores both limits", "PUT", S + "/run-concurrency", T(200, *J(chk("stored", "pm.expect(b.maxParallel).to.eql(8); pm.expect(b.maxParallelPerOrganisation).to.eql(3); pm.expect(b.maximum).to.eql(64);"))), {"maxParallel": 8, "maxParallelPerOrganisation": 3}))
C.append(item("GET run-concurrency reads them back", "GET", S + "/run-concurrency", T(200, *J(chk("read back", "pm.expect(b.maxParallel).to.eql(8); pm.expect(b.maxParallelPerOrganisation).to.eql(3);")))))
C.append(put422("PUT run-concurrency of 0 is 422", S + "/run-concurrency", {"maxParallel": 0}, "whole number from 1 to 64"))
C.append(put422("PUT run-concurrency above 64 is 422", S + "/run-concurrency", {"maxParallel": 65}, "whole number from 1 to 64"))
C.append(put422("PUT run-concurrency with a per-organisation limit above the instance limit is 422", S + "/run-concurrency", {"maxParallel": 2, "maxParallelPerOrganisation": 5}, "cannot be above the limit for the instance"))
C.append(item("the refused limits left 8 and 3", "GET", S + "/run-concurrency", T(200, *J(chk("unchanged", "pm.expect(b.maxParallel).to.eql(8); pm.expect(b.maxParallelPerOrganisation).to.eql(3);")))))
C.append(item("PUT intake stores the abstention threshold", "PUT", S + "/intake", T(200, *J(chk("stored", "pm.expect(b.abstentionThreshold).to.eql(0.5); pm.expect(b.default).to.eql(0.8);"))), {"abstentionThreshold": 0.5}))
C.append(item("GET intake reads it back", "GET", S + "/intake", T(200, *J(chk("read back", "pm.expect(b.abstentionThreshold).to.eql(0.5);")))))
C.append(put422("PUT intake above 1 is 422", S + "/intake", {"abstentionThreshold": 2}, "between 0 and 1, and 2 is outside"))
C.append(put422("PUT intake of text is 422", S + "/intake", {"abstentionThreshold": "a"}, "number between 0 and 1"))
C.append(item("PUT report-similarity stores both thresholds", "PUT", S + "/report-similarity", T(200, *J(chk("stored", "pm.expect(b.upper).to.eql(0.9); pm.expect(b.lower).to.eql(0.4); pm.expect(b.defaultWindowMinutes).to.eql(1440);"))), {"upper": 0.9, "lower": 0.4}))
C.append(item("GET report-similarity reads them back", "GET", S + "/report-similarity", T(200, *J(chk("read back", "pm.expect(b.upper).to.eql(0.9); pm.expect(b.lower).to.eql(0.4);")))))
C.append(put422("PUT report-similarity with the lower threshold above the upper is 422", S + "/report-similarity", {"upper": 0.3, "lower": 0.4}, "lower threshold has to sit below the upper one"))
C.append(put422("PUT report-similarity with an upper threshold above 1 is 422", S + "/report-similarity", {"upper": 5}, "between 0 and 1, and 5 is outside"))
C.append(item("PUT speech-voices stores a voice per language", "PUT", S + "/speech-voices", T(200, *J(chk("stored", "pm.expect(b.voices).to.eql({nl: 'v1'});"))), {"voices": {"nl": "v1"}}))
C.append(item("GET speech-voices reads it back", "GET", S + "/speech-voices", T(200, *J(chk("read back", "pm.expect(b.voices.nl).to.eql('v1');")))))
C.append(put422("PUT speech-voices of text is 422", S + "/speech-voices", {"voices": "x"}, "object of a voice per language"))
C.append(item("PUT tenant-ops/retention stores the months", "PUT", TO, T(200, *J(chk("stored", "pm.expect(b.retentionMonths).to.eql(12);"))), {"retentionMonths": 12}))
C.append(item("GET tenant-ops/retention reads it back", "GET", TO, T(200, *J(chk("read back", "pm.expect(b.retentionMonths).to.eql(12);")))))
C.append(put422("PUT tenant-ops/retention below the legal minimum is 422", TO, {"retentionMonths": 5}, "must be at least 6"))
C.append(put422("PUT tenant-ops/retention of text is 422", TO, {"retentionMonths": "x"}, "must be at least 6"))
items.append({"name": "01 settings change, read back and refuse", "item": C})
R = []
for label, url in [("run-retention", S + "/run-retention"), ("run-concurrency", S + "/run-concurrency"), ("intake", S + "/intake"), ("report-similarity", S + "/report-similarity"), ("speech-voices", S + "/speech-voices")]:
    R.append(item("another user cannot read " + label, "GET", url, T(403, *J(ADMIN_ONLY)), who="user"))
    R.append(item("another user cannot change " + label, "PUT", url, T(403, *J(ADMIN_ONLY)), {"defaultDays": 40, "maxParallel": 3, "abstentionThreshold": 0.7, "upper": 0.8, "voices": {}}, who="user"))
    R.append(item("anonymous cannot read " + label, "GET", url, T(401), who="anon"))
R.append(item("another user may read the audit retention", "GET", TO, T(200, *J(chk("months", "pm.expect(b.retentionMonths).to.eql(12);"))), who="user"))
R.append(item("another user cannot change the audit retention", "PUT", TO, T(403, *J(chk("needs admin", "pm.expect(b.error).to.include('requires admin rights');"))), {"retentionMonths": 7}, who="user"))
R.append(item("anonymous cannot read the audit retention", "GET", TO, T(401), who="anon"))
R.append(item("the audit retention is still 12", "GET", TO, T(200, *J(chk("unchanged", "pm.expect(b.retentionMonths).to.eql(12);")))))
items.append({"name": "02 refusals", "item": R})
D = [
    item("put run-retention back", "PUT", S + "/run-retention", T(200, *J(chk("restored", "pm.expect(b.defaultDays).to.eql(90);"))), {"defaultDays": 90}),
    item("put run-concurrency back", "PUT", S + "/run-concurrency", T(200, *J(chk("restored", "pm.expect(b.maxParallel).to.eql(4); pm.expect(b.maxParallelPerOrganisation).to.eql(2);"))), {"maxParallel": 4, "maxParallelPerOrganisation": 2}),
    item("put intake back", "PUT", S + "/intake", T(200, *J(chk("restored", "pm.expect(b.abstentionThreshold).to.eql(0.8);"))), {"abstentionThreshold": 0.8}),
    item("put report-similarity back", "PUT", S + "/report-similarity", T(200, *J(chk("restored", "pm.expect(b.upper).to.eql(0.85); pm.expect(b.lower).to.eql(0.55);"))), {"upper": 0.85, "lower": 0.55}),
    item("put speech-voices back", "PUT", S + "/speech-voices", T(200, *J(chk("restored", "pm.expect(b.voices).to.eql({});"))), {"voices": {}}),
    item("put the audit retention back", "PUT", TO, T(200, *J(chk("restored", "pm.expect(b.retentionMonths).to.eql(6);"))), {"retentionMonths": 6}),
    item("delete the second user", "DELETE", OCS + "/users/{{hqs_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"]),
]
items.append({"name": "99 teardown", "item": D})
col = {"info": {"name": "hermiq-api-success-paths-9", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
