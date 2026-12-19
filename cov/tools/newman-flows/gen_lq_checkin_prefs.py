"""larpinq-api-checkin-prefs-depth (cov-newman-1, 19 Dec 2026). Usage: python3 gen_lq_checkin_prefs.py <larpinq repo>

Depth for two larpinq routes that the reach collections only hit once or with a guard:
POST /api/events/{id}/checkin-code (CheckinByCode) and GET/PUT /api/preferences/{key} (PreferencesController).
"""
import json, sys, uuid
from flowlib import req, t, status, ADMIN

USER = ("{{reach_user}}", "{{user_token}}")
repo = sys.argv[1]
read = json.load(open(f'{repo}/tests/integration/larpinq-api-reach-read.postman_collection.json'))
setup, teardown = read['item'][0], read['item'][-1]
assert setup['name'] == '00 setup' and teardown['name'] == '99 teardown'
A = '/index.php/apps/larpinq'
OR = '/index.php/apps/openregister/api/objects/larpinq'
CODE_RE = '/^[A-Z2-7]{26}$/'


def keep(var, expr):
    return f"pm.collectionVariables.set('{var}', {expr});"


def guid(var):
    return f"pm.collectionVariables.set('{var}', pm.variables.replaceIn('{{{{$guid}}}}'));"


def checkin(name, event, body, tests, who=ADMIN):
    return req(name, 'POST', A + f'/api/events/{event}/checkin-code', tests, who=who, body=body)


UNKNOWN = t('answers status unknown and nothing else', "pm.expect(pm.response.json()).to.eql({status: 'unknown'});")

ck = []
ck.append(req('seed an event (no approval needed, so a registration is accepted at once)', 'POST', OR + '/larping_event',
    status(201, 200) + t('event id kept', "const b = pm.response.json();", "pm.expect(b.id).to.be.a('string').and.not.empty;", keep('ck_event', 'b.id')),
    body={'name': 'Newman check-in event', 'title': 'Newman check-in event', 'startDate': '2030-01-01T10:00:00Z', 'endDate': '2030-01-02T10:00:00Z'}))
for tag in ('a', 'b'):
    ck.append(req(f'seed character {tag.upper()} owned by a fresh player', 'POST', OR + '/character',
        status(201, 200) + t('character id kept', "const b = pm.response.json();", "pm.expect(b.id).to.be.a('string').and.not.empty;", keep(f'ck_char_{tag}', 'b.id')),
        body='{"name": "Newman check-in %s", "ocName": "{{ck_player_%s}}"}' % (tag.upper(), tag), pre=guid(f'ck_player_{tag}')))
    ck.append(req(f'register character {tag.upper()} -> accepted with a hidden check-in code', 'POST', OR + '/larping_registration',
        status(201, 200) + t('accepted, the code is masked on a plain read', "const b = pm.response.json();",
            "pm.expect(b.status).to.eql('accepted');", "pm.expect(b.checkinCode).to.be.a('string').and.not.match(%s);" % CODE_RE,
            keep(f'ck_reg_{tag}', 'b.id')),
        body='{"event": "{{ck_event}}", "character": "{{ck_char_%s}}", "player": "{{ck_player_%s}}", "playerUid": "{{admin_user}}"}' % (tag, tag)))
    ck.append(req(f'read registration {tag.upper()} with _reveal=checkinCode', 'GET', OR + '/larping_registration/{{ck_reg_%s}}?_reveal=checkinCode' % tag,
        status(200) + t('the code is 26 base32 characters', "const c = pm.response.json().checkinCode;",
            "pm.expect(c).to.match(%s);" % CODE_RE, keep(f'ck_code_{tag}', 'c'))))
ck.append(req('cancel registration B (its code stays on the record)', 'PATCH', OR + '/larping_registration/{{ck_reg_b}}',
    status(200) + t('status cancelled', "pm.expect(pm.response.json().status).to.eql('cancelled');"), body={'status': 'cancelled'}))

