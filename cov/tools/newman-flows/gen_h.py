"""Generate humaniq tests/postman/humaniq-api-flows.postman_collection.json (cov-newman-2, 7 Dec 2026)."""
import json, sys, uuid
sys.path.insert(0, '/tmp/claude-0/sp')
from flowlib import req, t, status, ADMIN, USER, REFUSED_ANON

REPO = sys.argv[1]
src = json.load(open(f'{REPO}/tests/postman/humaniq-api-read.postman_collection.json'))
SETUP, TEARDOWN = src['item'][0], src['item'][-1]
HQ = '/index.php/apps/humaniq/api'
OBJ = '/index.php/apps/openregister/api/objects/humaniq'

folders = []

folders.append({'name': '10 seeded employee for the non-admin user', 'item': [
    req('create an Employee linked to {{user_name}}', 'POST', f'{OBJ}/Employee', status(201) + t(
        'the employee is linked to the Nextcloud account',
        "const b = pm.response.json();",
        "pm.expect(b.nextcloudUserId).to.eql(pm.collectionVariables.get('user_name'));",
        "pm.expect(b.lastName).to.eql('Newman');",
        "pm.collectionVariables.set('employee_id', b.id);"),
        body='{"firstName": "Nora", "lastName": "Newman", "startDate": "2026-01-01", "employeeNumber": "NM-{{$timestamp}}", "nextcloudUserId": "{{user_name}}"}'),
    req('GET /api/employees/{id}/history: an empty history', 'GET', f'{HQ}/employees/{{{{employee_id}}}}/history', status(200) + t(
        'the history of this employee',
        "const b = pm.response.json();",
        "pm.expect(b.employeeId).to.eql(pm.collectionVariables.get('employee_id'));",
        "pm.expect(b.events).to.be.an('array');")),
    req('GET /api/employees/{id}/dossier-status: incomplete without an identity document', 'GET', f'{HQ}/employees/{{{{employee_id}}}}/dossier-status', status(200) + t(
        'the dossier lists the missing identity document',
        "const b = pm.response.json();",
        "pm.expect(b.employeeId).to.eql(pm.collectionVariables.get('employee_id'));",
        "pm.expect(b.complete).to.eql(false);",
        "const id = b.requirements.find(r => r.requirementCode === 'id');",
        "pm.expect(id, 'identity requirement').to.be.an('object');",
        "pm.expect(id.status).to.eql('ontbreekt');")),
    req('GET /api/employees/{id}/employments: no contracts yet', 'GET', f'{HQ}/employees/{{{{employee_id}}}}/employments', status(200) + t(
        'no contracts, zero hours',
        "const b = pm.response.json();",
        "pm.expect(b.contracts).to.eql([]);",
        "pm.expect(b.totalHoursPerWeek).to.eql(0);",
        "pm.expect(b.concurrent).to.eql(false);")),
]})

A = f'{HQ}/attendance'
folders.append({'name': '20 attendance: clock in and out as the employee', 'item': [
    req('POST clock-in (anonymous) is refused', 'POST', A + '/clock-in', REFUSED_ANON, who=None, body={}),
    req('POST clock-out before clocking in is 409', 'POST', A + '/clock-out', status(409) + t(
        'no open day', "pm.expect(pm.response.json().error).to.include('no open day');"), who=USER, body={}),
    req('POST clock-in opens the day', 'POST', A + '/clock-in', status(201) + t(
        'an open record for the caller\'s employee',
        "const r = pm.response.json().record;",
        "pm.expect(r.employeeId).to.eql(pm.collectionVariables.get('employee_id'));",
        "pm.expect(r.userId).to.eql(pm.collectionVariables.get('user_name'));",
        "pm.expect(r.status).to.eql('open');",
        "pm.expect(r.date).to.match(/^\\d{4}-\\d{2}-\\d{2}$/);",
        "pm.collectionVariables.set('attendance_id', r.id);"), who=USER, body={}),
    req('POST clock-in again is 409', 'POST', A + '/clock-in', status(409) + t(
        'a day is already open', "pm.expect(pm.response.json().error).to.include('already open');"), who=USER, body={}),
    req('POST clock-out with a negative break is 400', 'POST', A + '/clock-out', status(400) + t(
        'the break is refused', "pm.expect(pm.response.json().error).to.include('negative');"), who=USER, body={'breakMinutes': -5}),
    req('POST clock-out closes the day with the break', 'POST', A + '/clock-out', status(200) + t(
        'the same record, closed, with the break',
        "const r = pm.response.json().record;",
        "pm.expect(r.id).to.eql(pm.collectionVariables.get('attendance_id'));",
        "pm.expect(r.status).to.eql('gesloten');",
        "pm.expect(r.breakMinutes).to.eql(15);",
        "pm.expect(r.clockOut).to.be.a('string').and.not.empty;"), who=USER, body={'breakMinutes': 15}),
    req('POST clock-out again is 409', 'POST', A + '/clock-out', status(409), who=USER, body={}),
]})

