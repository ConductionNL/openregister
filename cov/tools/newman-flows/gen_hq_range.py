#!/usr/bin/env python3
"""hermiq-api-parameter-range (cov-newman-n1, 12 Dec 2026).

An int `limit` outside 1..500 (Nextcloud's dispatcher range check) answers 400 parameter_out_of_range
as JSON since hermiq#2304, not the HTML 500 page. hermiq actions that take one: the cross-agent run
list (GET /api/runs, clamps to 200 inside the range) and the AI-oversight records of one subject
(GET /api/ai-oversight/subject).

    python3 gen_hq_range.py <hermiq checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import t, status  # noqa: E402
from gen_or_range import out_of_range, REFUSED_ANON, req, ADMIN_PW, USER_PW, USER  # noqa: E402

V = '/index.php/apps/hermiq/api'
OOR = lambda v: out_of_range(v, problem=False)  # noqa: E731
SUBJ = 'originApp=newman-range&subjectId=newman-range-subject'


def runs_page(limit, echoed=None):
    return status(200) + t('a page of runs', 'const b = pm.response.json();', "pm.expect(b.results).to.be.an('array');",
                           "pm.expect(b.total).to.be.a('number');", 'pm.expect(b.results.length).to.be.at.most(%d);' % limit,
                           'pm.expect(b.limit).to.eql(%d);' % (echoed or limit), 'pm.expect(b.offset).to.eql(0);')


def err(code, msg):
    return status(code) + t('says why', 'pm.expect(pm.response.json().error).to.eql(%s);' % json.dumps(msg))


SUBJ_PAGE = status(200) + t('a page of records', 'const b = pm.response.json();', "pm.expect(b.results).to.be.an('array');",
                            "pm.expect(b.total).to.be.a('number');", 'pm.expect(b.results.length).to.be.at.most(b.total);')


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
    runs = [
        req('limit 10 -> a page', 'GET', f'{V}/runs?limit=10', runs_page(10)),
        req('limit 1 (lower bound)', 'GET', f'{V}/runs?limit=1', runs_page(1)),
        req('limit 500 (upper bound) -> clamped to 200 inside the range', 'GET', f'{V}/runs?limit=500', runs_page(500, 200)),
        req('limit 0 -> 400', 'GET', f'{V}/runs?limit=0', OOR(0)),
        req('limit 501 -> 400', 'GET', f'{V}/runs?limit=501', OOR(501)),
        req('limit 1000 -> 400', 'GET', f'{V}/runs?limit=1000', OOR(1000)),
        req('limit -3 -> 400', 'GET', f'{V}/runs?limit=-3', OOR(-3)),
        req('limit abc -> 400', 'GET', f'{V}/runs?limit=abc', OOR(0)),
        req('a negative offset is clamped, not refused', 'GET', f'{V}/runs?limit=5&offset=-1', runs_page(5)),
        req('non-admin limit 10 -> their own tenant page', 'GET', f'{V}/runs?limit=10', runs_page(10), who=USER),
        req('non-admin limit 1000 -> 400', 'GET', f'{V}/runs?limit=1000', OOR(1000), who=USER),
        req('anonymous -> 401', 'GET', f'{V}/runs?limit=10', REFUSED_ANON, who=None),
        req('anonymous limit 1000 -> 401 (login before the range)', 'GET', f'{V}/runs?limit=1000', REFUSED_ANON, who=None),
    ]
    subject = [
        req('admin limit 10 -> a page', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=10', SUBJ_PAGE),
        req('admin limit 500 (upper bound)', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=500', SUBJ_PAGE),
        req('limit 0 -> 400', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=0', OOR(0)),
        req('limit 1000 -> 400', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=1000', OOR(1000)),
        req('limit abc -> 400', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=abc', OOR(0)),
        req('no subject -> 400', 'GET', f'{V}/ai-oversight/subject?limit=10', err(400, 'originApp and subjectId are required')),
        req('non-admin, a subject they cannot open -> 403', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=10', err(403, 'Not authorized'), who=USER),
        req('non-admin limit 1000 -> 400 (range before the access check)', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=1000', OOR(1000), who=USER),
        req('anonymous -> 401', 'GET', f'{V}/ai-oversight/subject?{SUBJ}&limit=10', REFUSED_ANON, who=None),
    ]
    teardown = [
        req('revoke the app password of the non-admin user', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200), who=USER),
        req('delete the non-admin user', 'DELETE', '/ocs/v2.php/cloud/users/{{pr_user}}?format=json', status(200), who=ADMIN_PW),
        req('revoke the app password of the admin', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200)),
    ]
    coll = {
        'info': {
            'name': 'hermiq-api-parameter-range',
            'description': 'An int `limit` outside 1..500 answers 400 parameter_out_of_range as JSON (hermiq#2304), never the '
                           'HTML 500 page, on every hermiq action that takes one: the cross-agent run list and the AI-oversight '
                           'records of a subject. Bounds, success bodies, a 400 without a subject, non-admin and anonymous. '
                           'Generated by cov/tools/newman-flows/gen_hq_range.py on the sig-pipeline/state branch (cov-newman-n1).',
            'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        'item': [{'name': '00 setup', 'item': setup}, {'name': '10 run list', 'item': runs},
                 {'name': '20 AI-oversight records of a subject', 'item': subject}, {'name': '99 teardown', 'item': teardown}],
        'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [
            ('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
            ('pr_user', ''), ('pr_password', ''), ('pr_admin_token', ''), ('pr_user_token', '')]],
    }
    out = os.path.join(repo, 'tests/integration/hermiq-api-parameter-range.postman_collection.json')
    with open(out, 'w') as f:
        json.dump(coll, f, indent='\t', ensure_ascii=False)
        f.write('\n')
    print(out, sum(len(g['item']) for g in coll['item']), 'requests')


if __name__ == '__main__':
    main(sys.argv[1])
