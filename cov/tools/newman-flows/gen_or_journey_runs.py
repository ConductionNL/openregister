"""openregister-api-journey-runs-depth (cb-2, 15 Dec 2026): the journey-run routes on a real published journey.
BEFORE: start/answer/save/resume were only asked about an unknown journey (404) and anonymous (401); no request ran a journey.
Seeds a register, a journey schema, a destination schema and a published three-step journey whose second step writes an object.
Admin: start (first step and its fields), answer a step (next step, nothing committed), an answer a later step asks is 422
out-of-step (answer and save), save part-way (a draft run), resume it (own run, by id; the step still to answer and the saved
answers), a non-admin cannot resume it (404, no leak) but can start the journey (access authenticated), answering the writing step
on the saved run commits the draft (the destination object holds the answers, its id is the run), a submitted run no longer
resumes, the writing step answered without a run commits a new object, the confirmation step ends the journey (next null).
Only three requests answer 404: each 404 on the journey-run surface counts as a brute-force attempt for the caller's address.
Locally empty oc_bruteforce_attempts and oc_ratelimit_entries between repeated runs.
usage: python3 gen_or_journey_runs.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{jr_user}}', '{{jr_pass}}')
A = '/index.php/apps/openregister'
SET = lambda k, e: "pm.collectionVariables.set('%s', %s);" % (k, e)
V = lambda k: "pm.collectionVariables.get('%s')" % k
J = A + '/api/journeys/{{jr_journey}}/runs'


def adm(name, m, p, tests, body=None, pre=None):
    return req(name, m, A + p, tests, who=AD, body=body, pre=pre)


def refusal(code, text, extra=()):
    return status(code) + t('says why', "const b = pm.response.json();", "pm.expect(b.message).to.eql(%s);" % json.dumps(text), "pm.expect(b.detail).to.eql(b.message);", *extra)


KEYS = ("const n = Date.now();\n"
        "pm.collectionVariables.set('jr_slug', 'jrdepth' + n);\n"
        "pm.collectionVariables.set('jr_user', 'jruser' + n);\n"
        "pm.collectionVariables.set('jr_pass', 'Jr-' + n + '-Xy9!');")
STEPS = [{'id': 'about', 'type': 'form', 'fields': ['name']},
         {'id': 'details', 'type': 'form', 'fields': ['email'], 'writes': [{'register': '{{jr_slug}}', 'schema': '{{jr_slug}}-a',
          'mapping': {'fields': [{'field': 'name', 'property': 'name'}, {'field': 'email', 'property': 'email'}]}}]},
         {'id': 'done', 'type': 'confirmation'}]
setup = [
    adm('setup: random names', 'GET', '/api/health', status(200), pre=KEYS),
    req('setup: create a non-admin account', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{jr_user}}', 'password': '{{jr_pass}}'}),
    adm('setup: register', 'POST', '/api/registers', status(201) + t('id', "const b = pm.response.json();", SET('jr_reg', 'String(b.id)')), body={'title': 'journey depth', 'slug': '{{jr_slug}}'}),
    adm('setup: journey schema', 'POST', '/api/schemas', status(201) + t('id', "const b = pm.response.json();", SET('jr_sj', 'String(b.id)')),
        body={'title': 'journey depth', 'slug': '{{jr_slug}}-j', 'properties': {'title': {'type': 'string'}, 'status': {'type': 'string'}, 'access': {'type': 'string'}, 'steps': {'type': 'array', 'items': {'type': 'object'}}}}),
    adm('setup: destination schema', 'POST', '/api/schemas', status(201) + t('id', "const b = pm.response.json();", SET('jr_sa', 'String(b.id)')),
        body={'title': 'journey destination', 'slug': '{{jr_slug}}-a', 'properties': {'name': {'type': 'string'}, 'email': {'type': 'string'}}}),
    adm('setup: the register holds both schemas', 'PUT', '/api/registers/{{jr_reg}}', status(200), body='{"title": "journey depth", "slug": "{{jr_slug}}", "schemas": [{{jr_sj}}, {{jr_sa}}]}'),
    adm('setup: a published three-step journey that writes at its second step', 'POST', '/api/objects/{{jr_slug}}/{{jr_slug}}-j',
        status(201) + t('id', "const b = pm.response.json();", SET('jr_journey', 'b.id')), body={'title': 'Journey depth', 'status': 'published', 'access': 'authenticated', 'steps': STEPS}),
]
flow = [
    adm('start: the first step and the fields it asks', 'POST', '/api/journeys/{{jr_journey}}/runs', status(200) + t('first step', "const b = pm.response.json();",
        "pm.expect(b.journey).to.eql(%s);" % V('jr_journey'), "pm.expect(b.step).to.eql('about');", "pm.expect(b.fields).to.eql(['name']);"), body={}),
    req('start: a non-admin account may start a journey whose access is authenticated', 'POST', J.replace('{{jr_journey}}', '{{jr_journey}}'), status(200) + t('first step', "pm.expect(pm.response.json().step).to.eql('about');"), who=US, body={}),
    adm('answer the first step: the next step, nothing committed yet', 'POST', '/api/journeys/{{jr_journey}}/runs/answer', status(200) + t('next step', "const b = pm.response.json();",
        "pm.expect(b.journey).to.eql(%s);" % V('jr_journey'), "pm.expect(b.step).to.eql('about');", "pm.expect(b.next).to.eql('details');", "pm.expect(b.fields).to.include('email');", "pm.expect(b.committed).to.eql(null);"),
        body={'step': 'about', 'answers': {'name': 'Newman Tester'}}),
    adm('answer a field a later step asks -> 422 out-of-step', 'POST', '/api/journeys/{{jr_journey}}/runs/answer',
        refusal(422, 'Some answers are not asked for at this step.', ("pm.expect(b.findings).to.have.lengthOf(1);", "pm.expect(b.findings[0].field).to.eql('email');", "pm.expect(b.findings[0].code).to.eql('out-of-step');",
                                                                     "pm.expect(b.findings[0].message).to.eql('The field email is not asked for at step about.');")), body={'step': 'about', 'answers': {'email': 'newman@example.org'}}),
    adm('save a field the step does not ask -> 422 out-of-step', 'POST', '/api/journeys/{{jr_journey}}/runs/save',
        refusal(422, 'Some answers are not asked for at this step.', ("pm.expect(b.findings[0].field).to.eql('zzz');", "pm.expect(b.findings[0].code).to.eql('out-of-step');")), body={'step': 'about', 'answers': {'zzz': 'x'}}),
    adm('answer a step the journey does not have -> 404', 'POST', '/api/journeys/{{jr_journey}}/runs/answer', refusal(404, 'This step does not exist.', ("pm.expect(b.findings).to.eql([]);",)), body={'step': 'nope', 'answers': {}}),
    adm('save the run part-way: a draft run with an id', 'POST', '/api/journeys/{{jr_journey}}/runs/save', status(200) + t('draft', "const b = pm.response.json();",
        "pm.expect(b.status).to.eql('draft');", "pm.expect(b.id).to.be.a('string').and.not.empty;", SET('jr_run', 'b.id')), body={'step': 'about', 'answers': {'name': 'Newman Tester'}}),
    adm('resume the own run: the step still to answer and the saved answers', 'GET', '/api/journeys/{{jr_journey}}/runs/resume', status(200) + t('resumes at details', "const b = pm.response.json();",
        "pm.expect(b.journey).to.eql(%s);" % V('jr_journey'), "pm.expect(b.run).to.eql(%s);" % V('jr_run'), "pm.expect(b.step).to.eql('details');", "pm.expect(b.fields).to.include('email');",
        "pm.expect(b.answers.name).to.eql('Newman Tester');", "pm.expect(b.updatedAt).to.be.a('string').and.not.empty;")),
    adm('resume the own run by its id: the same run', 'GET', '/api/journeys/{{jr_journey}}/runs/resume?run={{jr_run}}', status(200) + t('same run', "const b = pm.response.json();",
        "pm.expect(b.run).to.eql(%s);" % V('jr_run'), "pm.expect(b.step).to.eql('details');")),
    req("another account resumes that run by its id -> 404, nothing leaks", 'GET', J + '/resume?run={{jr_run}}', refusal(404, 'This run does not exist.', ("pm.expect(b.findings).to.eql([]);",)), who=US),
    adm('answer the writing step on the saved run: the draft is committed', 'POST', '/api/journeys/{{jr_journey}}/runs/answer', status(200) + t('committed', "const b = pm.response.json();",
        "pm.expect(b.step).to.eql('details');", "pm.expect(b.next).to.eql('done');", "pm.expect(b.committed.reference).to.eql(%s);" % V('jr_run'), "pm.expect(b.committed.id).to.eql(%s);" % V('jr_run'),
        "pm.expect(b.committed.receivedAt).to.be.a('string').and.not.empty;", "pm.expect(b.committed.objects).to.have.lengthOf(1);", "pm.expect(b.committed.objects[0].register).to.eql(%s);" % V('jr_slug'),
        "pm.expect(b.committed.objects[0].schema).to.eql(%s + '-a');" % V('jr_slug'), SET('jr_written', 'b.committed.objects[0].id')),
        body={'step': 'details', 'answers': {'name': 'Newman Tester', 'email': 'newman@example.org'}, '_draft': '{{jr_run}}'}),
    adm('the destination object holds the answers', 'GET', '/api/objects/{{jr_slug}}/{{jr_slug}}-a/{{jr_written}}', status(200) + t('answers stored', "const b = pm.response.json();",
        "pm.expect(b.name).to.eql('Newman Tester');", "pm.expect(b.email).to.eql('newman@example.org');")),
    adm('a submitted run no longer resumes -> 404', 'GET', '/api/journeys/{{jr_journey}}/runs/resume?run={{jr_run}}', refusal(404, 'This run does not exist.')),
    adm('answering the writing step without a run commits a new object', 'POST', '/api/journeys/{{jr_journey}}/runs/answer', status(200) + t('another object', "const b = pm.response.json();",
        "pm.expect(b.committed.objects).to.have.lengthOf(1);", "pm.expect(b.committed.reference).to.not.eql(%s);" % V('jr_run'), SET('jr_written2', 'b.committed.objects[0].id')),
        body={'step': 'details', 'answers': {'name': 'Second Tester', 'email': 'second@example.org'}}),
    adm('the confirmation step ends the journey: no next step, nothing to commit', 'POST', '/api/journeys/{{jr_journey}}/runs/answer', status(200) + t('end', "const b = pm.response.json();",
        "pm.expect(b.step).to.eql('done');", "pm.expect(b.next).to.eql(null);", "pm.expect(b.fields).to.eql([]);", "pm.expect(b.committed).to.eql(null);"), body={'step': 'done', 'answers': {}}),
]
clean = [
    adm('teardown: the first written object', 'DELETE', '/api/objects/{{jr_slug}}/{{jr_slug}}-a/{{jr_written}}', status(204)),
    adm('teardown: the second written object', 'DELETE', '/api/objects/{{jr_slug}}/{{jr_slug}}-a/{{jr_written2}}', status(204)),
    adm('teardown: the journey', 'DELETE', '/api/objects/{{jr_slug}}/{{jr_slug}}-j/{{jr_journey}}', status(204)),
    adm('teardown: the journey schema', 'DELETE', '/api/schemas/{{jr_sj}}', status(200)),
    adm('teardown: the destination schema', 'DELETE', '/api/schemas/{{jr_sa}}', status(200)),
    adm('teardown: the register', 'DELETE', '/api/registers/{{jr_reg}}', status(200)),
    req('teardown: delete the non-admin account', 'DELETE', '/ocs/v2.php/cloud/users/{{jr_user}}?format=json', status(200), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-journey-runs-depth-2026-12-15', 'name': 'OpenRegister journey runs depth',
        'description': 'A published three-step journey run end to end through /api/journeys/{id}/runs: start, answer, out-of-step refusals, save a draft, resume it (own run, by id, not by another account), commit the draft at the writing step, the destination object, a submitted run gone, a direct commit and the confirmation step. Seeds and removes its own register, schemas, journey, objects and one non-admin account. Each 404 counts as a brute-force attempt: locally empty oc_bruteforce_attempts between runs.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')]],
    'item': [F('00 - Setup', setup), F('01 - Journey run', flow), F('02 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-journey-runs-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
