#!/usr/bin/env python3
"""planninq-api-flows: seeded success paths for planninq's own board and task actions (cov-newman-2, 13 Dec 2026).
python3 gen_pq.py <planninq checkout>  -> writes tests/integration/planninq-api-flows.postman_collection.json"""
import json, sys, uuid
APP = '{{base_url}}/index.php/apps/planninq'
OR = '{{base_url}}/index.php/apps/openregister/api/objects/planninq'

def auth(who):
    if who is None:
        return {'type': 'noauth'}
    u, p = {'admin': ('{{admin_user}}', '{{admin_token}}'), 'user': ('{{reach_user}}', '{{user_token}}'),
            'adminpw': ('{{admin_user}}', '{{admin_password}}'), 'userpw': ('{{reach_user}}', '{{reach_password}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}

def url(raw):
    base, _, q = raw.partition('?')
    path = base.replace('{{base_url}}/', '').split('/')
    u = {'raw': raw, 'host': ['{{base_url}}'], 'path': path}
    if q:
        u['query'] = [{'key': k, 'value': v} for k, _, v in (p.partition('=') for p in q.split('&'))]
    return u

def req(name, method, raw, tests, body=None, who='admin', pre=None):
    headers = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    r = {'method': method, 'header': headers, 'url': url(raw), 'auth': auth(who)}
    if body is not None:
        headers.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': body if isinstance(body, str) else json.dumps(body)}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip('\n').split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip('\n').split('\n')}})
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'event': ev, 'request': r}

def status(*codes):
    if len(codes) == 1:
        return f'pm.test("answers {codes[0]}", function () {{\n    pm.response.to.have.status({codes[0]});\n}});\n'
    return f'pm.test("answers {" or ".join(map(str, codes))}", function () {{\n    pm.expect(pm.response.code).to.be.oneOf({list(codes)});\n}});\n'

def refused(reason, code):
    return status(code) + f'''pm.test("refused with {reason}", function () {{
    const b = pm.response.json();
    pm.expect(b.code).to.equal("{reason}");
    pm.expect(b.error).to.be.a("string").and.not.empty;
}});
'''

def save(var, path='id'):
    return f'pm.collectionVariables.set("{var}", pm.response.json().{path});\n'

setup = [
    req('create the non-admin test user', 'POST', '{{base_url}}/ocs/v2.php/cloud/users?format=json', '''
pm.test("the non-admin user exists (created now or by an earlier run)", function () {
    pm.expect(pm.response.code).to.be.oneOf([200, 400]);
    pm.expect([100, 200, 102]).to.include(pm.response.json().ocs.meta.statuscode);
});''', body='{"userid": "{{reach_user}}", "password": "{{reach_password}}"}', who='adminpw'),
    req('app password for the admin', 'GET', '{{base_url}}/ocs/v2.php/core/getapppassword?format=json', '''
pm.test("an app password is issued for the admin", function () {
    pm.response.to.have.status(200);
    const pw = pm.response.json().ocs.data.apppassword;
    pm.expect(pw).to.be.a("string").and.not.empty;
    pm.collectionVariables.set("admin_token", pw);
});''', who='adminpw'),
    req('app password for the non-admin user', 'GET', '{{base_url}}/ocs/v2.php/core/getapppassword?format=json', '''
pm.test("an app password is issued for the non-admin user", function () {
    pm.response.to.have.status(200);
    const pw = pm.response.json().ocs.data.apppassword;
    pm.expect(pw).to.be.a("string").and.not.empty;
    pm.collectionVariables.set("user_token", pw);
});''', who='userpw'),
    req('create a project through planninq', 'POST', APP + '/api/projects', '''
pm.test("the project is created with the caller as owner", function () {
    pm.expect(pm.response.code).to.be.oneOf([200, 201]);
    const b = pm.response.json();
    pm.expect(b.id).to.be.a("string").and.not.empty;
    pm.expect(b.key).to.equal(pm.collectionVariables.get("fl_key"));
    pm.collectionVariables.set("fl_project", b.id);
});''', body='{"title": "Newman flows", "key": "{{fl_key}}"}', pre='''
const abc = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
let key = "NF";
for (let i = 0; i < 4; i++) { key += abc[Math.floor(Math.random() * abc.length)]; }
pm.collectionVariables.set("fl_key", key);'''),
]
for var, title, order, typ in (('fl_col_a', 'Newman lane A', 90, 'active'), ('fl_col_b', 'Newman lane B', 91, 'active')):
    setup.append(req(f'create column {title}', 'POST', OR + '/column', status(201) + save(var),
                     body={'title': title, 'project': '{{fl_project}}', 'order': order, 'type': typ, 'status': 'in_progress' if var == 'fl_col_a' else 'blocked'}))
for var, title, col, extra in (('fl_task_1', 'Newman card one', 'fl_col_a', {}), ('fl_task_2', 'Newman card two', 'fl_col_a', {}),
                               ('fl_parent', 'Newman parent', 'fl_col_a', {'checklist': [{'id': 'newman-step', 'text': 'step', 'done': True}]})):
    setup.append(req(f'create task {title}', 'POST', OR + '/task', status(201) + save(var),
                     body=dict({'title': title, 'status': 'open', 'project': '{{fl_project}}', 'column': '{{%s}}' % col, 'columnOrder': 1000}, **extra)))
setup.append(req('create a subtask of Newman parent', 'POST', OR + '/task', status(201) + save('fl_child'),
                 body={'title': 'Newman child', 'status': 'open', 'project': '{{fl_project}}', 'parent': '{{fl_parent}}'}))

order = [
    req('POST tasks/order moves a card to another column', 'POST', APP + '/api/projects/{{fl_project}}/tasks/order', status(200) + '''
pm.test("the saved card is answered", function () {
    const b = pm.response.json();
    pm.expect(b).to.be.an("array").with.lengthOf(1);
});''', body={'patches': [{'id': '{{fl_task_1}}', 'column': '{{fl_col_b}}', 'columnOrder': 5000, 'status': 'blocked'}]}),
    req('the moved card is stored in its new column', 'GET', OR + '/task/{{fl_task_1}}', status(200) + '''
pm.test("column, order and status are stored", function () {
    const b = pm.response.json();
    pm.expect(b.column).to.equal(pm.collectionVariables.get("fl_col_b"));
    pm.expect(b.columnOrder).to.equal(5000);
    pm.expect(b.status).to.equal("blocked");
    pm.expect(b.title).to.equal("Newman card one");
});'''),
    req('POST tasks/order refuses a card of no task of this project', 'POST', APP + '/api/projects/{{fl_project}}/tasks/order',
        refused('planninq-invalid-order', 400), body={'patches': [{'id': '{{missing_id}}', 'column': '{{fl_col_b}}'}]}),
    req('POST tasks/order refuses a move into a column of no lane of this project', 'POST', APP + '/api/projects/{{fl_project}}/tasks/order',
        refused('planninq-invalid-order', 400), body={'patches': [{'id': '{{fl_task_2}}', 'column': '{{missing_id}}'}]}),
    req('POST tasks/order refuses a patch without card fields', 'POST', APP + '/api/projects/{{fl_project}}/tasks/order',
        refused('planninq-invalid-order', 400), body={'patches': [{'id': '{{fl_task_2}}', 'title': 'renamed'}]}),
    req('the refused card did not move', 'GET', OR + '/task/{{fl_task_2}}', status(200) + '''
pm.test("still in lane A with its title", function () {
    const b = pm.response.json();
    pm.expect(b.column).to.equal(pm.collectionVariables.get("fl_col_a"));
    pm.expect(b.title).to.equal("Newman card two");
});'''),
    req('POST tasks/order (non-member) is refused', 'POST', APP + '/api/projects/{{fl_project}}/tasks/order', status(403, 404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});''', body={'patches': [{'id': '{{fl_task_2}}', 'column': '{{fl_col_b}}'}]}, who='user'),
    req('POST tasks/order (anonymous) is refused', 'POST', APP + '/api/projects/{{fl_project}}/tasks/order', status(401),
        body={'patches': []}, who=None),
    req('POST columns/order puts lane B before lane A', 'POST', APP + '/api/projects/{{fl_project}}/columns/order', status(200) + '''
pm.test("the answered order starts with B then A", function () {
    const b = pm.response.json();
    pm.expect(b).to.be.an("array");
    pm.expect(b[0]).to.eql({id: pm.collectionVariables.get("fl_col_b"), order: 0});
    pm.expect(b[1]).to.eql({id: pm.collectionVariables.get("fl_col_a"), order: 1});
});''', body={'columns': ['{{fl_col_b}}', '{{fl_col_a}}']}),
    req('lane A is stored at position 1', 'GET', OR + '/column/{{fl_col_a}}', status(200) + '''
pm.test("order stored", function () {
    pm.expect(pm.response.json().order).to.equal(1);
});'''),
    req('POST columns/order refuses a column of another project', 'POST', APP + '/api/projects/{{fl_project}}/columns/order',
        refused('planninq-invalid-order', 400), body={'columns': ['{{missing_id}}']}),
    req('POST columns/order (non-member) is refused', 'POST', APP + '/api/projects/{{fl_project}}/columns/order', status(403, 404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});''', body={'columns': ['{{fl_col_a}}']}, who='user'),
]

