"""openregister-api-hardening-lifecycle-depth (cb-2, 15 Dec 2026): the elevated hardening writes that succeed.
BEFORE: the hardening routes were hit only by refusals (no elevation, non-admin, empty body); no request published a
statement, accepted one, republished or withdrew it, and no request changed a control or a floor and read the report back.
Admin (one cookie jar, so the elevation sticks): elevate, publish a per-run version, a non-admin sees needsAcceptance, a stale
version is refused, the right version accepted, a new version re-opens the gate (old acceptance kept), a republish of the same
version replaces the text, withdraw empties it and nothing is left to accept. Controls: set attemptsPerIdentity, a floor
stronger than the value turns the report red (failing names it), a control past the floor is 409 with control/floor/proposed/
comparator, a floor weaker than the shipped baseline is 409, unknown and platform-owned controls are 400. Everything is put back.
Creates one non-admin user and removes it.
usage: python3 gen_or_hardening_lifecycle.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{hl_user}}', '{{hl_pass}}')
A = '/index.php/apps/openregister'
CID = 'auth.rateLimit.attemptsPerIdentity'


def jar(r):
    r.pop('protocolProfileBehavior', None)  # the elevation lives in the session cookie
    return r


def admin(name, m, p, tests, body=None, pre=None):
    return jar(req(name, m, A + p, tests, who=AD, body=body, pre=pre))


def user(name, m, p, tests, body=None):
    return req(name, m, A + p, tests, who=US, body=body)


def err(code, text):
    return status(code) + t('says why', "const b = pm.response.json();", "pm.expect(b.error).to.eql(%s);" % json.dumps(text),
                            "pm.expect(b.detail).to.eql(b.error);")


def errv(code, js):
    return status(code) + t('says why', "const b = pm.response.json();", "pm.expect(b.error).to.eql(%s);" % js)


def report_row(extra):
    return ["const b = pm.response.json();", "const row = b.controls.find(c => c.id === %s);" % json.dumps(CID),
            "pm.expect(row).to.be.an('object');"] + extra


KEYS = ("const n = Date.now();\n"
        "pm.collectionVariables.set('hl_user', 'hardlife' + n);\n"
        "pm.collectionVariables.set('hl_pass', 'Hl-' + n + '-Xy9!');\n"
        "pm.collectionVariables.set('hl_v1', 'nl-' + n + '-a');\n"
        "pm.collectionVariables.set('hl_v2', 'nl-' + n + '-b');")
stmt_shape = lambda v, who: [
    "const b = pm.response.json();", "pm.expect(b.version).to.eql(pm.collectionVariables.get('%s'));" % v,
    "pm.expect(b.publishedBy).to.eql('admin');", "pm.expect(b.publishedAt).to.be.a('string').and.not.empty;"]

setup = [
    jar(req('setup: random names and versions', 'GET', A + '/api/health', status(200), who=AD, pre=KEYS)),
    req('setup: create a non-admin account', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{hl_user}}', 'password': '{{hl_pass}}'}),
    admin('setup: elevate the admin session with the password', 'POST', '/api/hardening/elevation', status(200) + t('elevated for the period', "const b = pm.response.json();",
          "pm.expect(b.elevated).to.eql(true);", "pm.expect(b.periodSeconds).to.eql(900);", "pm.expect(b.remainingSeconds).to.be.within(1, 900);"), body={'password': '{{password}}'}),
]
statement = [
    admin('publish a statement: version, title, body, publisher and time come back', 'PUT', '/api/hardening/statement',
          status(200) + t('the statement in force', *(stmt_shape('hl_v1', AD) + ["pm.expect(b.title).to.eql('House rules');", "pm.expect(b.body).to.eql('Be kind to the data.');"])),
          body={'version': '{{hl_v1}}', 'title': 'House rules', 'body': 'Be kind to the data.'}),
    user('a non-admin sees the statement and has to accept it', 'GET', '/api/hardening/statement',
         status(200) + t('needs acceptance', "const b = pm.response.json();", "pm.expect(b.statement.version).to.eql(pm.collectionVariables.get('hl_v1'));",
                         "pm.expect(b.statement.title).to.eql('House rules');", "pm.expect(b.acceptance).to.eql(null);", "pm.expect(b.needsAcceptance).to.eql(true);")),
    user('accepting a version that is not in force is refused and names the one that is', 'POST', '/api/hardening/statement/acceptance',
         errv(400, "'The statement has moved on to version ' + pm.collectionVariables.get('hl_v1') + '. Read it again before accepting.'"), body={'version': 'not-the-version'}),
    user('accepting the version in force records it', 'POST', '/api/hardening/statement/acceptance',
         status(200) + t('acceptance recorded', "const b = pm.response.json();", "pm.expect(b.version).to.eql(pm.collectionVariables.get('hl_v1'));", "pm.expect(b.acceptedAt).to.be.a('string').and.not.empty;"),
         body={'version': '{{hl_v1}}'}),
    user('after accepting nothing is asked any more', 'GET', '/api/hardening/statement',
         status(200) + t('gate closed', "const b = pm.response.json();", "pm.expect(b.needsAcceptance).to.eql(false);", "pm.expect(b.acceptance.version).to.eql(pm.collectionVariables.get('hl_v1'));")),
    admin('a new version replaces the one in force', 'PUT', '/api/hardening/statement', status(200) + t('version 2 in force', *(stmt_shape('hl_v2', AD))),
          body={'version': '{{hl_v2}}', 'title': 'House rules', 'body': 'Be kind to the data.'}),
    user('a new version re-opens the gate and the old acceptance stays on record', 'GET', '/api/hardening/statement',
         status(200) + t('asked again', "const b = pm.response.json();", "pm.expect(b.statement.version).to.eql(pm.collectionVariables.get('hl_v2'));",
                         "pm.expect(b.acceptance.version).to.eql(pm.collectionVariables.get('hl_v1'));", "pm.expect(b.needsAcceptance).to.eql(true);")),
    admin('publishing the same version again replaces its text', 'PUT', '/api/hardening/statement',
          status(200) + t('text replaced', "const b = pm.response.json();", "pm.expect(b.version).to.eql(pm.collectionVariables.get('hl_v2'));", "pm.expect(b.body).to.eql('Be kind, and keep it tidy.');"),
          body={'version': '{{hl_v2}}', 'title': 'House rules', 'body': 'Be kind, and keep it tidy.'}),
    user('the replaced text is what the account reads', 'GET', '/api/hardening/statement',
         status(200) + t('new text', "const b = pm.response.json();", "pm.expect(b.statement.body).to.eql('Be kind, and keep it tidy.');", "pm.expect(b.needsAcceptance).to.eql(true);")),
    user('accepting version 2 closes the gate again', 'POST', '/api/hardening/statement/acceptance',
         status(200) + t('v2 accepted', "const b = pm.response.json();", "pm.expect(b.version).to.eql(pm.collectionVariables.get('hl_v2'));"), body={'version': '{{hl_v2}}'}),
    admin('withdrawing the statement empties it', 'DELETE', '/api/hardening/statement', status(200) + t('nothing in force', "pm.expect(pm.response.json()).to.eql({statement: null});")),
    user('after the withdrawal nothing is asked, the acceptance is kept', 'GET', '/api/hardening/statement',
         status(200) + t('nothing to accept', "const b = pm.response.json();", "pm.expect(b.statement).to.eql(null);", "pm.expect(b.needsAcceptance).to.eql(false);",
                         "pm.expect(b.acceptance.version).to.eql(pm.collectionVariables.get('hl_v2'));")),
    user('accepting with no statement published is refused', 'POST', '/api/hardening/statement/acceptance',
         err(400, 'This instance publishes no statement, so there is nothing to accept.'), body={'version': '{{hl_v2}}'}),
]
controls = [
    admin('set a control within its floor: the answer echoes it', 'PUT', '/api/hardening/controls', status(200) + t('stored', "pm.expect(pm.response.json().controls[%s]).to.eql(15);" % json.dumps(CID)),
          body={'controls': {CID: 15}}),
    admin('the report shows the administered value against the floor', 'GET', '/api/hardening/report',
          status(200) + t('15 against 20', *report_row(["pm.expect(row.value).to.eql(15);", "pm.expect(row.floor).to.eql(20);", "pm.expect(row.comparator).to.eql('atMost');",
                                                          "pm.expect(row.source).to.eql('administered');", "pm.expect(row.meetsFloor).to.eql(true);", "pm.expect(b.failing).to.not.include(%s);" % json.dumps(CID)]))),
    admin('a stronger floor than the value is accepted', 'PUT', '/api/hardening/floors', status(200) + t('floor stored', "pm.expect(pm.response.json().floors[%s]).to.eql(10);" % json.dumps(CID)),
          body={'floors': {CID: 10}}),
    admin('the report goes red and names the control', 'GET', '/api/hardening/report',
          status(200) + t('fails its floor', *report_row(["pm.expect(row.floor).to.eql(10);", "pm.expect(row.meetsFloor).to.eql(false);", "pm.expect(b.meetsAllFloors).to.eql(false);", "pm.expect(b.failing).to.include(%s);" % json.dumps(CID)]))),
    admin('a control value past the declared floor is 409 with the numbers', 'PUT', '/api/hardening/controls',
          status(409) + t('refused', "const b = pm.response.json();", "pm.expect(b.error).to.include('declared a floor of at most 10');", "pm.expect(b.error).to.include('Raise the floor first');",
                          "pm.expect(b.control).to.eql(%s);" % json.dumps(CID), "pm.expect(b.floor).to.eql(10);", "pm.expect(b.proposed).to.eql(12);", "pm.expect(b.comparator).to.eql('atMost');"),
          body={'controls': {CID: 12}}),
    admin('a floor weaker than the shipped baseline is 409', 'PUT', '/api/hardening/floors',
          status(409) + t('refused', "const b = pm.response.json();", "pm.expect(b.error).to.eql('The floor for %s may not be weaker than the shipped baseline of 20.');" % CID,
                          "pm.expect(b.control).to.eql(%s);" % json.dumps(CID), "pm.expect(b.floor).to.eql(20);", "pm.expect(b.proposed).to.eql(30);", "pm.expect(b.comparator).to.eql('atMost');"),
          body={'floors': {CID: 30}}),
    admin('restore the baseline floor', 'PUT', '/api/hardening/floors', status(200) + t('floor back', "pm.expect(pm.response.json().floors[%s]).to.eql(20);" % json.dumps(CID)), body={'floors': {CID: 20}}),
    admin('the report is green for that control again', 'GET', '/api/hardening/report',
          status(200) + t('meets 20', *report_row(["pm.expect(row.floor).to.eql(20);", "pm.expect(row.meetsFloor).to.eql(true);", "pm.expect(b.failing).to.not.include(%s);" % json.dumps(CID)]))),
    admin('an unknown control cannot be administered', 'PUT', '/api/hardening/controls', err(400, 'This instance does not administer nope.control.'), body={'controls': {'nope.control': 1}}),
    admin('a platform-owned control cannot be administered here', 'PUT', '/api/hardening/controls', err(400, 'This instance does not administer password.minimumLength.'), body={'controls': {'password.minimumLength': 3}}),
    admin('an unknown control has no floor to set', 'PUT', '/api/hardening/floors', err(400, 'This instance does not report nope.control.'), body={'floors': {'nope.control': 1}}),
    admin('put the control back to the baseline value', 'PUT', '/api/hardening/controls', status(200) + t('baseline', "pm.expect(pm.response.json().controls[%s]).to.eql(20);" % json.dumps(CID)), body={'controls': {CID: 20}}),
]
clean = [req('teardown: delete the non-admin account', 'DELETE', '/ocs/v2.php/cloud/users/{{hl_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-hardening-lifecycle-depth-2026-12-15', 'name': 'OpenRegister hardening lifecycle depth',
        'description': 'The elevated hardening writes that succeed: publish, accept, re-publish and withdraw a statement; set a control, raise or lower its floor and read the report back; the 409 and 400 refusals with their numbers. One cookie jar for the admin so the elevation sticks. Creates and removes one non-admin user; controls and floors are put back.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin'), ('hl_user', ''), ('hl_pass', ''), ('hl_v1', ''), ('hl_v2', '')]],
    'item': [F('00 - Setup', setup), F('01 - Statement lifecycle', statement), F('02 - Controls and floors', controls), F('03 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-hardening-lifecycle-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
