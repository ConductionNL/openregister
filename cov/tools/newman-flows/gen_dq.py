"""dossiq-api-flows (cov-newman-4, 8 Dec 2026): seeded case flows on dossiq's own routes.
Usage: python3 gen_dq.py <dossiq repo> [dir of flowlib.py]"""
import json, sys, os
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status, ADMIN, USER

repo = sys.argv[1]
read = json.load(open(f'{repo}/tests/postman/dossiq-api-read.postman_collection.json'))
setup = read['item'][0]
teardown = [i for i in read['item'] if i['name'].startswith('99')]
OR = '/index.php/apps/openregister/api/objects/dossiq'
DQ = '/index.php/apps/dossiq/api/cases'
C = DQ + '/{{flow_case}}'
MISSING = '00000000-0000-4000-8000-000000000000'

def save(var, expr):
    return f"pm.collectionVariables.set('{var}', {expr});"

seed = [
    req('seed a case type', 'POST', OR + '/caseType',
        status(201) + t('the case type is stored with its title', "const b = pm.response.json();",
                        "pm.expect(b.id).to.be.a('string').and.not.empty;",
                        "pm.expect(b.title).to.eql('Newman flows case type');", save('flow_case_type', 'b.id')),
        body={'title': 'Newman flows case type', 'description': 'seeded by dossiq-api-flows'}),
    req('seed a case of that type', 'POST', OR + '/case',
        status(201) + t('the case is stored on the seeded case type', "const b = pm.response.json();",
                        "pm.expect(b.caseType).to.eql(pm.collectionVariables.get('flow_case_type'));", save('flow_case', 'b.id')),
        body={'title': 'Newman flows case', 'caseType': '{{flow_case_type}}'}),
    req('seed a second case to relate to', 'POST', OR + '/case',
        status(201) + t('the second case is stored', "const b = pm.response.json();",
                        "pm.expect(b.id).to.be.a('string').and.not.empty;", save('flow_case_2', 'b.id')),
        body={'title': 'Newman flows related case', 'caseType': '{{flow_case_type}}'}),
]

goals = [
    req('a new case has no goals', 'GET', C + '/goals',
        status(200) + t('the goal list is empty', "pm.expect(pm.response.json().results).to.be.an('array').that.is.empty;")),
    req('a goal without a title is refused', 'POST', C + '/goals',
        status(422) + t('the refusal names the missing title', "pm.expect(pm.response.json().code).to.eql('goal_needs_a_title');"),
        body={'title': '', 'metWhen': 'something'}),
    req('a non-admin outsider cannot add a goal', 'POST', C + '/goals',
        status(403) + t('access is denied', "pm.expect(pm.response.json().message).to.eql('access_denied');"),
        who=USER, body={'title': 'x', 'metWhen': 'y'}),
    req('an anonymous caller cannot add a goal', 'POST', C + '/goals',
        status(401) + t('no goal data is returned', "pm.expect(pm.response.json()).to.not.have.property('id');"),
        who=None, body={'title': 'x', 'metWhen': 'y'}),
    req('add a goal to the case', 'POST', C + '/goals',
        status(200) + t('the goal is open and belongs to the case', "const b = pm.response.json();",
                        "pm.expect(b.state).to.eql('open');",
                        "pm.expect(b.case).to.eql(pm.collectionVariables.get('flow_case'));",
                        "pm.expect(b.title).to.eql('Housing secured');", save('flow_goal', 'b.id')),
        body={'title': 'Housing secured', 'metWhen': 'The family has a signed lease'}),
    req('the goal is listed on the case', 'GET', C + '/goals',
        status(200) + t('one open goal is listed', "const r = pm.response.json().results;",
                        "pm.expect(r).to.have.lengthOf(1);",
                        "pm.expect(r[0]['@self'].id).to.eql(pm.collectionVariables.get('flow_goal'));",
                        "pm.expect(r[0].state).to.eql('open');")),
    req('a non-admin outsider cannot read the goals', 'GET', C + '/goals',
        status(403) + t('no goals are returned', "pm.expect(pm.response.json()).to.not.have.property('results');"), who=USER),
    req('closing with an unknown state is refused', 'POST', C + '/goals/{{flow_goal}}/close',
        status(422) + t('the refusal names the closing state', "pm.expect(pm.response.json().code).to.eql('goal_close_needs_a_closing_state');"),
        body={'state': 'bogus'}),
    req('closing a goal that does not exist is refused', 'POST', C + '/goals/' + MISSING + '/close',
        status(422) + t('the goal is not found', "pm.expect(pm.response.json().code).to.eql('goal_not_found');"),
        body={'state': 'met', 'observation': 'x'}),
    req('a non-admin outsider cannot close the goal', 'POST', C + '/goals/{{flow_goal}}/close',
        status(403), who=USER, body={'state': 'met', 'observation': 'x'}),
    req('close the goal as met', 'POST', C + '/goals/{{flow_goal}}/close',
        status(200) + t('the goal is met with the observation and a closing date', "const b = pm.response.json();",
                        "pm.expect(b.state).to.eql('met');",
                        "pm.expect(b.closedObservation).to.eql('Lease signed on 1 December');",
                        "pm.expect(b.closedDate).to.match(/^\\d{4}-\\d{2}-\\d{2}$/);"),
        body={'state': 'met', 'observation': 'Lease signed on 1 December'}),
    req('the list shows the goal as met', 'GET', C + '/goals',
        status(200) + t('the stored goal is met', "const r = pm.response.json().results;",
                        "pm.expect(r[0].state).to.eql('met');",
                        "pm.expect(r[0].closedObservation).to.eql('Lease signed on 1 December');")),
]