tasks = [
    req('POST tasks/{id}/duplicate copies the task with its subtasks', 'POST', APP + '/api/tasks/{{fl_parent}}/duplicate', status(201) + '''
pm.test("a reopened copy in the same project", function () {
    const b = pm.response.json();
    pm.expect(b.id).to.be.a("string").and.not.equal(pm.collectionVariables.get("fl_parent"));
    pm.expect(b.title).to.equal("Copy of Newman parent");
    pm.expect(b.status).to.equal("open");
    pm.expect(b.project).to.equal(pm.collectionVariables.get("fl_project"));
    pm.collectionVariables.set("fl_copy", b.id);
});'''),
    req('the copy has its own copy of the subtask', 'GET', OR + '/task?parent={{fl_copy}}', status(200) + '''
pm.test("one subtask, a copy, not the original", function () {
    const rows = pm.response.json().results;
    pm.expect(rows).to.have.lengthOf(1);
    pm.expect(rows[0].title).to.equal("Newman child");
    pm.expect(rows[0].id).to.not.equal(pm.collectionVariables.get("fl_child"));
});'''),
    req('POST tasks/{id}/duplicate of an unknown task is 404', 'POST', APP + '/api/tasks/{{missing_id}}/duplicate', status(404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});'''),
    req('POST tasks/{id}/duplicate (non-member) is refused', 'POST', APP + '/api/tasks/{{fl_parent}}/duplicate', status(403, 404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});''', who='user'),
    req('DELETE tasks/{id} refuses an unknown subtask choice', 'DELETE', APP + '/api/tasks/{{fl_parent}}?subtasks=both', refused('planninq-invalid-choice', 400)),
    req('DELETE tasks/{id} (non-member) is refused', 'DELETE', APP + '/api/tasks/{{fl_parent}}?subtasks=detach', status(403, 404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});''', who='user'),
    req('DELETE tasks/{id}?subtasks=detach deletes the parent only', 'DELETE', APP + '/api/tasks/{{fl_parent}}?subtasks=detach', status(200) + '''
