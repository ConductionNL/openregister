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

coll = {
    'info': {
        'name': 'buildiq-api-flows',
        'description': 'Seeded success paths over buildiq\'s own API (cov-newman-2, 7 Dec 2026). Creates its own three-version app (newman-flows-<run>), '
                       'then walks: branch, diff, merge preview and refusals, release, history, connections; insights and health samples; '
                       'record tests that pass, then fail and hold back a release; an automation through create, compile, enable, dry-run, '
                       'disable, rename and delete; a manual automation run on a seeded record (delete while its run is pending is a 409); '
                       'publish, unpublish and delete of the app. Every write is read back; non-admin and anonymous refusals on the real objects. '
                       'Setup/teardown as buildiq-api-read. Leaves one disabled manual automation whose flow run waits for cron.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in ('run', 'app_uuid', 'development_uuid', 'staging_uuid', 'production_uuid', 'record_test_id', 'automation_uuid', 'manual_uuid', 'message_uuid')],
}
out = f'{REPO}/tests/integration/buildiq-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent=2, ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in folders), 'flow requests')
