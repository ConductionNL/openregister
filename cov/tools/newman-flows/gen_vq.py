"""Generate versioniq tests/postman/versioniq-api-flows.postman_collection.json (cov-newman-2, 7 Dec 2026)."""
import json, sys, uuid
sys.path.insert(0, '/tmp/claude-0/sp')
from flowlib import req, t, status, ADMIN, USER

REPO = sys.argv[1]
src = json.load(open(f'{REPO}/tests/postman/versioniq-api-read.postman_collection.json'))
SETUP, TEARDOWN = src['item'][0], src['item'][-1]
# Every Versioniq write is #[PasswordConfirmationRequired]: Nextcloud accepts it only from a login with the account
# password, never from an app password, so writes authenticate with the password; reads use the app password.
ADMIN_PW = ('{{admin_user}}', '{{admin_password}}')
USER_PW = ('{{user_name}}', '{{user_password}}')
B = '/ocs/v2.php/apps/versioniq/api'
D = "const d = pm.response.json().ocs.data;"
def ok(*lines):
    return status(200) + t('the OCS answer', D, *lines)
def refused():
    return status(403) + t('nothing is returned', "pm.expect(pm.response.json().ocs.data).to.eql([]);")
def msg(code, text):
    return status(code) + t('the message says why', f"pm.expect(pm.response.json().ocs.data.message).to.include({json.dumps(text)});")
ANON = status(401) + t('no data is returned', "pm.expect(pm.response.text()).to.not.include('newman');")
RUN = "pm.collectionVariables.set('run', String(Date.now() % 100000000));"

W = B + '/webhooks'
folders = [{'name': '10 webhook target: create, update, test, delete', 'item': [
    req('POST webhooks refuses a plain-http address', 'POST', W, msg(400, 'https address'), who=ADMIN_PW,
        body={'name': 'newman', 'url': 'http://hooks.invalid/x', 'kinds': ['security']}),
    req('POST webhooks refuses an empty event list', 'POST', W, msg(400, 'Pick one or more of'), who=ADMIN_PW,
        body={'name': 'newman', 'url': 'https://hooks.invalid/x', 'kinds': []}),
    req('POST webhooks (non-admin) is refused', 'POST', W, refused(), who=USER_PW,
        body={'name': 'newman', 'url': 'https://hooks.invalid/x', 'kinds': ['security']}),
    req('POST webhooks (anonymous) is refused', 'POST', W, ANON, who=None,
        body={'name': 'newman', 'url': 'https://hooks.invalid/x', 'kinds': ['security']}),
    req('POST webhooks creates a target; the secret is write-only', 'POST', W, ok(
        "pm.expect(d.target).to.include({name: 'newman-hook-' + pm.collectionVariables.get('run'), url: 'https://hooks.invalid/x', format: 'json', enabled: true, hasSecret: true, last: null});",
        "pm.expect(d.target.kinds).to.eql(['security', 'new_release']);",
        "pm.expect(pm.response.text()).to.not.include('newman-secret');",
        "pm.collectionVariables.set('hook_id', d.target.id);"), who=ADMIN_PW,
        body='{"name": "newman-hook-{{run}}", "url": "https://hooks.invalid/x", "kinds": ["security", "new_release"], "secret": "newman-secret"}', pre=RUN),
    req('GET webhooks lists it', 'GET', W, ok(
        "const h = d.targets.find(x => x.id === pm.collectionVariables.get('hook_id'));",
        "pm.expect(h, 'target').to.be.an('object');",
        "pm.expect(h.kinds).to.eql(['security', 'new_release']);")),
    req('PUT webhooks/{id} (non-admin) is refused', 'PUT', W + '/{{hook_id}}', refused(), who=USER_PW, body={'name': 'x'}),
    req('PUT webhooks/{id} disables it and changes the events', 'PUT', W + '/{{hook_id}}', ok(
        "pm.expect(d.target).to.include({id: pm.collectionVariables.get('hook_id'), name: 'newman-hook-2', enabled: false, hasSecret: true});",
        "pm.expect(d.target.kinds).to.eql(['token']);"), who=ADMIN_PW,
        body={'name': 'newman-hook-2', 'enabled': False, 'kinds': ['token']}),
    req('POST webhooks/{id}/test records the failed delivery', 'POST', W + '/{{hook_id}}/test', ok(
        "pm.expect(d.target.last.status).to.eql('failed');",
        "pm.expect(d.target.last.error).to.include('hooks.invalid');"), who=ADMIN_PW),
    req('GET webhooks shows the change and the last delivery', 'GET', W, ok(
        "const h = d.targets.find(x => x.id === pm.collectionVariables.get('hook_id'));",
        "pm.expect(h.enabled).to.eql(false);",
        "pm.expect(h.kinds).to.eql(['token']);",
        "pm.expect(h.last.status).to.eql('failed');")),
    req('DELETE webhooks/{id} (non-admin) is refused', 'DELETE', W + '/{{hook_id}}', refused(), who=USER_PW),
    req('DELETE webhooks/{id} removes it', 'DELETE', W + '/{{hook_id}}', ok(
        "pm.expect(d).to.eql({id: pm.collectionVariables.get('hook_id')});"), who=ADMIN_PW),
    req('GET webhooks no longer lists it', 'GET', W, ok(
        "pm.expect(d.targets.map(x => x.id)).to.not.include(pm.collectionVariables.get('hook_id'));")),
    req('DELETE webhooks/{id} again is 404', 'DELETE', W + '/{{hook_id}}', msg(404, 'No such webhook target'), who=ADMIN_PW),
    req('PUT webhooks/{id} after delete is 404', 'PUT', W + '/{{hook_id}}', status(404), who=ADMIN_PW, body={'name': 'x'}),
]}]