purpose = [
    req('a case of a plain case type asks no access purpose', 'GET', C + '/access-purpose',
        status(200) + t('no purpose is required or recorded', "const b = pm.response.json();",
                        "pm.expect(b.required).to.eql(false);", "pm.expect(b.recorded).to.eql(false);")),
    req('an unknown purpose is refused', 'POST', C + '/access-purpose',
        status(422) + t('the refusal says to pick an offered purpose', "pm.expect(pm.response.json().error).to.eql('access-purpose-unknown');"),
        body={'purpose': 'bogus'}),
    req('a purpose on a case that does not require one is not recorded', 'POST', C + '/access-purpose',
        status(200) + t('nothing is recorded', "const b = pm.response.json();",
                        "pm.expect(b.recorded).to.eql(false);", "pm.expect(b.required).to.eql(false);"),
        body={'purpose': 'handling', 'note': 'newman'}),
    req('a non-admin outsider cannot open the case for its purpose', 'GET', C + '/access-purpose',
        status(404) + t('the case is not readable', "pm.expect(pm.response.json().error).to.eql('case-not-readable');"), who=USER),
    req('an anonymous caller cannot record a purpose', 'POST', C + '/access-purpose',
        status(401), who=None, body={'purpose': 'handling'}),
]

REL = C + '/relations'
relations = [
    req('an unknown relation type is refused', 'POST', REL,
        status(400) + t('the reason names the relation type', "pm.expect(pm.response.json().reason).to.eql('invalid_aard_relatie');"),
        body={'targetId': '{{flow_case_2}}', 'aardRelatie': 'bogus'}),
    req('a case cannot relate to itself', 'POST', REL,
        status(400) + t('the reason is self_relation', "pm.expect(pm.response.json().reason).to.eql('self_relation');"),
        body={'targetId': '{{flow_case}}', 'aardRelatie': 'vervolg'}),
    req('an anonymous caller cannot relate cases', 'POST', REL,
        status(401), who=None, body={'targetId': '{{flow_case_2}}', 'aardRelatie': 'vervolg'}),
    req('relate the second case as a follow-up', 'POST', REL,
        status(201) + t('the relation is made', "pm.expect(pm.response.json().ok).to.eql(true);"),
        body={'targetId': '{{flow_case_2}}', 'aardRelatie': 'vervolg'}),
    req('the same relation twice is a conflict', 'POST', REL,
        status(409) + t('the reason is duplicate', "pm.expect(pm.response.json().reason).to.eql('duplicate');"),
        body={'targetId': '{{flow_case_2}}', 'aardRelatie': 'vervolg'}),
    req('the case lists the outgoing relation', 'GET', REL,
        status(200) + t('one outgoing follow-up to the second case', "const r = pm.response.json().results;",
                        "pm.expect(r).to.have.lengthOf(1);",
                        "pm.expect(r[0].caseId).to.eql(pm.collectionVariables.get('flow_case_2'));",
                        "pm.expect(r[0].aardRelatie).to.eql('vervolg');", "pm.expect(r[0].direction).to.eql('outgoing');")),
    req('the second case lists the incoming relation', 'GET', DQ + '/{{flow_case_2}}/relations',
        status(200) + t('one incoming relation from the first case', "const r = pm.response.json().results;",
                        "pm.expect(r).to.have.lengthOf(1);",
                        "pm.expect(r[0].caseId).to.eql(pm.collectionVariables.get('flow_case'));",
                        "pm.expect(r[0].direction).to.eql('incoming');")),
    req('a non-admin outsider cannot remove the relation', 'DELETE', REL + '/{{flow_case_2}}/vervolg',
        status(403) + t('the reason is access_denied', "pm.expect(pm.response.json().reason).to.eql('access_denied');"), who=USER),
    req('remove the relation', 'DELETE', REL + '/{{flow_case_2}}/vervolg',
        status(200) + t('the relation is removed', "pm.expect(pm.response.json().ok).to.eql(true);")),
    req('the case has no relations left', 'GET', REL,
        status(200) + t('the relation list is empty', "pm.expect(pm.response.json().results).to.be.an('array').that.is.empty;")),
    req('the second case has no relations left', 'GET', DQ + '/{{flow_case_2}}/relations',
        status(200) + t('the inverse side is gone too', "pm.expect(pm.response.json().results).to.be.an('array').that.is.empty;")),
]

