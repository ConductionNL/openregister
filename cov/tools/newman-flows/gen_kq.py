"""Generate keepiq tests/integration/keepiq-api-flows.postman_collection.json (cov-newman-2, 7 Dec 2026)."""
import json, sys, uuid
sys.path.insert(0, '/tmp/claude-0/sp')
from flowlib import req, t, status, ADMIN, USER

REPO = sys.argv[1]
src = json.load(open(f'{REPO}/tests/integration/keepiq-api-read.postman_collection.json'))
SETUP, TEARDOWN = src['item'][0], src['item'][-1]
A = '/index.php/apps/keepiq/api'
V = A + '/v1'
# Keepiq answers its own 403s on OCS routes as 428 with an `error` code (OcsRefusalMiddleware).
REFUSED = status(428) + t('the refusal says why',
    "const b = pm.response.json();",
    "pm.expect(b.error).to.eql('forbidden');",
    "pm.expect(b.message).to.be.a('string').and.not.empty;")
ANON = status(401, 403) + t('no data is returned', "pm.expect(pm.response.text()).to.not.include('newman-');")
def msg(code, text):
    return status(code) + t('the message says why', f"pm.expect(pm.response.json().message).to.include({json.dumps(text)});")
RUN = "pm.collectionVariables.set('run', String(Date.now() % 100000000));"

