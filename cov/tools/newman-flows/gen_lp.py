"""launchpad-api-flows: seeded success paths (cov-newman-1 runs 8-9, 7 Dec 2026). Usage: python3 gen_lp.py <launchpad repo>"""
import json, sys, uuid
sys.path.insert(0, sys.argv[2] if len(sys.argv) > 2 else '.')
from flowlib import t, status
import flowlib

repo = sys.argv[1]
read = json.load(open(f'{repo}/tests/integration/launchpad-api-reach-read.postman_collection.json'))
setup, teardown = read['item'][0], read['item'][-1]
assert setup['name'] == '00 setup' and teardown['name'] == '99 teardown'
ADMIN = ("{{adminUser}}", "{{admin_token}}")
USER = ("{{reach_user}}", "{{user_token}}")
A = '/index.php/apps/launchpad'
OR = '/index.php/apps/openregister/api/objects/launchpad'
DASH = A + '/embed/dashboard/{{flow_dash_uuid}}'


def req(name, method, path, tests, who=ADMIN, body=None, pre=None, headers=None):
    r = flowlib.req(name, method, path, tests, who=who, body=body, pre=pre)
    r['request']['url']['raw'] = r['request']['url']['raw'].replace('{{base_url}}', '{{baseUrl}}')
    r['request']['url']['host'] = ['{{baseUrl}}']
    for k, v in (headers or {}).items():
        r['request']['header'].append({'key': k, 'value': v})
    return r


def keep(var, expr):
    return f"pm.collectionVariables.set('{var}', {expr});"


def bearer(var):
    return {'Authorization': 'Bearer {{%s}}' % var}


ADMIN_ONLY = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")
ANON = status(401) + t('no data', "pm.expect(pm.response.json()).to.not.have.property('results');")
TOKEN = {'name': 'Newman embed', 'subject': {'type': 'dashboard', 'id': '{{flow_dash_uuid}}'},
         'scope': {'mode': 'read'}, 'hostOrigins': ['https://intranet.example.org'], 'tenantThemeId': '{{flow_theme_id}}'}


def tok_body(**over):
    b = dict(TOKEN); b.update(over)
    return json.dumps(b)


def err(code, field=None):
    lines = [f"pm.expect(pm.response.json().error).to.eql('{code}');"]
    if field:
        lines.append(f"pm.expect(pm.response.json().fieldErrors).to.have.property('{field}');")
    return status(400) + t(f'refused as {code}', *lines)


def css_is(colour):
    return t(f'the embed carries the theme colour {colour}', f"pm.expect(pm.response.json().themeCss).to.include('--color-primary: {colour};');")


def renders(var='flow_jwt'):
    return status(200) + t('the dashboard data under the token scope',
        "const b = pm.response.json();", "pm.expect(b.subjectType).to.eql('dashboard');",
        "pm.expect(b.dashboard.uuid).to.eql(pm.collectionVariables.get('flow_dash_uuid'));",
        "pm.expect(b.scope.mode).to.eql('read');")


def refused401(code):
    return status(401) + t(f'refused as {code}', f"pm.expect(pm.response.json().error).to.eql('{code}');")


# ---- 10 embed token + tenant theme
e = []
e.append(req('create a dashboard to embed', 'POST', A + '/api/dashboard',
    status(201) + t('a dashboard with a uuid', "const d = pm.response.json().dashboard;", "pm.expect(d.uuid).to.be.a('string').and.not.empty;",
        keep('flow_dash_uuid', 'd.uuid'), keep('flow_dash_id', 'd.id')), body={'name': 'Newman embed flow'}))
e.append(req('theme with a CSS value that breaks out -> 400', 'POST', A + '/api/tenant-themes', err('invalid_cssVariables', 'cssVariables.--color-primary'),
    body={'name': 'Newman theme', 'cssVariables': {'--color-primary': 'red;}body{x:y'}}))
e.append(req('theme with custom CSS outside :root -> 400', 'POST', A + '/api/tenant-themes', err('invalid_customCss', 'customCss'),
    body={'name': 'Newman theme', 'cssVariables': {}, 'customCss': 'body{color:red}'}))
e.append(req('theme with an http logo -> 400', 'POST', A + '/api/tenant-themes', err('invalid_logoUrl', 'logoUrl'),
    body={'name': 'Newman theme', 'cssVariables': {}, 'logoUrl': 'http://intranet.example.org/logo.png'}))
e.append(req('theme as non-admin -> 403', 'POST', A + '/api/tenant-themes', ADMIN_ONLY, who=USER, body={'name': 'Newman theme', 'cssVariables': {}}))
e.append(req('theme anonymous -> 401', 'POST', A + '/api/tenant-themes', status(401), who=None, body={'name': 'Newman theme', 'cssVariables': {}}))
e.append(req('create a tenant theme -> 201', 'POST', A + '/api/tenant-themes',
    status(201) + t('stored as sent, by the admin', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Newman theme');",
        "pm.expect(b.cssVariables).to.eql({'--color-primary': '#0a5c8a'});", "pm.expect(b.createdBy).to.eql(pm.collectionVariables.get('adminUser'));",
        keep('flow_theme_id', 'b.id')),
    body={'name': 'Newman theme', 'cssVariables': {'--color-primary': '#0a5c8a'}}))
e.append(req('token without a name -> 400', 'POST', A + '/api/embed-tokens', err('invalid_name', 'name'), body=tok_body(name='')))
e.append(req('token for a page that is neither widget nor dashboard -> 400', 'POST', A + '/api/embed-tokens', err('invalid_subject', 'subject'),
    body=tok_body(subject={'type': 'file', 'id': 'x'})))
e.append(req('token with an origin without scheme -> 400', 'POST', A + '/api/embed-tokens', err('invalid_hostOrigins', 'hostOrigins[0]'),
    body=tok_body(hostOrigins=['intranet.example.org'])))
e.append(req('token as non-admin -> 403', 'POST', A + '/api/embed-tokens', ADMIN_ONLY, who=USER, body=tok_body()))
e.append(req('issue a themed embed token -> 201 with the JWT once', 'POST', A + '/api/embed-tokens',
    status(201) + t('a signed JWT and the keep-safe warning', "const b = pm.response.json();",
        "pm.expect(b.jwt.split('.')).to.have.lengthOf(3);", "pm.expect(b.warning).to.include('shown only once');",
        "pm.expect(b.name).to.eql('Newman embed');", keep('flow_token_id', 'b.id'), keep('flow_jwt', 'b.jwt')),
    body=tok_body()))
e.append(req('the token reads back without its JWT', 'GET', A + '/api/embed-tokens/{{flow_token_id}}',
    status(200) + t('metadata as issued, no secret', "const b = pm.response.json();", "pm.expect(b).to.not.have.property('jwt');",
        "pm.expect(b.subject).to.eql({type: 'dashboard', id: pm.collectionVariables.get('flow_dash_uuid')});",
        "pm.expect(b.hostOrigins).to.eql(['https://intranet.example.org']);",
        "pm.expect(b.tenantThemeId).to.eql(pm.collectionVariables.get('flow_theme_id'));",
        "pm.expect(b.revokedAt).to.eql(null);", "pm.expect(b.actions.map(a => a.id)).to.include('revoke');")))
e.append(req('the token read as non-admin -> 403', 'GET', A + '/api/embed-tokens/{{flow_token_id}}', ADMIN_ONLY, who=USER))
e.append(req('the token list holds it, without JWTs', 'GET', A + '/api/embed-tokens',
    status(200) + t('listed, no secret', "const r = pm.response.json().results;",
        "const mine = r.find(x => x.id === pm.collectionVariables.get('flow_token_id'));", "pm.expect(mine, 'listed').to.be.an('object');",
        "r.forEach(x => pm.expect(x).to.not.have.property('jwt'));")))
e.append(req('rename the token; the signed subject cannot change', 'PUT', A + '/api/embed-tokens/{{flow_token_id}}',
    status(200) + t('name changed, subject kept', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Newman embed renamed');",
        "pm.expect(b.description).to.eql('for the intranet');", "pm.expect(b.subject.id).to.eql(pm.collectionVariables.get('flow_dash_uuid'));",
        "pm.expect(b.updatedAt).to.be.a('string').and.not.empty;"),
    body='{"name": "Newman embed renamed", "description": "for the intranet", "subject": {"type": "widget", "id": "other"}}'))
e.append(req('the embed data renders with the Bearer token', 'GET', DASH + '/data', renders() + css_is('#0a5c8a'), who=None, headers=bearer('flow_jwt')))
e.append(req('the embed page renders with ?token= and may be framed by the host origin', 'GET', DASH + '?token={{flow_jwt}}',
    status(200) + t('an HTML page', "pm.expect(pm.response.headers.get('Content-Type')).to.include('text/html');") +
    t('frame-ancestors names the host origin', "pm.expect(pm.response.headers.get('Content-Security-Policy')).to.include('frame-ancestors').and.include('https://intranet.example.org');"),
    who=None))
e.append(req('the embed data without a token -> 401 missing_token', 'GET', DASH + '/data', refused401('missing_token'), who=None))
e.append(req('the token on another dashboard -> 403 scope_mismatch', 'GET', A + '/embed/dashboard/{{missing_id}}/data',
    status(403) + t('refused as scope_mismatch', "pm.expect(pm.response.json().error).to.eql('scope_mismatch');"), who=None, headers=bearer('flow_jwt')))
e.append(req('the token framed on another site -> 403 origin_mismatch', 'GET', DASH + '/data',
    status(403) + t('refused as origin_mismatch', "pm.expect(pm.response.json().error).to.eql('origin_mismatch');"), who=None,
    headers=dict(bearer('flow_jwt'), **{'Referer': 'https://elsewhere.example.com/page', 'Sec-Fetch-Site': 'cross-site'})))
e.append(req('the token framed on its host origin renders', 'GET', DASH + '/data', renders(), who=None,
    headers=dict(bearer('flow_jwt'), **{'Referer': 'https://intranet.example.org/start', 'Sec-Fetch-Site': 'cross-site'})))
e.append(req('change the theme colour', 'PUT', A + '/api/tenant-themes/{{flow_theme_id}}',
    status(200) + t('stored', "pm.expect(pm.response.json().cssVariables).to.eql({'--color-primary': '#112233'});"),
    body={'name': 'Newman theme', 'cssVariables': {'--color-primary': '#112233'}}))
