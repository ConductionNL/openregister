"""Generate buildiq tests/integration/buildiq-api-flows.postman_collection.json (cov-newman-2, 7 Dec 2026)."""
import json, sys
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else '/tmp/claude-0/sp')
from flowlib import req, t, status, ADMIN, USER, REFUSED_ANON

REPO = sys.argv[1]
src = json.load(open(f'{REPO}/tests/integration/buildiq-api-read.postman_collection.json'))
SETUP, TEARDOWN = src['item'][0], src['item'][-1]
P = '/index.php/apps/buildiq/api'
APP = 'newman-flows-{{run}}'
AP = P + '/applications/' + APP
AU = P + '/applications/{{app_uuid}}'
ERR = lambda code: t(f'the error code is {code}', f"pm.expect(pm.response.json().error).to.eql('{code}');")
NOT_OWNER = status(403) + t('the refusal names the missing role', "const e = pm.response.json();", "pm.expect(String(e.code || e.error)).to.match(/^(forbidden|buildiq\\.rbac\\.[a-z_]+)$/);")

folders = []
folders.append({'name': '10 application: create, branch, diff, merge preview, release, history', 'item': [
    req('POST applications/wizard creates a three-version app', 'POST', P + '/applications/wizard', status(201) + t(
        'the new app has a uuid', "const id = pm.response.json().applicationUuid;", "pm.expect(id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('app_uuid', id);"),
        body='{"name": "Newman flows {{run}}", "slug": "newman-flows-{{run}}", "description": "Seeded by buildiq-api-flows", "preset": "dev-staging-prod", "versions": []}',
        pre="pm.collectionVariables.set('run', String(Date.now() % 100000000));"),
    req('GET versions lists development, staging and production as drafts', 'GET', AP + '/versions', status(200) + t(
        'three draft versions',
        "const v = pm.response.json();",
        "pm.expect(v.map(x => x.slug)).to.have.members(['development', 'staging', 'production']);",
        "v.forEach(x => pm.expect(x.status).to.eql('draft'));",
        "v.forEach(x => pm.collectionVariables.set(x.slug + '_uuid', x.id || x.uuid));")),
    req('POST versions/development/branch refuses a name with capitals', 'POST', AP + '/versions/development/branch',
        status(400) + ERR('invalid_name'), body={'name': 'Newman Branch'}),
    req('POST versions/development/branch (non-admin) is refused', 'POST', AP + '/versions/development/branch', NOT_OWNER, who=USER, body={'name': 'newman-nope'}),
    req('POST versions/development/branch (anonymous) is refused', 'POST', AP + '/versions/development/branch', REFUSED_ANON, who=None, body={'name': 'newman-nope'}),
    req('POST versions/staging/branch creates newman-feature', 'POST', AP + '/versions/staging/branch', status(201) + t(
        'the branch belongs to the app and copies the manifest',
        "const b = pm.response.json();",
        "pm.expect(b.slug).to.eql('newman-feature');",
        "pm.expect(b.application).to.eql(pm.collectionVariables.get('app_uuid'));",
        "pm.expect(b.manifest.pages).to.be.an('array').that.is.not.empty;"), body={'name': 'newman-feature'}),
    req('GET versions lists the branch', 'GET', AP + '/versions', status(200) + t(
        'four versions now', "pm.expect(pm.response.json().map(x => x.slug)).to.include('newman-feature');")),
    req('GET versions/diff compares staging with its branch', 'GET', AP + '/versions/diff?from=staging&to=newman-feature', status(200) + t(
        'both sides carry a manifest', "const d = pm.response.json();",
        "pm.expect(d.from.manifest).to.be.an('object');", "pm.expect(d.to.manifest).to.be.an('object');")),
    req('POST merge into production is refused', 'POST', AP + '/versions/newman-feature/merge/production', status(422) + ERR('target_is_production'), body={'preview': True}),
    req('POST merge between unrelated versions is refused', 'POST', AP + '/versions/newman-feature/merge/development', status(422) + ERR('no_common_base'), body={'preview': True}),
    req('POST merge preview newman-feature into staging', 'POST', AP + '/versions/newman-feature/merge/staging', status(200) + t(
        'the preview is the merged manifest', "pm.expect(pm.response.json().manifest.pages).to.be.an('array').that.is.not.empty;"), body={'preview': True}),
    req('POST release (non-admin) is refused', 'POST', AP + '/versions/development/release', NOT_OWNER, who=USER, body={}),
    req('POST versions/development/release makes it production', 'POST', AP + '/versions/development/release', status(200) + t(
        'development is published and the release tests passed',
        "const r = pm.response.json();",
        "pm.expect(r.productionVersion).to.eql(pm.collectionVariables.get('development_uuid'));",
        "pm.expect(r.published).to.eql(pm.collectionVariables.get('development_uuid'));",
        "pm.expect(r.testRun.trigger).to.eql('release');",
        "pm.expect(r.testRun.failed).to.eql(0);"), body={}),
    req('GET history records the release by admin', 'GET', AP + '/history', status(200) + t(
        'a version update by admin', "const e = pm.response.json().entries;",
        "pm.expect(e.some(x => x.object === 'version' && x.version === 'development' && x.user === 'admin')).to.be.true;")),
    req('GET history (non-admin) is refused', 'GET', AP + '/history', NOT_OWNER, who=USER),
    req('GET connections of the app', 'GET', AP + '/connections', status(200) + t(
        'an empty list for a fresh app', "pm.expect(pm.response.json().connections).to.eql([]);")),
    req('GET connections (non-admin) is refused', 'GET', AP + '/connections', NOT_OWNER, who=USER),
]})

V = AU + '/versions/{{development_uuid}}'
folders.append({'name': '20 insights and health of a version', 'item': [
    req('GET insights without a window is refused', 'GET', V + '/insights', status(400) + t(
        'the allowed windows are named', "pm.expect(pm.response.json().message).to.include('7d, 30d, 90d');")),
    req('GET insights?window=7d', 'GET', V + '/insights?window=7d', status(200) + t(
        'kpis and activity', "const b = pm.response.json();",
        "pm.expect(b.kpis).to.include.keys('activeUsers', 'objectCount', 'filesCount', 'auditEventCount');",
        "pm.expect(b.activity).to.be.an('array');")),
    req('GET insights (non-admin) is refused', 'GET', V + '/insights?window=7d', status(403, 404), who=USER),
    req('GET health before any sample', 'GET', V + '/health', status(200) + t(
        'nothing recorded', "pm.expect(pm.response.json().requests).to.eql(0);", "pm.expect(pm.response.json().window).to.eql('7d');")),
    req('POST health-samples drops a page without counts and an invalid page id', 'POST', AP + '/health-samples', status(200) + t(
        'nothing stored', "pm.expect(pm.response.json().stored).to.eql(0);"),
        body={'_version': 'development', 'pages': [{'pageId': 'MessagesIndex'}, {'pageId': 'bad page id!', 'requests': 2}]}),
    req('POST health-samples stores one page', 'POST', AP + '/health-samples', status(200) + t(
        'one sample stored', "pm.expect(pm.response.json().stored).to.eql(1);"),
        body={'_version': 'development', 'pages': [{'pageId': 'MessagesIndex', 'requests': 4, 'failures4xx': 1, 'failures5xx': 0, 'durationUnder250': 4, 'loads': 2, 'loadMsSum': 600}]}),
    req('POST health-samples for an unknown app is 404', 'POST', P + '/applications/newman-no-such-app-{{run}}/health-samples', status(404), body={'pages': []}),
    req('GET health adds the sample up', 'GET', V + '/health', status(200) + t(
        'the stored counts', "const h = pm.response.json();",
        "pm.expect(h.requests).to.eql(4);", "pm.expect(h.failures).to.eql(1);", "pm.expect(h.loads).to.eql(2);",
        "pm.expect(h.averageLoadMs).to.eql(300);")),
]})