T = f'{HQ}/time-entries'
TB = '{"domainObjectType": "humaniq:Employee", "domainObjectRef": "{{employee_id}}"}'
folders.append({'name': '30 time entries: timer start, stop, summary', 'item': [
    req('GET timer: none running', 'GET', T + '/timer', status(200) + t('none', "pm.expect(pm.response.json().status).to.eql('none');"), who=USER),
    req('POST timer/stop without a timer is 404', 'POST', T + '/timer/stop', status(404) + t(
        'nothing to stop', "pm.expect(pm.response.json().status).to.eql('none');"), who=USER, body={}),
    req('POST timer/start without a host object is 400', 'POST', T + '/timer/start', status(400) + t(
        'invalid', "pm.expect(pm.response.json().status).to.eql('invalid');"), who=USER, body={}),
    req('POST timer/start (anonymous) is refused', 'POST', T + '/timer/start', REFUSED_ANON, who=None, body=TB),
    req('POST timer/start starts a timer on the employee', 'POST', T + '/timer/start', status(200) + t(
        'a running draft entry on the host object',
        "const b = pm.response.json();",
        "pm.expect(b.status).to.eql('running');",
        "pm.expect(b.entry.domainObjectType).to.eql('humaniq:Employee');",
        "pm.expect(b.entry.domainObjectRef).to.eql(pm.collectionVariables.get('employee_id'));",
        "pm.expect(b.entry.approvalState).to.eql('draft');",
        "pm.expect(b.entry.origin).to.eql('timer');",
        "pm.collectionVariables.set('time_entry_id', b.entry.id);"), who=USER, body=TB),
    req('POST timer/start again is 409 already-running', 'POST', T + '/timer/start', status(409) + t(
        'the running entry is returned',
        "const b = pm.response.json();",
        "pm.expect(b.status).to.eql('already-running');",
        "pm.expect(b.entry.id).to.eql(pm.collectionVariables.get('time_entry_id'));"), who=USER, body=TB),
    req('GET timer: running', 'GET', T + '/timer', status(200) + t(
        'the running entry',
        "const b = pm.response.json();", "pm.expect(b.status).to.eql('running');",
        "pm.expect(b.entry.id).to.eql(pm.collectionVariables.get('time_entry_id'));"), who=USER),
    req('POST timer/stop stops it', 'POST', T + '/timer/stop', status(200) + t(
        'stopped, same entry',
        "const b = pm.response.json();", "pm.expect(b.status).to.eql('stopped');",
        "pm.expect(b.entry.id).to.eql(pm.collectionVariables.get('time_entry_id'));"), who=USER, body={}),
    req('GET timer: none again', 'GET', T + '/timer', status(200) + t('none', "pm.expect(pm.response.json().status).to.eql('none');"), who=USER),
    req('GET summary counts the entry', 'GET', T + '/summary', status(200) + t(
        'at least the entry of this run',
        "const b = pm.response.json();", "pm.expect(b.entries).to.be.at.least(1);", "pm.expect(b.hours).to.be.a('number');"), who=USER),
    req('GET week lists the caller on the host object', 'GET', T + '/week?domainObjectType=humaniq:Employee&domainObjectRef={{employee_id}}', status(200) + t(
        'the caller is in the week',
        "const b = pm.response.json();",
        "pm.expect(b.people.map(p => p.userId)).to.include(pm.collectionVariables.get('user_name'));"), who=USER),
    req('GET estimate on the host object: no estimate', 'GET', T + '/estimate?domainObjectType=humaniq:Employee&domainObjectRef={{employee_id}}', status(200) + t(
        'no estimate', "const b = pm.response.json();", "pm.expect(b.hasEstimate).to.eql(false);", "pm.expect(b.spentHours).to.be.a('number');"), who=USER),
]})