ck.append(checkin('a well-formed code nobody holds -> 404 unknown', '{{ck_event}}', {'code': 'AAAAAAAAAAAAAAAAAAAAAAAAAA'}, status(404) + UNKNOWN))
ck.append(checkin('no code at all -> 404 unknown', '{{ck_event}}', {}, status(404) + UNKNOWN))
ck.append(checkin('a malformed code -> 404 unknown', '{{ck_event}}', {'code': 'not-a-code!'}, status(404) + UNKNOWN))
ck.append(checkin("A's code at another event -> 404 unknown (says nothing about other events)", '{{missing_id}}', '{"code": "{{ck_code_a}}"}', status(404) + UNKNOWN))
ck.append(checkin("A's code by a non-game-master -> 403", '{{ck_event}}', '{"code": "{{ck_code_a}}"}',
    status(403) + t('the refusal says why', "pm.expect(pm.response.json().error).to.eql('Access denied');"), who=USER))
ck.append(req('the refused attempts recorded no attendance', 'GET', OR + '/larping_attendance?event={{ck_event}}',
    status(200) + t('no attendance for the event yet', "pm.expect(pm.response.json().results).to.eql([]);")))
ck.append(checkin("A's code -> 200 checked-in with who was checked in", '{{ck_event}}', '{"code": "{{ck_code_a}}"}',
    status(200) + t('names the player account and the character', "pm.expect(pm.response.json()).to.eql({status: 'checked-in', name: pm.collectionVariables.get('admin_user'), character: 'Newman check-in A'});")))
ck.append(req('the check-in is one attendance record stamped by the game master', 'GET', OR + '/larping_attendance?event={{ck_event}}',
    status(200) + t('one checked-in record for character A', "const rows = pm.response.json().results;",
        "pm.expect(rows.length).to.eql(1);", "pm.expect(rows[0].character).to.eql(pm.collectionVariables.get('ck_char_a'));",
        "pm.expect(rows[0].status).to.eql('checked-in');", "pm.expect(rows[0].checkedInBy).to.eql(pm.collectionVariables.get('admin_user'));",
        keep('ck_attendance', 'rows[0].id'))))
ck.append(checkin("A's code again, typed lower-case in groups -> 200 already", '{{ck_event}}',
    '{"code": "{{ck_code_grouped}}"}',
    status(200) + t('already, with when and by whom', "const b = pm.response.json();",
        "pm.expect(Object.keys(b).sort()).to.eql(['at', 'by', 'status']);", "pm.expect(b.status).to.eql('already');",
        "pm.expect(b.by).to.eql(pm.collectionVariables.get('admin_user'));", "pm.expect(Number.isNaN(Date.parse(b.at))).to.eql(false);")))
ck[-1]['event'].insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': [
    "const c = pm.collectionVariables.get('ck_code_a').toLowerCase();",
    "pm.collectionVariables.set('ck_code_grouped', ' ' + c.match(/.{1,5}/g).join('-') + ' ');"]}})
ck.append(req('the second scan added no record', 'GET', OR + '/larping_attendance?event={{ck_event}}',
    status(200) + t('still one record', "pm.expect(pm.response.json().results.length).to.eql(1);")))
HISTORY = '/api/players/{{%s}}/attendance'
ck.append(req("player A's attendance history lists the check-in", 'GET', A + HISTORY % 'ck_player_a',
    status(200) + t('one event, with the event, the character and when', "const b = pm.response.json();",
        "pm.expect(b.count).to.eql(1);", "pm.expect(b.events.length).to.eql(1);", "const row = b.events[0];",
        "pm.expect(row.id).to.eql(pm.collectionVariables.get('ck_attendance'));",
        "pm.expect(row.event).to.eql({id: pm.collectionVariables.get('ck_event'), name: 'Newman check-in event'});",
        "pm.expect(row.character).to.eql({id: pm.collectionVariables.get('ck_char_a'), name: 'Newman check-in A'});",
        "pm.expect(row.eventStartDate).to.eql('2030-01-01T10:00:00+00:00');",
        "pm.expect(Number.isNaN(Date.parse(row.checkedInAt))).to.eql(false);")))
ck.append(req("player B (never checked in) has an empty history", 'GET', A + HISTORY % 'ck_player_b',
    status(200) + t('count 0, no events', "pm.expect(pm.response.json()).to.eql({count: 0, events: []});")))
