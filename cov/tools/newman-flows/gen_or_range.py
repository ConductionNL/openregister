#!/usr/bin/env python3
"""openregister-api-parameter-range (cov-newman-n1, 12 Dec 2026).

Nextcloud's dispatcher range-checks an int parameter named `limit` (1..500 unless the docblock
gives int<min, max>) and throws ParameterOutOfRangeException, which was a bare HTML 500 until
openregister#14864 mapped it to 400 {error: parameter_out_of_range, parameter, value, min, max}.
This collection asserts that answer on every openregister action that takes `int $limit`
(cases/items, portal-tasks, portal-tasks/deliveries), the boundaries 1 and 500, a success
body, and the non-admin and anonymous refusals per route.

    python3 gen_or_range.py <openregister checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req as _req, t, status  # noqa: E402

OR = '/index.php/apps/openregister/api'
ADMIN_PW = ('{{admin_user}}', '{{admin_password}}')
ADMIN = ('{{admin_user}}', '{{pr_admin_token}}')
USER = ('{{pr_user}}', '{{pr_user_token}}')
USER_PW = ('{{pr_user}}', '{{pr_password}}')


def req(name, method, path, tests, who=ADMIN, **kw):
    return _req(name, method, path, tests, who=who, **kw)


def out_of_range(value, problem=True):
    return status(400) + t(
        'a problem body names the parameter and its range',
        'const b = pm.response.json();',
        "pm.expect(b.error).to.eql('parameter_out_of_range');",
        "pm.expect(b.parameter).to.eql('limit');",
        f'pm.expect(b.value).to.eql({value});',
        'pm.expect(b.min).to.eql(1);',
        'pm.expect(b.max).to.eql(500);',
        *(['pm.expect(b.status).to.eql(400);'] if problem else []),
    ) + t('JSON (problem details), not the HTML error page', "pm.expect(pm.response.headers.get('Content-Type')).to.match(/^application\\/(problem\\+)?json/);")


def page(limit, offset=True):
    lines = [
        'const b = pm.response.json();',
        "pm.expect(b.results).to.be.an('array');",
        "pm.expect(b.total).to.be.a('number');",
        'pm.expect(b.results.length).to.be.at.most(%d);' % limit,
    ]
    if offset:
        lines += ['pm.expect(b.limit).to.eql(%d);' % limit, 'pm.expect(b.offset).to.eql(0);']
    return status(200) + t('a page of results', *lines)


REFUSED_ANON = status(401) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")
REFUSED_ADMIN = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');")


def main(repo):
    setup = [
        req('create the non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json',
            status(200) + t('created', 'pm.expect(pm.response.json().ocs.meta.statuscode).to.eql(200);'),
            who=ADMIN_PW, body={'userid': '{{pr_user}}', 'password': '{{pr_password}}'},
            pre="""const run = Date.now().toString(36) + Math.floor(Math.random() * 1e6).toString(36);