L = f'{OBJ}/LeaveRequest'
folders.append({'name': '40 leave request: cost', 'item': [
    req('create a draft leave request', 'POST', L, status(201) + t(
        'a draft', "const b = pm.response.json();", "pm.expect(b.status).to.eql('draft');", "pm.collectionVariables.set('leave_id', b.id);"),
        body='{"employeeId": "{{employee_id}}", "leaveType": "vakantie", "startDate": "2026-12-21", "endDate": "2026-12-23", "status": "draft", "hours": 24}'),
    req('submit it', 'PATCH', L + '/{{leave_id}}', status(200) + t('submitted', "pm.expect(pm.response.json().status).to.eql('submitted');"), body={'status': 'submitted'}),
    req('GET /api/leave/requests/{id}/cost uses the hours entered', 'GET', f'{HQ}/leave/requests/{{{{leave_id}}}}/cost', status(200) + t(
        'the explicit hours, booked on 2026',
        "const b = pm.response.json();",
        "pm.expect(b.requestId).to.eql(pm.collectionVariables.get('leave_id'));",
        "pm.expect(b.hours).to.eql(24);",
        "pm.expect(b.basis).to.eql('explicit');",
        "pm.expect(b.years).to.eql([{year: 2026, hours: 24, basis: 'explicit', basisLabel: 'Hours entered on the request'}]);")),
    req('GET cost (non-admin, request not shared) is 404', 'GET', f'{HQ}/leave/requests/{{{{leave_id}}}}/cost', status(404), who=USER),
    req('delete the leave request', 'DELETE', L + '/{{leave_id}}', status(204)),
    req('GET cost after the delete is 404', 'GET', f'{HQ}/leave/requests/{{{{leave_id}}}}/cost', status(404) + t(
        'not found', "pm.expect(pm.response.json().message).to.eql('Leave request not found.');")),
]})