e.append(req('the embed follows the new theme colour', 'GET', DASH + '/data', renders() + css_is('#112233'), who=None, headers=bearer('flow_jwt')))
e.append(req('the theme list counts the token using it', 'GET', A + '/api/tenant-themes',
    status(200) + t('tokenCount 1', "const th = pm.response.json().results.find(x => x.id === pm.collectionVariables.get('flow_theme_id'));",
        "pm.expect(th, 'listed').to.be.an('object');", "pm.expect(th.tokenCount).to.eql(1);")))
e.append(req('delete the theme a token uses -> 409 theme_in_use', 'DELETE', A + '/api/tenant-themes/{{flow_theme_id}}',
    status(409) + t('names the token count', "pm.expect(pm.response.json().error).to.eql('theme_in_use');", "pm.expect(pm.response.json().tokenCount).to.eql(1);")))
e.append(req('delete the theme as non-admin -> 403', 'DELETE', A + '/api/tenant-themes/{{flow_theme_id}}?force=true', ADMIN_ONLY, who=USER))
e.append(req('the usage report knows the renders', 'GET', A + '/api/embed-tokens/{{flow_token_id}}/usage',
    status(200) + t('a 7-day report for this token', "const b = pm.response.json();",
        "pm.expect(b.tokenId).to.eql(pm.collectionVariables.get('flow_token_id'));", "pm.expect(b.byDate).to.have.lengthOf(b.days);",
        "pm.expect(b.summary.lastActivity).to.be.a('string').and.not.empty;")))
e.append(req('revoke without a reason -> 400', 'POST', A + '/api/embed-tokens/{{flow_token_id}}/revoke', err('invalid_reason', 'reason'), body={}))
e.append(req('revoke as non-admin -> 403', 'POST', A + '/api/embed-tokens/{{flow_token_id}}/revoke', ADMIN_ONLY, who=USER, body={'reason': 'compromised'}))
e.append(req('the token still renders after the refused revokes', 'GET', DASH + '/data', renders(), who=None, headers=bearer('flow_jwt')))
e.append(req('revoke the token as compromised', 'POST', A + '/api/embed-tokens/{{flow_token_id}}/revoke',
    status(200) + t('revoked by the admin with reason and notes', "const b = pm.response.json();",
        "pm.expect(b.revocationReason).to.eql('compromised');", "pm.expect(b.revocationNotes).to.eql('newman');",
        "pm.expect(b.revokedBy).to.eql(pm.collectionVariables.get('adminUser'));", "pm.expect(b.revokedAt).to.be.a('string').and.not.empty;",
        "pm.expect(b.actions.map(a => a.id)).to.include('unrevoke');"),
    body={'reason': 'compromised', 'notes': 'newman'}))
e.append(req('the revoked token no longer renders -> 401 token_revoked', 'GET', DASH + '/data', refused401('token_revoked'), who=None, headers=bearer('flow_jwt')))
e.append(req('unrevoke the token', 'POST', A + '/api/embed-tokens/{{flow_token_id}}/unrevoke',
    status(200) + t('no longer revoked', "const b = pm.response.json();", "pm.expect(b.revokedAt).to.eql(null);", "pm.expect(b.revocationReason).to.eql(null);")))
e.append(req('the unrevoked token renders again', 'GET', DASH + '/data', renders(), who=None, headers=bearer('flow_jwt')))
e.append(req('re-issue the token -> 201, a new token and JWT', 'POST', A + '/api/embed-tokens/{{flow_token_id}}/re-issue',
    status(201) + t('another id and JWT, same name', "const b = pm.response.json();",
        "pm.expect(b.id).to.not.eql(pm.collectionVariables.get('flow_token_id'));", "pm.expect(b.jwt).to.not.eql(pm.collectionVariables.get('flow_jwt'));",
        "pm.expect(b.name).to.eql('Newman embed renamed');", keep('flow_token2_id', 'b.id'), keep('flow_jwt2', 'b.jwt'))))
e.append(req('the old token is revoked as re-issued', 'GET', A + '/api/embed-tokens/{{flow_token_id}}',
    status(200) + t('reason re-issued', "pm.expect(pm.response.json().revocationReason).to.eql('re-issued');")))
e.append(req('the old JWT -> 401 token_revoked', 'GET', DASH + '/data', refused401('token_revoked'), who=None, headers=bearer('flow_jwt')))
e.append(req('the new JWT renders with the same theme', 'GET', DASH + '/data', renders() + css_is('#112233'), who=None, headers=bearer('flow_jwt2')))
e.append(req('purge the new token from the render cache', 'POST', A + '/api/embed-tokens/{{flow_token2_id}}/purge-cache',
    status(200) + t('says when', "pm.expect(pm.response.json().purgedAt).to.be.a('string').and.not.empty;")))
e.append(req('force-delete the theme the tokens use', 'DELETE', A + '/api/tenant-themes/{{flow_theme_id}}?force=true', status(200, 204)))
e.append(req('the theme list no longer holds it', 'GET', A + '/api/tenant-themes',
    status(200) + t('gone', "pm.expect(pm.response.json().results.map(x => x.id)).to.not.include(pm.collectionVariables.get('flow_theme_id'));")))
e.append(req('the embed falls back to the default theme', 'GET', DASH + '/data',
    renders('flow_jwt2') + t('no theme CSS', "pm.expect(pm.response.json().themeCss).to.eql('');"), who=None, headers=bearer('flow_jwt2')))
e.append(req('update the deleted theme -> 404', 'PUT', A + '/api/tenant-themes/{{flow_theme_id}}',
    status(404) + t('not_found', "pm.expect(pm.response.json().error).to.eql('not_found');"), body={'name': 'x', 'cssVariables': {}}))
e.append(req('cleanup: delete the old token (no app route; OpenRegister object)', 'DELETE', OR + '/embed_token/{{flow_token_id}}', status(200, 204)))
e.append(req('cleanup: delete the new token', 'DELETE', OR + '/embed_token/{{flow_token2_id}}', status(200, 204)))
e.append(req('the deleted token -> 404', 'GET', A + '/api/embed-tokens/{{flow_token2_id}}',
    status(404) + t('not_found', "pm.expect(pm.response.json().error).to.eql('not_found');")))
e.append(req('cleanup: delete the dashboard', 'DELETE', A + '/api/dashboard/{{flow_dash_id}}', status(200, 204)))

# ---- 11 kiosk playlist
K = A + '/api/kiosk/playlists'
k = []
k.append(req('create a dashboard for the lobby screen', 'POST', A + '/api/dashboard',
    status(201) + t('a dashboard', "const d = pm.response.json().dashboard;", keep('kiosk_dash_uuid', 'd.uuid'), keep('kiosk_dash_id', 'd.id')),
    body={'name': 'Newman lobby dashboard'}))
entries = [{'dashboardUuid': '{{kiosk_dash_uuid}}', 'dwellSeconds': 30}]
k.append(req('playlist anonymous -> 401', 'POST', K, status(401), who=None, body={'name': 'x', 'entries': entries}))
k.append(req("playlist of the admin's dashboard by another user -> 403", 'POST', K,
    status(403) + t('Not authorized', "pm.expect(pm.response.json().error).to.eql('Not authorized');"), who=USER, body={'name': 'x', 'entries': entries}))
k.append(req('playlist with an unknown transition -> 400', 'POST', K,
    status(400) + t('names the transitions', "pm.expect(pm.response.json().error).to.include('instant, fade, scroll, build');"),
    body={'name': 'x', 'entries': entries, 'transition': 'explode'}))
k.append(req('create the lobby playlist -> 201', 'POST', K,
    status(201) + t('stored with a public token', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Newman lobby');",
        "pm.expect(b.entries).to.eql([{dashboardUuid: pm.collectionVariables.get('kiosk_dash_uuid'), dwellSeconds: 30, title: 'Newman lobby dashboard'}]);",
        "pm.expect(b.refreshSeconds).to.eql(120);", "pm.expect(b.transition).to.eql('scroll');", "pm.expect(b.revokedAt).to.eql(null);",
        "pm.expect(b.token).to.match(/^[A-Za-z0-9]{32,}$/);", "pm.expect(b.url).to.include('/kiosk/' + b.token);",
        keep('kiosk_id', 'b.id'), keep('kiosk_token', 'b.token')),
    body={'name': 'Newman lobby', 'entries': entries, 'refreshSeconds': 120, 'transition': 'scroll'}))
k.append(req('the admin list holds it', 'GET', K, status(200) + t('listed', "pm.expect(pm.response.json().map(p => p.id)).to.include(pm.collectionVariables.get('kiosk_id'));")))
k.append(req("another user's list does not", 'GET', K, status(200) + t('not listed', "pm.expect(pm.response.json().map(p => p.id)).to.not.include(pm.collectionVariables.get('kiosk_id'));"), who=USER))
k.append(req('the screen opens the playlist without signing in', 'GET', A + '/kiosk/{{kiosk_token}}',
    status(200) + t('playlist and its dashboard', "const b = pm.response.json();", "pm.expect(b.playlist.id).to.eql(pm.collectionVariables.get('kiosk_id'));",
        "pm.expect(b.playlist.transition).to.eql('scroll');", "pm.expect(b.entries[0].dashboard.uuid).to.eql(pm.collectionVariables.get('kiosk_dash_uuid'));",
        "pm.expect(b.playlist).to.not.have.property('createdBy');"), who=None))
k.append(req('the screen opens one entry', 'GET', A + '/kiosk/{{kiosk_token}}/dashboards/{{kiosk_dash_uuid}}',
    status(200) + t('dwell and dashboard', "const b = pm.response.json();", "pm.expect(b.dwellSeconds).to.eql(30);",
        "pm.expect(b.dashboard.uuid).to.eql(pm.collectionVariables.get('kiosk_dash_uuid'));"), who=None))
k.append(req('a dashboard not in the playlist -> 404', 'GET', A + '/kiosk/{{kiosk_token}}/dashboards/{{missing_id}}',
    status(404) + t('Not found', "pm.expect(pm.response.json().error).to.eql('Not found');"), who=None))