F = V + '/folders'
folders = [{'name': '10 folders: nest, rename, resolve on delete', 'item': [
    req('POST folders refuses a blank name', 'POST', F, msg(400, 'Folder name is required'), body={'name': ''}),
    req('POST folders (anonymous) is refused', 'POST', F, ANON, who=None, body={'name': 'newman-anon'}),
    req('POST folders creates a top-level folder', 'POST', F, status(201) + t(
        'a top-level folder owned by the caller',
        "const f = pm.response.json();",
        "pm.expect(f.id).to.be.a('string').and.not.empty;",
        "pm.expect(f.name).to.eql('newman-parent-' + pm.collectionVariables.get('run'));",
        "pm.expect(f.parentId).to.eql(null);",
        "pm.expect(f.ownerType).to.eql('user');",
        "pm.expect(f.ownerId).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.collectionVariables.set('folder_parent', f.id);"),
        body='{"name": "newman-parent-{{run}}"}', pre=RUN),
    req('POST folders creates a subfolder', 'POST', F, status(201) + t(
        'nested under the parent',
        "const f = pm.response.json();",
        "pm.expect(f.parentId).to.eql(pm.collectionVariables.get('folder_parent'));",
        "pm.collectionVariables.set('folder_child', f.id);"),
        body='{"name": "newman-child", "parentId": "{{folder_parent}}"}'),
    req('POST folders with a sibling name already used is 409', 'POST', F, msg(409, 'already exists'),
        body='{"name": "newman-child", "parentId": "{{folder_parent}}"}'),
    req('GET folders/{id}/children lists the subfolder', 'GET', F + '/{{folder_parent}}/children', status(200) + t(
        'one empty subfolder',
        "const b = pm.response.json();",
        "pm.expect(b.directSecretCount).to.eql(0);",
        "pm.expect(b.subfolders).to.have.lengthOf(1);",
        "pm.expect(b.subfolders[0]).to.include({id: pm.collectionVariables.get('folder_child'), name: 'newman-child', secretCount: 0, subfolderCount: 0});")),
    req('GET folders/{id}/children (non-admin) is refused', 'GET', F + '/{{folder_parent}}/children', REFUSED, who=USER),
    req('GET folders (non-admin) does not list another user\'s folders', 'GET', F, status(200) + t(
        'not listed', "pm.expect(pm.response.json().map(f => f.id)).to.not.include(pm.collectionVariables.get('folder_parent'));"), who=USER),
    req('PUT folders/{id} (non-admin) is refused', 'PUT', F + '/{{folder_parent}}', REFUSED, who=USER, body={'name': 'hijack'}),
    req('PUT folders/{id} renames it and sets icon and colour', 'PUT', F + '/{{folder_parent}}', status(200) + t(
        'the new name, icon and colour',
        "const f = pm.response.json();",
        "pm.expect(f.name).to.eql('newman-parent-' + pm.collectionVariables.get('run') + '-renamed');",
        "pm.expect(f.customIcon).to.eql('key');",
        "pm.expect(f.customColor).to.eql('blue');"),
        body='{"name": "newman-parent-{{run}}-renamed", "customIcon": "key", "customColor": "blue"}'),
    req('GET folders shows the rename', 'GET', F, status(200) + t(
        'stored',
        "const f = pm.response.json().find(x => x.id === pm.collectionVariables.get('folder_parent'));",
        "pm.expect(f, 'folder').to.be.an('object');",
        "pm.expect(f.name).to.eql('newman-parent-' + pm.collectionVariables.get('run') + '-renamed');",
        "pm.expect(f.customIcon).to.eql('key');")),
    req('DELETE folders/{id} (non-admin) is refused', 'DELETE', F + '/{{folder_parent}}', REFUSED, who=USER),
    req('DELETE folders/{id} with subfolders and no plan is 409', 'DELETE', F + '/{{folder_parent}}', msg(409, 'resolution required')),
    req('DELETE folders/{id} with a plan missing the subfolder is 400', 'DELETE', F + '/{{folder_parent}}',
        msg(400, 'missing one or more subfolders'), body={'subfolders': {}}),
    req('DELETE folders/{id} with an unknown action is 400', 'DELETE', F + '/{{folder_parent}}',
        msg(400, 'Unknown subfolder action'), body='{"subfolders": {"{{folder_child}}": "shred"}}'),
    req('DELETE folders/{id} keeping the subfolder', 'DELETE', F + '/{{folder_parent}}', status(200) + t(
        'deleted', "pm.expect(pm.response.json()).to.eql({status: 'deleted'});"),
        body='{"subfolders": {"{{folder_child}}": "keep"}}'),
    req('GET folders: parent gone, kept subfolder moved to the top', 'GET', F, status(200) + t(
        'the subfolder now sits where its parent was',
        "const all = pm.response.json();",
        "pm.expect(all.map(f => f.id)).to.not.include(pm.collectionVariables.get('folder_parent'));",
        "const c = all.find(f => f.id === pm.collectionVariables.get('folder_child'));",
        "pm.expect(c, 'kept subfolder').to.be.an('object');",
        "pm.expect(c.parentId).to.eql(null);")),
    req('GET folders/{id}/children of the deleted parent is 404', 'GET', F + '/{{folder_parent}}/children', status(404)),
    req('DELETE folders/{id} removes the kept folder', 'DELETE', F + '/{{folder_child}}', status(200)),
    req('DELETE folders/{id} again is 404', 'DELETE', F + '/{{folder_child}}', msg(404, 'Folder not found')),
]}]