N = f'{OBJ}/Announcement'
folders.append({'name': '50 announcement: publish, read, confirm', 'item': [
    req('create a concept announcement', 'POST', N, status(201) + t(
        'a concept', "const b = pm.response.json();", "pm.expect(b.status).to.eql('concept');", "pm.collectionVariables.set('announcement_id', b.id);"),
        body={'title': 'Newman notice', 'body': 'Read and confirm', 'audience': 'administration', 'status': 'concept', 'requiresConfirmation': True}),
    req('GET /api/announcements/mine does not show a concept', 'GET', f'{HQ}/announcements/mine', status(200) + t(
        'not in the list', "pm.expect(pm.response.json().announcements.map(a => a.id)).to.not.include(pm.collectionVariables.get('announcement_id'));"), who=USER),
    req('POST confirm of a concept is 404', 'POST', f'{HQ}/announcements/{{{{announcement_id}}}}/confirm', status(404), who=USER, body={}),
    req('publish it', 'PATCH', N + '/{{announcement_id}}', status(200) + t('published', "pm.expect(pm.response.json().status).to.eql('gepubliceerd');"), body={'status': 'gepubliceerd'}),
    req('GET /api/announcements/mine shows it unconfirmed', 'GET', f'{HQ}/announcements/mine', status(200) + t(
        'in the list, to be confirmed',
        "const a = pm.response.json().announcements.find(a => a.id === pm.collectionVariables.get('announcement_id'));",
        "pm.expect(a, 'announcement').to.be.an('object');",
        "pm.expect(a.title).to.eql('Newman notice');",
        "pm.expect(a.requiresConfirmation).to.eql(true);",
        "pm.expect(a.confirmed).to.eql(false);"), who=USER),
    req('POST confirm (anonymous) is refused', 'POST', f'{HQ}/announcements/{{{{announcement_id}}}}/confirm', REFUSED_ANON, who=None, body={}),
    req('POST confirm records the confirmation', 'POST', f'{HQ}/announcements/{{{{announcement_id}}}}/confirm', status(201) + t(
        'by the caller\'s employee',
        "const b = pm.response.json();",
        "pm.expect(b.announcementId).to.eql(pm.collectionVariables.get('announcement_id'));",
        "pm.expect(b.employeeId).to.eql(pm.collectionVariables.get('employee_id'));",
        "pm.expect(b.userId).to.eql(pm.collectionVariables.get('user_name'));",
        "pm.expect(b.confirmedAt).to.be.a('string').and.not.empty;"), who=USER, body={}),
    req('POST confirm again is 409', 'POST', f'{HQ}/announcements/{{{{announcement_id}}}}/confirm', status(409) + t(
        'already confirmed', "pm.expect(pm.response.json().message).to.include('already confirmed');"), who=USER, body={}),
    req('GET /api/announcements/mine shows it confirmed', 'GET', f'{HQ}/announcements/mine', status(200) + t(
        'confirmed with a time',
        "const a = pm.response.json().announcements.find(a => a.id === pm.collectionVariables.get('announcement_id'));",
        "pm.expect(a.confirmed).to.eql(true);",
        "pm.expect(a.confirmedAt).to.be.a('string').and.not.empty;"), who=USER),
    req('GET confirmations (non-HR) is refused', 'GET', f'{HQ}/announcements/confirmations?id={{{{announcement_id}}}}', status(403) + t(
        'only HR', "pm.expect(pm.response.json().message).to.include('Only HR');"), who=USER),
    req('GET confirmations (admin) shows the employee confirmed', 'GET', f'{HQ}/announcements/confirmations?id={{{{announcement_id}}}}', status(200) + t(
        'the seeded employee is confirmed',
        "const b = pm.response.json();",
        "pm.expect(b.announcementId).to.eql(pm.collectionVariables.get('announcement_id'));",
        "pm.expect(b.confirmed).to.be.at.least(1);",
        "const row = b.rows.find(r => r.id === pm.collectionVariables.get('employee_id'));",
        "pm.expect(row, 'employee row').to.be.an('object');",
        "pm.expect(row.confirmed).to.eql(true);")),
]})

folders.append({'name': '90 cleanup', 'item': [
    req('delete the announcement', 'DELETE', N + '/{{announcement_id}}', status(204)),
    req('GET confirmations after the delete is 404', 'GET', f'{HQ}/announcements/confirmations?id={{{{announcement_id}}}}', status(404)),
    req('delete the time entry', 'DELETE', f'{OBJ}/TimeEntry/{{{{time_entry_id}}}}', status(204)),
    req('delete the attendance record', 'DELETE', f'{OBJ}/AttendanceRecord/{{{{attendance_id}}}}', status(204)),
    req('delete the employee', 'DELETE', f'{OBJ}/Employee/{{{{employee_id}}}}', status(204)),
    req('POST clock-in without an employee is refused', 'POST', A + '/clock-in', status(404, 409, 403) + t(
        'no record is opened', "pm.expect(pm.response.json()).to.not.have.property('record');"), who=USER, body={}),
]})

coll = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'humaniq-api-flows')),
             'name': 'HumanIQ API: seeded success paths',
             'description': 'Seeds an Employee linked to the non-admin test user, then walks the self-service flows as that employee (clock in and out, a time-entry timer, confirming an announcement) and the HR reads (history, dossier status, employments, leave cost, confirmations), asserting the stored state after every write and the anonymous, non-HR and state refusals on the real objects. 90 cleanup deletes what it created; 00 setup and 99 teardown create and revoke app passwords. Nothing depends on demo data.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in (
        'employee_id', 'attendance_id', 'time_entry_id', 'leave_id', 'announcement_id')],
}
out = f'{REPO}/tests/postman/humaniq-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in coll['item']), 'requests')
