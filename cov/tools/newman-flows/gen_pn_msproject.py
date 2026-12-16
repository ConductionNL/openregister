"""planninq: MS Project plan import success path (folder '95 MS Project import') in planninq-api-flows.
usage: gen_pn_msproject.py <planninq checkout> [dir of flowlib.py]"""
import json, sys, os
repo = sys.argv[1]
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status, ADMIN
USER = ("{{reach_user}}", "{{user_token}}")
FIX = "tests/fixtures/msproject/contractor-plan.xml"
BAD = "tests/fixtures/caseHandover.golden.json"
P = "/index.php/apps/planninq/api/projects/{{ms_project}}/import/msproject"
TASKS = "/index.php/apps/openregister/api/objects/planninq/task?project={{ms_project}}&_limit=100"
REF = status(403) + t('the refusal says why', "pm.expect(pm.response.json().error).to.be.a('string').and.not.empty;")

def upload(item, path):
    item['request']['header'] = [h for h in item['request']['header'] if h['key'] != 'Content-Type']
    item['request']['body'] = {'mode': 'formdata', 'formdata': [{'key': 'file', 'type': 'file', 'src': path}]}
    return item

def count(var):
    return t('the project holds ' + var, "const rows = pm.response.json().results;",
             "pm.collectionVariables.set('ms_count', rows.length);",
             "pm.expect(rows.length).to.equal(%s);" % var)

items = [
 req('create a project to import into', 'POST', '/index.php/apps/planninq/api/projects',
     status(200, 201) + t('created with the caller as owner', "const b = pm.response.json();",
       "pm.expect(b.id).to.be.a('string').and.not.empty;", "pm.collectionVariables.set('ms_project', b.id);"),
     body='{"title": "Newman plan import", "key": "{{ms_key}}"}',
     pre='const abc = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";\nlet key = "MS";\nfor (let i = 0; i < 4; i++) { key += abc[Math.floor(Math.random() * abc.length)]; }\npm.collectionVariables.set("ms_key", key);'),
 upload(req('POST import/msproject/preview shows the plan and writes nothing', 'POST', P + '/preview',
     status(200) + t('counts, losses and a sample of the plan', "const b = pm.response.json();",
       "pm.expect(b.counts).to.deep.equal({phases: 2, tasks: 5, subtasks: 2, milestones: 1, links: 3});",
       "pm.expect(b.losses.resources).to.equal(2);", "pm.expect(b.updates).to.equal(0);",
       "pm.expect(b.sample.map(r => r.title)).to.include.members(['Fundering', 'Oplevering ruwbouw', 'Maatvoering']);",
       "pm.expect(b.sample.find(r => r.title === 'Oplevering ruwbouw').kind).to.equal('milestone');")), FIX),
 req('the preview stored no task', 'GET', TASKS, status(200) + count('0')),
 upload(req('POST import/msproject imports the plan', 'POST', P,
     status(200) + t('created phases, tasks and links', "const b = pm.response.json();",
       "pm.expect(b.created).to.deep.equal({phases: 2, tasks: 6, subtasks: 2, links: 3});",
       "pm.expect(b.updated).to.deep.equal({phases: 0, tasks: 0, subtasks: 0});",
       "pm.expect(b.missing).to.deep.equal([]);", "pm.expect(b.refusedLinks).to.equal(0);")), FIX),
 req('the plan is stored task by task', 'GET', TASKS,
     status(200) + t('the plan tasks are stored under the project', "const rows = pm.response.json().results;",
       "pm.expect(rows.length).to.equal(8);",
       "const titles = rows.map(r => r.title);",
       "pm.expect(titles).to.include.members(['Fundering', 'Metselwerk', 'Oplevering ruwbouw', 'Schilderwerk', 'Maatvoering']);")),
 upload(req('POST import/msproject again updates in place', 'POST', P,
     status(200) + t('nothing is created twice', "const b = pm.response.json();",
       "pm.expect(b.created).to.deep.equal({phases: 0, tasks: 0, subtasks: 0, links: 0});",
       "pm.expect(b.updated).to.deep.equal({phases: 2, tasks: 6, subtasks: 2});")), FIX),
 req('the second import left the same tasks', 'GET', TASKS, status(200) + count('8')),
 req('POST import/msproject without a file is refused (400)', 'POST', P,
     status(400) + t('reason noFile', "pm.expect(pm.response.json().reason).to.equal('noFile');")),
 upload(req('POST import/msproject with a file that is no plan is refused (422)', 'POST', P,
     status(422) + t('reason notAPlan', "pm.expect(pm.response.json().reason).to.equal('notAPlan');")), BAD),
 upload(req('POST import/msproject for an unknown project answers 404', 'POST',
     '/index.php/apps/planninq/api/projects/{{missing_id}}/import/msproject', status(404)), FIX),
 upload(req('POST import/msproject as a non-owner is refused on the real project', 'POST', P, REF, who=USER), FIX),
 upload(req('POST import/msproject/preview as a non-owner is refused on the real project', 'POST', P + '/preview', REF, who=USER), FIX),
 upload(req('POST import/msproject anonymous is refused', 'POST', P, status(401, 403), who=None), FIX),
 req('delete the imported project', 'DELETE', '/index.php/apps/planninq/api/projects/{{ms_project}}', status(200, 204)),
 req('the imported project is gone', 'GET', '/index.php/apps/openregister/api/objects/planninq/project/{{ms_project}}', status(404)),
]
f = os.path.join(repo, 'tests/integration/planninq-api-flows.postman_collection.json')
d = json.load(open(f))
d['item'] = [i for i in d['item'] if not i['name'].startswith('95 ')]
pos = [i['name'] for i in d['item']].index('99 teardown')
d['item'].insert(pos, {'name': '95 MS Project import', 'item': items})
have = {v['key'] for v in d['variable']}
for k in ('ms_project', 'ms_key', 'ms_count'):
    if k not in have: d['variable'].append({'key': k, 'value': ''})
json.dump(d, open(f, 'w'), indent='\t', ensure_ascii=False); open(f, 'a').write('\n')