RT = AP + '/record-tests'
folders.append({'name': '30 record tests: create, run, change, run again, delete', 'item': [
    req('POST record-tests refuses an unknown expectation', 'POST', RT, status(400) + ERR('invalid_record_test'),
        body={'name': 'x', 'schema': 'hello-message', 'record': {'title': 'x'}, 'expect': 'maybe'}),
    req('POST record-tests (non-admin) is refused', 'POST', RT, NOT_OWNER, who=USER,
        body={'name': 'x', 'schema': 'hello-message', 'record': {'title': 'x'}, 'expect': 'refuse'}),
    req('POST record-tests: a message without a body is refused', 'POST', RT, status(201) + t(
        'the test is stored as sent', "const r = pm.response.json();",
        "pm.expect(r.application).to.eql(pm.collectionVariables.get('app_uuid'));",
        "pm.expect(r.expect).to.eql('refuse');", "pm.expect(r.record).to.eql({title: 'No body'});",
        "pm.collectionVariables.set('record_test_id', r.id);"),
        body={'name': 'Newman no body', 'schema': 'hello-message', 'record': {'title': 'No body'}, 'expect': 'refuse'}),
    req('POST versions/development/tests runs it and it passes', 'POST', AP + '/versions/development/tests', status(200) + t(
        'the record test passed', "const r = pm.response.json();",
        "pm.expect(r.trigger).to.eql('manual');", "pm.expect(r.failed).to.eql(0);",
        "const row = r.report.find(x => x.kind === 'record');",
        "pm.expect(row.name).to.include('Newman no body');", "pm.expect(row.outcome).to.eql('passed');"), body={}),
    req('PUT record-tests/{id} now expects the record to be accepted', 'PUT', RT + '/{{record_test_id}}', status(200) + t(
        'changed', "pm.expect(pm.response.json().expect).to.eql('accept');"),
        body={'name': 'Newman no body', 'schema': 'hello-message', 'record': {'title': 'No body'}, 'expect': 'accept'}),
    req('POST versions/development/tests runs it and it fails', 'POST', AP + '/versions/development/tests', status(200) + t(
        'the record test failed: a message needs a body', "const r = pm.response.json();",
        "pm.expect(r.failed).to.eql(1);",
        "pm.expect(r.report.find(x => x.kind === 'record').outcome).to.eql('failed');"), body={}),
    req('GET tests lists the test and the latest run', 'GET', AP + '/tests', status(200) + t(
        'listed', "const b = pm.response.json();",
        "pm.expect(b.recordTests.map(x => x['@self'].id)).to.include(pm.collectionVariables.get('record_test_id'));",
        "pm.expect(b.latestRuns[pm.collectionVariables.get('development_uuid')]).to.be.an('object');")),
    req('POST release is held back by the failing test', 'POST', AP + '/versions/development/release', status(409, 422) + t(
        'the failing test is the reason', "pm.expect(JSON.stringify(pm.response.json())).to.match(/test/i);"), body={}),
    req('DELETE record-tests/{id} (non-admin) is refused', 'DELETE', RT + '/{{record_test_id}}', NOT_OWNER, who=USER),
    req('DELETE record-tests/{id} removes it', 'DELETE', RT + '/{{record_test_id}}', status(204)),
    req('DELETE record-tests/{id} again is 404', 'DELETE', RT + '/{{record_test_id}}', status(404) + ERR('not_found')),
]})

AT = P + '/automations'
A1 = AT + '/{{automation_uuid}}'
NOTIFY = '{"slug": "newman-notify", "name": "%s", "applicationSlug": "newman-flows-{{run}}", "versionUuid": "{{development_uuid}}", "enabled": false, "trigger": {"type": "object-created", "schema": "hello-message"}, "actions": [{"type": "send-notification", "channels": ["nc-notification"], "recipients": [{"kind": "user", "id": "admin"}], "message": "A new message"}]}'
folders.append({'name': '40 automation: create, compile, enable, dry-run, disable, change, delete', 'item': [
    req('POST automations (non-admin) is refused', 'POST', AT, status(403) + ERR('insufficient_permission'), who=USER, body=NOTIFY % 'Newman notify'),
    req('POST automations (anonymous) is refused', 'POST', AT, REFUSED_ANON, who=None, body=NOTIFY % 'Newman notify'),
    req('POST automations creates a disabled notification', 'POST', AT, status(201) + t(
        'stored as sent', "const a = pm.response.json();",
        "pm.expect(a.slug).to.eql('newman-notify');", "pm.expect(a.enabled).to.eql(false);",
        "pm.expect(a.trigger).to.eql({type: 'object-created', schema: 'hello-message'});",
        "pm.collectionVariables.set('automation_uuid', a.id);"), body=NOTIFY % 'Newman notify'),
    req('GET status before compiling', 'GET', A1 + '/status', status(200) + t(
        'nothing compiled', "pm.expect(pm.response.json()).to.eql({drift: false, compiledHash: null, liveHash: null, approvalState: 'none'});")),
    req('POST compile (non-admin) is refused', 'POST', A1 + '/compile', status(403) + ERR('insufficient_permission'), who=USER, body={}),
    req('POST compile records what it produced', 'POST', A1 + '/compile', status(200) + t(
        'provenance written', "pm.expect(pm.response.json().provenance).to.be.an('object').that.is.not.empty;"), body={}),
    req('POST enable switches it on', 'POST', A1 + '/enable', status(200) + t(
        'enabled', "pm.expect(pm.response.json().enabled).to.eql(true);"), body={}),
    req('GET status: compiled and live agree', 'GET', A1 + '/status', status(200) + t(
        'no drift', "const s = pm.response.json();",
        "pm.expect(s.compiledHash).to.match(/^sha256:/);", "pm.expect(s.liveHash).to.eql(s.compiledHash);", "pm.expect(s.drift).to.eql(false);")),
    req('POST dry-run matches and skips the notification', 'POST', A1 + '/dry-run', status(200) + t(
        'would notify, did nothing', "const d = pm.response.json();",
        "pm.expect(d.conditionMatched).to.eql(true);", "pm.expect(d.actions).to.eql(['send-notification (dry-run, skipped)']);",
        "pm.expect(d.errors).to.eql([]);"), body={'object': {'title': 'x', 'body': 'y'}}),
    req('POST dry-run refuses a payload that is not an object', 'POST', A1 + '/dry-run', status(422) + ERR('invalid_payload'), body={'payload': 'nope'}),
    req('POST disable switches it off', 'POST', A1 + '/disable', status(200) + t(
        'disabled', "pm.expect(pm.response.json().enabled).to.eql(false);"), body={}),
    req('GET runs: none yet', 'GET', A1 + '/runs', status(200) + t(
        'empty', "pm.expect(pm.response.json().total).to.eql(0);", "pm.expect(pm.response.json().summary.lastRunAt).to.eql(null);")),
    req('GET runs/summary names it', 'GET', AT + '/runs/summary?uuids={{automation_uuid}}', status(200) + t(
        'a summary per uuid', "pm.expect(pm.response.json().summaries[pm.collectionVariables.get('automation_uuid')]).to.eql({lastRunAt: null, lastOutcome: null, lastError: null});")),
    req('PUT automations/{uuid} (non-admin) is refused', 'PUT', A1, status(403) + ERR('insufficient_permission'), who=USER, body=NOTIFY % 'Hijacked'),
    req('PUT automations/{uuid} renames it', 'PUT', A1, status(200) + t(
        'renamed', "pm.expect(pm.response.json().name).to.eql('Newman notify renamed');"), body=NOTIFY % 'Newman notify renamed'),
    req('DELETE automations/{uuid} (non-admin) is refused', 'DELETE', A1, status(403) + ERR('insufficient_permission'), who=USER),
    req('DELETE automations/{uuid} removes it', 'DELETE', A1, status(200) + t(
        'deleted', "pm.expect(pm.response.json().deleted).to.eql(pm.collectionVariables.get('automation_uuid'));")),
    req('GET status of the deleted automation is 404', 'GET', A1 + '/status', status(404) + ERR('not_found')),
]})

M1 = AT + '/{{manual_uuid}}'
OBJ = '/index.php/apps/openregister/api/objects/openbuild-newman-flows-{{run}}-development/newman-flows-{{run}}-development-hello-message'
MANUAL = '{"slug": "newman-manual", "name": "Newman manual", "applicationSlug": "newman-flows-{{run}}", "versionUuid": "{{development_uuid}}", "enabled": false, "trigger": {"type": "manual", "schema": "newman-flows-{{run}}-development-hello-message"}, "actions": [{"type": "send-notification", "channels": ["nc-notification"], "recipients": %s, "message": "Ran by hand"}]}'
folders.append({'name': '50 manual automation: run by hand on a record', 'item': [
    req('POST automations with a recipient a flow cannot reach', 'POST', AT, status(201) + t(
        'stored', "pm.collectionVariables.set('manual_uuid', pm.response.json().id);"),
        body=MANUAL % '[{"kind": "object-acl", "permission": "manage"}]'),
    req('POST compile refuses the unreachable recipient', 'POST', M1 + '/compile', status(422) + ERR('unsupported_automation_combination'), body={}),
    req('POST run before it is enabled is refused', 'POST', M1 + '/run', status(409) + ERR('not_runnable'), body={'object': ''}),
    req('PUT automations/{uuid} names a user to tell', 'PUT', M1, status(200), body=MANUAL % '[{"kind": "user", "id": "admin"}]'),
    req('POST compile builds the flow', 'POST', M1 + '/compile', status(200), body={}),
    req('POST enable', 'POST', M1 + '/enable', status(200) + t('enabled', "pm.expect(pm.response.json().enabled).to.eql(true);"), body={}),
    req('GET automations/manual lists it for the schema', 'GET', AT + '/manual?app=newman-flows-{{run}}&schema=newman-flows-{{run}}-development-hello-message', status(200) + t(
        'listed by name', "pm.expect(pm.response.json().results).to.deep.include({uuid: pm.collectionVariables.get('manual_uuid'), name: 'Newman manual'});")),
    req('POST a message in the version register', 'POST', OBJ, status(201) + t(
        'created', "pm.collectionVariables.set('message_uuid', pm.response.json().id);"),
        body={'title': 'Newman hello', 'body': 'Seeded by buildiq-api-flows'}),
    req('POST run without a record is refused', 'POST', M1 + '/run', status(403) + ERR('record_not_readable'), body={'object': ''}),
    req('POST run (non-admin) is refused', 'POST', M1 + '/run', status(403) + ERR('insufficient_permission'), who=USER, body={'object': '{{message_uuid}}'}),
    req('POST run on the message starts the flow', 'POST', M1 + '/run', status(202) + t(
        'a flow run started', "const r = pm.response.json();",
        "pm.expect(r.started).to.eql(true);", "pm.expect(r.flowUuid).to.match(/^[0-9a-f-]{36}$/);", "pm.expect(r.run).to.match(/^[0-9a-f-]{36}$/);"), body={'object': '{{message_uuid}}'}),
    req('DELETE while the run has not finished is a conflict', 'DELETE', M1, status(409) + ERR('flow_busy') + t(
        'OpenRegister says why', "pm.expect(pm.response.json().detail).to.include('has not finished');")),
    req('GET status: the automation is still there', 'GET', M1 + '/status', status(200)),
]})