S = B + '/snapshots'
folders.append({'name': '20 snapshot: take, list, delete', 'item': [
    req('POST snapshots refuses an unknown reason', 'POST', S, msg(400, 'Unknown snapshot reason'), who=ADMIN_PW, body={'name': 'newman', 'reason': 'bogus'}),
    req('POST snapshots (non-admin) is refused', 'POST', S, refused(), who=USER_PW, body={'name': 'newman'}),
    req('POST snapshots takes a manual snapshot', 'POST', S, status(201) + t('the summary',
        D,
        "pm.expect(d).to.include({reason: 'manual', name: 'newman-snap-' + pm.collectionVariables.get('run')});",
        "pm.expect(d.appCount).to.be.above(0);",
        "pm.collectionVariables.set('snapshot_id', d.id);"), who=ADMIN_PW, body='{"name": "newman-snap-{{run}}"}'),
    req('GET snapshots lists it', 'GET', S, ok(
        "const s = d.snapshots.find(x => x.id === pm.collectionVariables.get('snapshot_id'));",
        "pm.expect(s, 'snapshot').to.be.an('object');",
        "pm.expect(s.name).to.eql('newman-snap-' + pm.collectionVariables.get('run'));")),
    req('GET snapshots (non-admin) is refused', 'GET', S, refused(), who=USER),
    req('DELETE snapshots/{id} (non-admin) is refused', 'DELETE', S + '/{{snapshot_id}}', refused(), who=USER_PW),
    req('DELETE snapshots/{id} removes it', 'DELETE', S + '/{{snapshot_id}}', ok(
        "pm.expect(d).to.eql({deleted: pm.collectionVariables.get('snapshot_id')});"), who=ADMIN_PW),
    req('GET snapshots no longer lists it', 'GET', S, ok(
        "pm.expect(d.snapshots.map(x => x.id)).to.not.include(pm.collectionVariables.get('snapshot_id'));")),
    req('DELETE snapshots/{id} again is 404', 'DELETE', S + '/{{snapshot_id}}', msg(404, 'Snapshot not found'), who=ADMIN_PW),
]})