T = V + '/secret-types'
folders.append({'name': '20 secret types: own and global', 'item': [
    req('POST secret-types refuses a bad field key', 'POST', T, msg(400, 'field key'),
        body={'name': 'newman-bad', 'label': 'Bad', 'fields': [{'key': 'Not OK', 'label': 'X', 'kind': 'text'}]}),
    req('POST secret-types refuses an unknown scope', 'POST', T, msg(400, 'Scope must be user or global'),
        body={'name': 'newman-bad', 'label': 'Bad', 'scope': 'team'}),
    req('POST secret-types (non-admin) cannot create a global type', 'POST', T, REFUSED, who=USER,
        body={'name': 'newman-nope', 'label': 'Nope', 'scope': 'global'}),
    req('POST secret-types creates an own type with fields', 'POST', T, status(201) + t(
        'a user type owned by the caller',
        "const ty = pm.response.json();",
        "pm.expect(ty.name).to.eql('newman-type-' + pm.collectionVariables.get('run'));",
        "pm.expect(ty.scope).to.eql('user');",
        "pm.expect(ty.ownerId).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.expect(ty.fields).to.eql([{key: 'host', label: 'Host', kind: 'url', required: false}]);",
        "pm.collectionVariables.set('type_own', ty.id);"),
        body='{"name": "newman-type-{{run}}", "label": "Newman type", "fields": [{"key": "host", "label": "Host", "kind": "url"}]}'),
    req('POST secret-types with the same name is 409', 'POST', T, msg(409, 'already exists'),
        body='{"name": "newman-type-{{run}}", "label": "Again"}'),
    req('POST secret-types creates a global type (admin)', 'POST', T, status(201) + t(
        'global, no owner',
        "const ty = pm.response.json();",
        "pm.expect(ty.scope).to.eql('global');",
        "pm.expect(ty.ownerId).to.eql(null);",
        "pm.collectionVariables.set('type_global', ty.id);"),
        body='{"name": "newman-global-{{run}}", "label": "Newman global", "scope": "global"}'),
    req('GET secret-types (non-admin) sees the global type but not the admin\'s own', 'GET', T, status(200) + t(
        'visibility by scope',
        "const ids = pm.response.json().map(x => x.id);",
        "pm.expect(ids).to.include(pm.collectionVariables.get('type_global'));",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('type_own'));"), who=USER),
    req('PUT secret-types/{id} (non-admin) on another user\'s type is refused', 'PUT', T + '/{{type_own}}', REFUSED, who=USER, body={'label': 'hijack'}),
    req('PUT secret-types/{id} refuses a blank label', 'PUT', T + '/{{type_own}}', msg(400, 'Label is required'), body={'label': ''}),
    req('PUT secret-types/{id} changes label and fields', 'PUT', T + '/{{type_own}}', status(200) + t(
        'the new label and both fields',
        "const ty = pm.response.json();",
        "pm.expect(ty.label).to.eql('Newman type 2');",
        "pm.expect(ty.fields.map(f => f.key)).to.eql(['host', 'pin']);",
        "pm.expect(ty.fields[1].kind).to.eql('hidden');"),
        body={'label': 'Newman type 2', 'fields': [{'key': 'host', 'label': 'Host', 'kind': 'url'}, {'key': 'pin', 'label': 'PIN', 'kind': 'hidden'}]}),
    req('GET secret-types shows the change', 'GET', T, status(200) + t(
        'stored',
        "const ty = pm.response.json().find(x => x.id === pm.collectionVariables.get('type_own'));",
        "pm.expect(ty.label).to.eql('Newman type 2');",
        "pm.expect(ty.fields).to.have.lengthOf(2);",
        "const sys = pm.response.json().find(x => x.scope === 'system');",
        "pm.collectionVariables.set('type_system', sys.id);")),
    req('PUT secret-types/{id} on a system type is refused', 'PUT', T + '/{{type_system}}', REFUSED + t(
        'system types are fixed', "pm.expect(pm.response.json().message).to.include('System secret types');"), body={'label': 'x'}),
    req('DELETE secret-types/{id} (non-admin) on a global type is refused', 'DELETE', T + '/{{type_global}}', REFUSED, who=USER),
    req('DELETE secret-types/{id} removes the global type', 'DELETE', T + '/{{type_global}}', status(200) + t(
        'deleted', "pm.expect(pm.response.json()).to.eql({status: 'deleted'});")),
    req('DELETE secret-types/{id} removes the own type', 'DELETE', T + '/{{type_own}}', status(200)),
    req('GET secret-types no longer lists either', 'GET', T, status(200) + t(
        'gone',
        "const ids = pm.response.json().map(x => x.id);",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('type_own'));",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('type_global'));")),
    req('DELETE secret-types/{id} again is 404', 'DELETE', T + '/{{type_own}}', msg(404, 'Secret type not found')),
    req('PUT secret-types/{id} after delete is 404', 'PUT', T + '/{{type_own}}', msg(404, 'Secret type not found'), body={'label': 'x'}),
]})