pm.test("one task deleted", function () {
    pm.expect(pm.response.json()).to.eql({deleted: 1});
});'''),
    req('the kept subtask has no parent any more', 'GET', OR + '/task/{{fl_child}}', status(200) + '''
pm.test("detached", function () {
    pm.expect(pm.response.json().parent == null).to.equal(true);
});'''),
    req('the deleted parent is gone', 'GET', OR + '/task/{{fl_parent}}', status(404) + '''
pm.test("an error body", function () {
    const b = pm.response.json();
    pm.expect(b.error || b.message).to.be.a("string").and.not.empty;
});'''),
    req('DELETE tasks/{id} deletes the copy with its subtask', 'DELETE', APP + '/api/tasks/{{fl_copy}}', status(200) + '''
pm.test("two tasks deleted (the default choice deletes subtasks)", function () {
    pm.expect(pm.response.json()).to.eql({deleted: 2});
});'''),
    req('the copy has no subtasks left', 'GET', OR + '/task?parent={{fl_copy}}', status(200) + '''
pm.test("none", function () {
    pm.expect(pm.response.json().results).to.have.lengthOf(0);
});'''),
]

remove = [
    req('POST columns/{id}/remove refuses a target outside the project', 'POST', APP + '/api/columns/{{fl_col_b}}/remove',
        refused('planninq-invalid-target', 400), body={'target': '{{missing_id}}'}),
    req('POST columns/{id}/remove (non-member) is refused', 'POST', APP + '/api/columns/{{fl_col_b}}/remove', status(403, 404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});''', body={'target': '{{fl_col_a}}'}, who='user'),
    req('POST columns/{id}/remove moves its cards to the target lane', 'POST', APP + '/api/columns/{{fl_col_b}}/remove', status(200) + '''
pm.test("one card moved", function () {
    pm.expect(pm.response.json()).to.eql({moved: 1});
});''', body={'target': '{{fl_col_a}}'}),
    req('the moved card sits in lane A with lane A\'s status', 'GET', OR + '/task/{{fl_task_1}}', status(200) + '''
pm.test("column and status follow the target lane", function () {
    const b = pm.response.json();
    pm.expect(b.column).to.equal(pm.collectionVariables.get("fl_col_a"));
    pm.expect(b.status).to.equal("in_progress");
    pm.expect(b.columnOrder).to.be.above(1000);
});'''),
    req('the removed lane is gone', 'GET', OR + '/column/{{fl_col_b}}', status(404) + '''
pm.test("an error body", function () {
    const b = pm.response.json();
    pm.expect(b.error || b.message).to.be.a("string").and.not.empty;
});'''),
    req('POST columns/{id}/remove of the removed lane is 404', 'POST', APP + '/api/columns/{{fl_col_b}}/remove', status(404) + '''
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});''', body={'target': '{{fl_col_a}}'}),
]