ck.append(req("player A's history for a user who is neither game master nor that player -> 403", 'GET', A + HISTORY % 'ck_player_a',
    status(403) + t('says who may see it', "pm.expect(pm.response.json().error).to.eql('Only game masters and the player see this history');"), who=USER))
ck.append(req("player A's history without a session -> 401", 'GET', A + HISTORY % 'ck_player_a', status(401), who=None))
ck.append(checkin("B's code (registration cancelled) -> 409 not-accepted", '{{ck_event}}', '{"code": "{{ck_code_b}}"}',
    status(409) + t('answers not-accepted', "pm.expect(pm.response.json()).to.eql({status: 'not-accepted'});")))
ck.append(checkin("B's code without a session -> 401", '{{ck_event}}', '{"code": "{{ck_code_b}}"}', status(401), who=None))
ck.append(req('cleanup: delete the attendance', 'DELETE', OR + '/larping_attendance/{{ck_attendance}}', status(200, 204)))
for tag in ('a', 'b'):
    ck.append(req(f'cleanup: delete registration {tag.upper()}', 'DELETE', OR + '/larping_registration/{{ck_reg_%s}}' % tag, status(200, 204)))
    ck.append(req(f'cleanup: delete character {tag.upper()}', 'DELETE', OR + '/character/{{ck_char_%s}}' % tag, status(200, 204)))
ck.append(req('cleanup: delete the event', 'DELETE', OR + '/larping_event/{{ck_event}}', status(200, 204)))

KEY = 'newman-depth-pref'
pf = []
VALUE = lambda v: t(f'value is {json.dumps(v)}', f"pm.expect(pm.response.json()).to.eql({{value: {json.dumps(v)}}});")
INVALID = status(400) + t('says Invalid key', "pm.expect(pm.response.json().message).to.eql('Invalid key');")
pf.append(req('start clean: clear the preference of the admin', 'PUT', A + f'/api/preferences/{KEY}', status(200) + VALUE(None), body={'value': ''}))
pf.append(req('start clean: clear the preference of the non-admin user', 'PUT', A + f'/api/preferences/{KEY}', status(200) + VALUE(None), who=USER, body={'value': ''}))
pf.append(req('an unset preference reads null', 'GET', A + f'/api/preferences/{KEY}', status(200) + VALUE(None)))
pf.append(req('the admin stores a value', 'PUT', A + f'/api/preferences/{KEY}', status(200) + VALUE('compact'), body={'value': 'compact'}))
pf.append(req('the admin reads it back', 'GET', A + f'/api/preferences/{KEY}', status(200) + VALUE('compact')))
pf.append(req('the key is case-insensitive and drops other characters', 'GET', A + '/api/preferences/NEWMAN-DEPTH-PREF', status(200) + VALUE('compact')))
pf.append(req('a key with stray characters names the same preference', 'GET', A + '/api/preferences/newman-depth-pref%21', status(200) + VALUE('compact')))
pf.append(req("the non-admin user does not see the admin's value", 'GET', A + f'/api/preferences/{KEY}', status(200) + VALUE(None), who=USER))
pf.append(req('the non-admin user stores an own value', 'PUT', A + f'/api/preferences/{KEY}', status(200) + VALUE('wide'), who=USER, body={'value': 'wide'}))
pf.append(req("the admin's value is unchanged", 'GET', A + f'/api/preferences/{KEY}', status(200) + VALUE('compact')))
pf.append(req('a key with no allowed character -> 400 (read)', 'GET', A + '/api/preferences/%21%21%21', INVALID))
pf.append(req('a key with no allowed character -> 400 (write)', 'PUT', A + '/api/preferences/%21%21%21', INVALID, body={'value': 'x'}))
pf.append(req('read without a session -> 401', 'GET', A + f'/api/preferences/{KEY}', status(401), who=None))
pf.append(req('write without a session -> 401', 'PUT', A + f'/api/preferences/{KEY}', status(401), who=None, body={'value': 'x'}))
pf.append(req('an empty value clears it', 'PUT', A + f'/api/preferences/{KEY}', status(200) + VALUE(None), body={'value': ''}))
pf.append(req('after clearing it reads null', 'GET', A + f'/api/preferences/{KEY}', status(200) + VALUE(None)))
pf.append(req('cleanup: clear the value of the non-admin user', 'PUT', A + f'/api/preferences/{KEY}', status(200) + VALUE(None), who=USER, body={'value': ''}))