E = V + '/expiry-policies'
folders.append({'name': '30 expiry policies: per owner, upsert, delete', 'item': [
    req('POST expiry-policies refuses an unknown scope', 'POST', E, msg(400, 'scope must be type or folder'), body={'scope': 'bogus', 'scopeId': 'x'}),
    req('POST expiry-policies refuses a negative age', 'POST', E, msg(400, 'maxAgeDays must be positive'),
        body='{"scope": "type", "scopeId": "{{type_system}}", "maxAgeDays": -1}'),
    req('POST expiry-policies (anonymous) is refused', 'POST', E, ANON, who=None,
        body='{"scope": "type", "scopeId": "{{type_system}}", "maxAgeDays": 30}'),
    req('POST expiry-policies sets a policy on a type', 'POST', E, status(200) + t(
        'the policy as sent, owned by the caller',
        "const p = pm.response.json();",
        "pm.expect(p).to.include({scope: 'type', scopeId: pm.collectionVariables.get('type_system'), maxAgeDays: 90});",
        "pm.expect(p.reminderDays).to.eql([14, 7]);",
        "pm.expect(p.ownerId).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.collectionVariables.set('policy_admin', p.id);"),
        body='{"scope": "type", "scopeId": "{{type_system}}", "maxAgeDays": 90, "reminderDays": [14, 7]}'),
    req('POST expiry-policies on the same scope updates it in place', 'POST', E, status(200) + t(
        'same id, new age',
        "const p = pm.response.json();",
        "pm.expect(p.id).to.eql(pm.collectionVariables.get('policy_admin'));",
        "pm.expect(p.maxAgeDays).to.eql(60);"),
        body='{"scope": "type", "scopeId": "{{type_system}}", "maxAgeDays": 60}'),
    req('POST expiry-policies (non-admin) sets the user\'s own policy on the same type', 'POST', E, status(200) + t(
        'a separate policy for that user',
        "const p = pm.response.json();",
        "pm.expect(p.id).to.not.eql(pm.collectionVariables.get('policy_admin'));",
        "pm.expect(p.ownerId).to.eql(pm.collectionVariables.get('user_name'));",
        "pm.expect(p.maxAgeDays).to.eql(30);",
        "pm.collectionVariables.set('policy_user', p.id);"),
        who=USER, body='{"scope": "type", "scopeId": "{{type_system}}", "maxAgeDays": 30}'),
    req('GET expiry-policies lists only the admin\'s policy', 'GET', E, status(200) + t(
        'own policy only',
        "const ids = pm.response.json().map(p => p.id);",
        "pm.expect(ids).to.include(pm.collectionVariables.get('policy_admin'));",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('policy_user'));",
        "pm.expect(pm.response.json().find(p => p.id === pm.collectionVariables.get('policy_admin')).maxAgeDays).to.eql(60);")),
    req('DELETE expiry-policies/{id} (non-admin) on the admin\'s policy is 404', 'DELETE', E + '/{{policy_admin}}', msg(404, 'Policy not found'), who=USER),
    req('DELETE expiry-policies/{id} removes the admin\'s policy', 'DELETE', E + '/{{policy_admin}}', status(200) + t(
        'deleted', "pm.expect(pm.response.json()).to.eql({deleted: true});")),
    req('DELETE expiry-policies/{id} again is 404', 'DELETE', E + '/{{policy_admin}}', msg(404, 'Policy not found')),
    req('DELETE expiry-policies/{id} (non-admin) removes the user\'s policy', 'DELETE', E + '/{{policy_user}}', status(200), who=USER),
    req('GET expiry-policies (non-admin) is empty of it', 'GET', E, status(200) + t(
        'gone', "pm.expect(pm.response.json().map(p => p.id)).to.not.include(pm.collectionVariables.get('policy_user'));"), who=USER),
]})