k.append(req('another user edits the playlist -> 403', 'PUT', K + '/{{kiosk_id}}', status(403), who=USER, body={'name': 'hijack', 'entries': []}))
k.append(req('another user deletes the playlist -> 403', 'DELETE', K + '/{{kiosk_id}}', status(403), who=USER))
k.append(req('edit the playlist: name, refresh, transition', 'PUT', K + '/{{kiosk_id}}',
    status(200) + t('stored', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Newman lobby 2');", "pm.expect(b.refreshSeconds).to.eql(60);",
        "pm.expect(b.transition).to.eql('instant');", "pm.expect(b.entries.map(x => x.dwellSeconds)).to.eql([45]);",
        "pm.expect(b.token).to.eql(pm.collectionVariables.get('kiosk_token'));"),
    body={'name': 'Newman lobby 2', 'entries': [{'dashboardUuid': '{{kiosk_dash_uuid}}', 'dwellSeconds': 45}], 'refreshSeconds': 60, 'transition': 'instant'}))
k.append(req('the screen shows the edit', 'GET', A + '/kiosk/{{kiosk_token}}',
    status(200) + t('new name and transition', "const b = pm.response.json();", "pm.expect(b.playlist.name).to.eql('Newman lobby 2');",
        "pm.expect(b.playlist.transition).to.eql('instant');", "pm.expect(b.entries[0].dwellSeconds).to.eql(45);"), who=None))
k.append(req('revoke the playlist -> 204', 'DELETE', K + '/{{kiosk_id}}', status(204)))
k.append(req('the screen link is dead -> 404', 'GET', A + '/kiosk/{{kiosk_token}}', status(404), who=None))
k.append(req('the admin list no longer holds it', 'GET', K, status(200) + t('not listed', "pm.expect(pm.response.json().map(p => p.id)).to.not.include(pm.collectionVariables.get('kiosk_id'));")))
k.append(req('revoke it again -> 404', 'DELETE', K + '/{{kiosk_id}}', status(404)))
k.append(req('cleanup: delete the dashboard', 'DELETE', A + '/api/dashboard/{{kiosk_dash_id}}', status(200, 204)))

# ---- 12 per-user settings
P = A + '/api/preferences/newman-flow-pref'
s = []
def val(v):
    return t(f'value {json.dumps(v)}', f"pm.expect(pm.response.json().value).to.eql({json.dumps(v)});")
s.append(req('preference unset for the user', 'PUT', P, status(200) + val(None), who=USER, body={'value': ''}))
s.append(req('the user stores a preference', 'PUT', P, status(200) + val('compact'), who=USER, body={'value': 'compact'}))
s.append(req('the user reads it back', 'GET', P, status(200) + val('compact'), who=USER))
s.append(req("the admin does not see the user's preference", 'GET', P, status(200) + val(None)))
s.append(req('a key with nothing usable -> 400', 'PUT', A + '/api/preferences/!!!', status(400) + t('Invalid key', "pm.expect(pm.response.json().message).to.eql('Invalid key');"), who=USER, body={'value': 'x'}))
s.append(req('a value over 8192 bytes -> 400', 'PUT', P, status(400) + t('names the limit', "pm.expect(pm.response.json().message).to.include('8192');"), who=USER,
    body={'value': 'x' * 8193}))
s.append(req('the refused value left the preference as it was', 'GET', P, status(200) + val('compact'), who=USER))
s.append(req('preference anonymous -> 401', 'PUT', P, status(401), who=None, body={'value': 'x'}))
s.append(req('the user clears the preference', 'PUT', P, status(200) + val(None), who=USER, body={'value': ''}))
s.append(req('the admin analytics choice before', 'GET', A + '/api/analytics/me',
    status(200) + t('a boolean', "pm.expect(pm.response.json().optedOut).to.be.a('boolean');", keep('admin_optout', 'pm.response.json().optedOut'))))
s.append(req('the user opts out of analytics', 'PUT', A + '/api/analytics/me', status(200) + t('opted out', "pm.expect(pm.response.json().optedOut).to.eql(true);"), who=USER, body={'optedOut': True}))
s.append(req('the user reads the opt-out back', 'GET', A + '/api/analytics/me', status(200) + t('opted out', "pm.expect(pm.response.json().optedOut).to.eql(true);"), who=USER))
s.append(req("the admin's choice is untouched", 'GET', A + '/api/analytics/me', status(200) + t('unchanged', "pm.expect(pm.response.json().optedOut).to.eql(pm.collectionVariables.get('admin_optout'));")))
s.append(req('opt-out anonymous -> 401', 'PUT', A + '/api/analytics/me', status(401), who=None, body={'optedOut': True}))
s.append(req('the user opts back in', 'PUT', A + '/api/analytics/me', status(200) + t('opted in', "pm.expect(pm.response.json().optedOut).to.eql(false);"), who=USER, body={'optedOut': False}))
s.append(req('the admin summary mail before', 'GET', A + '/api/summary-mail/me',
    status(200) + t('a frequency', "pm.expect(pm.response.json().frequency).to.be.a('string');", keep('admin_freq', 'pm.response.json().frequency'))))
s.append(req('the user asks for a weekly summary mail', 'PUT', A + '/api/summary-mail/me', status(200) + t('weekly', "pm.expect(pm.response.json().frequency).to.eql('weekly');"), who=USER, body={'frequency': 'weekly'}))
s.append(req('an unknown frequency -> 400', 'PUT', A + '/api/summary-mail/me', status(400) + t('Unknown frequency', "pm.expect(pm.response.json().message).to.eql('Unknown frequency');"), who=USER, body={'frequency': 'hourly'}))
s.append(req('the refused frequency left it weekly', 'GET', A + '/api/summary-mail/me', status(200) + t('weekly, no mail address', "pm.expect(pm.response.json().frequency).to.eql('weekly');", "pm.expect(pm.response.json().hasEmail).to.eql(false);"), who=USER))
s.append(req("the admin's summary mail is untouched", 'GET', A + '/api/summary-mail/me', status(200) + t('unchanged', "pm.expect(pm.response.json().frequency).to.eql(pm.collectionVariables.get('admin_freq'));")))
s.append(req('summary mail anonymous -> 401', 'PUT', A + '/api/summary-mail/me', status(401), who=None, body={'frequency': 'weekly'}))
s.append(req('the user turns the summary mail off', 'PUT', A + '/api/summary-mail/me', status(200) + t('off', "pm.expect(pm.response.json().frequency).to.eql('off');"), who=USER, body={'frequency': 'off'}))

# ---- 13 scheduled export
X = A + '/api/exports'
DAV = '/remote.php/dav/files/{{adminUser}}/Apps/LaunchPad/Exports/{{export_id}}'
EXP = {'name': 'Newman weekly', 'subjectType': 'dashboard', 'subjectId': '{{export_dash_uuid}}', 'renderTargets': [{'format': 'csv'}],
       'recipients': [{'channel': 'nextcloudFiles', 'channelConfig': {'targetPath': 'Apps/LaunchPad/Exports'}}],
       'recurrence': {'type': 'weekly', 'daysOfWeek': ['MO'], 'timeOfDay': '08:00'}, 'runTimezone': 'Europe/Amsterdam'}
NOTFOUND = status(404) + t('not found for this caller', "pm.expect(pm.response.json().error).to.eql('Scheduled export not found');")
x = []
x.append(req('create the dashboard to export', 'POST', A + '/api/dashboard',
    status(201) + t('a dashboard', "const d = pm.response.json().dashboard;", keep('export_dash_uuid', 'd.uuid'), keep('export_dash_id', 'd.id')),
    body={'name': 'Newman export dashboard'}))
x.append(req('an export with nothing in it -> 400 naming every missing part', 'POST', X,
    status(400) + t('lists the reasons', "const m = pm.response.json().message;", "pm.expect(pm.response.json().error).to.eql('invalid_argument');",
        "['The name is required', 'The subject type must be dashboard or widget', 'At least one render target', 'At least one recipient', 'The recurrence is required'].forEach(s => pm.expect(m).to.include(s));"),
    body={}))
x.append(req('an export with an unknown recurrence type -> 400', 'POST', X,
    status(400) + t('names the types', "pm.expect(pm.response.json().message).to.include('weekly, monthly, daily or cron');"),
    body=json.dumps(dict(EXP, recurrence={'type': 'yearly', 'timeOfDay': '08:00'}))))
x.append(req('an export anonymous -> 401', 'POST', X, status(401), who=None, body=json.dumps(EXP)))
x.append(req('create a weekly CSV export to Files -> 201', 'POST', X,
    status(201) + t('stored, next run on Monday 08:00 Amsterdam', "const b = pm.response.json();", "pm.expect(b.name).to.eql('Newman weekly');",
        "pm.expect(b.owner).to.eql(pm.collectionVariables.get('adminUser'));", "pm.expect(b.enabled).to.eql(true);",
        "pm.expect(b.nextRunAt).to.match(/T08:00:00\\+0[12]:00$/);", "pm.expect(new Date(b.nextRunAt.slice(0, 10) + 'T12:00:00Z').getUTCDay()).to.eql(1);",
        "pm.expect(new Date(b.nextRunAt) > new Date()).to.eql(true);", keep('export_id', 'b.id')),
    body=json.dumps(EXP)))
x.append(req('the owner reads it back', 'GET', X + '/{{export_id}}',
    status(200) + t('as stored', "const b = pm.response.json();", "pm.expect(b.id).to.eql(pm.collectionVariables.get('export_id'));",
        "pm.expect(b.recurrence).to.eql({type: 'weekly', daysOfWeek: ['MO'], timeOfDay: '08:00'});", "pm.expect(b.lastRunAt).to.eql(null);")))
x.append(req('the owner lists it', 'GET', X, status(200) + t('listed', "pm.expect(pm.response.json().results.map(e => e.id)).to.include(pm.collectionVariables.get('export_id'));")))
x.append(req('another user cannot read it -> 404', 'GET', X + '/{{export_id}}', NOTFOUND, who=USER))
x.append(req("another user's list does not hold it", 'GET', X, status(200) + t('not listed', "pm.expect(pm.response.json().results.map(e => e.id)).to.not.include(pm.collectionVariables.get('export_id'));"), who=USER))
x.append(req('another user cannot change it -> 404', 'PATCH', X + '/{{export_id}}', NOTFOUND, who=USER, body={'name': 'hijack'}))
x.append(req('another user cannot run it -> 404', 'POST', X + '/{{export_id}}/run', NOTFOUND, who=USER))
x.append(req('another user cannot delete it -> 404', 'DELETE', X + '/{{export_id}}', NOTFOUND, who=USER))
x.append(req('a time zone that does not exist -> 400', 'PATCH', X + '/{{export_id}}',
    status(400) + t('names the time zone', "pm.expect(pm.response.json().message).to.eql('The time zone is not a valid IANA time zone.');"), body={'runTimezone': 'Mars/Olympus'}))