AP2 = P + '/applications/{{app_uuid}}'
folders.append({'name': '60 publish, unpublish and delete the app', 'item': [
    req('POST publish (non-admin) is refused', 'POST', AP2 + '/publish', NOT_OWNER, who=USER, body={}),
    req('POST publish', 'POST', AP2 + '/publish', status(200) + t(
        'published', "pm.expect(pm.response.json().status).to.eql('published');", "pm.expect(pm.response.json().application.status).to.eql('published');"), body={}),
    req('POST unpublish', 'POST', AP2 + '/unpublish', status(200) + t(
        'back to draft', "pm.expect(pm.response.json().status).to.eql('draft');"), body={}),
    req('DELETE the app (non-admin) is refused', 'DELETE', AP2, NOT_OWNER, who=USER),
    req('DELETE the app with its data', 'DELETE', AP2 + '?deleteData=true', status(200) + t(
        'deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")),
    req('GET the deleted app is 404', 'GET', AP, status(404)),
    req('DELETE it again is 404', 'DELETE', AP2, status(404) + ERR('not_found')),
]})

RS = 'newman-rules-{{run}}'
RU = P + '/rules/' + RS
ORB = '/index.php/apps/openregister/api/objects/buildiq'
TABLE = {'hitPolicy': 'first', 'inputColumns': [{'name': 'age', 'type': 'number'}], 'outputColumns': [{'name': 'adult', 'type': 'boolean'}],
         'rules': [{'conditions': {'age': '>= 18'}, 'values': {'adult': True}, 'label': 'Adult'}, {'conditions': {'age': '< 18'}, 'values': {'adult': False}}]}
folders.append({'name': '70 decision-table rule set: author, evaluate, test, export', 'item': [
    req('POST a draft rule set (OpenRegister)', 'POST', ORB + '/rule-set', status(201) + t(
        'created', "pm.collectionVariables.set('rule_set_id', pm.response.json().id);"),
        body='{"slug": "newman-rules-{{run}}", "name": "Newman rules", "ruleType": "decision-table", "status": "draft"}'),
    req('GET rules/{slug}/schema: no columns yet', 'GET', RU + '/schema', status(200) + t(
        'empty', "const b = pm.response.json();", "pm.expect(b.ruleType).to.eql('decision-table');",
        "pm.expect(b.inputs).to.eql([]);", "pm.expect(b.outputs).to.eql([]);")),
    req('PUT decision-table (non-admin) is refused', 'PUT', RU + '/decision-table', status(403) + ERR('forbidden'), who=USER, body=TABLE),
    req('PUT decision-table (anonymous) is refused', 'PUT', RU + '/decision-table', REFUSED_ANON, who=None, body=TABLE),
    req('PUT decision-table for an unknown rule set is 404', 'PUT', P + '/rules/newman-no-rules-{{run}}/decision-table', status(404) + ERR('not_found'), body=TABLE),
    req('PUT decision-table stores age >= 18 -> adult', 'PUT', RU + '/decision-table', status(200) + t(
        'stored as rules with input and output entries', "const tb = pm.response.json().table;",
        "pm.expect(tb.hitPolicy).to.eql('FIRST');",
        "pm.expect(tb.rules[0]).to.include({id: 'rule-0', label: 'Adult'});",
        "pm.expect(tb.rules[0].inputEntries).to.eql(['>= 18']);", "pm.expect(tb.rules[0].outputEntries).to.eql([true]);",
        "pm.expect(tb.rules[1].inputEntries).to.eql(['< 18']);", "pm.expect(tb.rules[1].outputEntries).to.eql([false]);"), body=TABLE),
    req('GET rules/{slug}/schema shows the columns', 'GET', RU + '/schema', status(200) + t(
        'age in, adult out', "const b = pm.response.json();",
        "pm.expect(b.inputs).to.eql([{name: 'age', path: 'age', type: 'number'}]);",
        "pm.expect(b.outputs).to.eql([{name: 'adult', type: 'boolean'}]);")),
    req('POST evaluate age 20 -> adult', 'POST', RU + '/evaluate', status(200) + t(
        'the first rule fired', "const b = pm.response.json();",
        "pm.expect(b.result).to.eql({adult: true});", "pm.expect(b.triggeredRules).to.eql(['Adult']);", "pm.expect(b.errors).to.eql([]);"),
        body={'payload': {'age': 20}}),
    req('POST evaluate age 10 -> not adult', 'POST', RU + '/evaluate', status(200) + t(
        'the second rule fired', "const b = pm.response.json();",
        "pm.expect(b.result).to.eql({adult: false});", "pm.expect(b.triggeredRules).to.eql(['rule-1']);"),
        body={'payload': {'age': 10}}),
    req('POST evaluate refuses a payload that is not an object', 'POST', RU + '/evaluate', status(422) + ERR('invalid_payload'), body={'payload': 'x'}),
    req('POST evaluate (anonymous) is refused', 'POST', RU + '/evaluate', REFUSED_ANON, who=None, body={'payload': {'age': 20}}),
    req('POST a test case that holds (OpenRegister)', 'POST', ORB + '/rule-test-case', status(201) + t(
        'created', "pm.collectionVariables.set('rule_case_ok', pm.response.json().id);"),
        body='{"ruleSetId": "newman-rules-{{run}}", "name": "adult at 30", "inputPayload": {"age": 30}, "expectedResult": {"adult": true}}'),
    req('POST a test case that does not hold (OpenRegister)', 'POST', ORB + '/rule-test-case', status(201) + t(
        'created', "pm.collectionVariables.set('rule_case_bad', pm.response.json().id);"),
        body='{"ruleSetId": "newman-rules-{{run}}", "name": "adult at 5", "inputPayload": {"age": 5}, "expectedResult": {"adult": true}}'),
    req('POST test-all runs both cases', 'POST', RU + '/test-all', status(200) + t(
        'one passes, the wrong expectation fails', "pm.expect(pm.response.json()).to.eql({total: 2, passed: 1, failed: 1, failures: ['adult at 5']});"), body={}),
    req('POST test-all (anonymous) is refused', 'POST', RU + '/test-all', REFUSED_ANON, who=None, body={}),
    req('GET rules/{slug}/export', 'GET', RU + '/export', status(200) + t(
        'the export names the rule set', "const b = pm.response.json();",
        "pm.expect(b.format).to.eql('buildiq.rule-set-export.v1');", "pm.expect(b.ruleSet.slug).to.eql('newman-rules-{{run}}'.replace('{{run}}', pm.collectionVariables.get('run')));")),
    req('GET rules without callableBy is refused', 'GET', P + '/rules', status(400) + t(
        'callableBy is named', "pm.expect(pm.response.json().detail).to.include('callableBy');")),
    req('GET rules?callableBy=buildiq does not list a rule set nobody may call', 'GET', P + '/rules?callableBy=buildiq', status(200) + t(
        'not listed', "pm.expect(pm.response.json().results.map(x => x.slug || x)).to.not.include('newman-rules-' + pm.collectionVariables.get('run'));")),
    req('DELETE the passing test case', 'DELETE', ORB + '/rule-test-case/{{rule_case_ok}}', status(200, 204)),
    req('DELETE the failing test case', 'DELETE', ORB + '/rule-test-case/{{rule_case_bad}}', status(200, 204)),
    req('DELETE the rule set', 'DELETE', ORB + '/rule-set/{{rule_set_id}}', status(200, 204)),
    req('POST evaluate the deleted rule set is 404', 'POST', RU + '/evaluate', status(404) + ERR('not_found'), body={'payload': {'age': 20}}),
]})

OV = P + '/app-overrides/newman-ovr-{{run}}'
folders.append({'name': '80 per-user override on a hybrid app', 'item': [
    req('PUT app-overrides/{appId} creates the hybrid app', 'PUT', OV, status(200) + t(
        'an admin delta on a new hybrid app', "const b = pm.response.json();",
        "pm.expect(b.updatedBy).to.eql('admin');", "pm.expect(b.applicationUuid).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('hybrid_uuid', b.applicationUuid);"), body={'title': 'Newman admin override'}),
    req('GET user override: not allowed yet', 'GET', OV + '/user', status(200) + t(
        'allowed is false by default', "pm.expect(pm.response.json()).to.include({allowed: false, exists: false});"), who=USER),
    req('PUT user override while the app does not allow it is refused', 'PUT', OV + '/user', status(403) + ERR('user_overrides_not_allowed'), who=USER, body={'title': 'Mine'}),
    req('PATCH the hybrid app: allowUserOverrides (OpenRegister)', 'PATCH', '/index.php/apps/openregister/api/objects/buildiq/built-app/{{hybrid_uuid}}', status(200) + t(
        'flag stored', "pm.expect(pm.response.json().allowUserOverrides).to.eql(true);"), body={'allowUserOverrides': True}),
    req('PUT user override (anonymous) is refused', 'PUT', OV + '/user', REFUSED_ANON, who=None, body={'title': 'Anon'}),
    req('PUT user override that blanks the app is refused', 'PUT', OV + '/user', status(422) + ERR('app_blanking_delta'), who=USER, body={'pages': []}),
    req('PUT user override as the user', 'PUT', OV + '/user', status(200) + t(
        'owned by the caller', "const b = pm.response.json();",
        "pm.expect(b.owner).to.eql(pm.collectionVariables.get('user_name'));", "pm.expect(b.versionUuid).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('user_delta_uuid', b.versionUuid);"), who=USER, body={'title': 'Mine'}),
    req('GET user override as the user reads it back', 'GET', OV + '/user', status(200) + t(
        'the delta as sent', "pm.expect(pm.response.json()).to.include({allowed: true, exists: true});",
        "pm.expect(pm.response.json().manifestDelta).to.eql({title: 'Mine'});"), who=USER),
    req('GET user override as admin does not see the user\'s delta', 'GET', OV + '/user', status(200) + t(
        'owner-scoped', "pm.expect(pm.response.json().exists).to.eql(false);", "pm.expect(pm.response.json().manifestDelta).to.eql({});")),
    req('GET user-deltas as admin lists the user, not the delta body', 'GET', OV + '/user-deltas', status(200) + t(
        'one override, metadata only', "const b = pm.response.json();", "pm.expect(b.total).to.eql(1);",
        "pm.expect(b.overrides[0].owner).to.eql(pm.collectionVariables.get('user_name'));",
        "pm.expect(b.overrides[0].versionUuid).to.eql(pm.collectionVariables.get('user_delta_uuid'));",
        "pm.expect(b.overrides[0]).to.not.have.property('manifestDelta');")),
    req('GET user-deltas as the user is refused', 'GET', OV + '/user-deltas', status(403) + ERR('forbidden'), who=USER),
    req('DELETE user override as the user', 'DELETE', OV + '/user', status(200) + t(
        'cleared', "pm.expect(pm.response.json()).to.eql({appId: 'newman-ovr-' + pm.collectionVariables.get('run'), cleared: true});"), who=USER),
    req('GET user override after the clear', 'GET', OV + '/user', status(200) + t(
        'gone', "pm.expect(pm.response.json().exists).to.eql(false);"), who=USER),
    req('GET user-deltas is empty again', 'GET', OV + '/user-deltas', status(200) + t(
        'none', "pm.expect(pm.response.json().total).to.eql(0);")),
    req('DELETE the admin override removes the hybrid app', 'DELETE', OV, status(200) + t(
        'cleared', "pm.expect(pm.response.json().cleared).to.eql(true);")),
    req('GET user override: no app any more', 'GET', OV + '/user', status(200) + t(
        'not allowed', "pm.expect(pm.response.json()).to.include({allowed: false, exists: false});"), who=USER),
]})

PL = P + '/page-layouts'
PLQ = PL + '?register=newman-reg-{{run}}&schema=newman-schema-{{run}}'
LAYOUT = '{"targetApp": "buildiq", "register": "newman-reg-{{run}}", "schema": "newman-schema-{{run}}", "status": "draft", "name": "%s"%s}'
folders.append({'name': '90 page layout: save, list, rename, re-cut refusals', 'item': [
    req('GET page-layouts without a scope is refused', 'GET', PL, status(400) + ERR('missing_scope')),
    req('GET page-layouts (non-admin) is refused', 'GET', PLQ, status(403), who=USER),
    req('GET page-layouts: none for a new scope', 'GET', PLQ, status(200) + t(
        'empty', "pm.expect(pm.response.json()).to.eql({items: [], total: 0});")),
    req('PUT page-layouts without register and schema is refused', 'PUT', PL, status(422) + ERR('refused'), body={'targetApp': 'buildiq', 'status': 'draft'}),
    req('PUT page-layouts (non-admin) is refused', 'PUT', PL, status(403), who=USER, body=LAYOUT % ('Nope', '')),
    req('PUT page-layouts saves a whole layout and returns its id', 'PUT', PL, status(200) + t(
        'stored with an id, no warnings', "const b = pm.response.json();",
        "pm.expect(b.layout.name).to.eql('Newman layout');", "pm.expect(b.layout.id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.expect(b.warnings).to.eql([]);", "pm.collectionVariables.set('layout_id', b.layout.id);"), body=LAYOUT % ('Newman layout', '')),
    req('GET page-layouts lists it under that id', 'GET', PLQ, status(200) + t(
        'one layout', "const b = pm.response.json();", "pm.expect(b.total).to.eql(1);",
        "pm.expect(b.items[0].id).to.eql(pm.collectionVariables.get('layout_id'));", "pm.expect(b.items[0].name).to.eql('Newman layout');")),
    req('PUT page-layouts with the id renames it', 'PUT', PL, status(200) + t(
        'same id', "pm.expect(pm.response.json().layout.id).to.eql(pm.collectionVariables.get('layout_id'));"),
        body=LAYOUT % ('Newman layout renamed', ', "id": "{{layout_id}}"')),
    req('GET page-layouts shows the new name, still one layout', 'GET', PLQ, status(200) + t(
        'renamed in place', "const b = pm.response.json();", "pm.expect(b.total).to.eql(1);", "pm.expect(b.items[0].name).to.eql('Newman layout renamed');")),
    req('POST recut of a whole layout is refused', 'POST', PL + '/{{layout_id}}/recut', status(422) + ERR('refused') + t(
        'nothing to re-cut', "pm.expect(pm.response.json().message).to.include('not an override');"), body={}),
    req('POST recut of an unknown layout is 404', 'POST', PL + '/00000000-0000-4000-8000-000000000000/recut', status(404) + ERR('not_found'), body={}),
    req('POST recut (non-admin) is refused', 'POST', PL + '/{{layout_id}}/recut', status(403), who=USER, body={}),
    req('DELETE the layout (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/pageLayout/{{layout_id}}', status(200, 204)),
    req('GET page-layouts: gone', 'GET', PLQ, status(200) + t('empty again', "pm.expect(pm.response.json().total).to.eql(0);")),
]})

# Part 4 (cov-newman-5, 10 Dec 2026): registration forms on a seeded target, the one-step journey of a form,
# the journey designer and the page designer's destination check.
ORA = '/index.php/apps/openregister/api'
RF = P + '/registration-forms'
FREG, FSCH = 'newman-freg-{{run}}', 'newman-ftarget-{{run}}'
RFQ = RF + '?register=' + FREG + '&schema=' + FSCH
FORM = ('{"targetApp": "buildiq", "register": "' + FREG + '", "schema": "' + FSCH + '", "typeProperty": "kind", "typeValue": "permit", '
        '"channelProperty": "channel", "audience": "client", "channel": "web", "sections": [{"name": "main"}], %s}')
GOOD_FIELDS = '"fields": [{"name": "title", "section": "main", "type": "string"}]'
REFUSED = lambda part: status(422) + ERR('refused') + t('the refusal says why', "pm.expect(pm.response.json().message).to.include(%s);" % json.dumps(part))
ADMIN_ONLY = status(403) + t('an admin setting', "pm.expect(pm.response.json().message).to.include('must be an admin');")
WRITE = ('{"as": "submission", "register": "' + FREG + '", "schema": "' + FSCH + '", "mapping": {"fields": [{"field": "%s", "property": "%s", "type": "string"}], "fixed": {}}}')
JOURNEY = '{"journey": {%s"title": "%s", "status": "draft", "access": "authenticated", "steps": [{"id": "s1", "type": "form", "title": "Step", "writes": [%s]}]}}'
J_OK = JOURNEY % ('', 'Newman journey', WRITE % ('title', 'title'))
J_BAD = JOURNEY % ('', 'Newman journey', WRITE % ('nope', 'nope'))
J_RENAMED = JOURNEY % ('"id": "{{journey_id}}", ', 'Newman journey renamed', WRITE % ('title', 'title'))
DC = P + '/forms/destination-check'
PAGE = ('{"appSlug": "newman-dc-{{run}}", "manifest": {"pages": [{"id": "apply", "type": "form", "route": "/apply", "title": "Apply", "config": '
        '{"destination": {"register": "' + FREG + '", "schema": "' + FSCH + '"}, "fields": [{"key": "%s", "name": "%s", "type": "string"}]}}, '
        '{"id": "home", "type": "index", "config": {}}]}}')
CODES = lambda *codes: t('the findings name ' + ', '.join(codes), "const codes = pm.response.json().findings.map(f => f.code);",
                         *["pm.expect(codes).to.include('%s');" % c for c in codes])
folders.append({'name': '100 registration form: target, draft with findings, publish, one default, journey', 'item': [
    req('POST a target schema (OpenRegister)', 'POST', ORA + '/schemas', status(200, 201) + t(
        'stored with an id', "pm.collectionVariables.set('form_schema_id', pm.response.json().id);"),
        pre="if (!pm.collectionVariables.get('run')) { pm.collectionVariables.set('run', String(Date.now() % 100000000)); }",
        body='{"title": "Newman form target {{run}}", "slug": "' + FSCH + '", "required": ["title"], "properties": {"title": {"type": "string"}, '
             '"channel": {"type": "string", "enum": ["web", "counter"]}, "kind": {"type": "string"}, "amount": {"type": "integer", "maximum": 10}}}'),
    req('POST a target register holding it (OpenRegister)', 'POST', ORA + '/registers', status(200, 201) + t(
        'stored with the schema', "const r = pm.response.json();", "pm.expect(r.schemas.map(String)).to.include(String(pm.collectionVariables.get('form_schema_id')));",
        "pm.collectionVariables.set('form_register_id', r.id);"),
        body='{"title": "Newman form register {{run}}", "slug": "' + FREG + '", "schemas": [{{form_schema_id}}]}'),
    req('GET registration-forms/target without a scope is refused', 'GET', RF + '/target', status(400) + ERR('missing_scope')),
    req('GET registration-forms/target (non-admin) is refused', 'GET', RF + '/target?register=' + FREG + '&schema=' + FSCH, ADMIN_ONLY, who=USER),
    req('GET registration-forms/target (anonymous) is refused', 'GET', RF + '/target?register=' + FREG + '&schema=' + FSCH, REFUSED_ANON, who=None),
    req('GET registration-forms/target names the properties and the channels', 'GET', RF + '/target?register=' + FREG + '&schema=' + FSCH + '&channelProperty=channel', status(200) + t(
        'read from the schema', "const b = pm.response.json();",
        "pm.expect(b.properties).to.have.members(['title', 'channel', 'kind', 'amount']);",
        "pm.expect(b.channels).to.eql(['web', 'counter']);", "pm.expect(b.note).to.eql(null);")),
    req('GET registration-forms/target for a schema the register lacks', 'GET', RF + '/target?register=' + FREG + '&schema=newman-missing', status(200) + t(
        'nothing read, and the note says why', "const b = pm.response.json();",
        "pm.expect(b.properties).to.eql(null);", "pm.expect(b.channels).to.eql(null);", "pm.expect(b.note).to.include('holds no schema called');")),
    req('GET registration-forms without a scope is refused', 'GET', RF, status(400) + ERR('missing_scope')),
    req('GET registration-forms (non-admin) is refused', 'GET', RFQ, ADMIN_ONLY, who=USER),
    req('GET registration-forms: none for a new target', 'GET', RFQ, status(200) + t(
        'empty', "pm.expect(pm.response.json()).to.eql({items: [], total: 0});")),
    req('PUT registration-forms with a list body is refused', 'PUT', RF, status(422) + ERR('invalid_form'), body='[1, 2]'),
    req('PUT registration-forms without register and schema is refused', 'PUT', RF, REFUSED('which register and schema'), body={'name': 'Nope', 'audience': 'client'}),
    req('PUT registration-forms without a name is refused', 'PUT', RF, REFUSED('needs a name'), body=FORM % '"status": "draft"'),
    req('PUT registration-forms for an unknown audience is refused', 'PUT', RF, REFUSED('Unknown audience'),
        body=(FORM % '"name": "Nope", "status": "draft"').replace('"audience": "client"', '"audience": "martians"')),
    req('PUT registration-forms with a field in an undeclared section is refused', 'PUT', RF, REFUSED('which it does not declare'),
        body=FORM % '"name": "Nope", "status": "draft", "fields": [{"name": "title", "section": "elsewhere"}]'),
    req('PUT registration-forms on a channel the target does not accept is refused', 'PUT', RF, REFUSED('It accepts: web, counter'),
        body=(FORM % '"name": "Nope", "status": "draft"').replace('"channel": "web"', '"channel": "fax"')),
    req('PUT registration-forms with a fee but no sign-in level is refused', 'PUT', RF, REFUSED('needs sign-in at level substantial'),
        body=FORM % '"name": "Nope", "status": "draft", "fee": {"amount": 12.5, "currency": "EUR", "description": "Leges"}'),
    req('PUT registration-forms open to anyone that asks a sign-in level is refused', 'PUT', RF, REFUSED('choose one of the two'),
        body=FORM % '"name": "Nope", "status": "draft", "isPublic": true, "minTrust": "high"'),
    req('PUT registration-forms (non-admin) is refused', 'PUT', RF, ADMIN_ONLY, who=USER, body=FORM % '"name": "Nope", "status": "draft"'),
    req('PUT registration-forms (anonymous) is refused', 'PUT', RF, REFUSED_ANON, who=None, body=FORM % '"name": "Nope", "status": "draft"'),
    req('PUT registration-forms saves a draft with its findings and returns its id', 'PUT', RF, status(200) + t(
        'stored with an id', "const b = pm.response.json();", "pm.expect(b.form.id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.expect(b.form.status).to.eql('draft');", "pm.collectionVariables.set('form_id', b.form.id);") + t(
        'the unknown field is a finding on that field', "const f = pm.response.json().findings;",
        "pm.expect(f.some(x => x.field === 'nosuch' && x.code === 'property-unknown')).to.be.true;"),
        body=FORM % '"name": "Newman permit", "status": "draft", "fields": [{"name": "title", "section": "main", "type": "string"}, {"name": "nosuch", "section": "main"}]'),
    req('GET registration-forms lists the draft under that id', 'GET', RFQ, status(200) + t(
        'one draft', "const b = pm.response.json();", "pm.expect(b.total).to.eql(1);",
        "pm.expect(b.items[0].id).to.eql(pm.collectionVariables.get('form_id'));", "pm.expect(b.items[0].status).to.eql('draft');")),
    req('PUT publishing it while the destination refuses it is refused', 'PUT', RF, status(422) + ERR('destination_findings') + CODES('property-unknown', 'required-unmapped'),
        body=FORM % '"id": "{{form_id}}", "name": "Newman permit", "status": "published", "fields": [{"name": "nosuch", "section": "main"}]'),
    req('GET registration-forms: the refused publish stored nothing', 'GET', RFQ, status(200) + t(
        'still the draft', "const b = pm.response.json();", "pm.expect(b.total).to.eql(1);", "pm.expect(b.items[0].status).to.eql('draft');",
        "pm.expect(b.items[0].fields.map(f => f.name)).to.include('nosuch');")),
    req('PUT publishing it as the default once it fits', 'PUT', RF, status(200) + t(
        'same id, no findings', "const b = pm.response.json();", "pm.expect(b.form.id).to.eql(pm.collectionVariables.get('form_id'));",
        "pm.expect(b.findings).to.eql([]);"),
        body=FORM % ('"id": "{{form_id}}", "name": "Newman permit", "status": "published", "isDefault": true, ' + GOOD_FIELDS)),
    req('PUT a second form with the same name is refused', 'PUT', RF, REFUSED('already exists for this type'),
        body=FORM % ('"name": "Newman permit", "status": "draft", ' + GOOD_FIELDS)),
    req('PUT a second published default on the same channel is refused', 'PUT', RF, REFUSED('is already the default client form on channel web'),
        body=FORM % ('"name": "Newman permit two", "status": "published", "isDefault": true, ' + GOOD_FIELDS)),
    req('GET registration-forms: one published default', 'GET', RFQ, status(200) + t(
        'published in place', "const b = pm.response.json();", "pm.expect(b.total).to.eql(1);",
        "pm.expect(b.items[0]).to.include({status: 'published', isDefault: true, name: 'Newman permit'});",
        "pm.expect(b.items[0].fields.map(f => f.name)).to.eql(['title']);")),
    req('POST registration-forms/{id}/journey with a destination that is not an object is refused', 'POST', RF + '/{{form_id}}/journey', status(400) + ERR('invalid_destination'), body={'destination': 'elsewhere'}),
    req('POST registration-forms/{id}/journey for an unknown form is 404', 'POST', RF + '/00000000-0000-4000-8000-000000000000/journey', status(404) + ERR('form_not_found'), body={}),
    req('POST registration-forms/{id}/journey (non-admin) is refused', 'POST', RF + '/{{form_id}}/journey', ADMIN_ONLY, who=USER, body={}),
    req('POST registration-forms/{id}/journey (anonymous) is refused', 'POST', RF + '/{{form_id}}/journey', REFUSED_ANON, who=None, body={}),
    req('POST registration-forms/{id}/journey into a schema the register lacks is refused', 'POST', RF + '/{{form_id}}/journey', status(422) + ERR('journey_refused') + CODES('destination-unchecked'),
        body='{"destination": {"register": "' + FREG + '", "schema": "newman-missing"}}'),
    req('POST registration-forms/{id}/journey authors the one-step journey', 'POST', RF + '/{{form_id}}/journey', status(200) + t(
        'one form step writing the form into its target', "const b = pm.response.json();",
        "pm.expect(b.journeyRef).to.match(/^[0-9a-f-]{36}$/);", "pm.expect(b.journey.id).to.eql(b.journeyRef);",
        "pm.expect(b.journey).to.include({title: 'Newman permit', status: 'published', access: 'authenticated', sourceForm: pm.collectionVariables.get('form_id')});",
        "const step = b.journey.steps[0];", "pm.expect(b.journey.steps).to.have.length(1);",
        "pm.expect(step.formId).to.eql(pm.collectionVariables.get('form_id'));",
        "pm.expect(step.writes[0].schema).to.eql('newman-ftarget-' + pm.collectionVariables.get('run'));",
        "pm.expect(step.writes[0].mapping.fixed).to.eql({kind: 'permit'});",
        "pm.collectionVariables.set('form_journey_id', b.journeyRef);"), body={}),
    req('POST registration-forms/{id}/journey again answers the same journey', 'POST', RF + '/{{form_id}}/journey', status(200) + t(
        'no second journey', "pm.expect(pm.response.json().journeyRef).to.eql(pm.collectionVariables.get('form_journey_id'));"), body={}),
    req('POST journeys/check without a journey is refused', 'POST', P + '/journeys/check', status(400) + ERR('invalid_journey'), body={'steps': []}),
    req('POST journeys/check (non-admin) is refused', 'POST', P + '/journeys/check', ADMIN_ONLY, who=USER, body=J_OK),
    req('POST journeys/check accepts a write that fits', 'POST', P + '/journeys/check', status(200) + t(
        'accepted', "pm.expect(pm.response.json()).to.eql({accepted: true, findings: []});"), body=J_OK),
    req('POST journeys/check names what does not fit', 'POST', P + '/journeys/check', status(200) + t(
        'not accepted', "pm.expect(pm.response.json().accepted).to.eql(false);") + CODES('property-unknown', 'required-unmapped') + t(
        'each finding names its step and write', "pm.response.json().findings.forEach(f => pm.expect(f).to.include({step: 's1', write: 'submission'}));"), body=J_BAD),
    req('POST journeys/check: writes that are not a list', 'POST', P + '/journeys/check', status(200) + CODES('writes-invalid'),
        body={'journey': {'title': 'Newman', 'steps': [{'id': 's1', 'writes': 'none'}]}}),
    req('POST journeys refuses a journey whose write does not fit', 'POST', P + '/journeys', status(422) + ERR('journey_refused') + CODES('property-unknown'), body=J_BAD),
    req('POST journeys (non-admin) is refused', 'POST', P + '/journeys', ADMIN_ONLY, who=USER, body=J_OK),
    req('POST journeys (anonymous) is refused', 'POST', P + '/journeys', REFUSED_ANON, who=None, body=J_OK),
    req('POST journeys saves a journey and returns its id', 'POST', P + '/journeys', status(200) + t(
        'stored with an id', "const b = pm.response.json();", "pm.expect(b.id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.expect(b.journey.title).to.eql('Newman journey');", "pm.collectionVariables.set('journey_id', b.id);"), body=J_OK),
    req('POST journeys with its id renames it in place', 'POST', P + '/journeys', status(200) + t(
        'same id', "pm.expect(pm.response.json().id).to.eql(pm.collectionVariables.get('journey_id'));"), body=J_RENAMED),
    req('GET the journey (OpenRegister) carries the new title', 'GET', '/index.php/apps/openregister/api/objects/buildiq/journey/{{journey_id}}', status(200) + t(
        'renamed, one step', "const j = pm.response.json();", "pm.expect(j.title).to.eql('Newman journey renamed');", "pm.expect(j.steps).to.have.length(1);")),
    req('POST forms/destination-check without a manifest is refused', 'POST', DC, status(400) + ERR('invalid_manifest'), body={'appSlug': 'newman-dc', 'manifest': 'none'}),
    req('POST forms/destination-check (non-admin, not an editor) is refused', 'POST', DC, status(403) + ERR('forbidden'), who=USER, body=PAGE % ('title', 'title')),
    req('POST forms/destination-check (anonymous) is refused', 'POST', DC, REFUSED_ANON, who=None, body=PAGE % ('title', 'title')),
    req('POST forms/destination-check accepts a form page that fits', 'POST', DC, status(200) + t(
        'accepted', "pm.expect(pm.response.json()).to.eql({accepted: true, findings: []});"), body=PAGE % ('title', 'title')),
    req('POST forms/destination-check marks each finding on its page', 'POST', DC, status(200) + t(
        'not accepted, on page apply', "const b = pm.response.json();", "pm.expect(b.accepted).to.eql(false);",
        "b.findings.forEach(f => pm.expect(f).to.include({page: 'apply', pageIndex: 0}));") + CODES('property-unknown', 'required-unmapped'), body=PAGE % ('nope', 'nope')),
    req('DELETE the saved journey (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/journey/{{journey_id}}', status(200, 204)),
    req('DELETE the form journey (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/journey/{{form_journey_id}}', status(200, 204)),
    req('DELETE the form (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/registrationForm/{{form_id}}', status(200, 204)),
    req('GET registration-forms: gone', 'GET', RFQ, status(200) + t('empty again', "pm.expect(pm.response.json().total).to.eql(0);")),
    req('DELETE the target register (OpenRegister)', 'DELETE', ORA + '/registers/{{form_register_id}}', status(200, 204)),
    req('DELETE the target schema (OpenRegister)', 'DELETE', ORA + '/schemas/{{form_schema_id}}', status(200, 204)),
]})

# Part 5 (cov-newman-5, 10 Dec 2026): a zip export of an own app, queued, run, downloaded and read back.
XSLUG = 'newman-export-{{run}}'
XS = P + '/applications/' + XSLUG + '/exports'
XJ = P + '/exports/{{export_uuid}}'
XAPP = P + '/applications/{{export_app_uuid}}'
folders.append({'name': '110 export: queue, run, download a zip of an own app', 'item': [
    req('POST applications/wizard creates the app to export', 'POST', P + '/applications/wizard', status(201) + t(
        'the new app has a uuid', "const id = pm.response.json().applicationUuid;", "pm.expect(id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('export_app_uuid', id);"),
        pre="if (!pm.collectionVariables.get('run')) { pm.collectionVariables.set('run', String(Date.now() % 100000000)); }",
        body='{"name": "Newman export {{run}}", "slug": "' + XSLUG + '", "description": "Seeded by buildiq-api-flows", "preset": "dev-staging-prod", "versions": []}'),
    req('GET exports/server-requirements names what a server bundle needs', 'GET', P + '/exports/server-requirements', status(200) + t(
        'nextcloud, openregister, php and database', "pm.expect(pm.response.json()).to.include.keys('nextcloud', 'openregister', 'php', 'database');")),
    req('POST exports without a version is refused', 'POST', XS, status(422) + t(
        'the version is required', "pm.expect(pm.response.json().error).to.eql('applicationVersion is required.');"), body={'target': 'zip'}),
    req('POST exports with a version slug is refused', 'POST', XS, status(422) + t(
        'a semver is asked', "pm.expect(pm.response.json().error).to.include('must be a semver');"), body={'target': 'zip', 'applicationVersion': 'development'}),
    req('POST exports to an unknown target is refused', 'POST', XS, status(422) + t(
        'the targets are named', "pm.expect(pm.response.json().error).to.include('zip, server or github');"), body={'target': 'ftp', 'applicationVersion': '1.0.0'}),
    req('POST exports of an unknown app is refused', 'POST', P + '/applications/newman-missing-app/exports', status(422) + t(
        'unknown application', "pm.expect(pm.response.json().error).to.include('Unknown application');"), body={'target': 'zip', 'applicationVersion': '1.0.0'}),
    req('POST exports (non-admin, no role on the app) is refused', 'POST', XS, status(403) + t(
        'forbidden', "pm.expect(pm.response.json().error).to.eql('Forbidden.');"), who=USER, body={'target': 'zip', 'applicationVersion': '1.0.0'}),
    req('POST exports (anonymous) is refused', 'POST', XS, REFUSED_ANON, who=None, body={'target': 'zip', 'applicationVersion': '1.0.0'}),
    req('POST exports queues a zip export', 'POST', XS, status(202) + t(
        'a job uuid', "const id = pm.response.json().uuid;", "pm.expect(id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('export_uuid', id);"), body={'target': 'zip', 'applicationVersion': '1.0.0', 'githubPat': 'never-stored'}),
    req('POST exports/{uuid}/run (non-admin) does not see the job', 'POST', XJ + '/run', status(404) + t(
        'unknown to them', "pm.expect(pm.response.json().error).to.eql('Unknown export job.');"), who=USER, body={}),
    req('POST exports/{uuid}/run builds the archive', 'POST', XJ + '/run', status(200) + t(
        'started', "pm.expect(pm.response.json()).to.eql({started: true});"), body={}),
    req('POST exports/{uuid}/run again is a conflict', 'POST', XJ + '/run', status(409) + t(
        'not started twice', "pm.expect(pm.response.json()).to.eql({started: false});"), body={}),
    req('GET the job (OpenRegister) succeeded and kept no token', 'GET', '/index.php/apps/openregister/api/objects/buildiq/export-job/{{export_uuid}}', status(200) + t(
        'succeeded for this app and version', "const j = pm.response.json();",
        "pm.expect(j).to.include({status: 'succeeded', target: 'zip', applicationVersion: '1.0.0', requestedBy: pm.collectionVariables.get('admin_user')});",
        "pm.expect(j.applicationUuid).to.eql(pm.collectionVariables.get('export_app_uuid'));",
        "pm.expect(j.downloadUrl).to.include('/api/exports/' + pm.collectionVariables.get('export_uuid') + '/download');",
        "pm.expect(j.log.join(' ')).to.match(/Exported \\d+ pages/);",
        "pm.expect(JSON.stringify(j)).to.not.include('never-stored');")),
    req('GET exports/{uuid}/download is the zip', 'GET', XJ + '/download', status(200) + t(
        'a zip attachment named after the job', "pm.expect(pm.response.headers.get('Content-Type')).to.include('application/zip');",
        "pm.expect(pm.response.headers.get('Content-Disposition')).to.include(pm.collectionVariables.get('export_uuid') + '.zip');",
        "pm.expect(pm.response.stream.slice(0, 2).toString()).to.eql('PK');",
        "pm.expect(pm.response.responseSize).to.be.above(1000);")),
    req('GET exports/{uuid}/download (non-admin) does not see the job', 'GET', XJ + '/download', status(404), who=USER),
    req('GET exports/{uuid}/download (anonymous) is refused', 'GET', XJ + '/download', status(401), who=None),
    req('DELETE the export job (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/export-job/{{export_uuid}}', status(200, 204)),
    req('DELETE the exported app with its data', 'DELETE', XAPP + '?deleteData=true', status(200) + t(
        'deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")),
]})

# Part 6 (cov-newman-5, 10 Dec 2026): the setup wizard. Only idempotent choices: dataset "none", template seeding
# that skips what is present, skipping demo data. Loading the example dataset writes records and is left out.
SU = P + '/setup'
folders.append({'name': '120 setup wizard: status, dataset choice, template seeding, skip demo data', 'item': [
    req('GET setup/status (non-admin) is refused', 'GET', SU + '/status', ADMIN_ONLY, who=USER),
    req('GET setup/status (anonymous) is refused', 'GET', SU + '/status', REFUSED_ANON, who=None),
    req('GET setup/status reports the wizard', 'GET', SU + '/status', status(200) + t(
        'version 1, completed, the four steps', "const b = pm.response.json();",
        "pm.expect(b).to.include({version: 1, completed: true});",
        "pm.expect(b.steps).to.have.all.keys('welcome', 'demo-data', 'store', 'done');",
        "pm.expect(b.steps.welcome.done).to.eql(true);", "pm.expect(b.steps.done.done).to.eql(true);") + t(
        'the datasets on offer', "const ids = pm.response.json().datasets.map(d => d.id);",
        "pm.expect(ids).to.include.members(['none', 'demo']);",
        "pm.response.json().datasets.forEach(d => pm.expect(d).to.include.keys('label', 'description', 'objectCount'));")),
    req('POST setup/config with an unknown dataset is refused', 'POST', SU + '/config', status(400) + t(
        'named', "pm.expect(pm.response.json()).to.eql({success: false, message: 'No dataset is called \"newman-missing\".'});"), body={'demo_dataset': 'newman-missing'}),
    req('POST setup/config (non-admin) is refused', 'POST', SU + '/config', ADMIN_ONLY, who=USER, body={'demo_dataset': 'none'}),
    req('POST setup/config picks the dataset none', 'POST', SU + '/config', status(200) + t(
        'saved', "pm.expect(pm.response.json()).to.eql({success: true});"), body={'demo_dataset': 'none'}),
    req('GET setup/status: the demo-data step is done', 'GET', SU + '/status', status(200) + t(
        'decided', "pm.expect(pm.response.json().steps['demo-data'].done).to.eql(true);")),
    req('POST setup/action of an unknown action is 404', 'POST', SU + '/action/newman-missing', status(404) + t(
        'named', "pm.expect(pm.response.json()).to.eql({success: false, message: 'Unknown setup action: newman-missing'});"), body={}),
    req('POST setup/action (non-admin) is refused', 'POST', SU + '/action/seed-templates', ADMIN_ONLY, who=USER, body={}),
    req('POST setup/action (anonymous) is refused', 'POST', SU + '/action/seed-templates', REFUSED_ANON, who=None, body={}),
    req('POST setup/action/load-demo-data with an unknown dataset is refused', 'POST', SU + '/action/load-demo-data', status(400) + t(
        'named', "pm.expect(pm.response.json().message).to.eql('No dataset is called \"newman-missing\".');"), body={'dataset': 'newman-missing'}),
    req('POST setup/action/load-demo-data with dataset none loads nothing', 'POST', SU + '/action/load-demo-data', status(200) + t(
        'nothing loaded', "pm.expect(pm.response.json()).to.eql({success: true, message: 'No example data was loaded.'});"), body={'dataset': 'none'}),
    req('POST setup/action/seed-templates seeds the templates', 'POST', SU + '/action/seed-templates', status(200) + t(
        'no errors, every template accounted for', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.detail.errors).to.eql([]);",
        "const total = b.detail.seeded + b.detail.updated + b.detail.skipped;", "pm.expect(total).to.be.above(0);",
        "pm.collectionVariables.set('template_total', String(total));"), body={}),
    req('POST setup/action/seed-templates again skips them all', 'POST', SU + '/action/seed-templates', status(200) + t(
        'nothing new', "const d = pm.response.json().detail;", "pm.expect(d.seeded).to.eql(0);", "pm.expect(d.updated).to.eql(0);",
        "pm.expect(d.skipped).to.eql(Number(pm.collectionVariables.get('template_total', 'versions_app_uuid', 'base_layout_id', 'override_layout_id', 'wrappers_app_uuid')));"), body={}),
    req('GET setup/status: the templates are seeded', 'GET', SU + '/status', status(200) + t(
        'seeded', "pm.expect(pm.response.json().templatesSeeded).to.eql(true);")),
    req('POST setup/action/skip-demo-data', 'POST', SU + '/action/skip-demo-data', status(200) + t(
        'skipped', "pm.expect(pm.response.json()).to.eql({success: true, message: 'No example data was loaded.'});"), body={}),
]})

# Part 7 (cov-newman-5, 10 Dec 2026): a version created and deleted by slug on an own app (buildiq#2319: a slug
# the app already has is 409 slug_taken; before it a second version with the same slug was stored).
VSLUG = 'newman-versions-{{run}}'
VS = P + '/applications/' + VSLUG + '/versions'
VMAN = {'version': '1.0.0', 'menu': [{'id': 'dashboard', 'label': 'Dashboard', 'route': 'Dashboard', 'order': 10}],
        'pages': [{'id': 'Dashboard', 'route': '/', 'type': 'index', 'title': 'Dashboard', 'config': {}}]}
folders.append({'name': '130 versions: create and delete a version by slug', 'item': [
    req('POST applications/wizard creates the app', 'POST', P + '/applications/wizard', status(201) + t(
        'the new app has a uuid', "const id = pm.response.json().applicationUuid;", "pm.expect(id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('versions_app_uuid', id);"),
        pre="if (!pm.collectionVariables.get('run')) { pm.collectionVariables.set('run', String(Date.now() % 100000000)); }",
        body='{"name": "Newman versions {{run}}", "slug": "' + VSLUG + '", "description": "Seeded by buildiq-api-flows", "preset": "dev-staging-prod", "versions": []}'),
    req('POST versions of an unknown app is 404', 'POST', P + '/applications/newman-missing-app/versions', status(404) + ERR('not_found'), body={'slug': 'hotfix', 'manifest': VMAN}),
    req('POST versions (non-admin, no role on the app) is refused', 'POST', VS, NOT_OWNER, who=USER, body={'name': 'Hotfix', 'slug': 'hotfix', 'manifest': VMAN}),
    req('POST versions (anonymous) is refused', 'POST', VS, REFUSED_ANON, who=None, body={'name': 'Hotfix', 'slug': 'hotfix', 'manifest': VMAN}),
    req('POST versions without a manifest is refused', 'POST', VS, status(422) + ERR('create_failed') + t(
        'the missing property is named', "pm.expect(pm.response.json().detail).to.include('manifest');"), body={'name': 'Hotfix', 'slug': 'hotfix'}),
    req('POST versions with a slug the app already has is refused', 'POST', VS, status(409) + ERR('slug_taken') + t(
        'the slug is named', "pm.expect(pm.response.json().detail).to.include('already has a version called staging');"),
        body={'name': 'Second staging', 'slug': 'staging', 'manifest': VMAN}),
    req('POST versions creates hotfix on the production register', 'POST', VS, status(201) + t(
        'a draft of this app', "const v = pm.response.json();", "pm.expect(v).to.include({slug: 'hotfix', name: 'Hotfix', status: 'draft'});",
        "pm.expect(v.application).to.eql(pm.collectionVariables.get('versions_app_uuid', 'base_layout_id', 'override_layout_id', 'wrappers_app_uuid'));",
        "pm.expect(v.register).to.eql('openbuild-newman-versions-' + pm.collectionVariables.get('run') + '-production');",
        "pm.expect(v.manifest.pages[0].id).to.eql('Dashboard');"), body={'name': 'Hotfix', 'slug': 'hotfix', 'manifest': VMAN}),
    req('POST versions with the same slug again is refused', 'POST', VS, status(409) + ERR('slug_taken'), body={'name': 'Hotfix', 'slug': 'hotfix', 'manifest': VMAN}),
    req('GET versions lists hotfix once', 'GET', VS, status(200) + t(
        'four versions, one hotfix', "const s = pm.response.json().map(v => v.slug);",
        "pm.expect(s.filter(x => x === 'hotfix')).to.have.length(1);", "pm.expect(s).to.have.members(['development', 'staging', 'production', 'hotfix']);")),
    req('DELETE a version without a strategy is refused', 'DELETE', VS + '/hotfix', status(400) + ERR('missing_strategy')),
    req('DELETE a version with an unknown strategy is refused', 'DELETE', VS + '/hotfix?strategy=newman-missing', status(400) + ERR('invalid_strategy')),
    req('DELETE a version (non-admin) is refused', 'DELETE', VS + '/hotfix?strategy=delete-now', NOT_OWNER, who=USER),
    req('DELETE the production version is refused', 'DELETE', VS + '/production?strategy=delete-now', status(422) + ERR('delete_failed') + t(
        'it is production', "pm.expect(pm.response.json().detail).to.include('it is the production version');")),
    req('DELETE hotfix', 'DELETE', VS + '/hotfix?strategy=delete-now', status(204)),
    req('DELETE hotfix again is 404', 'DELETE', VS + '/hotfix?strategy=delete-now', status(404) + ERR('not_found')),
    req('GET versions: hotfix is gone', 'GET', VS, status(200) + t(
        'the three of the preset', "pm.expect(pm.response.json().map(v => v.slug)).to.have.members(['development', 'staging', 'production']);")),
    req('DELETE the app with its data', 'DELETE', P + '/applications/{{versions_app_uuid}}?deleteData=true', status(200) + t(
        'deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")),
]})

# Part 8 (cov-newman-5, 10 Dec 2026): a screen override on a published base, its orphaned paths, and the re-cut.
OSC = '"targetApp": "buildiq", "register": "newman-ov-reg-{{run}}", "schema": "newman-ov-schema-{{run}}", "status": "published"'
OLQ = PL + '?register=newman-ov-reg-{{run}}&schema=newman-ov-schema-{{run}}'
OVR = '{' + OSC + ', "name": "Newman override", "audience": %s, "layoutDelta": {"tabs": {"newman-tab": {"label": "Mine"}}}}'
folders.append({'name': '140 page layout override: orphaned paths, re-cut', 'item': [
    req('PUT page-layouts publishes a whole base layout', 'PUT', PL, status(200) + t(
        'stored with an id', "const b = pm.response.json();", "pm.expect(b.layout.id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('base_layout_id', b.layout.id);"),
        pre="if (!pm.collectionVariables.get('run')) { pm.collectionVariables.set('run', String(Date.now() % 100000000)); }",
        body='{' + OSC + ', "name": "Newman base"}'),
    req('PUT an override for an unknown audience kind is refused', 'PUT', PL, status(422) + ERR('refused') + t(
        'the kinds are named', "pm.expect(pm.response.json().message).to.include('Unknown audience kind');"), body=OVR % '{"kind": "martians"}'),
    req('PUT an override for a group without saying which is refused', 'PUT', PL, status(422) + ERR('refused') + t(
        'a ref is asked', "pm.expect(pm.response.json().message).to.include('has to say which one');"), body=OVR % '{"kind": "group"}'),
    req('PUT a second whole layout for everyone is refused', 'PUT', PL, status(422) + ERR('refused') + t(
        'the base already covers it', "pm.expect(pm.response.json().message).to.include('already covers this');"), body='{' + OSC + ', "name": "Newman second base"}'),
    req('PUT an override for the admin group pins it to the base', 'PUT', PL, status(200) + t(
        'cut against the base', "const l = pm.response.json().layout;", "pm.expect(l.id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.expect(l.baseFingerprint).to.match(/^[0-9a-f]{64}$/);", "pm.expect(l.baseCutAt).to.match(/^\\d{4}-\\d\\d-\\d\\dT\\d\\d:\\d\\d:\\d\\dZ$/);",
        "pm.expect(l.maintainer).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.collectionVariables.set('override_layout_id', l.id);"), body=OVR % '{"kind": "group", "ref": "admin"}'),
    req('GET page-layouts marks the path the base does not have', 'GET', OLQ, status(200) + t(
        'the override names its orphaned path', "const b = pm.response.json();", "pm.expect(b.total).to.eql(2);",
        "const o = b.items.find(x => x.id === pm.collectionVariables.get('override_layout_id', 'wrappers_app_uuid'));",
        "pm.expect(o.orphanedPaths).to.eql(['tabs.newman-tab']);", "pm.expect(o.drifted).to.eql(false);")),
    req('POST recut (non-admin) is refused', 'POST', PL + '/{{override_layout_id}}/recut', status(403), who=USER, body={}),
    req('POST recut (anonymous) is refused', 'POST', PL + '/{{override_layout_id}}/recut', REFUSED_ANON, who=None, body={}),
    req('POST recut drops the orphaned path', 'POST', PL + '/{{override_layout_id}}/recut', status(200) + t(
        'dropped and re-pinned', "const b = pm.response.json();", "pm.expect(b.dropped).to.eql(['tabs.newman-tab']);",
        "pm.expect(b.layout.id).to.eql(pm.collectionVariables.get('override_layout_id', 'wrappers_app_uuid'));",
        "pm.expect(b.layout.status).to.eql('published');", "pm.expect(b.layout.layoutDelta).to.be.empty;"), body={}),
    req('GET page-layouts: nothing orphaned any more', 'GET', OLQ, status(200) + t(
        'clean', "const o = pm.response.json().items.find(x => x.id === pm.collectionVariables.get('override_layout_id', 'wrappers_app_uuid'));",
        "pm.expect(o.orphanedPaths).to.eql([]);")),
    req('POST recut again: nothing left to re-cut', 'POST', PL + '/{{override_layout_id}}/recut', status(422) + ERR('refused') + t(
        'not an override now', "pm.expect(pm.response.json().message).to.include('not an override');"), body={}),
    req('DELETE the override (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/pageLayout/{{override_layout_id}}', status(200, 204)),
    req('DELETE the base (OpenRegister)', 'DELETE', '/index.php/apps/openregister/api/objects/buildiq/pageLayout/{{base_layout_id}}', status(200, 204)),
    req('GET page-layouts: gone', 'GET', OLQ, status(200) + t('empty again', "pm.expect(pm.response.json().total).to.eql(0);")),
]})

# Part 9 (cov-newman-5, 10 Dec 2026): flow-wrapper sync of an app without bindings (shared-flow bindings need a
# flow engine, not seeded here).
WSLUG = 'newman-wrappers-{{run}}'
FW = P + '/applications/{{wrappers_app_uuid}}/flow-wrappers'
folders.append({'name': '150 flow wrappers: sync an app without bindings', 'item': [
    req('POST applications/wizard creates the app', 'POST', P + '/applications/wizard', status(201) + t(
        'the new app has a uuid', "const id = pm.response.json().applicationUuid;", "pm.expect(id).to.match(/^[0-9a-f-]{36}$/);",
        "pm.collectionVariables.set('wrappers_app_uuid', id);"),
        pre="if (!pm.collectionVariables.get('run')) { pm.collectionVariables.set('run', String(Date.now() % 100000000)); }",
        body='{"name": "Newman wrappers {{run}}", "slug": "' + WSLUG + '", "description": "Seeded by buildiq-api-flows", "preset": "dev-staging-prod", "versions": []}'),
    req('POST flow-wrappers of an unknown app is 404', 'POST', P + '/applications/00000000-0000-4000-8000-000000000000/flow-wrappers', status(404) + ERR('not_found'), body={}),
    req('POST flow-wrappers (non-admin, not an owner) is refused', 'POST', FW, status(403, 404) + t(
        'refused', "pm.expect(['forbidden', 'not_found']).to.include(pm.response.json().error);"), who=USER, body={}),
    req('POST flow-wrappers (anonymous) is refused', 'POST', FW, REFUSED_ANON, who=None, body={}),
    req('POST flow-wrappers on an app without bindings changes nothing', 'POST', FW, status(200) + t(
        'nothing to make or remove', "pm.expect(pm.response.json()).to.eql({flows: [], created: 0, removed: 0, failed: []});"), body={}),
    req('POST flow-wrappers again is the same', 'POST', FW, status(200) + t(
        'idempotent', "pm.expect(pm.response.json()).to.eql({flows: [], created: 0, removed: 0, failed: []});"), body={}),
    req('DELETE the app with its data', 'DELETE', P + '/applications/{{wrappers_app_uuid}}?deleteData=true', status(200) + t(
        'deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")),
    req('POST flow-wrappers of the deleted app is 404', 'POST', FW, status(404) + ERR('not_found'), body={}),
]})

coll = {
    'info': {
        'name': 'buildiq-api-flows',
        'description': 'Seeded success paths over buildiq\'s own API (cov-newman-2, 7 Dec 2026). Creates its own three-version app (newman-flows-<run>), '
                       'then walks: branch, diff, merge preview and refusals, release, history, connections; insights and health samples; '
                       'record tests that pass, then fail and hold back a release; an automation through create, compile, enable, dry-run, '
                       'disable, rename and delete; a manual automation run on a seeded record (delete while its run is pending is a 409); '
                       'publish, unpublish and delete of the app; a decision-table rule set authored, evaluated, tested and exported; a per-user override on a hybrid app (allowed, owner-scoped, listed to the admin without its body, cleared); a page layout saved, listed, renamed in place and re-cut refusals; a registration form on a seeded target (target read, every validation refusal, a draft saved with its findings, a refused publish that stores nothing, published as the one default), its one-step journey, the journey designer check/save/rename and the page designer destination check; a zip export of an own app queued, run once (a second run is a conflict), read back without the token it was sent and downloaded; the setup wizard (status, dataset none, template seeding twice, skip demo data); a version created and deleted by slug (a taken slug is 409); a screen override on a published base, its orphaned path and the re-cut that drops it; a flow-wrapper sync of an app without bindings. Every write is read back; non-admin and anonymous refusals on the real objects. '
                       'Setup/teardown as buildiq-api-read. Leaves one disabled manual automation whose flow run waits for cron.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in ('run', 'app_uuid', 'development_uuid', 'staging_uuid', 'production_uuid', 'record_test_id', 'automation_uuid', 'manual_uuid', 'message_uuid', 'rule_set_id', 'rule_case_ok', 'rule_case_bad', 'hybrid_uuid', 'user_delta_uuid', 'layout_id', 'form_schema_id', 'form_register_id', 'form_id', 'form_journey_id', 'journey_id', 'export_app_uuid', 'export_uuid', 'template_total', 'versions_app_uuid', 'base_layout_id', 'override_layout_id', 'wrappers_app_uuid')],
}
out = f'{REPO}/tests/integration/buildiq-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent=2, ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in folders), 'flow requests')
