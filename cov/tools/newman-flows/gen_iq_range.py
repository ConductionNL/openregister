#!/usr/bin/env python3
"""integriq-api-parameter-range (cov-newman-n1, 12 Dec 2026).

An int `limit` outside 1..500 (Nextcloud's dispatcher range check) answers 400 parameter_out_of_range
as problem-details JSON since integriq#4692, not the HTML 500 page. integriq actions that take one:
outbound opt-outs and the opt-out log (admin), logs and execution traces (admin by action rule) and
a product channel's event pull (public, unknown product 404).

    python3 gen_iq_range.py <integriq checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import t, status  # noqa: E402
from gen_or_range import out_of_range, REFUSED_ANON, req, ADMIN_PW, USER_PW, USER  # noqa: E402

A = '/index.php/apps/integriq/api'
OOR = lambda v: out_of_range(v, problem=True)  # noqa: E731


def lst(extra=()):
    return status(200) + t('a list', 'const b = pm.response.json();', "pm.expect(b.results).to.be.an('array');", *extra)


TOTAL = ["pm.expect(b.total).to.eql(b.results.length);"]
PAGED = ["pm.expect(b.pagination).to.include.keys('page', 'pages', 'results', 'total');", "pm.expect(b.pagination.page).to.eql(1);"]
NOT_ADMIN = status(403) + t('says why', "pm.expect(pm.response.json().message).to.eql('Logged in account must be an admin');")


def rule(action):
    return status(403) + t('says why', "pm.expect(pm.response.json().error).to.eql(\"Action '%s' requires admin rights\");" % action)


NO_CHANNEL = status(404) + t('says why', 'const b = pm.response.json();', "pm.expect(b.error).to.eql('not_found');",
                             "pm.expect(b.message).to.eql('No such channel on this API product');")


def main(repo):
    setup = x=[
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
    optouts = [
        req('limit 10 -> a list', 'GET', f'{A}/outbound/opt-outs?limit=10', lst(TOTAL)),
        req('limit 1 (lower bound)', 'GET', f'{A}/outbound/opt-outs?limit=1', lst(TOTAL)),
        req('limit 500 (upper bound)', 'GET', f'{A}/outbound/opt-outs?limit=500', lst(TOTAL)),
        req('limit 1000 -> 400', 'GET', f'{A}/outbound/opt-outs?limit=1000', OOR(1000)),
        req('limit 0 -> 400', 'GET', f'{A}/outbound/opt-outs?limit=0', OOR(0)),
        req('non-admin -> 403 (also with limit 1000: admin check first)', 'GET', f'{A}/outbound/opt-outs?limit=1000', NOT_ADMIN, who=USER),
        req('anonymous -> 401', 'GET', f'{A}/outbound/opt-outs?limit=10', REFUSED_ANON, who=None),
    ]
    optlog = [
        req('limit 10 -> a list', 'GET', f'{A}/outbound/opt-out-log?limit=10', lst()),
        req('limit 500 (upper bound)', 'GET', f'{A}/outbound/opt-out-log?limit=500&offset=0', lst()),
        req('limit 0 -> 400', 'GET', f'{A}/outbound/opt-out-log?limit=0', OOR(0)),
        req('limit -5 -> 400', 'GET', f'{A}/outbound/opt-out-log?limit=-5', OOR(-5)),
        req('non-admin -> 403', 'GET', f'{A}/outbound/opt-out-log?limit=10', NOT_ADMIN, who=USER),
        req('anonymous -> 401', 'GET', f'{A}/outbound/opt-out-log?limit=0', REFUSED_ANON, who=None),
    ]
    logs = [
        req('limit 10 -> a page', 'GET', f'{A}/logs?limit=10', lst(PAGED)),
        req('limit 500 (upper bound)', 'GET', f'{A}/logs?limit=500', lst(PAGED)),
        req('limit abc -> 400', 'GET', f'{A}/logs?limit=abc', OOR(0)),
        req('limit 501 -> 400', 'GET', f'{A}/logs?limit=501', OOR(501)),
        req('non-admin -> 403', 'GET', f'{A}/logs?limit=10', rule('log.index'), who=USER),
        req('non-admin limit abc -> 400 (range before the action rule)', 'GET', f'{A}/logs?limit=abc', OOR(0), who=USER),
        req('anonymous -> 401', 'GET', f'{A}/logs?limit=10', REFUSED_ANON, who=None),
    ]
    traces = [
        req('limit 10 -> a page', 'GET', f'{A}/execution-traces?limit=10', lst(PAGED)),
        req('limit 1 (lower bound)', 'GET', f'{A}/execution-traces?limit=1', lst(PAGED)),
        req('limit 501 -> 400', 'GET', f'{A}/execution-traces?limit=501', OOR(501)),
        req('limit 0 -> 400', 'GET', f'{A}/execution-traces?limit=0', OOR(0)),
        req('non-admin -> 403', 'GET', f'{A}/execution-traces?limit=10', rule('execution-trace.index'), who=USER),
        req('non-admin limit 501 -> 400', 'GET', f'{A}/execution-traces?limit=501', OOR(501), who=USER),
        req('anonymous -> 401', 'GET', f'{A}/execution-traces?limit=501', REFUSED_ANON, who=None),
    ]
    pull = [
        req('an unknown product channel -> 404', 'GET', f'{A}/products/newman-range-none/channels/x/events?limit=10', NO_CHANNEL, who=None),
        req('limit 500 on an unknown channel -> 404', 'GET', f'{A}/products/newman-range-none/channels/x/events?limit=500', NO_CHANNEL),
        req('anonymous limit 1000 -> 400 before the product lookup', 'GET', f'{A}/products/newman-range-none/channels/x/events?limit=1000', OOR(1000), who=None),
        req('limit 0 -> 400', 'GET', f'{A}/products/newman-range-none/channels/x/events?limit=0', OOR(0), who=USER),
    ]
    teardown = [
    req('revoke the app password of the non-admin user', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200), who=USER),
    req('delete the non-admin user', 'DELETE', '/ocs/v2.php/cloud/users/{{pr_user}}?format=json', status(200), who=ADMIN_PW),
    req('revoke the app password of the admin', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200)),
]
    coll = {
        'info': {
            'name': 'integriq-api-parameter-range',
            'description': 'An int `limit` outside 1..500 answers 400 parameter_out_of_range as problem-details JSON '
                           '(integriq#4692), never the HTML 500 page, on every integriq action that takes one: outbound '
                           'opt-outs, the opt-out log, logs, execution traces and a product channel pull. Bounds, success '
                           'bodies, 404, non-admin and anonymous. Generated by cov/tools/newman-flows/gen_iq_range.py on the '
                           'sig-pipeline/state branch (cov-newman-n1).',
            'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        'item': [{'name': '00 setup', 'item': setup}, {'name': '10 outbound opt-outs', 'item': optouts}, {'name': '20 opt-out log', 'item': optlog}, {'name': '30 logs', 'item': logs}, {'name': '40 execution traces', 'item': traces}, {'name': '50 product channel pull', 'item': pull}, {'name': '99 teardown', 'item': teardown}],
        'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [
            ('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
            ('pr_user', ''), ('pr_password', ''), ('pr_admin_token', ''), ('pr_user_token', '')]],
    }
    out = os.path.join(repo, 'tests/postman/integriq-api-parameter-range.postman_collection.json')
    with open(out, 'w') as f:
        json.dump(coll, f, indent='\t', ensure_ascii=False)
        f.write('\n')
    print(out, sum(len(g['item']) for g in coll['item']), 'requests')


if __name__ == '__main__':
    main(sys.argv[1])