AP = B + '/app/versioniq'
folders.append({'name': '30 per-app settings on versioniq: pin, skip, policy, channel, follow', 'item': [
    req('PUT app/{appId}/pin refuses an app that is not installed', 'PUT', B + '/app/newman-missing-app/pin', msg(400, 'App is not installed'), who=ADMIN_PW, body={}),
    req('PUT app/{appId}/pin refuses another version than the installed one', 'PUT', AP + '/pin', msg(400, 'Only the installed version'), who=ADMIN_PW, body={'version': '0.0.1'}),
    req('PUT app/{appId}/pin (non-admin) is refused', 'PUT', AP + '/pin', refused(), who=USER_PW, body={}),
    req('PUT app/{appId}/pin pins the installed version', 'PUT', AP + '/pin', ok(
        "pm.expect(d.appId).to.eql('versioniq');",
        "pm.expect(d.pin.version).to.match(/^\\d+\\.\\d+/);",
        "pm.expect(d.pin.pinnedBy).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.expect(d.pin.reason).to.eql('newman flows');",
        "pm.collectionVariables.set('pinned_version', d.pin.version);"), who=ADMIN_PW, body={'reason': 'newman flows'}),
    req('GET pins lists it at the installed version', 'GET', B + '/pins', ok(
        "const p = d.pins.find(x => x.appId === 'versioniq');",
        "pm.expect(p, 'pin').to.be.an('object');",
        "pm.expect(p.version).to.eql(pm.collectionVariables.get('pinned_version'));",
        "pm.expect(p.installedVersion).to.eql(p.version);",
        "pm.expect(d.pins.map(x => x.appId)).to.not.include('newman-missing-app');")),
    req('DELETE app/{appId}/pin (non-admin) is refused', 'DELETE', AP + '/pin', refused(), who=USER_PW),
    req('DELETE app/{appId}/pin unpins it', 'DELETE', AP + '/pin', ok(
        "pm.expect(d).to.eql({appId: 'versioniq', unpinned: true});"), who=ADMIN_PW),
    req('GET pins no longer lists it', 'GET', B + '/pins', ok(
        "pm.expect(d.pins.map(x => x.appId)).to.not.include('versioniq');")),
    req('PUT app/{appId}/skip/{version} refuses a blank version', 'PUT', AP + '/skip/%20', msg(400, 'version is required'), who=ADMIN_PW),
    req('PUT app/{appId}/skip/{version} skips a version', 'PUT', AP + '/skip/99.0.0', ok(
        "pm.expect(d).to.eql({appId: 'versioniq', version: '99.0.0', skipped: true});"), who=ADMIN_PW),
    req('GET app/{appId}/skips lists it', 'GET', AP + '/skips', ok(
        "const s = d.skipped.find(x => x.version === '99.0.0');",
        "pm.expect(s, 'skip').to.be.an('object');",
        "pm.expect(s.skippedBy).to.eql(pm.collectionVariables.get('admin_user'));")),
    req('PUT app/{appId}/skip/{version} (non-admin) is refused', 'PUT', AP + '/skip/99.0.1', refused(), who=USER_PW),
    req('DELETE app/{appId}/skip/{version} un-skips it', 'DELETE', AP + '/skip/99.0.0', ok(
        "pm.expect(d).to.eql({appId: 'versioniq', version: '99.0.0', unskipped: true});"), who=ADMIN_PW),
    req('GET app/{appId}/skips is empty of it', 'GET', AP + '/skips', ok(
        "pm.expect(d.skipped.map(x => x.version)).to.not.include('99.0.0');")),
    req('PUT app/{appId}/policy refuses an unknown level', 'PUT', AP + '/policy', msg(400, 'level must be one of'), who=ADMIN_PW, body={'level': 'weekly'}),
    req('PUT app/{appId}/policy (non-admin) is refused', 'PUT', AP + '/policy', refused(), who=USER_PW, body={'level': 'patch'}),
    req('PUT app/{appId}/policy sets patch-level updates held for manual review', 'PUT', AP + '/policy', ok(
        "pm.expect(d.appId).to.eql('versioniq');",
        "pm.expect(d.policy).to.include({level: 'patch', holdManual: true, setBy: pm.collectionVariables.get('admin_user')});"),
        who=ADMIN_PW, body={'level': 'patch', 'holdManual': 'true'}),
    req('GET policies shows it', 'GET', B + '/policies', ok(
        "const p = d.policies.find(x => x.appId === 'versioniq');",
        "pm.expect(p, 'policy').to.be.an('object');",
        "pm.expect(p.level).to.eql('patch');",
        "pm.expect(p.holdManual).to.eql(true);")),
    req('DELETE app/{appId}/policy clears it', 'DELETE', AP + '/policy', ok(
        "pm.expect(d).to.eql({appId: 'versioniq', cleared: true});"), who=ADMIN_PW),
    req('GET policies no longer has it', 'GET', B + '/policies', ok(
        "pm.expect(d.policies.map(x => x.appId)).to.not.include('versioniq');")),
    req('PUT app/{appId}/channel refuses an unknown channel', 'PUT', AP + '/channel', msg(400, 'Unknown release channel'), who=ADMIN_PW, body={'channel': 'nightly'}),
    req('PUT app/{appId}/channel (non-admin) is refused', 'PUT', AP + '/channel', refused(), who=USER_PW, body={'channel': 'beta'}),
    req('PUT app/{appId}/channel puts it on beta', 'PUT', AP + '/channel', ok(
        "pm.expect(d.apps.versioniq).to.eql('beta');",
        "pm.expect(d.channels).to.include('beta');"), who=ADMIN_PW, body={'channel': 'beta'}),
    req('GET channels shows it', 'GET', B + '/channels', ok("pm.expect(d.apps.versioniq).to.eql('beta');")),
    req('DELETE app/{appId}/channel clears it', 'DELETE', AP + '/channel', ok(
        "pm.expect(d.apps).to.not.have.property('versioniq');"), who=ADMIN_PW),
    req('POST follow refuses an id that is not an app id', 'POST', B + '/follow', msg(400, 'must be a Nextcloud app id'), who=ADMIN_PW, body={'appId': 'Not An App'}),
    req('POST follow (non-admin) is refused', 'POST', B + '/follow', refused(), who=USER_PW, body={'appId': 'versioniq'}),
    req('POST follow follows the app', 'POST', B + '/follow', ok(
        "pm.expect(d.follow).to.include({appId: 'versioniq', addedBy: pm.collectionVariables.get('admin_user')});"), who=ADMIN_PW, body={'appId': 'versioniq'}),
    req('GET release-alerts lists the follow', 'GET', B + '/release-alerts', ok(
        "pm.expect(d.follows.map(f => f.appId)).to.include('versioniq');")),
    req('DELETE follow/{appId} (non-admin) is refused', 'DELETE', B + '/follow/versioniq', refused(), who=USER_PW),
    req('DELETE follow/{appId} unfollows it', 'DELETE', B + '/follow/versioniq', ok(
        "pm.expect(d).to.eql({appId: 'versioniq'});"), who=ADMIN_PW),
    req('GET release-alerts no longer lists it', 'GET', B + '/release-alerts', ok(
        "pm.expect(d.follows.map(f => f.appId)).to.not.include('versioniq');")),
    req('DELETE follow/{appId} again is 404', 'DELETE', B + '/follow/versioniq', msg(404, 'not followed'), who=ADMIN_PW),
]})

coll = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'versioniq-api-flows')),
             'name': 'Versioniq API: seeded success paths',
             'description': 'Creates a webhook target and a snapshot, and pins, skips, sets a policy and a channel for, and follows Versioniq itself; reads each back after every write, changes it and removes it again, asserting the stored state and the non-admin and anonymous refusals on the real objects. Leaves the instance as it found it. Every write is password-confirmed, so writes authenticate with the account password; reads use the app password. 00 setup creates its own user and app passwords; 99 teardown revokes them. Nothing depends on demo data.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in ('run', 'hook_id', 'snapshot_id', 'pinned_version')],
}
out = f'{REPO}/tests/postman/versioniq-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in coll['item']), 'requests')
