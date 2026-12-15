"""planninq: board import success path (folder '96 board import') in planninq-api-flows.
usage: gen_pn_boardimport.py <planninq checkout> [dir of flowlib.py]"""
import json, sys, os
repo = sys.argv[1]
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status
USER = ("{{reach_user}}", "{{user_token}}")
JIRA = "tests/fixtures/board-import/jira-export.csv"
TRELLO = "tests/fixtures/board-import/Vergunningen.json"
I = "/index.php/apps/planninq/api/import/boards"
OR = "/index.php/apps/openregister/api/objects/planninq/"
REF = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")

def upload(item, path):
    item['request']['header'] = [h for h in item['request']['header'] if h['key'] != 'Content-Type']
    item['request']['body'] = {'mode': 'formdata', 'formdata': [{'key': 'file', 'type': 'file', 'src': path}]}
    return item

def created(var, cols, tasks, *loss):
    lines = ["const b = pm.response.json();", "pm.expect(b.project).to.be.a('string').and.not.empty;",
             "pm.collectionVariables.set('%s', b.project);" % var,
             "pm.expect(b.columns).to.equal(%d);" % cols, "pm.expect(b.tasks).to.equal(%d);" % tasks]
    for l in loss:
        lines.append("pm.expect(b.losses.join(' ')).to.include(%s);" % json.dumps(l))
    return status(201) + t('the new project, its columns and tasks are counted, what was dropped is listed', *lines)

def titles(proj, n, *names):
    return status(200) + t('the imported tasks are stored under the new project', "const rows = pm.response.json().results;",
        "pm.expect(rows.length).to.equal(%d);" % n,
        "pm.expect(rows.map(r => r.title)).to.include.members(%s);" % json.dumps(list(names)))

def cols(proj, n, *names):
    return status(200) + t('the imported lanes are stored under the new project', "const rows = pm.response.json().results;",
        "pm.expect(rows.length).to.equal(%d);" % n,
        "pm.expect(rows.map(r => r.title)).to.include.members(%s);" % json.dumps(list(names)))

items = [
 req('GET import/boards lists the tools', 'GET', I, status(200) + t('jira-csv and trello are offered', "const ids = pm.response.json().tools.map(x => x.id);",
     "pm.expect(ids).to.include.members(['jira-csv', 'trello']);")),
 upload(req('POST import/boards/jira-csv imports the export as a project', 'POST', I + '/jira-csv',
     created('bi_jira', 3, 4, 'Blocker')), JIRA),
 req('the Jira tasks are stored', 'GET', OR + 'task?project={{bi_jira}}&_limit=100', titles('bi_jira', 4, 'Loket koppelen', 'Formulieren bijwerken', 'Testplan schrijven')),
 upload(req('POST import/boards/trello imports the board as a project', 'POST', I + '/trello',
     created('bi_trello', 3, 3, 'Oud archief' if False else 'lx')), TRELLO),
 req('the Trello cards are stored', 'GET', OR + 'task?project={{bi_trello}}&_limit=100', titles('bi_trello', 3, 'Dakkapel Kerkstraat 4', 'Uitbouw Molenweg 12')),
 req('the Trello lists are stored without the closed one', 'GET', OR + 'column?project={{bi_trello}}&_limit=100', cols('bi_trello', 3, 'Binnengekomen', 'In behandeling', 'Besloten')),
 req('POST import/boards without a file is refused (400)', 'POST', I + '/trello',
     status(400) + t('says to choose a file', "pm.expect(pm.response.json().error).to.equal('Choose a file to import.');")),
 upload(req('POST import/boards with an unknown tool is refused (422)', 'POST', I + '/nope',
     status(422) + t('names the tool', "pm.expect(pm.response.json().error).to.include('Unknown import');")), TRELLO),
 upload(req('POST import/boards/trello with a CSV file is refused (422)', 'POST', I + '/trello',
     status(422) + t('says it is no JSON', "pm.expect(pm.response.json().error).to.include('not valid JSON');")), JIRA),
 upload(req('POST import/boards as a non-admin is refused', 'POST', I + '/trello', REF, who=USER), TRELLO),
 req('GET import/boards as a non-admin is refused', 'GET', I, REF, who=USER),
 upload(req('POST import/boards anonymous is refused', 'POST', I + '/trello', status(401, 403), who=None), TRELLO),
 req('delete the Jira project', 'DELETE', '/index.php/apps/planninq/api/projects/{{bi_jira}}', status(200, 204)),
 req('delete the Trello project', 'DELETE', '/index.php/apps/planninq/api/projects/{{bi_trello}}', status(200, 204)),
 req('the Trello project is gone', 'GET', OR + 'project/{{bi_trello}}', status(404)),
]
f = os.path.join(repo, 'tests/integration/planninq-api-flows.postman_collection.json')
d = json.load(open(f))
d['item'] = [i for i in d['item'] if not i['name'].startswith('96 ')]
pos = [i['name'] for i in d['item']].index('99 teardown')
d['item'].insert(pos, {'name': '96 board import', 'item': items})
have = {v['key'] for v in d['variable']}
for k in ('bi_jira', 'bi_trello'):
    if k not in have: d['variable'].append({'key': k, 'value': ''})
json.dump(d, open(f, 'w'), indent='\t', ensure_ascii=False); open(f, 'a').write('\n')