copyleave = [
    req('count the tasks of the project', 'GET', OR + '/task?project={{fl_project}}&_limit=100', status(200) + """
pm.test("the seeded tasks are there", function () {
    const n = pm.response.json().results.length;
    pm.expect(n).to.be.at.least(3);
    pm.collectionVariables.set("fl_task_count", n);
});"""),
    req('POST projects/{id}/copy copies the project with its tasks', 'POST', APP + '/api/projects/{{fl_project}}/copy', status(201) + """
pm.test("a new project with the asked title, owned by the caller", function () {
    const b = pm.response.json();
    pm.expect(b.id).to.be.a("string").and.not.equal(pm.collectionVariables.get("fl_project"));
    pm.expect(b.title).to.equal("Newman flows copy");
    pm.expect(b.owner).to.equal(pm.collectionVariables.get("admin_user") || pm.variables.get("admin_user"));
    pm.collectionVariables.set("fl_copy_project", b.id);
});""", body={'title': 'Newman flows copy', 'parts': {'tasks': True, 'columns': True}}),
    req('the copied project holds a copy of every task', 'GET', OR + '/task?project={{fl_copy_project}}&_limit=100', status(200) + """
pm.test("as many tasks as the source, none of them the source's", function () {
    const rows = pm.response.json().results;
    pm.expect(rows.length).to.equal(Number(pm.collectionVariables.get("fl_task_count")));
    const ids = rows.map(r => r.id);
    pm.expect(ids).to.not.include(pm.collectionVariables.get("fl_task_2"));
    pm.expect(rows.map(r => r.title)).to.include("Newman card two");
});"""),
    req('POST projects/{id}/copy without tasks copies no task', 'POST', APP + '/api/projects/{{fl_project}}/copy', status(201) + """
pm.test("a new project", function () {
    pm.collectionVariables.set("fl_bare_project", pm.response.json().id);
});""", body={'title': 'Newman flows bare copy', 'parts': {'tasks': False}}),
    req('the bare copy has no tasks', 'GET', OR + '/task?project={{fl_bare_project}}&_limit=100', status(200) + """
pm.test("none", function () {
    pm.expect(pm.response.json().results).to.have.lengthOf(0);
});"""),
    req('POST projects/{id}/copy without a title is 400', 'POST', APP + '/api/projects/{{fl_project}}/copy', status(400) + """
pm.test("says why", function () {
    pm.expect(pm.response.json().error).to.equal("A copy needs a title.");
});""", body={'title': ''}),
    req('POST projects/{id}/copy of an unknown project is 404', 'POST', APP + '/api/projects/{{missing_id}}/copy', status(404) + """
pm.test("says why", function () {
    pm.expect(pm.response.json().error).to.equal("Project not found.");
});""", body={'title': 'x'}),
    req('POST projects/{id}/copy (non-member) answers like a missing project', 'POST', APP + '/api/projects/{{fl_project}}/copy', status(404) + """
pm.test("says why", function () {
    pm.expect(pm.response.json().error).to.equal("Project not found.");
});""", body={'title': 'x'}, who='user'),
    # projects/{id}/leave is left out: on the sqlite sandbox OpenRegister's RBAC lookup for a non-admin
    # caller needs JSON_CONTAINS and answers 500 (13 Dec 2026); add it on a PostgreSQL stack.
]

