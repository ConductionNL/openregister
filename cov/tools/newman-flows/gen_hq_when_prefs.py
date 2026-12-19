#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-14: the schedule phrase parser (POST /api/schedules/parse-when: recurring
phrases in English and Dutch, an interval, a one-off date, unreadable text and the length limit) and the per-user
preference store (PUT/GET /api/preferences/{key}, per user, cleared by an empty value).
Usage: gen_hq_when_prefs.py <out.json>   (cov-newman-4, 19 Dec 2026)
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
    return {"type": "basic", "basic": [{"key": "username", "value": "{{hqw_user}}"}, {"key": "password", "value": "{{hqw_password}}"}]}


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










W = API + "/schedules/parse-when"
PR = API + "/preferences/newman_pref_a"
UNREADABLE = "I could not read that. Try for example: every weekday at 8:00."


def when(name, text, tests, locale=None):
    body = {"text": text}
    if locale:
        body["locale"] = locale
    return item(name, "POST", W, T(200, *J(*tests)), body)


items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-w2');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-W2-2026x');"])]})
P = []
P.append(when("every weekday at 8:00 is a cron on weekdays", "every weekday at 8:00", [
    chk("cron", "pm.expect(b.kind).to.eql('cron'); pm.expect(b.cronExpr).to.eql('0 8 * * 1-5'); pm.expect(b.source).to.eql('rules');"),
    chk("read back", "pm.expect(b.readback).to.eql('Every weekday at 08:00, UTC');"),
    chk("three upcoming runs on weekdays at 08:00", "pm.expect(b.nextRuns.length).to.eql(3); b.nextRuns.forEach(r => { const d = new Date(r); pm.expect(d.getUTCHours()).to.eql(8); pm.expect(d.getUTCDay()).to.be.within(1, 5); });")]))
P.append(when("every day at 9:00 is a daily cron", "every day at 9:00", [
    chk("cron", "pm.expect(b.cronExpr).to.eql('0 9 * * *'); pm.expect(b.readback).to.eql('Every day at 09:00, UTC');")]))
P.append(when("every monday at 14:30 is a weekly cron", "every monday at 14:30", [
    chk("cron", "pm.expect(b.cronExpr).to.eql('30 14 * * 1'); pm.expect(b.readback).to.eql('Every Monday at 14:30, UTC');"),
    chk("runs on Mondays", "b.nextRuns.forEach(r => pm.expect(new Date(r).getUTCDay()).to.eql(1));")]))
P.append(when("a Dutch phrase gets a Dutch read back", "elke werkdag om 8:00", [
    chk("cron and Dutch text", "pm.expect(b.cronExpr).to.eql('0 8 * * 1-5'); pm.expect(b.readback).to.eql('Elke werkdag om 08:00, UTC');")], locale="nl"))
P.append(when("every 15 minutes is an interval", "every 15 minutes", [
    chk("interval", "pm.expect(b.kind).to.eql('interval'); pm.expect(b.intervalMinutes).to.eql(15); pm.expect(b.readback).to.eql('Every 15 minutes, UTC'); pm.expect(new Date(b.nextRuns[1]).getTime() - new Date(b.nextRuns[0]).getTime()).to.eql(15 * 60 * 1000);")]))
P.append(when("tomorrow at 10:00 is a single run in the future", "tomorrow at 10:00", [
    chk("once", "pm.expect(b.kind).to.eql('once'); pm.expect(new Date(b.runAt).getTime()).to.be.above(Date.now()); pm.expect(b.runAt).to.include('T10:00:00'); pm.expect(b.nextRuns).to.eql([b.runAt]);")]))
P.append(when("a dated phrase is a single run on that date", "on 2027-03-01 at 09:30", [
    chk("once on the date", "pm.expect(b.kind).to.eql('once'); pm.expect(b.runAt).to.eql('2027-03-01T09:30:00+00:00'); pm.expect(b.readback).to.eql('Once on 2027-03-01 at 09:30, UTC');")]))
for label, text in [("words that are no schedule", "nonsense words"), ("an hour that does not exist", "every weekday at 25:00"), ("an empty text", ""), ("text over the 200 character limit", "a" * 201)]:
    P.append(item("%s is 422" % label, "POST", W, T(422, *J(chk("hint", "pm.expect(b.message).to.eql(%s);" % json.dumps(UNREADABLE)))), {"text": text}))
P.append(item("anonymous cannot parse", "POST", W, T(401), {"text": "every day at 9:00"}, who="anon"))
items.append({"name": "01 schedule phrases", "item": P})
F = []
F.append(item("GET a preference never set is null", "GET", PR, T(200, *J(chk("null", "pm.expect(b.value).to.eql(null);")))))
F.append(item("PUT stores a preference", "PUT", PR, T(200, *J(chk("stored", "pm.expect(b.value).to.eql('dark');"))), {"value": "dark"}))
F.append(item("GET reads it back", "GET", PR, T(200, *J(chk("read back", "pm.expect(b.value).to.eql('dark');")))))
F.append(item("PUT replaces it", "PUT", PR, T(200, *J(chk("replaced", "pm.expect(b.value).to.eql('light');"))), {"value": "light"}))
F.append(item("another user does not see the preference", "GET", PR, T(200, *J(chk("own store", "pm.expect(b.value).to.eql(null);"))), who="user"))
F.append(item("another user stores their own value", "PUT", PR, T(200, *J(chk("stored", "pm.expect(b.value).to.eql('other');"))), {"value": "other"}, who="user"))
F.append(item("the first user still has theirs", "GET", PR, T(200, *J(chk("own value", "pm.expect(b.value).to.eql('light');")))))
F.append(item("PUT with a structured value is 400", "PUT", PR, T(400), {"value": {"a": [1, 2]}}))
F.append(item("the refused value left the preference as it was", "GET", PR, T(200, *J(chk("unchanged", "pm.expect(b.value).to.eql('light');")))))
F.append(item("PUT with an empty value clears it", "PUT", PR, T(200, *J(chk("cleared", "pm.expect(b.value).to.eql(null);"))), {"value": ""}))
F.append(item("GET shows it cleared", "GET", PR, T(200, *J(chk("null", "pm.expect(b.value).to.eql(null);")))))
F.append(item("anonymous cannot read a preference", "GET", PR, T(401), who="anon"))
F.append(item("anonymous cannot store a preference", "PUT", PR, T(401), {"value": "x"}, who="anon"))
F.append(item("clear the other user's preference", "PUT", PR, T(200), {"value": ""}, who="user"))
items.append({"name": "02 preferences", "item": F})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-14", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