x.append(req('switch to daily 06:30: rescheduled', 'PATCH', X + '/{{export_id}}',
    status(200) + t('next run moved to 06:30 within a day', "const b = pm.response.json();",
        "pm.expect(b.recurrence).to.eql({type: 'daily', timeOfDay: '06:30'});", "pm.expect(b.runTimezone).to.eql('Europe/Amsterdam');",
        "pm.expect(b.nextRunAt).to.match(/T06:30:00\\+0[12]:00$/);", "const h = (new Date(b.nextRunAt) - new Date()) / 3600000;", "pm.expect(h).to.be.within(0, 24);"),
    body={'recurrence': {'type': 'daily', 'timeOfDay': '06:30'}}))
x.append(req('preview renders the CSV without storing it', 'POST', X + '/{{export_id}}/preview',
    status(200) + t('one CSV artefact, not stored', "const a = pm.response.json().artefacts;", "pm.expect(a).to.have.lengthOf(1);",
        "pm.expect(a[0].format).to.eql('csv');", "pm.expect(a[0].mimeType).to.eql('text/csv');", "pm.expect(a[0].storagePath).to.eql(null);",
        "pm.expect(a[0].sizeBytes).to.eql(atob(a[0].content).length);", keep('export_sha', 'a[0].sha256'), keep('export_file', 'a[0].filename'))))
x.append(req('run it now -> 201, delivered to Files', 'POST', X + '/{{export_id}}/run',
    status(201) + t('a successful manual run with the previewed file', "const b = pm.response.json();", "pm.expect(b.status).to.eql('success');",
        "pm.expect(b.triggeredBy).to.eql('manual');", "pm.expect(b.triggeredByUser).to.eql(pm.collectionVariables.get('adminUser'));",
        "pm.expect(b.renderArtefacts[0].sha256).to.eql(pm.collectionVariables.get('export_sha'));",
        "pm.expect(b.deliveries.map(d => [d.channel, d.status])).to.eql([['nextcloudFiles', 'success']]);", keep('export_run_id', 'b.id'))))
x.append(req('the delivered file is in the owner\'s Files', 'GET', DAV + '/{{export_file}}',
    status(200) + t('the CSV', "pm.expect(pm.response.headers.get('Content-Type')).to.include('text/csv');")))
x.append(req('the run history holds the run', 'GET', X + '/{{export_id}}/runs',
    status(200) + t('listed as success', "const r = pm.response.json().results.find(x => x.id === pm.collectionVariables.get('export_run_id'));",
        "pm.expect(r, 'listed').to.be.an('object');", "pm.expect(r.status).to.eql('success');")))
x.append(req('one run reads back', 'GET', X + '/{{export_id}}/runs/{{export_run_id}}',
    status(200) + t('the run', "pm.expect(pm.response.json().exportId).to.eql(pm.collectionVariables.get('export_id'));")))
x.append(req('the export knows its last run', 'GET', X + '/{{export_id}}',
    status(200) + t('lastRunStatus success', "pm.expect(pm.response.json().lastRunStatus).to.eql('success');", "pm.expect(pm.response.json().lastRunAt).to.be.a('string');")))