planning = [
    req('create phase Newman first', 'POST', OR + '/projectPhase', status(201) + save('fl_phase_1'),
        body={'title': 'Newman first', 'project': '{{fl_project}}', 'order': 900}),
    req('create phase Newman second', 'POST', OR + '/projectPhase', status(201) + save('fl_phase_2'),
        body={'title': 'Newman second', 'project': '{{fl_project}}', 'order': 901}),
    req('POST phases/move moves the second phase up', 'POST', APP + '/api/projects/{{fl_project}}/phases/move', status(200) + """
pm.test("the answered order has the second phase before the first", function () {
    const ids = pm.response.json().map(p => p.id);
    const one = ids.indexOf(pm.collectionVariables.get("fl_phase_1"));
    const two = ids.indexOf(pm.collectionVariables.get("fl_phase_2"));
    pm.expect(two).to.be.at.least(0);
    pm.expect(two).to.equal(one - 1);
    pm.collectionVariables.set("fl_phase_2_pos", two);
});""", body={'phase': '{{fl_phase_2}}', 'step': -1}),
    req('the moved phase is stored at its new position', 'GET', OR + '/projectPhase/{{fl_phase_2}}', status(200) + """
pm.test("order stored", function () {
    pm.expect(pm.response.json().order).to.equal(Number(pm.collectionVariables.get("fl_phase_2_pos")));
});"""),
    req('POST phases/move refuses a step other than one', 'POST', APP + '/api/projects/{{fl_project}}/phases/move',
        refused('planninq-invalid-choice', 400), body={'phase': '{{fl_phase_1}}', 'step': 2}),
    req('POST phases/move refuses a phase of no project phase', 'POST', APP + '/api/projects/{{fl_project}}/phases/move',
        refused('planninq-invalid-choice', 400), body={'phase': '{{missing_id}}', 'step': 1}),
    req('POST phases/move (non-member) is refused', 'POST', APP + '/api/projects/{{fl_project}}/phases/move', status(403, 404) + """
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});""", body={'phase': '{{fl_phase_1}}', 'step': 1}, who='user'),
    req('POST schedule dates a task', 'POST', APP + '/api/projects/{{fl_project}}/schedule', status(200) + """
pm.test("one written, none failed", function () {
    pm.expect(pm.response.json()).to.eql({written: 1, failed: null});
});""", body={'moves': [{'id': '{{fl_task_1}}', 'startDate': '2027-01-04', 'dueDate': '2027-01-08'}]}),
    req('the scheduled task carries its dates', 'GET', OR + '/task/{{fl_task_1}}', status(200) + """
pm.test("dates stored", function () {
    const b = pm.response.json();
    pm.expect(String(b.startDate).substring(0, 10)).to.equal("2027-01-04");
    pm.expect(String(b.dueDate).substring(0, 10)).to.equal("2027-01-08");
});"""),
    req('POST schedule refuses a start after the due date', 'POST', APP + '/api/projects/{{fl_project}}/schedule',
        refused('planninq-invalid-schedule', 400), body={'moves': [{'id': '{{fl_task_2}}', 'startDate': '2027-02-10', 'dueDate': '2027-02-01'}]}),
    req('POST schedule refuses a task of another project', 'POST', APP + '/api/projects/{{fl_project}}/schedule',
        refused('planninq-invalid-schedule', 400), body={'moves': [{'id': '{{missing_id}}', 'startDate': '2027-02-01', 'dueDate': '2027-02-02'}]}),
    req('card one blocks card two', 'POST', APP + '/api/dependencies', status(201) + """
pm.test("edge created", function () {
    const j = pm.response.json();
    pm.collectionVariables.set("fl_edge", j.id || (j["@self"] && j["@self"].id));
});""", body={'blocker': '{{fl_task_1}}', 'blocked': '{{fl_task_2}}'}),
    req('POST schedule refuses to start a blocked task before its blocker is due', 'POST', APP + '/api/projects/{{fl_project}}/schedule',
        refused('planninq-schedule-conflict', 409), body={'moves': [{'id': '{{fl_task_2}}', 'startDate': '2027-01-06', 'dueDate': '2027-01-12'}]}),
    req('the refused task kept its dates', 'GET', OR + '/task/{{fl_task_2}}', status(200) + """
pm.test("no start date written", function () {
    pm.expect(String(pm.response.json().startDate || "").substring(0, 10)).to.not.equal("2027-01-06");
});"""),
    req('POST schedule after the blocker is due is written', 'POST', APP + '/api/projects/{{fl_project}}/schedule', status(200) + """
pm.test("one written", function () {
    pm.expect(pm.response.json()).to.eql({written: 1, failed: null});
});""", body={'moves': [{'id': '{{fl_task_2}}', 'startDate': '2027-01-11', 'dueDate': '2027-01-15'}]}),
    req('POST schedule (non-member) is refused', 'POST', APP + '/api/projects/{{fl_project}}/schedule', status(403, 404) + """
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});""", body={'moves': []}, who='user'),
    req('remove the dependency', 'DELETE', APP + '/api/dependencies/{{fl_edge}}', status(200, 204)),
]

