#!/usr/bin/env python3
"""integriq-api-create-validation (cov-newman-5, 13 Dec 2026).

The reach collections never call a write without an id as admin. This collection does, with an
empty JSON body, on every integriq POST collection route that validates its input: each must answer
its own 400/422 problem-details JSON naming what is missing, never a 200 that acted on nothing or
the HTML 500 page. Routes whose answer depends on seeded configuration (the inbound webhooks 503
until their register exists) or that change state when called are left out. Admin only: the
non-admin and anonymous refusals of the same routes are in integriq-api-write-guards.

    python3 gen_iq_create.py <integriq checkout> <probe.json>

probe.json: [{name, url, code, json}] from an admin POST '{}' on a clean NC34 + openregister main.
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402

ADMIN_PW = ('{{admin_user}}', '{{admin_password}}')
A = '/index.php/apps/integriq'


def problem(code, j):
    return status(code) + t(
        'problem-details JSON, not the HTML error page',
        "pm.expect(pm.response.headers.get('Content-Type')).to.match(/^application\\/(problem\\+)?json/);",
        'const b = pm.response.json();',
        f'pm.expect(b.status).to.eql({code});',
        f'pm.expect(b.title).to.eql({json.dumps(j["title"])});',
    ) + t('names what is missing', 'const b = pm.response.json();', f'pm.expect(b.detail).to.eql({json.dumps(j["detail"])});')


def bad(detail):
    return status(400) + t('names the field and the rule', 'const b = pm.response.json();', 'pm.expect(b.status).to.eql(400);',
                           f'pm.expect(b.detail).to.eql({json.dumps(detail)});')


def runs(weekdays, hhmm, offset):
    return status(200) + t(
        'five future run times, ascending, on the asked weekdays and time',
        'const r = pm.response.json().runs;',
        "pm.expect(r).to.be.an('array').with.lengthOf(5);",
        'const ms = r.map(x => Date.parse(x));',
        'ms.forEach((m, i) => { pm.expect(m).to.be.above(Date.now()); if (i > 0) { pm.expect(m).to.be.above(ms[i - 1]); } });',
        f"r.forEach(x => pm.expect(x).to.match(/T{hhmm}:00{offset.replace('+', '[+]')}$/));",
        f'const days = {json.dumps(weekdays)};',
        "r.forEach(x => { const d = new Date(x.slice(0, 10) + 'T12:00:00Z').getUTCDay() || 7; pm.expect(days).to.include(d); });",
    )


POLICY = '/api/ownership/validate-policy'
ACCEPTED = ['delete', 'markEnded', 'keepAndFlag', 'purge']


def policy_ok(value):
    return status(200) + t('valid, and the policy echoed', 'const b = pm.response.json();', 'pm.expect(b.valid).to.eql(true);',
                           f'pm.expect(b.policy).to.eql({json.dumps(value)});')


def policy_bad(value):
    msg = ('sourceConfig.disappearancePolicy must be one of delete, markEnded, keepAndFlag, purge. "%s" is not a policy '
           'this engine knows, and it is not treated as the default.' % value)
    return bad(msg) + t('invalid, with the key and the accepted values', 'const b = pm.response.json();',
                        'pm.expect(b.valid).to.eql(false);', "pm.expect(b.key).to.eql('disappearancePolicy');",
                        f'pm.expect(b.accepted).to.eql({json.dumps(ACCEPTED)});')


def depth():
    sp = A + '/api/jobs/schedule-preview'
    cal = lambda **kw: {'schedule': dict({'type': 'calendar', 'weekdays': [1], 'times': ['07:00'], 'timeZone': 'Europe/Amsterdam'}, **kw)}  # noqa: E731
    jobs = [
        req('weekdays 07:00 Amsterdam -> five runs Mon-Fri at 07:00 local', 'POST', sp, runs([1, 2, 3, 4, 5], '07:00', '+01:00'),
            who=ADMIN_PW, body=cal(weekdays=[1, 2, 3, 4, 5])),
        req('the `calendar` alias, Saturday 23:30 UTC -> five Saturdays', 'POST', sp, runs([6], '23:30', '+00:00'),
            who=ADMIN_PW, body={'calendar': {'type': 'calendar', 'weekdays': [6], 'times': ['23:30'], 'timeZone': 'UTC'}}),
        req('a string instead of a calendar -> 400', 'POST', sp, bad('A calendar schedule is required.'), who=ADMIN_PW, body={'schedule': 'daily'}),
        req('weekday 9 -> 400', 'POST', sp, bad('weekdays: each weekday is a number from 1 (Monday) to 7 (Sunday).'), who=ADMIN_PW, body=cal(weekdays=[9])),
        req('time 25:00 -> 400', 'POST', sp, bad('times: each time of day is written as HH:MM, from 00:00 to 23:59.'), who=ADMIN_PW, body=cal(times=['25:00'])),
        req('unknown time zone -> 400', 'POST', sp, bad('timeZone: use an IANA time zone such as Europe/Amsterdam.'), who=ADMIN_PW, body=cal(timeZone='Mars/Olympus')),
        req('unknown dayOfMonth -> 400', 'POST', sp, bad('dayOfMonth: use first, last, firstWorkingDay, lastWorkingDay or a day number from 1 to 31.'),
            who=ADMIN_PW, body=cal(dayOfMonth='secondTuesday')),
    ]
    pol = [req(f'{v} -> valid', 'POST', A + POLICY, policy_ok(v), who=ADMIN_PW, body={'sourceConfig': {'disappearancePolicy': v}}) for v in ACCEPTED]
    pol += [req('no policy -> the default, delete', 'POST', A + POLICY, policy_ok('delete'), who=ADMIN_PW, body={'sourceConfig': {}})]
    pol += [req(f'{v} -> 400, not read as the default', 'POST', A + POLICY, policy_bad(v), who=ADMIN_PW, body={'sourceConfig': {'disappearancePolicy': v}})
            for v in ('mark-ended', 'keep_and_flag', 'bogus')]
    return [{'name': 'job schedule preview', 'item': jobs}, {'name': 'disappearance policy validation', 'item': pol}]


def main(repo, probe):
    items = []
    for p in json.load(open(probe)):
        j = p['json']
        if p['code'] not in (400, 422) or not isinstance(j, dict) or j.get('status') != p['code'] or 'detail' not in j:
            continue
        items.append(req(f"POST {p['url']} with an empty body -> {p['code']} ({p['name']})", 'POST', A + p['url'],
                         problem(p['code'], j), who=ADMIN_PW, body='{}'))
    col = {
        'info': {
            'name': 'integriq-api-create-validation',
            'description': ('Every integriq POST collection route that validates its input answers an admin call with an '
                            'empty JSON body with its own 400/422 problem-details JSON naming what is missing (status, '
                            'title, exact detail), never a 200 or the HTML 500 page. Generated by gen_iq_create.py '
                            '(cov tools on the state branch) from a probe of a clean NC34 + openregister main.'),
            'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        'item': [{'name': '01 empty body as admin', 'item': items}, {'name': '02 field rules and success shape', 'item': depth()}],
    }
    out = os.path.join(repo, 'tests/postman/integriq-api-create-validation.postman_collection.json')
    with open(out, 'w') as f:
        json.dump(col, f, indent=2, ensure_ascii=False)
        f.write('\n')
    print(out, len(items), 'empty-body requests + depth')


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])
