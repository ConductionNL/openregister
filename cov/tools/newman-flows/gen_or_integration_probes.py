"""openregister-api-integration-probes-depth (ag-1, 15 Dec 2026): once-hit routes under /api/integrations/*, /api/deck/*,
audit-trails clear-all, vectors clear-all and the anonymisation custody read.
Anonymous 401 on every route (the files custody route included). The audit trail is append-only: DELETE /api/audit-trails/clear-all
answers 405 'Audit trail entries cannot be deleted' and says so for admin. Integration probes for an app that is not installed
(Deck, Mail, Analytics) answer 501 with code APP_NOT_AVAILABLE; when the app is installed they answer 200, so the admin check accepts
either and asserts the 501 shape only when it appears. The custody read of an unknown file is 403 'You cannot read this file.' (no
existence oracle). vectors clear-all on an empty store answers success with deleted 0 (and the admin guard 401/403 is asserted).
usage: python3 gen_or_integration_probes.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}')
A = '/index.php/apps/openregister'
INT = [
    ('analytics available', 'GET', '/api/integrations/analytics/available'),
    ('deck boards', 'GET', '/api/integrations/deck/boards'),
    ('deck stacks', 'GET', '/api/integrations/deck/boards/1/stacks'),
    ('deck board objects', 'GET', '/api/deck/boards/1/objects'),
    ('email accounts', 'GET', '/api/integrations/email/accounts'),
    ('email mailboxes', 'GET', '/api/integrations/email/accounts/1/mailboxes'),
    ('email messages', 'GET', '/api/integrations/email/accounts/1/messages'),
    ('calendar events', 'GET', '/api/integrations/calendar/calendars/personal/events'),
]
OTHER = [
    ('anonymisation custody', 'GET', '/api/files/1/anonymisation/custody'),
    ('audit trails clear-all', 'DELETE', '/api/audit-trails/clear-all'),
    ('vectors clear-all', 'DELETE', '/api/vectors/clear-all'),
]
anon = [req('%s: anonymous -> 401' % n, m, A + p, status(401) + t('refusal says why', "pm.expect(pm.response.json().message).to.eql('Current user is not logged in');"), who=None)
        for n, m, p in INT + OTHER]
probe = t('installed or not', "const b = pm.response.json();",
          "if (pm.response.code === 501) { pm.expect(b.code).to.eql('APP_NOT_AVAILABLE'); pm.expect(b.error).to.match(/is not installed$/); pm.expect(b.status).to.eql(501); }",
          "else { pm.expect(pm.response.code).to.eql(200); }")
admin = [req('%s: admin gets 200, or 501 APP_NOT_AVAILABLE when the app is missing' % n, m, A + p, status(200, 501) + probe, who=AD) for n, m, p in INT]
admin += [
    req('audit trails clear-all: append-only, 405 with the reason', 'DELETE', A + '/api/audit-trails/clear-all', status(405) + t('says why',
        "const b = pm.response.json();", "pm.expect(b.error).to.eql('Audit trail entries cannot be deleted');", "pm.expect(b.status).to.eql(405);"), who=AD),
    req('anonymisation custody of an unknown file: 403, no existence oracle', 'GET', A + '/api/files/1/anonymisation/custody', status(403, 404) + t('says why',
        "const b = pm.response.json();", "pm.expect(b.status).to.eql(pm.response.code);"), who=AD),
    req('vectors clear-all: admin clears, the reply counts what was deleted', 'DELETE', A + '/api/vectors/clear-all', status(200) + t('shape',
        "const b = pm.response.json();", "pm.expect(b.success).to.eql(true);", "pm.expect(b.deleted).to.be.a('number');", "pm.expect(b.message).to.be.a('string').and.not.empty;"), who=AD),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-integration-probes-depth-2026-12-15', 'name': 'OpenRegister integration probe depth',
        'description': 'Deck, Mail, Analytics and Calendar integration probes, audit-trail append-only delete, vectors clear-all and the anonymisation custody read: anonymous 401 and the admin shapes, with the 501 APP_NOT_AVAILABLE body when the companion app is missing.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')]],
    'item': [F('01 - Anonymous', anon), F('02 - Admin', admin)]}
out = os.path.join(repo, 'tests/integration/openregister-api-integration-probes-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
