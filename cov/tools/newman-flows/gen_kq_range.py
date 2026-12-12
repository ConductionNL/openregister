#!/usr/bin/env python3
"""keepiq-api-parameter-range (cov-newman-n1, 12 Dec 2026).

An int `limit` outside 1..500 (Nextcloud's dispatcher range check) answers 400 parameter_out_of_range
as JSON since keepiq#2108, not the HTML 500 page. keepiq actions that take one: admin suites,
my audit trail, a secret's audit trail, a migration's work list.

    python3 gen_kq_range.py <keepiq checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import t, status  # noqa: E402
from gen_or_range import out_of_range, REFUSED_ANON, req as _req, ADMIN, USER, ADMIN_PW, USER_PW  # noqa: E402

req = _req
V = '/index.php/apps/keepiq/api/v1'
Z = '00000000-0000-0000-0000-000000000000'
OOR = lambda v: out_of_range(v, problem=False)  # noqa: E731


def shape(key, limit, extra=()):
    return status(200) + t('a page', 'const b = pm.response.json();', "pm.expect(b.%s).to.be.an('array');" % key,
                           'pm.expect(b.%s.length).to.be.at.most(%d);' % (key, limit), 'pm.expect(b.limit).to.eql(%d);' % limit, *extra)


def nf(msg):
    return status(404) + t('says so', "pm.expect(pm.response.json().message).to.eql(%s);" % json.dumps(msg))


REFUSED_SETTING = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.include('must be an admin');")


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
    suites = [
        req('limit 10 -> a page', 'GET', f'{V}/admin/suites?limit=10', shape('results', 10, ['pm.expect(b.offset).to.eql(0);'])),
        req('limit 500 (upper bound)', 'GET', f'{V}/admin/suites?limit=500', shape('results', 500)),
        req('limit 0 -> 400', 'GET', f'{V}/admin/suites?limit=0', OOR(0)),
        req('limit 1000 -> 400', 'GET', f'{V}/admin/suites?limit=1000', OOR(1000)),
        req('limit abc -> 400', 'GET', f'{V}/admin/suites?limit=abc', OOR(0)),
        req('non-admin -> 403 (also with limit 1000: the setting check runs first)', 'GET', f'{V}/admin/suites?limit=1000', REFUSED_SETTING, who=USER),
        req('anonymous -> 401', 'GET', f'{V}/admin/suites?limit=10', REFUSED_ANON, who=None),
    ]
    mine = [
        req('limit 10 -> my trail', 'GET', f'{V}/audit/me?limit=10', shape('entries', 10, ['pm.expect(b.page).to.eql(1);'])),
        req('limit 1 (lower bound)', 'GET', f'{V}/audit/me?limit=1', shape('entries', 1)),
        req('limit 501 -> 400', 'GET', f'{V}/audit/me?limit=501', OOR(501)),
        req('limit -2 -> 400', 'GET', f'{V}/audit/me?limit=-2', OOR(-2)),
        req('non-admin limit 10 -> their own trail', 'GET', f'{V}/audit/me?limit=10', shape('entries', 10), who=USER),
        req('non-admin limit 1000 -> 400', 'GET', f'{V}/audit/me?limit=1000', OOR(1000), who=USER),
        req('anonymous -> 401', 'GET', f'{V}/audit/me?limit=10', REFUSED_ANON, who=None),
    ]
    secret = [
        req('an unknown secret -> 404', 'GET', f'{V}/audit/secret/{Z}?limit=10', nf('Not found')),
        req('an unknown secret, non-admin -> 404', 'GET', f'{V}/audit/secret/{Z}?limit=10', nf('Not found'), who=USER),
        req('limit 1000 -> 400 before the lookup', 'GET', f'{V}/audit/secret/{Z}?limit=1000', OOR(1000)),
        req('limit abc -> 400', 'GET', f'{V}/audit/secret/{Z}?limit=abc', OOR(0), who=USER),
        req('anonymous -> 401', 'GET', f'{V}/audit/secret/{Z}?limit=10', REFUSED_ANON, who=None),
    ]
    work = [
        req('an unknown migration -> 404', 'GET', f'{V}/migrations/{Z}/work?limit=10', nf('Migration not found')),
        req('an unknown migration, non-admin -> 404', 'GET', f'{V}/migrations/{Z}/work?limit=10', nf('Migration not found'), who=USER),
        req('limit 0 -> 400', 'GET', f'{V}/migrations/{Z}/work?limit=0', OOR(0)),
        req('limit 1000, non-admin -> 400', 'GET', f'{V}/migrations/{Z}/work?limit=1000', OOR(1000), who=USER),
        req('anonymous -> 401', 'GET', f'{V}/migrations/{Z}/work?limit=10', status(401), who=None),
    ]
    teardown = [
        req('revoke the app password of the non-admin user', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200), who=USER),
        req('delete the non-admin user', 'DELETE', '/ocs/v2.php/cloud/users/{{pr_user}}?format=json', status(200), who=ADMIN_PW),
        req('revoke the app password of the admin', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200)),
    ]
    coll = {
        'info': {
            'name': 'keepiq-api-parameter-range',
            'description': 'An int `limit` outside 1..500 answers 400 parameter_out_of_range as JSON (keepiq#2108), never the '
                           'HTML 500 page, on every keepiq action that takes one: admin suites, my audit trail, a secret\'s '
                           'audit trail, a migration\'s work list. Bounds, success bodies, 404s, non-admin and anonymous. '
                           'Generated by cov/tools/newman-flows/gen_kq_range.py on the '
                           'sig-pipeline/state branch (cov-newman-n1).',
            'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        'item': [{'name': '00 setup', 'item': setup}, {'name': '10 admin suites', 'item': suites}, {'name': '20 my audit trail', 'item': mine},
                 {'name': '30 a secret\'s audit trail', 'item': secret}, {'name': '40 a migration\'s work list', 'item': work},
                 {'name': '99 teardown', 'item': teardown}],
        'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [
            ('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
            ('pr_user', ''), ('pr_password', ''), ('pr_admin_token', ''), ('pr_user_token', '')]],
    }
    out = os.path.join(repo, 'tests/integration/keepiq-api-parameter-range.postman_collection.json')
    with open(out, 'w') as f:
        json.dump(coll, f, indent='\t', ensure_ascii=False)
        f.write('\n')
    print(out, sum(len(g['item']) for g in coll['item']), 'requests')


if __name__ == '__main__':
    main(sys.argv[1])