oa = []
oa.append(req('the installed app version (provisioning API)', 'GET', '/ocs/v2.php/cloud/apps/larpinq?format=json',
    status(200) + t('version kept', "const v = pm.response.json().ocs.data.version;", "pm.expect(v).to.be.a('string').and.not.empty;", keep('app_version', 'v'))))
oa.append(req('the OpenAPI document is public and open to other origins', 'GET', A + '/api/openapi.json',
    status(200) + t('CORS allows any origin', "pm.expect(pm.response.headers.get('Access-Control-Allow-Origin')).to.eql('*');")
    + t('an OpenAPI 3 document for Larpinq with paths', "const d = pm.response.json();", "pm.expect(d.openapi).to.match(/^3\\./);",
        "pm.expect(d.info.title).to.eql('Larpinq');", "pm.expect(Object.keys(d.paths).length).to.be.above(0);")
    + t('info.version is the installed app version', "pm.expect(pm.response.json().info.version).to.eql(pm.collectionVariables.get('app_version'));"),
    who=None))

CFG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/larpinq/newman_probe?format=json'
STORED = lambda v: t(f'app config newman_probe is {json.dumps(v)}', f"pm.expect(pm.response.json().ocs.data.data).to.eql({json.dumps(v)});")
SETUP_REFUSED = status(403) + t('the refusal names the admin setting', "pm.expect(pm.response.json().message).to.match(/must be an admin/);")
su = []
su.append(req('setup status: wizard version, datasets and steps', 'GET', A + '/api/setup/status',
    status(200) + t('version 1, completed, the two datasets and three steps', "const b = pm.response.json();",
        "pm.expect(b.version).to.eql(1);", "pm.expect(b.completed).to.eql(true);", "pm.expect(b.provisioned).to.be.a('boolean');",
        "pm.expect(b.datasets.map(d => d.id)).to.eql(['none', 'demo']);",
        "b.datasets.forEach(d => { pm.expect(d.label).to.be.a('string').and.not.empty; pm.expect(d.objectCount).to.be.a('number'); });",
        "pm.expect(Object.keys(b.steps)).to.eql(['welcome', 'demo-data', 'done']);",
        "pm.expect(b.steps['demo-data'].done).to.be.a('boolean');")))
su.append(req('setup status as a non-admin -> 403', 'GET', A + '/api/setup/status', SETUP_REFUSED, who=USER))
su.append(req('save a setup value -> success', 'POST', A + '/api/setup/config',
    status(200) + t('success', "pm.expect(pm.response.json()).to.eql({success: true});"), body={'newman_probe': 'stored'}))
su.append(req('the value is in the app config', 'GET', CFG, status(200) + STORED('stored')))
su.append(req('save with an unknown dataset -> refused, nothing written', 'POST', A + '/api/setup/config',
    status(200) + t('success false and names the dataset', "pm.expect(pm.response.json()).to.eql({success: false, message: 'No dataset is called \"no-such-set\".'});"),
    body={'demo_dataset': 'no-such-set', 'newman_probe': 'refused'}))
su.append(req('the refused save left the value alone', 'GET', CFG, status(200) + STORED('stored')))
su.append(req('save with a dataset that is not a name -> refused as "that"', 'POST', A + '/api/setup/config',
    status(200) + t('names it that', "pm.expect(pm.response.json()).to.eql({success: false, message: 'No dataset is called \"that\".'});"),
    body={'demo_dataset': ['demo']}))
su.append(req('a structured value is stored as JSON', 'POST', A + '/api/setup/config',
    status(200) + t('success', "pm.expect(pm.response.json()).to.eql({success: true});"), body={'newman_probe': {'a': 1}}))