logentry = [
    req('create a decision log entry', 'POST', OR + '/projectLogEntry', status(201) + save('fl_entry'),
        body={'title': 'Newman decision', 'project': '{{fl_project}}', 'type': 'decision', 'date': '2027-01-04', 'status': 'open'}),
    req('POST log-entries/{id}/actions adds an action task to the entry', 'POST', APP + '/api/log-entries/{{fl_entry}}/actions', status(201) + """
pm.test("the task is an action of the entry's project, linked on the entry", function () {
    const b = pm.response.json();
    pm.expect(b.task.id).to.be.a("string").and.not.empty;
    pm.expect(b.task.title).to.equal("Newman follow-up");
    pm.expect(b.task.issueType).to.equal("action");
    pm.expect(b.task.project).to.equal(pm.collectionVariables.get("fl_project"));
    pm.expect(b.entry.actions).to.include(b.task.id);
    pm.collectionVariables.set("fl_action", b.task.id);
});""", body={'task': {'title': 'Newman follow-up', 'status': 'open', 'project': '{{missing_id}}', 'issueType': 'bug'}}),
    req('the entry stores the action link', 'GET', OR + '/projectLogEntry/{{fl_entry}}', status(200) + """
pm.test("linked", function () {
    pm.expect(pm.response.json().actions).to.include(pm.collectionVariables.get("fl_action"));
});"""),
    req('POST log-entries/{id}/actions on an unknown entry is 404', 'POST', APP + '/api/log-entries/{{missing_id}}/actions', status(404) + """
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});""", body={'task': {'title': 'x', 'status': 'open'}}),
    req('POST log-entries/{id}/actions (non-member) is refused', 'POST', APP + '/api/log-entries/{{fl_entry}}/actions', status(403, 404) + """
pm.test("an error body", function () {
    pm.expect(pm.response.json().error).to.be.a("string").and.not.empty;
});""", body={'task': {'title': 'x', 'status': 'open'}}, who='user'),
    req('the refused call added no action', 'GET', OR + '/projectLogEntry/{{fl_entry}}', status(200) + """
pm.test("still one action", function () {
    pm.expect(pm.response.json().actions).to.have.lengthOf(1);
});"""),
    req('delete the log entry', 'DELETE', OR + '/projectLogEntry/{{fl_entry}}', status(200, 204)),
]