S = V + '/siem/sinks'
folders.append({'name': '40 SIEM sink: create, update, test, delete', 'item': [
    req('POST siem/sinks refuses an unknown type', 'POST', S, msg(400, 'type must be one of'), body={'type': 'nope', 'endpoint': 'x'}),
    req('POST siem/sinks refuses a plain-http webhook', 'POST', S, msg(400, 'must be https://'), body={'type': 'webhook', 'endpoint': 'http://siem.invalid/hook'}),
    req('POST siem/sinks (non-admin) is refused', 'POST', S, REFUSED, who=USER, body={'type': 'syslog', 'endpoint': 'udp://siem.invalid:514'}),
    req('POST siem/sinks creates a webhook sink', 'POST', S, status(201) + t(
        'the sink as sent, the HMAC secret write-only',
        "const s = pm.response.json();",
        "pm.expect(s).to.include({name: 'newman-sink-' + pm.collectionVariables.get('run'), type: 'webhook', enabled: true, endpoint: 'https://siem.invalid/hook', format: 'json', queueCap: 50, hasHmacSecret: true, hasCredential: false});",
        "pm.expect(s.categoryFilter).to.eql(['secret']);",
        "pm.expect(s).to.not.have.property('hmacSecret');",
        "pm.expect(pm.response.text()).to.not.include('newman-hmac');",
        "pm.collectionVariables.set('sink_id', s.id);"),
        body='{"name": "newman-sink-{{run}}", "type": "webhook", "endpoint": "https://siem.invalid/hook", "hmacSecret": "newman-hmac", "categoryFilter": ["secret"], "queueCap": 50}'),
    req('PUT siem/sinks/{id} refuses cef on a webhook', 'PUT', S + '/{{sink_id}}', msg(400, 'cef is only for syslog'), body={'format': 'cef'}),
    req('PUT siem/sinks/{id} (non-admin) is refused', 'PUT', S + '/{{sink_id}}', REFUSED, who=USER, body={'name': 'x'}),
    req('PUT siem/sinks/{id} disables it and changes the cap', 'PUT', S + '/{{sink_id}}', status(200) + t(
        'changed, secret kept',
        "const s = pm.response.json();",
        "pm.expect(s).to.include({enabled: false, queueCap: 75, hasHmacSecret: true, endpoint: 'https://siem.invalid/hook'});"),
        body={'enabled': False, 'queueCap': 75}),
    req('GET admin/siem/sinks shows the change', 'GET', V + '/admin/siem/sinks', status(200) + t(
        'stored',
        "const s = pm.response.json().find(x => x.id === pm.collectionVariables.get('sink_id'));",
        "pm.expect(s, 'sink').to.be.an('object');",
        "pm.expect(s.enabled).to.eql(false);",
        "pm.expect(s.queueCap).to.eql(75);")),
    req('GET siem/sinks (non-admin) is refused', 'GET', S, REFUSED, who=USER),
    req('POST siem/sinks/{id}/test reports the unreachable endpoint', 'POST', S + '/{{sink_id}}/test', status(200) + t(
        'not ok, with the reason',
        "const b = pm.response.json();",
        "pm.expect(b.ok).to.eql(false);",
        "pm.expect(b.error).to.include('siem.invalid');")),
    req('POST siem/sinks/{id}/test (non-admin) is refused', 'POST', S + '/{{sink_id}}/test', REFUSED, who=USER),
    req('DELETE siem/sinks/{id} (non-admin) is refused', 'DELETE', S + '/{{sink_id}}', REFUSED, who=USER),
    req('DELETE siem/sinks/{id} removes it', 'DELETE', S + '/{{sink_id}}', status(200) + t(
        'deleted', "pm.expect(pm.response.json()).to.eql({deleted: true});")),
    req('PUT siem/sinks/{id} after delete is 404', 'PUT', S + '/{{sink_id}}', msg(404, 'Sink not found'), body={'name': 'x'}),
    req('POST siem/sinks/{id}/test after delete is 404', 'POST', S + '/{{sink_id}}/test', msg(404, 'Sink not found')),
    req('DELETE siem/sinks/{id} again is 404', 'DELETE', S + '/{{sink_id}}', msg(404, 'Sink not found')),
]})