su.append(req('the app config holds the JSON text', 'GET', CFG, status(200) + STORED('{"a":1}')))
su.append(req('save as a non-admin -> 403, nothing written', 'POST', A + '/api/setup/config', SETUP_REFUSED, who=USER, body={'newman_probe': 'by-user'}))
su.append(req('save without a session -> 401', 'POST', A + '/api/setup/config', status(401), who=None, body={'newman_probe': 'anon'}))
su.append(req('the refused saves left the JSON value', 'GET', CFG, status(200) + STORED('{"a":1}')))
su.append(req('an unknown setup action -> 404 naming it', 'POST', A + '/api/setup/action/newman-nope',
    status(404) + t('success false and the action', "const b = pm.response.json();", "pm.expect(b.success).to.eql(false);",
        "pm.expect(b.message).to.eql('Unknown setup action: newman-nope');")))
su.append(req('cleanup: delete the probe value (needs the password itself, not an app password)', 'DELETE', CFG, status(200), who=('{{admin_user}}', '{{admin_password}}')))

S = A + '/api/settings'
OBJECT_TYPES = ['ability', 'character', 'condition', 'effect', 'event', 'item', 'player', 'setting', 'skill']
ADMIN_ONLY = status(403) + t('the refusal says admin', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');")
st = []
st.append(req('settings as a non-admin: no configuration, no registers', 'GET', S,
    status(200) + t('the non-admin shape', "const b = pm.response.json();",
        "pm.expect(Object.keys(b).sort()).to.eql(['availableRegisters', 'isAdmin', 'objectTypes', 'openRegisters']);",
        "pm.expect(b.isAdmin).to.eql(false);", "pm.expect(b.openRegisters).to.eql(true);", "pm.expect(b.availableRegisters).to.eql([]);",
        f"pm.expect(b.objectTypes).to.eql({json.dumps(OBJECT_TYPES)});"), who=USER))
st.append(req('settings as the admin: configuration and registers', 'GET', S,
    status(200) + t('the admin shape, current schema ids kept', "const b = pm.response.json();",
        "pm.expect(b.isAdmin).to.eql(true);", "pm.expect(b.availableRegisters.map(r => r.slug)).to.include('larpinq');",
        "pm.expect(b.configuration.event_schema).to.match(/^[0-9]+$/);", "pm.expect(b.configuration.skill_schema).to.match(/^[0-9]+$/);",
        keep('st_event_schema', 'b.configuration.event_schema'), keep('st_skill_schema', 'b.configuration.skill_schema'))))
st.append(req('PUT settings: a list value and an unknown key are ignored, an integer is stored as text', 'PUT', S,
    status(200) + t('success with the stored configuration', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.config.event_schema).to.eql(pm.collectionVariables.get('st_event_schema'));",
        "pm.expect(b.config.skill_schema).to.eql(pm.collectionVariables.get('st_skill_schema'));",
        "pm.expect(b.config).to.not.have.property('newman_unknown');"),
    body='{"newman_unknown": "x", "event_schema": ["newman-not-a-schema"], "skill_schema": {{st_skill_schema}}}'))
st.append(req('the unknown key was not written to the app config', 'GET', '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/larpinq/newman_unknown?format=json',
    status(200) + t('empty', "pm.expect(pm.response.json().ocs.data.data).to.eql('');")))
st.append(req('the legacy POST alias writes the same way', 'POST', S,
    status(200) + t('success, event schema unchanged', "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);",
        "pm.expect(b.config.event_schema).to.eql(pm.collectionVariables.get('st_event_schema'));"),
    body='{"event_schema": "{{st_event_schema}}"}'))
st.append(req('PUT settings as a non-admin -> 403', 'PUT', S, ADMIN_ONLY, who=USER, body='{"event_schema": "1"}'))
st.append(req('POST settings as a non-admin -> 403', 'POST', S, ADMIN_ONLY, who=USER, body='{"event_schema": "1"}'))
st.append(req('PUT settings without a session -> 401', 'PUT', S, status(401), who=None, body='{"event_schema": "1"}'))
st.append(req('the refused writes left the event schema', 'GET', S,
    status(200) + t('unchanged', "pm.expect(pm.response.json().configuration.event_schema).to.eql(pm.collectionVariables.get('st_event_schema'));")))

ACCESS = ['/api/xp-awards/access', '/api/payments/access', '/api/builds/apply-access', '/api/worlds/copy-access',
          '/api/characters/game-master-access', '/api/events/runsheet-access']