cleanup = [
    req('delete the goal', 'DELETE', '/index.php/apps/openregister/api/objects/dossiq/casePlanGoal/{{flow_goal}}', status(204, 200)),
    req('the case has no goals left', 'GET', C + '/goals',
        status(200) + t('the goal list is empty again', "pm.expect(pm.response.json().results).to.be.an('array').that.is.empty;")),
    req('a case is never deleted by hand (archival schema)', 'DELETE', OR + '/case/{{flow_case_2}}',
        status(403) + t('the refusal names the archival rule', "pm.expect(pm.response.json().error).to.eql('SCHEMA_ARCHIVAL_IMMUTABLE');")),
]
# Cases (and so their case type) stay: the case schema declares x-openregister-archival and rows
# expire through ArchivalRetentionTask. Each run seeds fresh cases, so the collection reruns.

items = [setup,
         {'name': '01 seed: a case type and two cases', 'item': seed},
         {'name': '02 seeded: case goals (add, list, close as met)', 'item': goals},
         {'name': '03 seeded: access purpose on a plain case', 'item': purpose},
         {'name': '04 seeded: case relations (relate, conflict, both sides, remove)', 'item': relations},
         {'name': '98 cleanup', 'item': cleanup}] + teardown
variables = read['variable'] + [{'key': k, 'value': ''} for k in ('flow_case_type', 'flow_case', 'flow_case_2', 'flow_goal')]
col = {'info': {'name': 'dossiq-api-flows',
                'description': 'Seeded success paths on dossiq\'s own case routes: seeds a case type and two cases through the OpenRegister objects API, then adds/lists/closes a goal, checks the access purpose, relates/unrelates the cases (both sides), with error paths and non-admin/anonymous refusals on the real objects, removes the goal; the cases stay because the case schema is archival (delete refused, asserted), and each run seeds fresh ones. Generated by cov/tools/newman-flows/gen_dq.py on the sig-pipeline/state branch.',
                'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
       'item': items, 'variable': variables}
out = f'{repo}/tests/postman/dossiq-api-flows.postman_collection.json'
json.dump(col, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(i.get('item', [i])) for i in items))