AP = V + '/applications'
# POST /api/v1/applications carries #[AnonRateLimit(limit: 10, period: 60)] and no UserRateLimit, so Nextcloud
# applies the per-IP limit to signed-in callers too. Other collections register applications as well; when the
# window is spent, wait it out and repeat the same request (at most 6 times) instead of asserting a 429.
def throttled(tests):
    return """if (pm.response.code === 429) {
    const tries = Number(pm.collectionVariables.get('throttle_tries') || 0);
    if (tries < 6) {
        pm.collectionVariables.set('throttle_tries', String(tries + 1));
        postman.setNextRequest(pm.info.requestName);
        setTimeout(function () {}, 15000);
        return;
    }
}
pm.collectionVariables.set('throttle_tries', '0');
""" + tests
folders.append({'name': '50 applications: register, approve, lease policy, delete', 'item': [
    req('POST applications refuses a blank name', 'POST', AP, throttled(msg(400, 'name is required')), body={'name': ''}),
    req('POST applications (anonymous) is refused while anonymous registration is off', 'POST', AP, status(401, 403, 429) + t('no data is returned', "pm.expect(pm.response.text()).to.not.include('newman-');"), who=None, body={'name': 'newman-anon'}),
    req('POST applications (non-admin) registers a pending application', 'POST', AP, throttled(status(201) + t(
        'pending, registered by the user',
        "const a = pm.response.json();",
        "pm.expect(a).to.include({name: 'newman-app-' + pm.collectionVariables.get('run'), type: 'external', status: 'pending', registeredBy: pm.collectionVariables.get('user_name'), approvedBy: null});",
        "pm.collectionVariables.set('app_user', a.id);")),
        who=USER, body='{"name": "newman-app-{{run}}", "description": "registered by the flows collection"}'),
    req('POST applications (admin) registers an active application', 'POST', AP, throttled(status(201) + t(
        'approved at once by the admin',
        "const a = pm.response.json();",
        "pm.expect(a).to.include({status: 'active', registeredBy: pm.collectionVariables.get('admin_user'), approvedBy: pm.collectionVariables.get('admin_user')});",
        "pm.collectionVariables.set('app_admin', a.id);")),
        body='{"name": "newman-app-admin-{{run}}"}'),
    req('GET applications/pending lists the user\'s registration', 'GET', AP + '/pending', status(200) + t(
        'pending only',
        "const ids = pm.response.json().map(a => a.id);",
        "pm.expect(ids).to.include(pm.collectionVariables.get('app_user'));",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('app_admin'));")),
    req('GET applications/pending (non-admin) is refused', 'GET', AP + '/pending', REFUSED, who=USER),
    req('GET applications/{id} (non-admin) shows the user\'s own registration', 'GET', AP + '/{{app_user}}', status(200) + t(
        'still pending', "pm.expect(pm.response.json().status).to.eql('pending');"), who=USER),
    req('POST applications/{id}/approve (non-admin) is refused', 'POST', AP + '/{{app_user}}/approve', REFUSED, who=USER),
    req('POST applications/{id}/approve activates it', 'POST', AP + '/{{app_user}}/approve', status(200) + t(
        'active, approved by the admin',
        "const a = pm.response.json();",
        "pm.expect(a.status).to.eql('active');",
        "pm.expect(a.approvedBy).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.expect(a.approvedAt).to.be.a('string');")),
    req('POST applications/{id}/approve again is 400', 'POST', AP + '/{{app_user}}/approve', msg(400, 'not pending')),
    req('POST applications/{id}/reject on an active application is 400', 'POST', AP + '/{{app_admin}}/reject', msg(400, 'Only pending applications')),
    req('GET applications/{id}/lease-policy: instance defaults, no override', 'GET', AP + '/{{app_user}}/lease-policy', status(200) + t(
        'effective = instance',
        "const b = pm.response.json();",
        "pm.expect(b.override).to.eql({defaultTtl: null, maxTtl: null, renewable: null});",
        "pm.expect(b.effective.defaultTtl).to.eql(b.instance.defaultTtl);",
        "pm.expect(b.effective.maxTtl).to.eql(b.instance.maxTtl);",
        "pm.expect(b.canEdit).to.eql(true);")),
    req('PUT applications/{id}/lease-policy refuses a TTL under 60 seconds', 'PUT', AP + '/{{app_user}}/lease-policy', msg(400, 'at least 60 seconds'), body={'defaultTtl': 30}),
    req('PUT applications/{id}/lease-policy (non-admin) is refused', 'PUT', AP + '/{{app_user}}/lease-policy', status(404), who=USER, body={'defaultTtl': 300}),
    req('PUT applications/{id}/lease-policy sets an override', 'PUT', AP + '/{{app_user}}/lease-policy', status(200) + t(
        'the effective policy',
        "pm.expect(pm.response.json()).to.include({defaultTtl: 300, maxTtl: 600, renewable: false});"),
        body={'defaultTtl': 300, 'maxTtl': 600, 'renewable': False}),
    req('GET applications/{id}/lease-policy shows the override', 'GET', AP + '/{{app_user}}/lease-policy', status(200) + t(
        'stored',
        "const b = pm.response.json();",
        "pm.expect(b.override).to.eql({defaultTtl: 300, maxTtl: 600, renewable: false});",
        "pm.expect(b.effective).to.include({defaultTtl: 300, maxTtl: 600, renewable: false});")),
    req('GET applications/{id}/lease-policy (registrant) reads it but may not edit', 'GET', AP + '/{{app_user}}/lease-policy', status(200) + t(
        'read-only for the registrant',
        "const b = pm.response.json();",
        "pm.expect(b.effective.maxTtl).to.eql(600);",
        "pm.expect(b.canEdit).to.eql(false);"), who=USER),
    req('GET admin/applications/{id} shows the application', 'GET', V + '/admin/applications/{{app_user}}', status(200) + t(
        'active, no certificate yet',
        "const a = pm.response.json();",
        "pm.expect(a.id).to.eql(pm.collectionVariables.get('app_user'));",
        "pm.expect(a.status).to.eql('active');",
        "pm.expect(a.certificate).to.eql(null);")),
    req('GET applications/{id}/leases: none yet', 'GET', AP + '/{{app_user}}/leases', status(200) + t(
        'empty list', "pm.expect(pm.response.json()).to.eql([]);")),
    req('DELETE applications/{id} (non-admin, the registrant) is refused', 'DELETE', AP + '/{{app_user}}', REFUSED, who=USER),
    req('DELETE applications/{id} removes the user\'s application', 'DELETE', AP + '/{{app_user}}', status(200) + t(
        'deleted', "pm.expect(pm.response.json()).to.eql({status: 'deleted', id: pm.collectionVariables.get('app_user')});")),
    req('DELETE applications/{id} removes the admin\'s application', 'DELETE', AP + '/{{app_admin}}', status(200)),
    req('GET applications/{id} after delete is 404', 'GET', AP + '/{{app_user}}', msg(404, 'Application not found')),
    req('GET applications/{id}/lease-policy after delete is 404', 'GET', AP + '/{{app_user}}/lease-policy', status(404)),
    req('GET applications no longer lists either', 'GET', AP, status(200) + t(
        'gone',
        "const ids = pm.response.json().map(a => a.id);",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('app_user'));",
        "pm.expect(ids).to.not.include(pm.collectionVariables.get('app_admin'));")),
]})