PW_ADMIN = ('{{admin_user}}', '{{admin_password}}')
GROUPS = '/ocs/v2.php/cloud/users/{{reach_user}}/groups?format=json'
OCS_OK = status(200) + t('OCS ok', "pm.expect(pm.response.json().ocs.meta.statuscode).to.eql(200);")
ac = []
for path in ACCESS:
    ac.append(req(f'{path} for a plain user -> not allowed', 'GET', A + path,
        status(200) + t('allowed false', "pm.expect(pm.response.json()).to.eql({allowed: false});"), who=USER))
ac.append(req('a plain user cannot read a casting proposal', 'GET', A + '/api/events/{{missing_id}}/casting/proposal',
    status(403) + t('Access denied', "pm.expect(pm.response.json().error).to.eql('Access denied');"), who=USER))
ac.append(req('make the non-admin user a game master', 'POST', GROUPS, OCS_OK, who=PW_ADMIN, body={'groupid': 'gamemasters'}))
for path in ACCESS:
    ac.append(req(f'{path} for a game master who is no admin -> allowed', 'GET', A + path,
        status(200) + t('allowed true', "pm.expect(pm.response.json()).to.eql({allowed: true});"), who=USER))
ac.append(req('a game master reads the casting proposal of an event without casting', 'GET', A + '/api/events/{{missing_id}}/casting/proposal',
    status(200) + t('empty proposal', "pm.expect(pm.response.json()).to.eql({pairs: [], unmatched: [], characters: []});"), who=USER))
ac.append(req('a game master who is no admin still cannot list PDF templates (admin-only)', 'GET', A + '/api/pdf/templates',
    status(403) + t('says admin', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');"), who=USER))
ac.append(req('cleanup: the non-admin user is no game master again', 'DELETE', GROUPS, OCS_OK, who=PW_ADMIN, body={'groupid': 'gamemasters'}))
ac.append(req('after leaving the group the game-master answer is false again', 'GET', A + '/api/characters/game-master-access',
    status(200) + t('allowed false', "pm.expect(pm.response.json()).to.eql({allowed: false});"), who=USER))

col = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'larpinq-api-checkin-prefs-depth')),
             'name': 'Larpinq API: check-in by code, attendance history, preferences, OpenAPI, setup and settings depth',
             'description': "Seeded depth for POST /api/events/{id}/checkin-code: an event with two accepted registrations, one later cancelled; their codes are read with _reveal=checkinCode. Unknown, empty, malformed and other-event codes all answer 404 {status: unknown}; a non-game-master is refused 403 and no session 401; the accepted code checks in once (one attendance record stamped by the game master), the same code typed lower-case in groups answers already; the cancelled registration's code answers 409 not-accepted; GET /api/players/{id}/attendance lists that check-in for player A, nothing for player B, refuses a non-game-master 403 and no session 401. And GET/PUT /api/preferences/{key}: per-user values, key normalisation, 400 for a key with no allowed character, 401 without a session, an empty value clears. And GET /api/openapi.json: public, CORS *, an OpenAPI 3 document whose info.version is the installed app version. Each folder deletes what it made. 00 setup and 99 teardown are the same as larpinq-api-reach-read's. Generated by cov/tools/newman-flows/gen_lq_checkin_prefs.py on the state branch. Needs no demo data.",
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'variable': read['variable'] + [{'key': k, 'value': ''} for k in (
        'ck_event', 'ck_player_a', 'ck_player_b', 'ck_char_a', 'ck_char_b', 'ck_reg_a', 'ck_reg_b',
        'ck_code_a', 'ck_code_b', 'ck_code_grouped', 'ck_attendance', 'app_version', 'st_event_schema', 'st_skill_schema')],
    'item': [setup, {'name': '10 seeded: check-in by code', 'item': ck},
             {'name': '20 preferences per user', 'item': pf},
             {'name': '30 OpenAPI document', 'item': oa},
             {'name': '40 setup wizard config', 'item': su},
             {'name': '50 settings', 'item': st},
             {'name': '60 game-master access answers', 'item': ac}, teardown],
}
if read.get('event'):
    col['event'] = read['event']
out = f'{repo}/tests/integration/larpinq-api-checkin-prefs-depth.postman_collection.json'
json.dump(col, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in col['item']))
