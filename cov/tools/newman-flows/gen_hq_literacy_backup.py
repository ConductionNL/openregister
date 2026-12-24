#!/usr/bin/env python3
"""Generate hermiq-api-success-paths-15: the AI literacy course (lessons, answer check, admin report as JSON and CSV,
the admin-set requirement) and the admin backup settings (validation, update, read back, refusals), then restore.
Usage: gen_hq_literacy_backup.py <out.json>   (cov-newman-4, 19 Dec 2026)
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











LIT = API + "/literacy"
BK = API + "/settings/backup"
SLUG = "what-an-agent-is"
items = []
items.append({"name": "00 setup", "item": [
    item("create the second user", "POST", OCS + "/users?format=json",
         ["pm.test('status 200/400', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));"],
         {"userid": "{{hqw_user}}", "password": "{{hqw_password}}"},
         pre=["pm.collectionVariables.set('hqw_user', 'newman-hq-l15');", "pm.collectionVariables.set('hqw_password', 'Newman-Hq-L15-2026x');"]),
    item("the requirement starts off", "PUT", LIT + "/requirement", T(200), {"required": False})]})
L = []
L.append(item("lessons lists six ordered lessons with a check question", "GET", LIT + "/lessons", T(200, *J(
    chk("six lessons in order", "pm.expect(b.lessons.length).to.eql(6); b.lessons.forEach((l, i) => pm.expect(l.order).to.eql(i + 1)); pm.expect(b.lessons[0].slug).to.eql('what-an-agent-is');"),
    chk("each has title, question and three options", "b.lessons.forEach(l => { pm.expect(l.title).to.be.a('string').and.not.empty; pm.expect(l.checkQuestion).to.be.a('string').and.not.empty; pm.expect(l.checkOptions.length).to.eql(3); pm.expect(l.done).to.be.a('boolean'); });"),
    chk("the requirement flag is off", "pm.expect(b.required).to.eql(false);"))), who="user"))
L.append(item("a wrong answer is not correct and explains why", "POST", LIT + "/lessons/" + SLUG + "/answer", T(200, *J(
    chk("not correct, with explanation", "pm.expect(b.correct).to.eql(false); pm.expect(b.explanation).to.be.a('string').and.not.empty;"))), {"choice": 0}, who="user"))
L.append(item("an out-of-range choice is not correct", "POST", LIT + "/lessons/" + SLUG + "/answer", T(200, *J(
    chk("not correct", "pm.expect(b.correct).to.eql(false);"))), {"choice": 9}, who="user"))
L.append(item("a missing choice is not correct", "POST", LIT + "/lessons/" + SLUG + "/answer", T(200, *J(
    chk("not correct", "pm.expect(b.correct).to.eql(false);"))), {}, who="user"))
L.append(item("the right answer is correct", "POST", LIT + "/lessons/" + SLUG + "/answer", T(200, *J(
    chk("correct", "pm.expect(b.correct).to.eql(true); pm.expect(b.explanation).to.eql(undefined);"))), {"choice": 1}, who="user"))
L.append(item("the lesson now shows as done, the others do not", "GET", LIT + "/lessons", T(200, *J(
    chk("first done, second not", "pm.expect(b.lessons[0].done).to.eql(true); pm.expect(b.lessons[1].done).to.eql(false);"))), who="user"))
L.append(item("an unknown lesson is 404", "POST", LIT + "/lessons/no-such-lesson/answer", T(404, *J(
    chk("says which", "pm.expect(b.error).to.eql(\"Unknown lesson 'no-such-lesson'.\");"))), {"choice": 1}, who="user"))
L.append(item("anonymous cannot list lessons", "GET", LIT + "/lessons", T(401), who="anon"))
L.append(item("anonymous cannot answer", "POST", LIT + "/lessons/" + SLUG + "/answer", T(401), {"choice": 1}, who="anon"))
items.append({"name": "01 lessons", "item": L})
R = []
R.append(item("the admin report lists the person's progress", "GET", LIT + "/overview", T(200, *J(
    chk("organisation and flag", "pm.expect(b.organisation).to.be.a('string').and.not.empty; pm.expect(b.required).to.eql(false);"),
    chk("the second user is in it with 1 of 6 done", "const p = b.people.find(x => x.userId === pm.collectionVariables.get('hqw_user')); pm.expect(p).to.not.eql(undefined); pm.expect(p.done).to.eql(1); pm.expect(p.total).to.eql(6); pm.expect(p.complete).to.eql(false);")))))
R.append(item("the CSV report has the header and the person's row", "GET", LIT + "/overview.csv", T(200,
    chk("csv", "pm.expect(pm.response.headers.get('Content-Type')).to.include('csv');"),
    chk("header and row", "const lines = pm.response.text().trim().split(/\\r?\\n/); pm.expect(lines[0]).to.eql('userId,done,total,complete'); pm.expect(lines.some(l => l.startsWith(pm.collectionVariables.get('hqw_user') + ',1,6,'))).to.eql(true);"))))
R.append(item("the admin switches the requirement on", "PUT", LIT + "/requirement", T(200, *J(
    chk("on", "pm.expect(b.required).to.eql(true);"))), {"required": True}))
R.append(item("the user's lessons now say it is required", "GET", LIT + "/lessons", T(200, *J(
    chk("required", "pm.expect(b.required).to.eql(true);"))), who="user"))
R.append(item("a non-boolean value switches it off", "PUT", LIT + "/requirement", T(200, *J(
    chk("off", "pm.expect(b.required).to.eql(false);"))), {"required": "true"}))
R.append(item("a non-admin cannot see the report", "GET", LIT + "/overview", T(403, *J(chk("says why", "pm.expect(b.error).to.include('Only an admin');"))), who="user"))
R.append(item("a non-admin cannot download the CSV", "GET", LIT + "/overview.csv", T(403), who="user"))
R.append(item("a non-admin cannot change the requirement", "PUT", LIT + "/requirement", T(403, *J(chk("says why", "pm.expect(b.error).to.include('Only an admin');"))), {"required": True}, who="user"))
R.append(item("the refused change left the requirement off", "GET", LIT + "/overview", T(200, *J(chk("off", "pm.expect(b.required).to.eql(false);")))))
R.append(item("anonymous cannot see the report", "GET", LIT + "/overview", T(401), who="anon"))
items.append({"name": "02 report and requirement", "item": R})
B = []
B.append(item("the backup settings have a default shape", "GET", BK, T(200, *J(
    chk("keys", "['enabled', 'folder', 'hour', 'keep', 'includeSessions', 'ownerUid'].forEach(k => pm.expect(b).to.have.property(k));")))))
for label, body, msg in [("an hour above 23", {"hour": 30}, "The backup hour is between 0 and 23."), ("a negative hour", {"hour": -1}, "The backup hour is between 0 and 23."),
                         ("keeping zero backups", {"keep": 0}, "The number of backups to keep is between 1 and 365."), ("keeping more than 365", {"keep": 366}, "The number of backups to keep is between 1 and 365.")]:
    B.append(item("%s is 422" % label, "PUT", BK, T(422, *J(chk("says why", "pm.expect(b.error).to.eql(%s);" % json.dumps(msg)))), body))
B.append(item("a valid update is stored and returned", "PUT", BK, T(200, *J(
    chk("stored", "pm.expect(b.enabled).to.eql(true); pm.expect(b.folder).to.eql('Hq newman backups'); pm.expect(b.hour).to.eql(3); pm.expect(b.keep).to.eql(5); pm.expect(b.includeSessions).to.eql(true); pm.expect(b.ownerUid).to.eql('admin');"))),
    {"enabled": True, "folder": "Hq newman backups", "hour": 3, "keep": 5, "includeSessions": True}))
B.append(item("GET reads the stored settings back", "GET", BK, T(200, *J(
    chk("read back", "pm.expect(b.folder).to.eql('Hq newman backups'); pm.expect(b.hour).to.eql(3); pm.expect(b.keep).to.eql(5);")))))
B.append(item("the refused update left the settings as they were", "PUT", BK, T(422), {"hour": 99}))
B.append(item("settings unchanged after the refusal", "GET", BK, T(200, *J(chk("unchanged", "pm.expect(b.hour).to.eql(3);")))))
B.append(item("the backup list is empty or an array of files", "GET", API + "/backup/files", T(200, *J(chk("array", "pm.expect(b.backups).to.be.an('array');")))))
B.append(item("restore preview without a restore point is 422", "POST", API + "/backup/restore/preview", T(422, *J(chk("says why", "pm.expect(b.error).to.eql('A restore point is a backup file or a moment in time.');"))), {}))
B.append(item("restore without a restore point is 422", "POST", API + "/backup/restore", T(422, *J(chk("says why", "pm.expect(b.error).to.eql('A restore point is a backup file or a moment in time.');"))), {}))
B.append(item("a non-admin cannot read the settings", "GET", BK, T(403), who="user"))
B.append(item("a non-admin cannot update the settings", "PUT", BK, T(403), {"hour": 5}, who="user"))
B.append(item("a non-admin cannot list backups", "GET", API + "/backup/files", T(403), who="user"))
B.append(item("a non-admin cannot start a backup", "POST", API + "/backup/now", T(403), {}, who="user"))
B.append(item("a non-admin cannot restore", "POST", API + "/backup/restore", T(403), {}, who="user"))
B.append(item("anonymous cannot read the settings", "GET", BK, T(401), who="anon"))
B.append(item("restore the default settings", "PUT", BK, T(200, *J(chk("defaults", "pm.expect(b.enabled).to.eql(false); pm.expect(b.hour).to.eql(2); pm.expect(b.keep).to.eql(14); pm.expect(b.includeSessions).to.eql(false);"))),
    {"enabled": False, "folder": "Hermiq backups", "hour": 2, "keep": 14, "includeSessions": False}))
items.append({"name": "03 backup settings", "item": B})
items.append({"name": "99 teardown", "item": [item("delete the second user", "DELETE", OCS + "/users/{{hqw_user}}?format=json", ["pm.test('status 200/404', () => pm.expect(pm.response.code).to.be.oneOf([200, 404]));"])]})
col = {"info": {"name": "hermiq-api-success-paths-15", "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"},
       "variable": [{"key": "base_url", "value": "http://localhost:8080"}, {"key": "admin_user", "value": "admin"}, {"key": "admin_password", "value": "admin"}],
       "item": items}
json.dump(col, open(sys.argv[1], "w"), indent="\t")