D = V + '/dashboard-settings'
P = A + '/preferences/newman-pref'
folders.append({'name': '60 dashboard settings and preferences per user', 'item': [
    req('DELETE dashboard-settings starts clean', 'DELETE', D, status(200)),
    req('PUT dashboard-settings refuses an unknown key', 'PUT', D, msg(400, 'Unknown dashboard setting key'), body={'key': 'newman', 'value': 'x'}),
    req('PUT dashboard-settings stores one key', 'PUT', D, status(200) + t(
        'the stored settings', "pm.expect(pm.response.json()).to.eql({default_view: 'favourites'});"),
        body={'key': 'default_view', 'value': 'favourites'}),
    req('PUT dashboard-settings stores several keys', 'PUT', D, status(200) + t(
        'merged with the earlier key',
        "pm.expect(pm.response.json()).to.eql({default_view: 'favourites', layout: 'grid', visible_widgets: ['recent', 'expiring']});"),
        body={'settings': {'layout': 'grid', 'visible_widgets': ['recent', 'expiring']}}),
    req('GET dashboard-settings/{key} reads one', 'GET', D + '/layout', status(200) + t(
        'the value', "pm.expect(pm.response.json()).to.eql({key: 'layout', value: 'grid'});")),
    req('GET dashboard-settings/{key} refuses an unknown key', 'GET', D + '/newman', msg(400, 'Unknown dashboard setting key')),
    req('GET dashboard-settings (non-admin) does not see the admin\'s settings', 'GET', D, status(200) + t(
        'nothing of the admin\'s', "pm.expect(pm.response.text()).to.not.include('favourites');"), who=USER),
    req('GET dashboard-settings (anonymous) is refused', 'GET', D, ANON, who=None),
    req('DELETE dashboard-settings resets them', 'DELETE', D, status(200) + t(
        'deleted', "pm.expect(pm.response.json()).to.eql({status: 'deleted'});")),
    req('GET dashboard-settings is empty again', 'GET', D, status(200) + t(
        'empty', "pm.expect(Object.keys(pm.response.json())).to.have.lengthOf(0);")),
    req('PUT preferences/{key} stores a value', 'PUT', P, status(200) + t(
        'the value', "pm.expect(pm.response.json()).to.eql({value: 'on'});"), body={'value': 'on'}),
    req('GET preferences/{key} reads it back', 'GET', P, status(200) + t(
        'stored', "pm.expect(pm.response.json()).to.eql({value: 'on'});")),
    req('GET preferences/{key} (non-admin) has its own, unset value', 'GET', P, status(200) + t(
        'not the admin\'s', "pm.expect(pm.response.json()).to.eql({value: null});"), who=USER),
    req('PUT preferences/{key} refuses a value over 4 KB', 'PUT', P, msg(400, 'Value too large') + t(
        'the stored value is unchanged', "// checked by the next request"),
        body='{"value": "{{big_value}}"}', pre="pm.collectionVariables.set('big_value', 'a'.repeat(5000));"),
    req('GET preferences/{key} still reads the earlier value', 'GET', P, status(200) + t(
        'unchanged', "pm.expect(pm.response.json()).to.eql({value: 'on'});")),
    req('GET preferences/{key} refuses a blank key', 'GET', A + '/preferences/%20', msg(400, 'Invalid key')),
    req('GET preferences/{key} (anonymous) is refused', 'GET', P, ANON, who=None),
    req('PUT preferences/{key} with an empty value deletes it', 'PUT', P, status(200) + t(
        'cleared', "pm.expect(pm.response.json()).to.eql({value: null});"), body={'value': ''}),
    req('GET preferences/{key} is unset again', 'GET', P, status(200) + t(
        'unset', "pm.expect(pm.response.json()).to.eql({value: null});")),
]})

coll = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'keepiq-api-flows')),
             'name': 'Keepiq API: seeded success paths',
             'description': 'Creates its own folders, secret types, expiry policies, a SIEM sink, two applications, dashboard settings and a preference; reads each back after every write, changes it, and removes it again, asserting the stored state and the non-admin (428 forbidden, Keepiq\'s OCS refusal) and anonymous refusals on the real objects. Leaves the instance as it found it. Vault writes that need the in-browser RSA flow are not here (see README-newman.md). 00 setup creates its own user and app passwords; 99 teardown revokes them. Nothing depends on demo data.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in (
        'run', 'folder_parent', 'folder_child', 'type_own', 'type_global', 'type_system', 'policy_admin', 'policy_user',
        'sink_id', 'app_user', 'app_admin', 'big_value', 'throttle_tries')],
}
out = f'{REPO}/tests/integration/keepiq-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in coll['item']), 'requests')
