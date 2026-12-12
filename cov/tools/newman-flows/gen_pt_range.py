#!/usr/bin/env python3
"""portaliq-api-parameter-range (cov-newman-n1, 12 Dec 2026).

An int `limit` outside 1..500 (Nextcloud's dispatcher range check) answers 400 parameter_out_of_range
as JSON since portaliq's ParameterRangeMiddleware, not the HTML 500 page. portaliq actions that take
one: the admin article list (GET /api/articles), the public news of a portal (GET /api/content/news)
and the portal party's task list (GET /portal/api/tasks). The two public routes check the range
before they resolve a portal or a session.

    python3 gen_pt_range.py <portaliq checkout>
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import t, status  # noqa: E402
from gen_or_range import out_of_range, REFUSED_ANON, req, ADMIN_PW, USER_PW, USER  # noqa: E402

P = '/index.php/apps/portaliq'
OOR = lambda v: out_of_range(v, problem=False)  # noqa: E731


def articles(limit):
    shown = min(limit, 100)
    return status(200) + t('a page of articles', 'const b = pm.response.json();', "pm.expect(b.data).to.be.an('array');",
                           'pm.expect(b.data.length).to.be.at.most(%d);' % shown, 'pm.expect(b.pagination.limit).to.eql(%d);' % shown,
                           'pm.expect(b.pagination.page).to.eql(1);', "pm.expect(b.pagination.total).to.be.a('number');",
                           'b.data.forEach(a => { pm.expect(a.id).to.be.a(\'string\'); pm.expect(a).to.have.property(\'title\'); });')


def err(code, msg):
    return status(code) + t('says why', 'pm.expect(pm.response.json().error).to.eql(%s);' % json.dumps(msg))


FORBIDDEN = status(403) + t('says why', "pm.expect(pm.response.json().error).to.eql('forbidden');")
NO_SESSION = status(401) + t('no portal session', 'pm.expect(pm.response.json().authenticated).to.eql(false);')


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
    arts = [
        req('limit 10 -> a page', 'GET', f'{P}/api/articles?page=1&limit=10', articles(10)),
        req('limit 1 (lower bound)', 'GET', f'{P}/api/articles?page=1&limit=1', articles(1)),
        req('limit 500 (upper bound) -> clamped to 100 inside the range', 'GET', f'{P}/api/articles?page=1&limit=500', articles(500)),
        req('limit 0 -> 400', 'GET', f'{P}/api/articles?limit=0', OOR(0)),
        req('limit 501 -> 400', 'GET', f'{P}/api/articles?limit=501', OOR(501)),
        req('limit abc -> 400', 'GET', f'{P}/api/articles?page=2&limit=abc', OOR(0)),
        req('non-admin -> 403', 'GET', f'{P}/api/articles?limit=10', FORBIDDEN, who=USER),
        req('non-admin limit 1000 -> 400 (range before the role check)', 'GET', f'{P}/api/articles?limit=1000', OOR(1000), who=USER),
        req('anonymous -> 401', 'GET', f'{P}/api/articles?limit=10', REFUSED_ANON, who=None),
    ]
    news = [
        req('an unknown portal -> 404', 'GET', f'{P}/api/content/news?portal=newman-range-none&limit=5', err(404, 'not_found'), who=None),
        req('no portal -> 404', 'GET', f'{P}/api/content/news?limit=5', err(404, 'not_found'), who=None),
        req('anonymous limit 1000 -> 400 before the portal lookup', 'GET', f'{P}/api/content/news?portal=newman-range-none&limit=1000', OOR(1000), who=None),
        req('anonymous limit 0 -> 400', 'GET', f'{P}/api/content/news?limit=0', OOR(0), who=None),
        req('signed in limit abc -> 400', 'GET', f'{P}/api/content/news?limit=abc', OOR(0), who=USER),
    ]
    tasks = [
        req('no portal session -> 401', 'GET', f'{P}/portal/api/tasks?limit=10', NO_SESSION, who=None),
        req('a Nextcloud login is not a portal session -> 401', 'GET', f'{P}/portal/api/tasks?limit=10', NO_SESSION),
        req('limit 1000 -> 400 before the session check', 'GET', f'{P}/portal/api/tasks?limit=1000', OOR(1000), who=None),
        req('limit -1 -> 400', 'GET', f'{P}/portal/api/tasks?limit=-1&offset=0', OOR(-1), who=None),
    ]
    teardown = [
    req('revoke the app password of the non-admin user', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200), who=USER),
    req('delete the non-admin user', 'DELETE', '/ocs/v2.php/cloud/users/{{pr_user}}?format=json', status(200), who=ADMIN_PW),
    req('revoke the app password of the admin', 'DELETE', '/ocs/v2.php/core/apppassword?format=json', status(200)),
]
    coll = {
        'info': {
            'name': 'portaliq-api-parameter-range',
            'description': 'An int `limit` outside 1..500 answers 400 parameter_out_of_range as JSON '
                           '(ParameterRangeMiddleware), never the HTML 500 page, on every portaliq action that takes one: the admin article '
                           'list, the public news of a portal and the portal task list. Bounds, the article clamp, success body, 404 and 401 '
                           'paths, non-admin and anonymous. Generated by cov/tools/newman-flows/gen_pt_range.py on the sig-pipeline/state branch (cov-newman-n1).',
            'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        'item': [{'name': '00 setup', 'item': setup}, {'name': '10 articles', 'item': arts}, {'name': '20 public news', 'item': news}, {'name': '30 portal tasks', 'item': tasks}, {'name': '99 teardown', 'item': teardown}],
        'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [
            ('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
            ('pr_user', ''), ('pr_password', ''), ('pr_admin_token', ''), ('pr_user_token', '')]],
    }
    out = os.path.join(repo, 'tests/integration/portaliq-api-parameter-range.postman_collection.json')
    with open(out, 'w') as f:
        json.dump(coll, f, indent='\t', ensure_ascii=False)
        f.write('\n')
    print(out, sum(len(g['item']) for g in coll['item']), 'requests')


if __name__ == '__main__':
    main(sys.argv[1])