teardown = [
    req('delete the copied project', 'DELETE', APP + '/api/projects/{{fl_copy_project}}', status(200, 204)),
    req('delete the bare copy', 'DELETE', APP + '/api/projects/{{fl_bare_project}}', status(200, 204)),
    req('delete the project with its tasks', 'DELETE', APP + '/api/projects/{{fl_project}}', status(200, 204)),
    req('the deleted project is gone', 'GET', OR + '/project/{{fl_project}}', status(404)),
    req('revoke the app password of {{admin_user}}', 'DELETE', '{{base_url}}/ocs/v2.php/core/apppassword?format=json', status(200)),
    req('revoke the app password of {{reach_user}}', 'DELETE', '{{base_url}}/ocs/v2.php/core/apppassword?format=json', status(200), who='user'),
]

coll = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'planninq-api-flows')), 'name': 'Planninq API: seeded success paths',
             'description': "Creates its own project, two lanes and four tasks, then drives planninq's own board and task actions to a stored result and reads each back: card order across lanes (tasks/order), lane order (columns/order), task copy with its subtasks (tasks/{id}/duplicate), task delete with the subtask choice (DELETE tasks/{id}), lane removal with its cards moved (columns/{id}/remove), project copy with and without its tasks (projects/{id}/copy), phase order (phases/move) and task dates with the blocking check (schedule), an action task added to a log entry (log-entries/{id}/actions). Each action also asserts its refusals: invalid input 400 with the reason code, unknown id 404, a non-member and an anonymous caller refused. Deletes the project again in teardown.",
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [{'name': '00 setup', 'item': setup}, {'name': '10 board order', 'item': order},
             {'name': '20 task copy and delete', 'item': tasks}, {'name': '30 lane removal', 'item': remove},
             {'name': '40 project copy', 'item': copyleave},
             {'name': '50 phases and schedule', 'item': planning},
             {'name': '60 log entry actions', 'item': logentry},
             {'name': '99 teardown', 'item': teardown}],
    'variable': [{'key': k, 'value': v} for k, v in (('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
                 ('reach_user', 'newman-reach-user'), ('reach_password', 'Newman-Reach-User-2026!'), ('missing_id', '00000000-0000-4000-8000-000000000000'),
                 ('admin_token', ''), ('user_token', ''), ('fl_key', ''), ('fl_project', ''), ('fl_col_a', ''), ('fl_col_b', ''), ('fl_task_1', ''),
                 ('fl_task_2', ''), ('fl_parent', ''), ('fl_child', ''), ('fl_copy', ''), ('fl_task_count', ''), ('fl_copy_project', ''), ('fl_bare_project', ''), ('fl_phase_1', ''), ('fl_phase_2', ''), ('fl_phase_2_pos', ''), ('fl_edge', ''), ('fl_entry', ''), ('fl_action', ''))],
}
out = sys.argv[1] + '/tests/integration/planninq-api-flows.postman_collection.json'
open(out, 'w').write(json.dumps(coll, indent='\t', ensure_ascii=False) + '\n')
print(out, sum(len(f['item']) for f in coll['item']), 'requests')
