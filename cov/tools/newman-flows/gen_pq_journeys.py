"""portaliq-api-journeys-preview (cov-newman-5, 11 Dec 2026).

The portal journey-run proxy (/portal/api/journeys/{id}, /runs/answer|save|resume) on a journey seeded in its own
OpenRegister register, with a published portalFormBinding that names it, and two portal sessions from dev-login
(dev_login_enabled is switched on for the run and put back after). The CMS preview accounts and preview
(/api/cms/preview-accounts, /api/cms/preview) on a seeded portal that lists a seeded portal account.

usage: python3 gen_pq_journeys.py <portaliq checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import ADMIN, USER, req, t, status  # noqa: E402

repo = sys.argv[1]
APP = '/index.php/apps/portaliq'
OR = '/index.php/apps/openregister/api'
J = APP + '/portal/api/journeys/{{jr_journey}}'
CFG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/portaliq/dev_login_enabled'
ACCOUNT = ('{{admin_user}}', '{{admin_password}}')


def bearer(item, var):
    item['request']['header'].append({'key': 'Authorization', 'value': 'Bearer {{%s}}' % var})
    return item


def as_a(name, method, path, tests, body=None, pre=None):
    return bearer(req(name, method, path, tests, who=None, body=body, pre=pre), 'jr_token_a')


def as_b(name, method, path, tests, body=None, pre=None):
    return bearer(req(name, method, path, tests, who=None, body=body, pre=pre), 'jr_token_b')


UNAUTH = status(401) + t('no session, nothing read', "pm.expect(pm.response.json()).to.eql({error: 'unauthenticated'});")
NOT_FOUND = status(404) + t('the error says not found', "pm.expect(pm.response.json().error).to.eql('not_found');")
NO_RUN = status(404) + t('no such run, and nothing about whose it is', "pm.expect(pm.response.json().message).to.eql('This run does not exist.');",
                         "pm.expect(pm.response.text()).to.not.include('answers');")
NO_STORE = t('the answer is not cached', "pm.expect(pm.response.headers.get('Cache-Control')).to.include('no-store');")


def created(var, extra=''):
    return status(201) + t('the object has an id', "const b = pm.response.json();",
                           "pm.expect(b.id).to.be.a('string').and.not.empty;",
                           "pm.collectionVariables.set('%s', b.id);" % var) + extra


def deleted():
    return status(200, 204)


RUN_PRE = """
const run = Date.now().toString(36) + Math.floor(Math.random() * 1e6).toString(36);
pm.collectionVariables.set('jr_run', run);
pm.collectionVariables.set('jr_register', 'newman-jr-' + run);
pm.collectionVariables.set('jr_portal', 'newman-jr-portal-' + run);
"""

seed = [
    req('remember whether dev login was on', 'GET', CFG, status(200) + t('the value is read', "const v = pm.response.json().ocs.data.data;",
        "pm.collectionVariables.set('jr_devlogin_before', v === null || v === undefined ? '' : String(v));"), who=ACCOUNT, pre=RUN_PRE),
    req('switch dev login on for the run', 'POST', CFG, status(200), who=ACCOUNT, body={'value': 'yes'}),
    req('the sessions\' organisation, if an earlier run made it', 'GET', OR + '/organisations', status(200) + t('organisations are listed',
        "const o = pm.response.json().results.find(x => x.slug === 'newman-portal-journeys');",
        "pm.collectionVariables.set('jr_org', o ? o.slug : '');", "pm.collectionVariables.set('jr_org_uuid', o ? o.uuid : '');")),
    req('an organisation with a slug for the sessions (once per instance: OpenRegister has no delete)', 'POST', OR + '/organisations',
        status(201) + t('the organisation is stored', "const o = pm.response.json().organisation;", "pm.expect(o.slug).to.eql('newman-portal-journeys');",
                        "pm.collectionVariables.set('jr_org', o.slug);", "pm.collectionVariables.set('jr_org_uuid', o.uuid);"),
        body={'name': 'Newman portal journeys'}, pre="if (pm.collectionVariables.get('jr_org') !== '') {\n    pm.execution.skipRequest();\n}"),
    req('a register for the journey and its destination', 'POST', OR + '/registers', status(201) + t('the register has an id', "pm.collectionVariables.set('jr_register_id', pm.response.json().id);"),
        body={'title': 'Newman journeys {{jr_run}}', 'slug': '{{jr_register}}'}),
    req('the journey schema', 'POST', OR + '/schemas', status(201) + t('the schema has an id', "pm.collectionVariables.set('jr_schema_journey', pm.response.json().id);"),
        body={'title': 'Newman journey {{jr_run}}', 'slug': 'newman-jr-journey-{{jr_run}}', 'properties': {
            'title': {'type': 'string'}, 'status': {'type': 'string'}, 'access': {'type': 'string'}, 'steps': {'type': 'array', 'items': {'type': 'object'}}}}),
    req('the destination schema', 'POST', OR + '/schemas', status(201) + t('the schema has an id', "pm.collectionVariables.set('jr_schema_app', pm.response.json().id);"),
        body={'title': 'Newman application {{jr_run}}', 'slug': 'newman-jr-application-{{jr_run}}', 'properties': {
            'name': {'type': 'string'}, 'email': {'type': 'string'}, 'subject': {'type': 'string'}}}),
    req('the register holds both schemas', 'PUT', OR + '/registers/{{jr_register_id}}', status(200) + t('both schemas are on the register',
        "const s = pm.response.json().schemas.map(String);",
        "pm.expect(s).to.include.members([String(pm.collectionVariables.get('jr_schema_journey')), String(pm.collectionVariables.get('jr_schema_app'))]);"),
        body='{"title": "Newman journeys {{jr_run}}", "slug": "{{jr_register}}", "schemas": [{{jr_schema_journey}}, {{jr_schema_app}}]}'),
    req('a published three-step journey that writes at its second step', 'POST', OR + '/objects/{{jr_register}}/newman-jr-journey-{{jr_run}}', created('jr_journey'),
        body={'title': 'Newman journey', 'status': 'published', 'access': 'authenticated', 'steps': [
            {'id': 'about', 'type': 'form', 'fields': ['name']},
            {'id': 'details', 'type': 'form', 'fields': ['email'], 'writes': [{'register': '{{jr_register}}', 'schema': 'newman-jr-application-{{jr_run}}',
                                                                                 'mapping': {'fields': [{'field': 'name', 'property': 'name'}, {'field': 'email', 'property': 'email'}]}}]},
            {'id': 'done', 'type': 'confirmation'}]}),
    req('a published portal form binding that names the journey', 'POST', OR + '/objects/portaliq/portalFormBinding', created('jr_binding'),
        body={'portal': '{{jr_portal}}', 'route': 'newman-journey-{{jr_run}}', 'typeRegister': '{{jr_register}}', 'typeSchema': 'newman-jr-application-{{jr_run}}',
              'audience': 'client', 'journeyRef': '{{jr_journey}}', 'status': 'published',
              'destination': {'register': '{{jr_register}}', 'schema': 'newman-jr-application-{{jr_run}}', 'subjectField': 'subject'}}),
    req('a portal account to offer for preview', 'POST', OR + '/objects/portaliq/portalAccount', created('jr_account'),
        body={'audience': 'client', 'subjectRef': 'newman-jr-preview-{{jr_run}}', 'organisation': '{{jr_org}}', 'displayName': 'Newman Preview', 'status': 'active'}),
    req('a published portal that lists the account for preview', 'POST', OR + '/objects/portaliq/portal', created('jr_portal_id'),
        body={'title': 'Newman preview {{jr_run}}', 'slug': '{{jr_portal}}', 'status': 'published', 'previewAccounts': [{'account': '{{jr_account}}', 'role': 'eigenaar'}]}),
    req('a portal session for resident A', 'POST', APP + '/portal/api/session/dev-login', status(200) + t('a bearer for A', "const b = pm.response.json();",
        "pm.expect(b.tokenType).to.eql('Bearer');", "pm.expect(b.subjectRef).to.eql('newman-jr-a-' + pm.collectionVariables.get('jr_run'));",
        "pm.collectionVariables.set('jr_token_a', b.token);"), who=None,
        body={'subjectRef': 'newman-jr-a-{{jr_run}}', 'audience': 'client', 'organisation': '{{jr_org}}'}),
    req('a portal session for resident B', 'POST', APP + '/portal/api/session/dev-login', status(200) + t('a bearer for B', "pm.collectionVariables.set('jr_token_b', pm.response.json().token);"),
        who=None, body={'subjectRef': 'newman-jr-b-{{jr_run}}', 'audience': 'client', 'organisation': '{{jr_org}}'}),
]

journey = [
    req('the journey anonymously -> 401', 'GET', J, UNAUTH, who=None),
    req('the journey as a Nextcloud admin without a portal session -> 401', 'GET', J, UNAUTH),
    bearer(req('the journey with a forged bearer -> 401', 'GET', J, UNAUTH, who=None), 'missing_id'),
    as_a('the journey as resident A', 'GET', J, status(200) + t('the published journey, as CnJourney renders it', "const j = pm.response.json().journey;",
         "pm.expect(j.id).to.eql(pm.collectionVariables.get('jr_journey'));", "pm.expect(j.steps.map(s => s.id)).to.eql(['about', 'details', 'done']);",
         "pm.expect(j.access).to.eql('authenticated');", "pm.expect(j).to.not.have.property('@self');")),
    bearer(req('a journey no published binding names -> 404', 'GET', APP + '/portal/api/journeys/{{missing_id}}', NOT_FOUND, who=None), 'jr_token_a'),
    req('answer anonymously -> 401', 'POST', J + '/runs/answer', UNAUTH, who=None, body={'step': 'about', 'answers': {'name': 'Newman Tester'}}),
    as_a('answer the first step', 'POST', J + '/runs/answer', status(200) + t('the next step, nothing committed', "const b = pm.response.json();",
         "pm.expect(b.journey).to.eql(pm.collectionVariables.get('jr_journey'));", "pm.expect(b.step).to.eql('about');", "pm.expect(b.next).to.eql('details');",
         "pm.expect(b.committed).to.eql(null);"), body={'step': 'about', 'answers': {'name': 'Newman Tester'}}),
    as_a('answer a step the journey does not have -> 404', 'POST', J + '/runs/answer', status(404) + t('the refusal names the step',
         "pm.expect(pm.response.json().message).to.eql('This step does not exist.');"), body={'step': 'nope', 'answers': {}}),
    as_a('answer a field a later step asks -> 422', 'POST', J + '/runs/answer', status(422) + t('the finding names the field',
         "const f = pm.response.json().findings;", "pm.expect(f[0].field).to.eql('email');", "pm.expect(f[0].code).to.eql('out-of-step');"),
         body={'step': 'about', 'answers': {'email': 'newman@example.org'}}),
    req('save anonymously -> 401', 'POST', J + '/runs/save', UNAUTH, who=None, body={'step': 'about', 'answers': {'name': 'Newman Tester'}}),
    as_a('save the run part-way', 'POST', J + '/runs/save', status(200) + t('a draft run', "const b = pm.response.json();",
         "pm.expect(b.status).to.eql('draft');", "pm.expect(b.id).to.be.a('string').and.not.empty;", "pm.collectionVariables.set('jr_run_a', b.id);"),
         body={'step': 'about', 'answers': {'name': 'Newman Tester'}}),
    req('resume anonymously -> 401', 'GET', J + '/runs/resume', UNAUTH, who=None),
    as_a('resume the own run', 'GET', J + '/runs/resume', status(200) + t('the run resumes at the step still to answer', "const b = pm.response.json();",
         "pm.expect(b.run).to.eql(pm.collectionVariables.get('jr_run_a'));", "pm.expect(b.step).to.eql('details');", "pm.expect(b.fields).to.include('email');",
         "pm.expect(b.answers.name).to.eql('Newman Tester');")),
    as_a('resume the own run by its id', 'GET', J + '/runs/resume?run={{jr_run_a}}', status(200) + t('the same run', "const b = pm.response.json();",
         "pm.expect(b.run).to.eql(pm.collectionVariables.get('jr_run_a'));", "pm.expect(b.step).to.eql('details');")),
    as_a('resume a run that does not exist -> 404', 'GET', J + '/runs/resume?run={{missing_id}}', NO_RUN),
    as_b('resident B has no run to resume -> 404', 'GET', J + '/runs/resume', NO_RUN),
    as_b("resident B resumes A's run by its id -> 404", 'GET', J + '/runs/resume?run={{jr_run_a}}', NO_RUN),
    as_a('answer the writing step on the saved run', 'POST', J + '/runs/answer', status(200) + t('the destination object is committed', "const b = pm.response.json();",
         "pm.expect(b.step).to.eql('details');", "pm.expect(b.next).to.eql('done');",
         "const o = b.committed.objects;", "pm.expect(o).to.have.lengthOf(1);", "pm.collectionVariables.set('jr_written', o[0].id);"),
         body={'step': 'details', 'answers': {'name': 'Newman Tester', 'email': 'newman@example.org'}, '_draft': '{{jr_run_a}}'}),
    req('the written object holds the answers and the resident (OpenRegister)', 'GET', OR + '/objects/{{jr_register}}/newman-jr-application-{{jr_run}}/{{jr_written}}',
        status(200) + t('answers and the stamped subject', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Newman Tester');",
                        "pm.expect(b.email).to.eql('newman@example.org');", "pm.expect(b.subject).to.eql('newman-jr-a-' + pm.collectionVariables.get('jr_run'));")),
    as_a('a submitted run is no longer resumable -> 404', 'GET', J + '/runs/resume', NO_RUN),
]

PA = APP + '/api/cms/preview-accounts'
PV = APP + '/api/cms/preview'
preview = [
    req('preview accounts anonymously -> 401', 'GET', PA + '?portal={{jr_portal}}', status(401), who=None),
    req('preview accounts as a non-editor -> 403', 'GET', PA + '?portal={{jr_portal}}', status(403) + t('forbidden, no accounts',
        "pm.expect(pm.response.json()).to.eql({error: 'forbidden'});"), who=USER),
    req('preview accounts of the seeded portal', 'GET', PA + '?portal={{jr_portal}}', status(200) + NO_STORE + t('the listed account, by name and role only',
        "const a = pm.response.json().accounts;", "const mine = a.filter(x => x.id === 'account:' + pm.collectionVariables.get('jr_account'));",
        "pm.expect(mine).to.have.lengthOf(1);", "pm.expect(mine[0]).to.eql({id: 'account:' + pm.collectionVariables.get('jr_account'), name: 'Newman Preview', role: 'eigenaar', kind: 'listed'});",
        "a.forEach(x => pm.expect(x).to.not.have.property('account'));")),
    req('preview anonymously -> 401', 'GET', PV + '?portal={{jr_portal}}&account=account:{{jr_account}}&app=portaliq&page=overview', status(401), who=None),
    req('preview as a non-editor -> 403', 'GET', PV + '?portal={{jr_portal}}&account=account:{{jr_account}}&app=portaliq&page=overview',
        status(403) + t('forbidden', "pm.expect(pm.response.json()).to.eql({error: 'forbidden'});"), who=USER),
    req('preview as an account the portal does not offer -> 404', 'GET', PV + '?portal={{jr_portal}}&account=account:{{missing_id}}&app=portaliq&page=overview',
        NOT_FOUND + NO_STORE),
    req('preview a page the offered account does not get -> 404', 'GET', PV + '?portal={{jr_portal}}&account=account:{{jr_account}}&app=portaliq&page=newman-no-such-page',
        NOT_FOUND),
    req('preview on a portal that does not exist -> 404', 'GET', PV + '?portal=newman-no-such-portal&account=account:{{jr_account}}&app=portaliq&page=overview', NOT_FOUND),
]

OBJ = OR + '/objects'
cleanup = [
    bearer(req('sign resident A out', 'DELETE', APP + '/portal/api/session', status(200, 204), who=None), 'jr_token_a'),
    as_a("A's signed-out bearer opens nothing -> 401", 'GET', J, UNAUTH),
    bearer(req('sign resident B out', 'DELETE', APP + '/portal/api/session', status(200, 204), who=None), 'jr_token_b'),
    req('cleanup: the written object', 'DELETE', OBJ + '/{{jr_register}}/newman-jr-application-{{jr_run}}/{{jr_written}}', deleted()),
    req('cleanup: the portal', 'DELETE', OBJ + '/portaliq/portal/{{jr_portal_id}}', deleted()),
    req('cleanup: the portal account', 'DELETE', OBJ + '/portaliq/portalAccount/{{jr_account}}', deleted()),
    req('cleanup: the form binding', 'DELETE', OBJ + '/portaliq/portalFormBinding/{{jr_binding}}', deleted()),
    req('cleanup: the journey', 'DELETE', OBJ + '/{{jr_register}}/newman-jr-journey-{{jr_run}}/{{jr_journey}}', deleted()),
    req('cleanup: the register', 'DELETE', OR + '/registers/{{jr_register_id}}', deleted()),
    req('cleanup: the journey schema', 'DELETE', OR + '/schemas/{{jr_schema_journey}}', deleted()),
    req('cleanup: the destination schema', 'DELETE', OR + '/schemas/{{jr_schema_app}}', deleted()),
    req('put dev login back', 'POST', CFG, status(200), who=ACCOUNT, body={'value': '{{jr_devlogin_before}}'},
        pre="if (pm.collectionVariables.get('jr_devlogin_before') === '') {\n    pm.request.method = 'DELETE';\n    pm.request.body = undefined;\n}"),
]

src = json.load(open(os.path.join(repo, 'tests/integration/portaliq-api-flows.postman_collection.json')))
setup = next(f for f in src['item'] if f['name'] == '00 setup')
teardown = next(f for f in src['item'] if f['name'] == '99 teardown')
keep = ('base_url', 'admin_user', 'admin_password', 'user_name', 'user_password', 'missing_id', 'admin_token', 'user_token')
variables = [v for v in src['variable'] if v['key'] in keep]
for k in ('jr_run', 'jr_org', 'jr_org_uuid', 'jr_register', 'jr_register_id', 'jr_portal', 'jr_portal_id', 'jr_schema_journey', 'jr_schema_app', 'jr_journey',
          'jr_binding', 'jr_account', 'jr_token_a', 'jr_token_b', 'jr_run_a', 'jr_written', 'jr_devlogin_before'):
    variables.append({'key': k, 'value': ''})

coll = {
    'info': {
        'name': 'portaliq-api-journeys-preview',
        'description': 'Seeded success paths for the portal journey-run proxy (/portal/api/journeys/{journeyId} and its runs answer/save/resume) and the CMS '
                       'preview accounts/preview. The journey lives in its own OpenRegister register, a published portalFormBinding names it, and two portal '
                       'sessions come from dev-login, which the run switches on and puts back. Generated by cov/tools/newman-flows/gen_pq_journeys.py on '
                       'the sig-pipeline/state branch of openregister.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    },
    'item': [setup,
             {'name': '10 seeded: a journey, a binding, a portal and two resident sessions', 'item': seed},
             {'name': '20 the portal journey proxy', 'item': journey},
             {'name': '30 the CMS preview', 'item': preview},
             {'name': '90 cleanup', 'item': cleanup},
             teardown],
    'variable': variables,
}
out = os.path.join(repo, 'tests/integration/portaliq-api-journeys-preview.postman_collection.json')
with open(out, 'w') as f:
    json.dump(coll, f, indent='\t', ensure_ascii=False)
    f.write('\n')
print(out, sum(len(f['item']) for f in coll['item']))