x.append(req('another user cannot read the run -> 404', 'GET', X + '/{{export_id}}/runs/{{export_run_id}}', NOTFOUND, who=USER))
x.append(req('delete the export', 'DELETE', X + '/{{export_id}}', status(200) + t('deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")))
x.append(req('the deleted export -> 404', 'GET', X + '/{{export_id}}', NOTFOUND))
x.append(req('the deleted export is not listed', 'GET', X, status(200) + t('not listed', "pm.expect(pm.response.json().results.map(e => e.id)).to.not.include(pm.collectionVariables.get('export_id'));")))
x.append(req('cleanup: remove the delivered files', 'DELETE', DAV, status(204)))
x.append(req('cleanup: delete the dashboard', 'DELETE', A + '/api/dashboard/{{export_dash_id}}', status(200, 204)))

# ---- 14 widget catalogue and requests
AC = A + '/api/admin/catalogue'
def apps_has(var, present, who_label):
    exp = 'include' if present else 'not.include'
    return t(f"{'lists' if present else 'does not list'} the entry for {who_label}", f"pm.expect(pm.response.json().apps.map(a => a.uuid)).to.{exp}(pm.collectionVariables.get('{var}'));")
c = []
c.append(req('a catalogue entry with an ftp address -> 400', 'POST', AC,
    status(400) + t('asks for http(s)', "pm.expect(pm.response.json().error).to.eql('Give a web address that starts with http:// or https://.');"),
    body={'name': 'Newman wiki', 'linkType': 'url', 'linkValue': 'ftp://wiki.example.org'}))
c.append(req('a catalogue entry with an app id that is not one -> 400', 'POST', AC,
    status(400) + t('asks for an app id', "pm.expect(pm.response.json().error).to.eql('Give the id of a Nextcloud app.');"),
    body={'name': 'Newman wiki', 'linkType': 'app', 'linkValue': 'not an app!'}))
c.append(req('a catalogue entry as non-admin -> 403', 'POST', AC, ADMIN_ONLY, who=USER, body={'name': 'Newman wiki', 'linkType': 'url', 'linkValue': 'https://wiki.example.org'}))
c.append(req('add a web app to the catalogue -> 201', 'POST', AC,
    status(201) + t('stored', "const a = pm.response.json().app;", "pm.expect(a.name).to.eql('Newman wiki');",
        "pm.expect(a.linkType).to.eql('url');", "pm.expect(a.linkValue).to.eql('https://wiki.example.org');", "pm.expect(a.targetGroups).to.eql([]);",
        keep('cat_app', 'a.uuid')),
    body={'name': 'Newman wiki', 'description': 'Team wiki', 'linkType': 'url', 'linkValue': 'https://wiki.example.org'}))
c.append(req('every user sees it in the catalogue', 'GET', A + '/api/catalogue', status(200) + apps_has('cat_app', True, 'the user'), who=USER))
c.append(req('limit it to the admin group', 'PUT', AC + '/{{cat_app}}',
    status(200) + t('stored', "const a = pm.response.json().app;", "pm.expect(a.name).to.eql('Newman wiki 2');", "pm.expect(a.targetGroups).to.eql(['admin']);"),
    body={'name': 'Newman wiki 2', 'linkType': 'url', 'linkValue': 'https://wiki.example.org', 'targetGroups': ['admin']}))
c.append(req('a user outside the group no longer sees it', 'GET', A + '/api/catalogue', status(200) + apps_has('cat_app', False, 'the user'), who=USER))
c.append(req('an admin still does', 'GET', A + '/api/catalogue', status(200) + apps_has('cat_app', True, 'the admin')))
c.append(req('ask for an app without a name -> 400', 'POST', A + '/api/catalogue/requests',
    status(400) + t('asks for the name', "pm.expect(pm.response.json().error).to.eql('Give the name of the app, at most 255 characters.');"), who=USER, body={'appName': ' '}))
c.append(req('ask for an app anonymous -> 401', 'POST', A + '/api/catalogue/requests', status(401), who=None, body={'appName': 'Newman planner'}))
c.append(req('the user asks for a planner -> 201 open', 'POST', A + '/api/catalogue/requests',
    status(201) + t('open, by the user', "const r = pm.response.json().request;", "pm.expect(r.status).to.eql('open');",
        "pm.expect(r.requestedBy).to.eql(pm.collectionVariables.get('reach_user'));", "pm.expect(r.purpose).to.eql('plan sprints');",
        keep('cat_req', 'r.uuid')), who=USER, body={'appName': 'Newman planner', 'purpose': 'plan sprints'}))
c.append(req('the admin sees the open request', 'GET', AC,
    status(200) + t('listed open', "const r = pm.response.json().requests.find(x => x.uuid === pm.collectionVariables.get('cat_req'));",
        "pm.expect(r, 'listed').to.be.an('object');", "pm.expect(r.status).to.eql('open');")))
c.append(req('the catalogue admin view as non-admin -> 403', 'GET', AC, ADMIN_ONLY, who=USER))
c.append(req('approve as non-admin -> 403', 'POST', AC + '/requests/{{cat_req}}/approve', ADMIN_ONLY, who=USER, body={'name': 'x', 'linkType': 'app', 'linkValue': 'deck'}))
c.append(req('approve it as the Deck app -> a catalogue entry', 'POST', AC + '/requests/{{cat_req}}/approve',
    status(200) + t('approved and linked to a new entry', "const b = pm.response.json();", "pm.expect(b.request.status).to.eql('approved');",
        "pm.expect(b.request.decidedBy).to.eql(pm.collectionVariables.get('adminUser'));", "pm.expect(b.request.catalogueAppId).to.eql(b.app.id);",
        "pm.expect(b.app.name).to.eql('Newman planner');", "pm.expect(b.app.linkType).to.eql('app');", "pm.expect(b.app.linkValue).to.eql('deck');",
        keep('cat_app2', 'b.app.uuid')),
    body={'name': 'Newman planner', 'linkType': 'app', 'linkValue': 'deck'}))
c.append(req('the requester now sees the approved app', 'GET', A + '/api/catalogue', status(200) + apps_has('cat_app2', True, 'the user'), who=USER))
c.append(req('decide the same request again -> 409', 'POST', AC + '/requests/{{cat_req}}/decline',
    status(409) + t('already decided', "pm.expect(pm.response.json().code).to.eql('request_not_open');"), body={'note': 'too late'}))
c.append(req('the user asks for something else', 'POST', A + '/api/catalogue/requests',
    status(201) + t('open', "const r = pm.response.json().request;", "pm.expect(r.status).to.eql('open');", keep('cat_req2', 'r.uuid')),
    who=USER, body={'appName': 'Newman spreadsheet', 'purpose': 'budgets'}))
c.append(req('decline without a reason -> 400', 'POST', AC + '/requests/{{cat_req2}}/decline',
    status(400) + t('asks why', "pm.expect(pm.response.json().error).to.eql('Say why the request is declined.');"), body={}))
c.append(req('decline it with a reason', 'POST', AC + '/requests/{{cat_req2}}/decline',
    status(200) + t('declined with the note, no entry', "const r = pm.response.json().request;", "pm.expect(r.status).to.eql('declined');",
        "pm.expect(r.decisionNote).to.eql('Use the spreadsheet in Files');", "pm.expect(r.catalogueAppId).to.eql(null);"),
    body={'note': 'Use the spreadsheet in Files'}))
c.append(req('approve an unknown request -> 404', 'POST', AC + '/requests/{{missing_id}}/approve',
    status(404) + t('Not found', "pm.expect(pm.response.json().error).to.eql('Not found');"), body={'name': 'x', 'linkType': 'app', 'linkValue': 'deck'}))
c.append(req('remove the entry as non-admin -> 403', 'DELETE', AC + '/{{cat_app}}', ADMIN_ONLY, who=USER))
c.append(req('remove the web app entry', 'DELETE', AC + '/{{cat_app}}', status(200) + t('deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")))
c.append(req('remove the approved entry', 'DELETE', AC + '/{{cat_app2}}', status(200) + t('deleted', "pm.expect(pm.response.json().deleted).to.eql(true);")))
c.append(req('remove it again -> 404', 'DELETE', AC + '/{{cat_app}}', status(404)))
c.append(req('the catalogue no longer holds either', 'GET', A + '/api/catalogue', status(200) + apps_has('cat_app', False, 'the admin') + apps_has('cat_app2', False, 'the admin')))

# ---- 15 public link, screen link, favourite and personal layer (cov-newman-1 run 9)
SD = A + '/api/dashboards/{{share_dash_uuid}}'
SL = A + '/api/dashboards/{{share_dash_id}}/personal-layer'
EXPIRY = "pm.collectionVariables.set('share_expiry', new Date(Date.now() + 30 * 864e5).toISOString().replace(/\\.\\d{3}Z$/, 'Z'));"
NOT_AUTH = status(403) + t('refused as Not authorized', "pm.expect(pm.response.json().error).to.eql('Not authorized');")
GONE = status(404) + t('Not found', "pm.expect(pm.response.json().error).to.eql('Not found');")
p = []
p.append(req('create a dashboard to share', 'POST', A + '/api/dashboard',
    status(201) + t('a dashboard with a uuid', "const d = pm.response.json().dashboard;", "pm.expect(d.uuid).to.be.a('string').and.not.empty;",
        keep('share_dash_uuid', 'd.uuid'), keep('share_dash_id', 'd.id')), body={'name': 'Newman share flow'}))
p.append(req('add a link tile', 'POST', A + '/api/dashboard/{{share_dash_id}}/tile',
    status(201) + t('a placement on the dashboard', "const w = pm.response.json();", "pm.expect(w.dashboardId).to.eql(Number(pm.collectionVariables.get('share_dash_id')));",
        keep('share_tile', 'w.id')), body={'title': 'Newman wiki', 'url': 'https://wiki.example.org', 'icon': 'mdi-link'}))
p.append(req('add a text widget', 'POST', A + '/api/dashboard/{{share_dash_id}}/widgets',
    status(201) + t('a text placement', "const w = pm.response.json();", "pm.expect(w.widgetId).to.eql('launchpad_text');", keep('share_text', 'w.id')),
    body={'widgetId': 'launchpad_text', 'gridX': 0, 'gridY': 0, 'gridWidth': 4, 'gridHeight': 2}))
p.append(req('publish it: visitors and recipients see the published version', 'POST', SD + '/publish',
    status(200) + t('published', "pm.expect(pm.response.json().dashboard.publicationStatus).to.eql('published');")))
p.append(req('a public link without an expiry date -> 400', 'POST', SD + '/public-share',
    status(400) + t('refused', "pm.expect(pm.response.json().error).to.eql('Invalid request');"), body={}))
p.append(req('a public link by someone who does not own it -> 403', 'POST', SD + '/public-share', NOT_AUTH, who=USER,
    body={'expiresAt': '{{share_expiry}}'}, pre=EXPIRY))
p.append(req('a public link anonymous -> 401', 'POST', SD + '/public-share', status(401), who=None, body={'expiresAt': '{{share_expiry}}'}, pre=EXPIRY))
p.append(req('a public link on an unknown dashboard -> 404', 'POST', A + '/api/dashboards/{{missing_id}}/public-share',
    status(404) + t('Dashboard not found', "pm.expect(pm.response.json().error).to.eql('Dashboard not found');"), body={'expiresAt': '{{share_expiry}}'}, pre=EXPIRY))
p.append(req('the owner makes an open public link -> 201', 'POST', SD + '/public-share',
    status(201) + t('a token, no password, the expiry', "const s = pm.response.json();", "pm.expect(s.token).to.match(/^[A-Za-z0-9]{32,}$/);",
        "pm.expect(s.passwordRequired).to.eql(false);", "pm.expect(s.dashboardUuid).to.eql(pm.collectionVariables.get('share_dash_uuid'));",
        "pm.expect(s.revokedAt).to.eql(null);", "pm.expect(s.expiresAt).to.be.a('string');",
        keep('share_token', 's.token'), keep('share_id', 's.id')), body={'expiresAt': '{{share_expiry}}'}, pre=EXPIRY))
p.append(req('a visitor opens the link without signing in', 'GET', A + '/s/{{share_token}}/data',
    status(200) + t('the dashboard and both widgets, read-only, without its creator', "const b = pm.response.json();",
        "pm.expect(b.dashboard.uuid).to.eql(pm.collectionVariables.get('share_dash_uuid'));",
        "const ids = b.placements.map(x => x.id);",
        "pm.expect(ids).to.include.members([Number(pm.collectionVariables.get('share_tile')), Number(pm.collectionVariables.get('share_text'))]);",
        "pm.expect(b.share).to.not.have.property('createdBy');"), who=None))
p.append(req('the owner makes a password link -> 201', 'POST', SD + '/public-share',
    status(201) + t('password required', "const s = pm.response.json();", "pm.expect(s.passwordRequired).to.eql(true);",
        "pm.expect(s).to.not.have.property('password');", "pm.expect(s).to.not.have.property('passwordHash');",
        keep('share_token2', 's.token'), keep('share_id2', 's.id')),
    body={'expiresAt': '{{share_expiry}}', 'password': 'Newman-Share-Pw-1'}, pre=EXPIRY))
p.append(req('both links are listed for the owner', 'GET', SD + '/public-shares',
    status(200) + t('both active', "const ids = pm.response.json().map(s => s.id);",
        "pm.expect(ids).to.include.members([Number(pm.collectionVariables.get('share_id')), Number(pm.collectionVariables.get('share_id2'))]);")))
p.append(req('the list for someone who does not own it -> 403', 'GET', SD + '/public-shares', NOT_AUTH, who=USER))
p.append(req('the password link without the password -> 401', 'GET', A + '/s/{{share_token2}}/data',
    status(401) + t('asks for the password, no dashboard', "const b = pm.response.json();", "pm.expect(b.passwordRequired).to.eql(true);",
        "pm.expect(b).to.not.have.property('dashboard');"), who=None))
p.append(req('the password link with the password header', 'GET', A + '/s/{{share_token2}}/data',
    status(200) + t('the dashboard', "pm.expect(pm.response.json().dashboard.uuid).to.eql(pm.collectionVariables.get('share_dash_uuid'));"),
    who=None, headers={'X-Share-Password': 'Newman-Share-Pw-1'}))
p.append(req('unlock with a wrong password -> 401', 'POST', A + '/s/{{share_token2}}/unlock',
    status(401) + t('no access', "pm.expect(pm.response.json().access).to.eql(false);"), who=None, body={'password': 'not-the-password'}))
p.append(req('unlock with the password', 'POST', A + '/s/{{share_token2}}/unlock',
    status(200) + t('access', "pm.expect(pm.response.json().access).to.eql(true);"), who=None, body={'password': 'Newman-Share-Pw-1'}))
p.append(req('revoke by someone who does not own it -> 403', 'DELETE', SD + '/public-shares/{{share_id2}}', NOT_AUTH, who=USER))
p.append(req('the owner revokes the password link -> 204', 'DELETE', SD + '/public-shares/{{share_id2}}', status(204)))
p.append(req('the revoked link no longer opens, even with the password', 'GET', A + '/s/{{share_token2}}/data', GONE,
    who=None, headers={'X-Share-Password': 'Newman-Share-Pw-1'}))
p.append(req('revoking it again is fine -> 204', 'DELETE', SD + '/public-shares/{{share_id2}}', status(204)))
p.append(req('revoke an unknown link -> 404', 'DELETE', SD + '/public-shares/999999', GONE))
p.append(req('only the open link is still listed', 'GET', SD + '/public-shares',
    status(200) + t('the revoked link is gone from the list', "const ids = pm.response.json().map(s => s.id);",
        "pm.expect(ids).to.include(Number(pm.collectionVariables.get('share_id')));", "pm.expect(ids).to.not.include(Number(pm.collectionVariables.get('share_id2')));")))
p.append(req('revoke the open link', 'DELETE', SD + '/public-shares/{{share_id}}', status(204)))
p.append(req('the open link no longer opens', 'GET', A + '/s/{{share_token}}/data', GONE, who=None))
# screen link
p.append(req('no screen link yet -> 204', 'GET', SD + '/screen-link', status(204)))
p.append(req('make the screen link -> 201', 'POST', SD + '/screen-link',
    status(201) + t('a playlist of this one dashboard', "const l = pm.response.json();", "pm.expect(l.token).to.match(/^[A-Za-z0-9]{32,}$/);",
        "pm.expect(l.entries).to.have.lengthOf(1);", "pm.expect(l.entries[0].dashboardUuid).to.eql(pm.collectionVariables.get('share_dash_uuid'));",
        "pm.expect(l.url).to.include('/kiosk/' + l.token);", keep('screen_token', 'l.token'))))
p.append(req('asking again returns the same link -> 200', 'POST', SD + '/screen-link',
    status(200) + t('same token', "pm.expect(pm.response.json().token).to.eql(pm.collectionVariables.get('screen_token'));")))
p.append(req('the screen link for someone who may not share it -> 403', 'GET', SD + '/screen-link', NOT_AUTH, who=USER))
p.append(req('the screen shows the dashboard without signing in', 'GET', A + '/kiosk/{{screen_token}}/dashboards/{{share_dash_uuid}}',
    status(200) + t('the dashboard and its dwell time', "const b = pm.response.json();",
        "pm.expect(b.dashboard.uuid).to.eql(pm.collectionVariables.get('share_dash_uuid'));", "pm.expect(b.dwellSeconds).to.eql(10);"), who=None))
p.append(req('remove the screen link as someone else -> 403', 'DELETE', SD + '/screen-link', NOT_AUTH, who=USER))
p.append(req('the owner removes the screen link -> 204', 'DELETE', SD + '/screen-link', status(204)))
p.append(req('the screen no longer shows it', 'GET', A + '/kiosk/{{screen_token}}/dashboards/{{share_dash_uuid}}', GONE, who=None))
p.append(req('no screen link any more -> 204', 'GET', SD + '/screen-link', status(204)))
# favourite + personal layer, reached through a share
p.append(req('the user cannot star a dashboard they cannot open -> 404', 'POST', SD + '/favourite',
    status(404) + t('Dashboard not found', "pm.expect(pm.response.json().error).to.eql('Dashboard not found');"), who=USER))
p.append(req('nor read a personal layer on it -> 404', 'GET', SL,
    status(404) + t('dashboard_not_found', "pm.expect(pm.response.json().error).to.eql('dashboard_not_found');"), who=USER))
p.append(req('share it view-only with the user', 'POST', A + '/api/dashboard/{{share_dash_id}}/shares',
    status(201) + t('a user share', "const s = pm.response.json();", "pm.expect(s.shareWith).to.eql(pm.collectionVariables.get('reach_user'));",
        "pm.expect(s.permissionLevel).to.eql('view_only');", keep('share_row', 's.id')),
    body={'shareType': 'user', 'shareWith': '{{reach_user}}', 'permissionLevel': 'view_only'}))
p.append(req('an unknown permission level -> 400', 'POST', A + '/api/dashboard/{{share_dash_id}}/shares',
    status(400) + t('names the level', "pm.expect(pm.response.json().error).to.eql('Invalid permissionLevel: view');"),
    body={'shareType': 'user', 'shareWith': '{{reach_user}}', 'permissionLevel': 'view'}))
p.append(req('the user cannot list the shares -> 403', 'GET', A + '/api/dashboard/{{share_dash_id}}/shares',
    status(403) + t('Access denied', "pm.expect(pm.response.json().error).to.eql('Access denied');"), who=USER))
p.append(req('the user stars it', 'POST', SD + '/favourite',
    status(200) + t('in their favourites', "pm.expect(pm.response.json().favourites).to.include(pm.collectionVariables.get('share_dash_uuid'));"), who=USER))
p.append(req('starring twice keeps one entry', 'POST', SD + '/favourite',
    status(200) + t('once', "const f = pm.response.json().favourites.filter(u => u === pm.collectionVariables.get('share_dash_uuid'));",
        "pm.expect(f).to.have.lengthOf(1);"), who=USER))
p.append(req('star anonymous -> 401', 'POST', SD + '/favourite', status(401), who=None))
p.append(req('the user has no layer yet', 'GET', SL,
    status(200) + t('empty layer', "const l = pm.response.json();", "pm.expect(l.hasLayer).to.eql(false);", "pm.expect(l.hidden).to.eql([]);"), who=USER))
p.append(req('the user moves the text widget and hides the tile', 'PUT', SL,
    status(200) + t('saved', "pm.expect(pm.response.json().saved).to.eql(true);"), who=USER,
    body='{"overrides": {"{{share_text}}": {"gridX": 6}}, "hidden": [{{share_tile}}]}'))
p.append(req('the layer reads back', 'GET', SL,
    status(200) + t('the move and the hidden tile', "const l = pm.response.json();", "pm.expect(l.hasLayer).to.eql(true);",
        "pm.expect(l.overrides[pm.collectionVariables.get('share_text')].gridX).to.eql(6);",
        "pm.expect(l.hidden).to.eql([Number(pm.collectionVariables.get('share_tile'))]);",
        "pm.expect(l.hiddenPlacements.map(x => x.id)).to.eql([Number(pm.collectionVariables.get('share_tile'))]);"), who=USER))
p.append(req('the owner keeps their own arrangement', 'GET', SL,
    status(200) + t('no layer for the owner', "pm.expect(pm.response.json().hasLayer).to.eql(false);")))
p.append(req('the hidden tile is in the user\'s settings list', 'GET', A + '/api/personal-layer/hidden',
    status(200) + t('the tile, with its dashboard name', "const h = pm.response.json().hidden.find(x => x.placementId === Number(pm.collectionVariables.get('share_tile')));",
        "pm.expect(h, 'listed').to.be.an('object');", "pm.expect(h.dashboardName).to.eql('Newman share flow');"), who=USER))
p.append(req('not in the owner\'s', 'GET', A + '/api/personal-layer/hidden',
    status(200) + t('not listed', "pm.expect(pm.response.json().hidden.map(x => x.placementId)).to.not.include(Number(pm.collectionVariables.get('share_tile')));")))
p.append(req('show the tile again', 'DELETE', A + '/api/personal-layer/hidden/{{share_tile}}',
    status(200) + t('shown', "pm.expect(pm.response.json().shown).to.eql(true);"), who=USER))
p.append(req('showing a widget that is not hidden -> 404', 'DELETE', A + '/api/personal-layer/hidden/{{share_tile}}',
    status(404) + t('not_hidden', "pm.expect(pm.response.json().error).to.eql('not_hidden');"), who=USER))
p.append(req('hide both widgets', 'PUT', SL, status(200), who=USER, body='{"overrides": {}, "hidden": [{{share_tile}}, {{share_text}}]}'))
p.append(req('show all again', 'DELETE', A + '/api/personal-layer/hidden',
    status(200) + t('two shown', "pm.expect(pm.response.json().shown).to.eql(2);"), who=USER))
p.append(req('nothing hidden any more', 'GET', A + '/api/personal-layer/hidden',
    status(200) + t('empty', "pm.expect(pm.response.json().hidden.map(x => x.dashboardId)).to.not.include(Number(pm.collectionVariables.get('share_dash_id')));"), who=USER))
p.append(req('move the text widget again', 'PUT', SL, status(200), who=USER, body='{"overrides": {"{{share_text}}": {"gridX": 2}}, "hidden": []}'))
p.append(req('reset the layer', 'DELETE', SL, status(200) + t('reset', "pm.expect(pm.response.json().reset).to.eql(true);"), who=USER))
p.append(req('the layer is gone', 'GET', SL, status(200) + t('no layer', "pm.expect(pm.response.json().hasLayer).to.eql(false);",
    "pm.expect(pm.response.json().overrides).to.eql({});"), who=USER))
p.append(req('personal layer anonymous -> 401', 'GET', SL, status(401), who=None))
p.append(req('the user cannot remove the share -> 403', 'DELETE', A + '/api/dashboard/share/{{share_row}}', status(403), who=USER))
p.append(req('the owner removes the share -> 204', 'DELETE', A + '/api/dashboard/share/{{share_row}}', status(204)))
p.append(req('the user can no longer star it -> 404', 'POST', SD + '/favourite',
    status(404) + t('Dashboard not found', "pm.expect(pm.response.json().error).to.eql('Dashboard not found');"), who=USER))
p.append(req('nor unstar it -> 404', 'DELETE', SD + '/favourite', status(404), who=USER))
p.append(req('cleanup: delete the dashboard', 'DELETE', A + '/api/dashboard/{{share_dash_id}}', status(200, 204)))

# ---- 16 announcement (cov-newman-1 run 9)
AN = A + '/api/announcements'
ANU = AN + '/{{ann_uuid}}'
ANN_EXP = "pm.collectionVariables.set('ann_expiry', new Date(Date.now() + 14 * 864e5).toISOString().replace(/\\.\\d{3}Z$/, 'Z'));"
NOT_ADMIN = status(403) + t('refused for a non-admin', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")
ANN_GONE = status(404) + t('Announcement not found', "pm.expect(pm.response.json().error).to.eql('Announcement not found');")
def invalid(msg):
    return status(400) + t('says what is missing', "pm.expect(pm.response.json().error).to.eql('invalid_argument');",
        f"pm.expect(pm.response.json().message).to.eql({json.dumps(msg)});")
def listed(var, yes, who):
    return t(f"{'' if yes else 'not '}listed for {who}", f"const ids = pm.response.json().announcements.map(a => a.uuid);",
        f"pm.expect(ids).to.{'' if yes else 'not.'}include(pm.collectionVariables.get('{var}'));")
NEWS = {'title': 'Newman werkplekken', 'body': 'Nieuwe werkplekken op de 3e verdieping', 'expiresAt': '{{ann_expiry}}', 'category': 'newman-facilities', 'allowComments': True}
n = []
n.append(req('an announcement without a title -> 400', 'POST', AN, invalid('A title of 1 to 255 characters is required'), body={}))
n.append(req('an announcement without an end time -> 400', 'POST', AN, invalid('expiresAt is required: an announcement needs a "Show until" end time'),
    body={'title': 'Newman werkplekken', 'body': 'x'}))
n.append(req('an announcement as non-admin -> 403', 'POST', AN, NOT_ADMIN, who=USER, body=NEWS, pre=ANN_EXP))
n.append(req('an announcement anonymous -> 401', 'POST', AN, status(401), who=None, body=NEWS, pre=ANN_EXP))
n.append(req('the admin writes a news item with comments allowed -> 201 draft', 'POST', AN,
    status(201) + t('a draft with the fields', "const a = pm.response.json();", "pm.expect(a.status).to.eql('draft');", "pm.expect(a.kind).to.eql('news');",
        "pm.expect(a.title).to.eql('Newman werkplekken');", "pm.expect(a.allowComments).to.eql(true);", "pm.expect(a.category).to.eql('newman-facilities');",
        keep('ann_uuid', 'a.uuid')), body=NEWS, pre=ANN_EXP))
n.append(req('a reader does not see the draft', 'GET', AN, status(200) + listed('ann_uuid', False, 'the reader'), who=USER))
n.append(req('nor open it -> 404', 'GET', ANU, ANN_GONE, who=USER))
n.append(req('publish as non-admin -> 403', 'POST', ANU + '/publish', NOT_ADMIN, who=USER))
n.append(req('the admin publishes it', 'POST', ANU + '/publish',
    status(200) + t('published now', "const a = pm.response.json();", "pm.expect(a.status).to.eql('published');", "pm.expect(a.publishAt).to.be.a('string');")))
n.append(req('the reader sees it in the list', 'GET', AN, status(200) + listed('ann_uuid', True, 'the reader'), who=USER))
n.append(req('and opens it', 'GET', ANU, status(200) + t('the published text', "const a = pm.response.json();",
    "pm.expect(a.title).to.eql('Newman werkplekken');", "pm.expect(a.status).to.eql('published');"), who=USER))
n.append(req('it came into view: seen', 'POST', AN + '/seen',
    status(200) + t('recorded', "pm.expect(pm.response.json().recorded).to.include(pm.collectionVariables.get('ann_uuid'));"), who=USER,
    body='{"uuids": ["{{ann_uuid}}"]}'))
n.append(req('seen and confirmed counts as non-admin -> 403', 'GET', AN + '/receipt-counts?uuids[]={{ann_uuid}}', NOT_ADMIN, who=USER))
n.append(req('the manager sees it seen once', 'GET', AN + '/receipt-counts?uuids[]={{ann_uuid}}',
    status(200) + t('seen 1, confirmed 0', "const c = pm.response.json().counts[pm.collectionVariables.get('ann_uuid')];",
        "pm.expect(c.seen).to.eql(1);", "pm.expect(c.confirmed).to.eql(0);", "pm.expect(c.audience).to.be.at.least(2);")))
n.append(req('an empty comment -> 400', 'POST', ANU + '/comments', invalid('A comment needs between 1 and 1000 characters'), who=USER, body={'message': ''}))
n.append(req('a comment anonymous -> 401', 'POST', ANU + '/comments', status(401), who=None, body={'message': 'Komen er ook sta-bureaus?'}))
n.append(req('the reader comments', 'POST', ANU + '/comments',
    status(201) + t('by the reader', "const c = pm.response.json();", "pm.expect(c.actorId).to.eql(pm.collectionVariables.get('reach_user'));",
        "pm.expect(c.message).to.eql('Komen er ook sta-bureaus?');"), who=USER, body={'message': 'Komen er ook sta-bureaus?'}))
n.append(req('every reader sees the comment', 'GET', ANU + '/comments',
    status(200) + t('one comment', "const c = pm.response.json().comments;", "pm.expect(c).to.have.lengthOf(1);",
        "pm.expect(c[0].message).to.eql('Komen er ook sta-bureaus?');")))
n.append(req('the reader likes it', 'POST', ANU + '/like', status(200) + t('1 like', "pm.expect(pm.response.json()).to.eql({likes: 1, liked: true});"), who=USER))
n.append(req('liking twice stays 1', 'POST', ANU + '/like', status(200) + t('1 like', "pm.expect(pm.response.json()).to.eql({likes: 1, liked: true});"), who=USER))
n.append(req('the admin likes it too', 'POST', ANU + '/like', status(200) + t('2 likes', "pm.expect(pm.response.json()).to.eql({likes: 2, liked: true});")))
n.append(req('the reader takes the like back', 'DELETE', ANU + '/like', status(200) + t('1 like, not by the reader', "pm.expect(pm.response.json()).to.eql({likes: 1, liked: false});"), who=USER))
n.append(req('the reader confirms "I have read this"', 'POST', ANU + '/read',
    status(200) + t('confirmed by the check', "const r = pm.response.json();", "pm.expect(r.confirmed).to.eql(true);", "pm.expect(r.confirmedVia).to.eql('check');"), who=USER))
n.append(req('the reader\'s read state holds it', 'GET', AN + '/read-state',
    status(200) + t('seen and confirmed', "const s = pm.response.json();", "pm.expect(s.seen).to.include(pm.collectionVariables.get('ann_uuid'));",
        "pm.expect(s.confirmed).to.include(pm.collectionVariables.get('ann_uuid'));"), who=USER))
n.append(req('the receipts as non-admin -> 403', 'GET', ANU + '/receipts', NOT_ADMIN, who=USER))
n.append(req('the manager\'s receipts count the confirmation', 'GET', ANU + '/receipts',
    status(200) + t('1 confirmed by the check, the reader not pending', "const r = pm.response.json();", "pm.expect(r.confirmedCount).to.eql(1);",
        "pm.expect(r.confirmedViaCheck).to.eql(1);", "pm.expect(r.pending).to.not.include(pm.collectionVariables.get('reach_user'));")))
n.append(req('follow without a category -> 400', 'POST', AN + '/follows', invalid('A category of 1 to 64 characters is required'), who=USER, body={'category': ''}))
n.append(req('the reader follows the category', 'POST', AN + '/follows',
    status(200) + t('followed', "pm.expect(pm.response.json().followedCategories).to.include('newman-facilities');"), who=USER, body={'category': 'newman-facilities'}))
n.append(req('the list says so', 'GET', AN, status(200) + t('followed', "pm.expect(pm.response.json().followedCategories).to.include('newman-facilities');"), who=USER))
n.append(req('and unfollows it', 'DELETE', AN + '/follows/newman-facilities',
    status(200) + t('not followed', "pm.expect(pm.response.json().followedCategories).to.not.include('newman-facilities');"), who=USER))
n.append(req('edit as non-admin -> 403', 'PUT', ANU, NOT_ADMIN, who=USER, body={'title': 'x'}))
n.append(req('the admin closes comments and retitles it', 'PUT', ANU,
    status(200) + t('stored', "const a = pm.response.json();", "pm.expect(a.title).to.eql('Newman werkplekken (update)');", "pm.expect(a.allowComments).to.eql(false);",
        "pm.expect(a.status).to.eql('published');"),
    body=dict(NEWS, title='Newman werkplekken (update)', allowComments=False), pre=ANN_EXP))
n.append(req('the reader reads the new title', 'GET', ANU, status(200) + t('updated', "pm.expect(pm.response.json().title).to.eql('Newman werkplekken (update)');"), who=USER))
n.append(req('commenting now -> 403 closed', 'POST', ANU + '/comments',
    status(403) + t('comments are closed', "pm.expect(pm.response.json().error).to.eql('Comments are closed on this announcement');"), who=USER, body={'message': 'nog een vraag'}))
n.append(req('delete as non-admin -> 403', 'DELETE', ANU, NOT_ADMIN, who=USER))
n.append(req('the admin deletes it', 'DELETE', ANU, status(200) + t('deleted', "pm.expect(pm.response.json().deleted).to.eql(pm.collectionVariables.get('ann_uuid'));")))
n.append(req('gone for the reader', 'GET', ANU, ANN_GONE, who=USER))
n.append(req('its comments are gone', 'GET', ANU + '/comments', ANN_GONE, who=USER))
n.append(req('liking it now -> 404', 'POST', ANU + '/like', ANN_GONE, who=USER))
n.append(req('not listed any more', 'GET', AN, status(200) + listed('ann_uuid', False, 'the reader'), who=USER))

# ---- 17 dashboard versions (cov-newman-1 run 9)
VD = A + '/api/dashboards/{{ver_dash_uuid}}/versions'
FORBID = status(403) + t('forbidden', "pm.expect(pm.response.json().error).to.eql('forbidden');")
TEXT_AT = lambda x: t(f'the text widget is at column {x}', "const p = pm.response.json().placements.filter(w => w.widgetId === 'launchpad_text');",
    "pm.expect(p).to.have.lengthOf(1);", f"pm.expect(p[0].gridX).to.eql({x});")
v = []
v.append(req('create a dashboard to version', 'POST', A + '/api/dashboard',
    status(201) + t('a dashboard', "const d = pm.response.json().dashboard;", keep('ver_dash_uuid', 'd.uuid'), keep('ver_dash_id', 'd.id')),
    body={'name': 'Newman versions flow'}))
v.append(req('add a text widget at column 0', 'POST', A + '/api/dashboard/{{ver_dash_id}}/widgets',
    status(201) + t('placed', "const w = pm.response.json();", "pm.expect(w.gridX).to.eql(0);", keep('ver_text', 'w.id')),
    body={'widgetId': 'launchpad_text', 'gridX': 0, 'gridY': 0, 'gridWidth': 4, 'gridHeight': 2}))
v.append(req('versions of an unknown dashboard -> 404', 'GET', A + '/api/dashboards/{{missing_id}}/versions',
    status(404) + t('Dashboard not found', "pm.expect(pm.response.json().error).to.eql('Dashboard not found');")))
v.append(req('save a version as someone who cannot edit -> 403', 'POST', VD, FORBID, who=USER, body={'note': 'Newman before the move'}))
v.append(req('save a version anonymous -> 401', 'POST', VD, status(401), who=None, body={'note': 'Newman before the move'}))
v.append(req('the owner saves a version with a note -> 201', 'POST', VD,
    status(201) + t('numbered, with the note', "const x = pm.response.json().version;", "pm.expect(x.note).to.eql('Newman before the move');",
        "pm.expect(x.versionNumber).to.be.a('number');", "pm.expect(x.createdBy).to.eql(pm.collectionVariables.get('adminUser'));",
        keep('ver_no', 'x.versionNumber')), body={'note': 'Newman before the move'}))
v.append(req('move the text widget to column 8', 'PUT', A + '/api/widgets/{{ver_text}}',
    status(200) + t('moved', "pm.expect(pm.response.json().gridX).to.eql(8);"), body={'gridX': 8}))
v.append(req('the dashboard shows the move', 'GET', A + '/api/dashboard/{{ver_dash_id}}', status(200) + TEXT_AT(8)))
v.append(req('the version is listed', 'GET', VD,
    status(200) + t('listed with its note', "const x = pm.response.json().versions.find(y => y.versionNumber === Number(pm.collectionVariables.get('ver_no')));",
        "pm.expect(x, 'listed').to.be.an('object');", "pm.expect(x.note).to.eql('Newman before the move');")))
v.append(req('the list for someone who cannot edit -> 403', 'GET', VD, FORBID, who=USER))
v.append(req('the saved version holds column 0', 'GET', VD + '/{{ver_no}}',
    status(200) + t('the snapshot from before the move', "const b = pm.response.json();", "const snap = JSON.parse(b.snapshot);",
        "pm.expect(snap.dashboard.uuid).to.eql(pm.collectionVariables.get('ver_dash_uuid'));",
        "const p = snap.placements.filter(w => w.widgetId === 'launchpad_text');", "pm.expect(p).to.have.lengthOf(1);", "pm.expect(p[0].gridX).to.eql(0);")))
v.append(req('an unknown version -> 404', 'GET', VD + '/999999',
    status(404) + t('Version not found', "pm.expect(pm.response.json().error).to.eql('Version not found');")))
v.append(req('restore as someone who cannot edit -> 403', 'POST', VD + '/{{ver_no}}/restore', FORBID, who=USER))
v.append(req('restore an unknown version -> 404', 'POST', VD + '/999999/restore',
    status(404) + t('Version not found', "pm.expect(pm.response.json().error).to.eql('Version not found');")))
v.append(req('the owner restores the saved version', 'POST', VD + '/{{ver_no}}/restore',
    status(200) + t('the restored version', "pm.expect(pm.response.json().version.versionNumber).to.eql(Number(pm.collectionVariables.get('ver_no')));")))
v.append(req('the text widget is back at column 0', 'GET', A + '/api/dashboard/{{ver_dash_id}}', status(200) + TEXT_AT(0)))
v.append(req('the restore is recorded as a new version', 'GET', VD,
    status(200) + t('a newer version notes the restore', "const n = 'Restored version ' + pm.collectionVariables.get('ver_no');",
        "const x = pm.response.json().versions.find(y => y.note === n);", "pm.expect(x, 'listed').to.be.an('object');",
        "pm.expect(x.versionNumber).to.be.above(Number(pm.collectionVariables.get('ver_no')));")))
v.append(req('cleanup: delete the dashboard', 'DELETE', A + '/api/dashboard/{{ver_dash_id}}', status(200, 204)))

# ---- 18 fork a shared dashboard (cov-newman-1 run 9)
FK = A + '/api/dashboards/{{fork_src_uuid}}/fork'
f = []
f.append(req('remember the personal-dashboards setting', 'GET', A + '/api/admin/settings',
    status(200) + t('a boolean', "const s = pm.response.json().settings || pm.response.json();", "pm.expect(s.allowUserDashboards).to.be.a('boolean');",
        keep('fork_allow_was', 's.allowUserDashboards'))))
f.append(req('switch personal dashboards off', 'PUT', A + '/api/admin/settings', status(200), body={'allowUserDashboards': False}))
f.append(req('create a dashboard to fork', 'POST', A + '/api/dashboard',
    status(201) + t('a dashboard', "const d = pm.response.json().dashboard;", keep('fork_src_uuid', 'd.uuid'), keep('fork_src_id', 'd.id')),
    body={'name': 'Newman fork source'}))
f.append(req('add a text widget', 'POST', A + '/api/dashboard/{{fork_src_id}}/widgets', status(201),
    body={'widgetId': 'launchpad_text', 'gridX': 0, 'gridY': 0, 'gridWidth': 4, 'gridHeight': 2}))
f.append(req('fork while personal dashboards are off -> 403', 'POST', FK,
    status(403) + t('personal_dashboards_disabled', "pm.expect(pm.response.json().error).to.eql('personal_dashboards_disabled');"), who=USER, body={}))
f.append(req('the setting as non-admin -> 403', 'PUT', A + '/api/admin/settings', NOT_ADMIN, who=USER, body={'allowUserDashboards': True}))
f.append(req('switch personal dashboards on', 'PUT', A + '/api/admin/settings', status(200) + t('ok', "pm.expect(pm.response.json().status).to.eql('ok');"),
    body={'allowUserDashboards': True}))
f.append(req('fork a dashboard the user cannot see -> 404', 'POST', FK,
    status(404) + t('not_found', "pm.expect(pm.response.json().error).to.eql('not_found');"), who=USER, body={}))
f.append(req('fork anonymous -> 401', 'POST', FK, status(401), who=None, body={}))
f.append(req('publish the source', 'POST', A + '/api/dashboards/{{fork_src_uuid}}/publish', status(200)))
f.append(req('share it view-only with the user', 'POST', A + '/api/dashboard/{{fork_src_id}}/shares', status(201),
    body={'shareType': 'user', 'shareWith': '{{reach_user}}', 'permissionLevel': 'view_only'}))
f.append(req('the user forks it as a personal copy -> 201', 'POST', FK,
    status(201) + t('their own full-access copy with the name', "const d = pm.response.json().dashboard;", "pm.expect(d.name).to.eql('Newman my copy');",
        "pm.expect(d.userId).to.eql(pm.collectionVariables.get('reach_user'));", "pm.expect(d.permissionLevel).to.eql('full');",
        "pm.expect(d.uuid).to.not.eql(pm.collectionVariables.get('fork_src_uuid'));", keep('fork_copy_id', 'd.id')),
    who=USER, body={'name': 'Newman my copy'}))
f.append(req('the copy carries the text widget', 'GET', A + '/api/dashboard/{{fork_copy_id}}',
    status(200) + t('the widget was copied', "pm.expect(pm.response.json().placements.map(w => w.widgetId)).to.include('launchpad_text');"), who=USER))
f.append(req('the source owner cannot open the copy -> 403', 'GET', A + '/api/dashboard/{{fork_copy_id}}', status(403)))
f.append(req('the user renames their copy', 'PUT', A + '/api/dashboard/{{fork_copy_id}}',
    status(200) + t('renamed', "pm.expect(pm.response.json().dashboard.name).to.eql('Newman my copy 2');"), who=USER, body={'name': 'Newman my copy 2'}))
f.append(req('the source keeps its name', 'GET', A + '/api/dashboard/{{fork_src_id}}',
    status(200) + t('unchanged', "pm.expect(pm.response.json().dashboard.name).to.eql('Newman fork source');")))
f.append(req('the user deletes their copy', 'DELETE', A + '/api/dashboard/{{fork_copy_id}}', status(200), who=USER))
f.append(req('the copy is gone', 'GET', A + '/api/dashboard/{{fork_copy_id}}', status(404), who=USER))
f.append(req('cleanup: delete the source', 'DELETE', A + '/api/dashboard/{{fork_src_id}}', status(200, 204)))
f.append(req('cleanup: put the setting back', 'PUT', A + '/api/admin/settings', status(200),
    body='{"allowUserDashboards": {{fork_allow_was}}}'))

VARS = ['flow_dash_uuid', 'flow_dash_id', 'flow_theme_id', 'flow_token_id', 'flow_jwt', 'flow_token2_id', 'flow_jwt2',
        'kiosk_dash_uuid', 'kiosk_dash_id', 'kiosk_id', 'kiosk_token', 'admin_optout', 'admin_freq', 'export_dash_uuid', 'export_dash_id', 'export_id', 'export_sha', 'export_file', 'export_run_id', 'cat_app', 'cat_app2', 'cat_req', 'cat_req2', 'share_expiry', 'share_dash_uuid', 'share_dash_id', 'share_tile', 'share_text', 'share_token', 'share_id', 'share_token2', 'share_id2', 'screen_token', 'share_row', 'ann_expiry', 'ann_uuid', 'ver_dash_uuid', 'ver_dash_id', 'ver_text', 'ver_no', 'fork_allow_was', 'fork_src_uuid', 'fork_src_id', 'fork_copy_id']
col = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'launchpad-api-flows')),
             'name': 'LaunchPad API: seeded success paths',
             'description': "Seeded flows: (10) an admin makes a tenant theme and issues an embed token for a new dashboard; the JWT renders the embed (data and page, frame-ancestors names the host origin) with the theme's colour, is refused without a token, on another dashboard and framed on another site; a theme change shows in the embed; a theme in use is kept (409) until forced; revoke stops the render (401 token_revoked), unrevoke restores it, re-issue gives a new JWT and kills the old one. (11) a kiosk playlist opens without signing in, follows an edit and dies on revoke; another user cannot see, edit or revoke it. (12) per-user preference, analytics opt-out and summary mail stay with their user. (13) a weekly CSV export to Files is scheduled for Monday 08:00, rescheduled to daily 06:30, previewed, run (the file lands in the owner's Files, the run is in the history) and deleted; another user cannot read, change, run or delete it. (14) an app catalogue entry is shown to every user until limited to a group; a user's request for a missing app is approved into a new entry they see, a second request is declined with a reason, deciding twice is 409. (15) an open and a password public link render to an anonymous visitor (the password one only with the X-Share-Password header or unlock), list for the owner only and stop on revoke; the screen link shows the dashboard without signing in until removed; a user the dashboard is shared with stars it and keeps a personal layer (moved and hidden widgets, the settings list, show again, reset) the owner does not see, and loses both when the share goes. (16) a news item is a draft readers cannot see until published; a reader marks it seen, comments, likes (once, taken back), confirms reading and follows its category; the manager's counts and receipts follow; after the admin closes comments a comment is 403; deleted it is 404 with its comments and likes. (17) a saved version keeps a widget's place; after a move, restoring it puts the widget back and records the restore as a newer version. (18) with personal dashboards off a fork is 403; switched on, a user forks a dashboard shared with them into their own copy (with its widgets) the source owner cannot open, renames and deletes it while the source stays as it was; the setting is put back. Refusals (400 validation, 403 non-admin or not owner, 401 anonymous) on the real objects. Each folder deletes what it made (embed tokens have no delete route: removed as OpenRegister objects). 00 setup and 99 teardown are the same as launchpad-api-reach-read's. Needs no demo data.",
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'variable': read['variable'] + [{'key': k_, 'value': ''} for k_ in VARS],
    'item': [setup, {'name': '10 seeded: embed token and tenant theme', 'item': e},
             {'name': '11 seeded: kiosk playlist', 'item': k},
             {'name': '12 seeded: per-user settings', 'item': s},
             {'name': '13 seeded: scheduled export', 'item': x},
             {'name': '14 seeded: app catalogue and requests', 'item': c},
             {'name': '15 seeded: public link, screen link, favourite and personal layer', 'item': p},
             {'name': '16 seeded: announcement', 'item': n},
             {'name': '17 seeded: dashboard versions', 'item': v},
             {'name': '18 seeded: fork a shared dashboard', 'item': f}, teardown],
}
out = f'{repo}/tests/integration/launchpad-api-flows.postman_collection.json'
json.dump(col, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in col['item']))