pm.collectionVariables.set('pr_user', 'newman-range-' + run);
pm.collectionVariables.set('pr_password', 'Newman-Range-' + run + '-2026!');"""),
        req('app password for the admin', 'GET', '/ocs/v2.php/core/getapppassword?format=json',
            status(200) + t('issued', "pm.collectionVariables.set('pr_admin_token', pm.response.json().ocs.data.apppassword);"), who=ADMIN_PW),
        req('app password for the non-admin user (first login)', 'GET', '/ocs/v2.php/core/getapppassword?format=json',
            status(200) + t('issued', "pm.collectionVariables.set('pr_user_token', pm.response.json().ocs.data.apppassword);"), who=USER_PW),
    ]

    items = [
        req('limit 10 -> a page', 'GET', f'{OR}/cases/items?limit=10', page(10)),
        req('limit 1 (lower bound) -> a page', 'GET', f'{OR}/cases/items?limit=1', page(1)),
        req('limit 500 (upper bound) -> a page', 'GET', f'{OR}/cases/items?limit=500', page(500)),
        req('no limit -> the default page of 25', 'GET', f'{OR}/cases/items', page(25)),
        req('limit 0 -> 400', 'GET', f'{OR}/cases/items?limit=0', out_of_range(0)),
        req('limit 501 -> 400', 'GET', f'{OR}/cases/items?limit=501', out_of_range(501)),
        req('limit 1000 -> 400', 'GET', f'{OR}/cases/items?limit=1000', out_of_range(1000)),
        req('limit -5 -> 400', 'GET', f'{OR}/cases/items?limit=-5', out_of_range(-5)),
        req('limit abc (not a number reads as 0) -> 400', 'GET', f'{OR}/cases/items?limit=abc', out_of_range(0)),
        req('non-admin limit 10 -> 403, listing across cases is an admin read', 'GET', f'{OR}/cases/items?limit=10',
            status(403) + t('the refusal names the verb', "pm.expect(pm.response.json().error).to.include(\"Verb 'list-items' denied\");"), who=USER),
        req('non-admin limit 1000 -> 400', 'GET', f'{OR}/cases/items?limit=1000', out_of_range(1000), who=USER),
        req('anonymous -> 401', 'GET', f'{OR}/cases/items?limit=10', REFUSED_ANON, who=None),
    ]
    deliveries = [
        req('admin limit 10 -> the pending deliveries', 'GET', f'{OR}/portal-tasks/deliveries?limit=10', page(10, offset=False)),
        req('admin limit 500 (upper bound) -> 200', 'GET', f'{OR}/portal-tasks/deliveries?limit=500', page(500, offset=False)),
        req('admin limit 1000 -> 400', 'GET', f'{OR}/portal-tasks/deliveries?limit=1000', out_of_range(1000)),
        req('admin limit abc -> 400', 'GET', f'{OR}/portal-tasks/deliveries?limit=abc', out_of_range(0)),
        req('non-admin -> 403', 'GET', f'{OR}/portal-tasks/deliveries?limit=10', REFUSED_ADMIN, who=USER),
        req('anonymous -> 401', 'GET', f'{OR}/portal-tasks/deliveries?limit=10', REFUSED_ANON, who=None),
    ]
    subject_missing = status(401) + t(
        'no acting portal subject',
        'const b = pm.response.json();',
        "pm.expect(b.code).to.eql('portal-subject-missing');",
        "pm.expect(b.error).to.eql('No acting portal subject');")
    tasks = [
        req('anonymous without a portal subject -> 401', 'GET', f'{OR}/portal-tasks?limit=10', subject_missing, who=None),
        req('a signed-in user is not a portal subject -> 401', 'GET', f'{OR}/portal-tasks?limit=10', subject_missing),
        req('limit 1000 -> 400 before the subject check', 'GET', f'{OR}/portal-tasks?limit=1000', out_of_range(1000), who=None),
        req('limit 0 -> 400', 'GET', f'{OR}/portal-tasks?limit=0', out_of_range(0)),
    ]
    j = 'const b = pm.response.json();'
    gaps = [
        req('monitoring summary (admin) -> totals and alert flags', 'GET', f'{OR}/monitoring', status(200) + t(
            'the summary shape', j,
            "pm.expect(b.totals.registers).to.be.a('number');", "pm.expect(b.totals.schemas).to.be.a('number');",
            "pm.expect(b.totals.objects).to.be.a('number');", "pm.expect(b.alerts.errorRate.exceeded).to.be.a('boolean');",
            "pm.expect(b.alerts.responseTime.exceeded).to.be.a('boolean');", "pm.expect(b.metrics.tokenSet).to.be.a('boolean');")),
        req('monitoring, non-admin -> 403', 'GET', f'{OR}/monitoring', REFUSED_ADMIN, who=USER),
        req('monitoring, anonymous -> 401', 'GET', f'{OR}/monitoring', REFUSED_ANON, who=None),
        req('a draft flow to pin', 'POST', f'{OR}/flows', status(201, 200) + t('id', j, "pm.expect(b.lifecycleStatus).to.eql('draft');",
            "pm.collectionVariables.set('pr_flow', b.id);"),
            body={'name': 'Newman range pins {{pr_user}}', 'enabled': False, 'edges': [], 'nodes': [
                {'id': 'hook', 'type': 'openregister.trigger-webhook', 'config': {'authentication': 'secret', 'runAs': '{{admin_user}}'}, 'exit': True}]}),
        req('pin an output on the hook step -> stored as items', 'PUT', '%s/flows/{{pr_flow}}/pins' % OR, status(200) + t(
            'the pinned item comes back wrapped', j, "pm.expect(b.id).to.eql(pm.collectionVariables.get('pr_flow'));",
            'pm.expect(b.pins.hook).to.have.length(1);', "pm.expect(b.pins.hook[0].json).to.eql({a: 1});"),
            body={'pins': {'hook': [{'a': 1}]}}),
        req('pin a step the flow does not have -> 400', 'PUT', '%s/flows/{{pr_flow}}/pins' % OR, status(400) + t(
            'names the step', "pm.expect(pm.response.json().error).to.eql('The flow has no step \"nope\" to pin.');"),
            body={'pins': {'nope': [{'a': 1}]}}),
        req('pins as a list -> 400', 'PUT', '%s/flows/{{pr_flow}}/pins' % OR, status(400) + t(
            'says what pins must be', "pm.expect(pm.response.json().error).to.eql('Pins must be a JSON object of step id to items.');"),
            body={'pins': [1, 2]}),
        req('the 400s left the pin in place', 'GET', '%s/flows/{{pr_flow}}' % OR, status(200) + t(
            'read back', j, "pm.expect(b.pins.hook[0].json).to.eql({a: 1});")),
        req("another user's flow, non-admin -> 404", 'PUT', '%s/flows/{{pr_flow}}/pins' % OR, status(404) + t(
            'not found, not leaked', "pm.expect(pm.response.json().error).to.eql('No such flow');"), body={'pins': {}}, who=USER),
        req('pins null clears them', 'PUT', '%s/flows/{{pr_flow}}/pins' % OR, status(200) + t(
            'empty', j, 'pm.expect(b.pins).to.eql({});'), body={'pins': None}),
        req('an unknown flow -> 404', 'PUT', f'{OR}/flows/00000000-0000-0000-0000-000000000000/pins', status(404) + t(
            'says so', "pm.expect(pm.response.json().error).to.eql('No such flow');"), body={'pins': {}}),
        req('pins, anonymous -> 401', 'PUT', '%s/flows/{{pr_flow}}/pins' % OR, REFUSED_ANON, body={'pins': {}}, who=None),
        req('delete the draft flow', 'DELETE', '%s/flows/{{pr_flow}}' % OR, status(200, 204)),
        req('message frame of an unknown file -> 404', 'GET', f'{OR}/files/2147483000/message/frame', status(404) + t(
            'says so', "pm.expect(pm.response.json().error).to.eql('File not found or access denied');")),
        req('message frame of an unknown file, non-admin -> 404', 'GET', f'{OR}/files/2147483000/message/frame', status(404), who=USER),
        req('message frame, anonymous -> 401', 'GET', f'{OR}/files/2147483000/message/frame', REFUSED_ANON, who=None),
        req('break the lock of an unknown object -> 404', 'POST', f'{OR}/objects/newman-none/newman-none/00000000-0000-0000-0000-000000000000/lock/break',
            status(404) + t('says so', "pm.expect(pm.response.json().error).to.eql('Object not found');")),
        req('break a lock, non-admin -> 403', 'POST', f'{OR}/objects/newman-none/newman-none/00000000-0000-0000-0000-000000000000/lock/break',
            REFUSED_ADMIN, who=USER),
        req('break a lock, anonymous -> 401', 'POST', f'{OR}/objects/newman-none/newman-none/00000000-0000-0000-0000-000000000000/lock/break',
            REFUSED_ANON, who=None),
    ]
    teardown = [
        req('revoke the app password of the non-admin user', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200), who=USER),
        req('delete the non-admin user', 'DELETE', '/ocs/v2.php/cloud/users/{{pr_user}}?format=json', status(200), who=ADMIN_PW),
        req('revoke the app password of the admin', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200)),
    ]
    variables = [{'key': k, 'value': v, 'type': 'string'} for k, v in [
        ('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
        ('pr_user', ''), ('pr_password', ''), ('pr_admin_token', ''), ('pr_user_token', ''), ('pr_flow', '')]]
    coll = {
        'info': {
            'name': 'openregister-api-parameter-range',
            'description': 'An int `limit` outside 1..500 (Nextcloud\'s dispatcher range check) answers 400 parameter_out_of_range '
                           'as JSON, never the HTML 500 page (openregister#14864), on every action that takes one: cases/items, '
                           'portal-tasks, portal-tasks/deliveries. Bounds, success bodies, non-admin and anonymous refusals per route. '
                           'Also the four routes main added without a Newman request (monitoring, flow pins, message frame, lock break). '
                           'Generated by cov/tools/newman-flows/gen_or_range.py on the sig-pipeline/state branch (cov-newman-n1).',
            'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        'item': [
            {'name': '00 setup', 'item': setup},
            {'name': '10 stuck case plan items (GET /api/cases/items)', 'item': items},
            {'name': '20 pending portal deliveries (GET /api/portal-tasks/deliveries, admin)', 'item': deliveries},
            {'name': '30 portal tasks (GET /api/portal-tasks, portal subject)', 'item': tasks},
            {'name': '40 routes main added without a request (monitoring, flow pins, message frame, lock break)', 'item': gaps},
            {'name': '99 teardown', 'item': teardown},
        ],
        'variable': variables,
    }
    out = os.path.join(repo, 'tests/integration/openregister-api-parameter-range.postman_collection.json')
    with open(out, 'w') as f:
        json.dump(coll, f, indent='\t', ensure_ascii=False)
        f.write('\n')
    print(out, sum(len(g['item']) for g in coll['item']), 'requests')


if __name__ == '__main__':
    main(sys.argv[1])
