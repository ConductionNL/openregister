"""Generate thematiq tests/integration/thematiq-api-flows.postman_collection.json (cov-newman-2, 7 Dec 2026)."""
import json, sys, uuid
sys.path.insert(0, '/tmp/claude-0/sp')
from flowlib import req, t, status, ADMIN, USER, REFUSED_ANON, REFUSED_ADMIN

REPO = sys.argv[1]
src = json.load(open(f'{REPO}/tests/integration/thematiq-api-read.postman_collection.json'))
SETUP, TEARDOWN = src['item'][0], src['item'][-1]
S = '/index.php/apps/thematiq/settings'
REFUSED_NONADMIN = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")

O = S + '/tokens/own'
N = O + '/{{own_token}}'
folders = [{'name': '10 own token: create, read, update, delete', 'item': [
    req('POST tokens/own refuses a bad name', 'POST', O, status(400) + t(
        'the refusal names the field', "pm.expect(pm.response.json().field).to.eql('name');"),
        body={'slug': 'Bad Slug!', 'label': 'x', 'type': 'color', 'value': '#123456'}),
    req('POST tokens/own (non-admin) is refused', 'POST', O, REFUSED_NONADMIN, who=USER,
        body={'slug': 'newman-nope', 'label': 'x', 'type': 'color', 'value': '#000000'}),
    req('POST tokens/own (anonymous) is refused', 'POST', O, REFUSED_ANON, who=None,
        body={'slug': 'newman-nope', 'label': 'x', 'type': 'color', 'value': '#000000'}),
    req('POST tokens/own creates a colour token', 'POST', O, status(200) + t(
        'the token carries the prefix and the values sent',
        "const tok = pm.response.json().token;",
        "pm.expect(pm.response.json().status).to.eql('ok');",
        "pm.expect(tok.name).to.eql('--nldesign-org-newman-' + pm.collectionVariables.get('run'));",
        "pm.expect(tok.label).to.eql('Newman accent');",
        "pm.expect(tok.type).to.eql('color');",
        "pm.expect(tok.value).to.eql('#1a2b3c');",
        "pm.collectionVariables.set('own_token', tok.name);"),
        body='{"slug": "newman-{{run}}", "label": "Newman accent", "type": "color", "value": "#1a2b3c", "description": "Seeded by the flows collection"}',
        pre="pm.collectionVariables.set('run', String(Date.now() % 100000000));"),
    req('POST tokens/own with the same name is refused', 'POST', O, status(400) + t(
        'duplicate', "pm.expect(pm.response.json().field).to.eql('duplicate');"),
        body='{"slug": "newman-{{run}}", "label": "Again", "type": "color", "value": "#000000"}'),
    req('GET tokens/own lists it', 'GET', O, status(200) + t(
        'the token is listed with its value',
        "const b = pm.response.json();",
        "pm.expect(b.prefix).to.eql('--nldesign-org-');",
        "const tok = b.tokens.find(x => x.name === pm.collectionVariables.get('own_token'));",
        "pm.expect(tok, 'token').to.be.an('object');",
        "pm.expect(tok.value).to.eql('#1a2b3c');",
        "pm.expect(tok.description).to.eql('Seeded by the flows collection');")),
    req('PUT tokens/own/{name} refuses a value that does not fit the type', 'PUT', N, status(400) + t(
        'the value is refused', "pm.expect(pm.response.json().field).to.eql('value');"),
        body={'label': 'x', 'type': 'color', 'value': 'not a colour'}),
    req('PUT tokens/own/{name} (non-admin) is refused', 'PUT', N, REFUSED_NONADMIN, who=USER, body={'label': 'x', 'type': 'color', 'value': '#000000'}),
    req('PUT tokens/own/{name} changes it', 'PUT', N, status(200) + t(
        'the new label and value',
        "const tok = pm.response.json().token;",
        "pm.expect(tok.name).to.eql(pm.collectionVariables.get('own_token'));",
        "pm.expect(tok.label).to.eql('Newman accent 2');",
        "pm.expect(tok.value).to.eql('#abcdef');"),
        body={'label': 'Newman accent 2', 'type': 'color', 'value': '#abcdef'}),
    req('GET tokens/own shows the change', 'GET', O, status(200) + t(
        'the stored value changed',
        "const tok = pm.response.json().tokens.find(x => x.name === pm.collectionVariables.get('own_token'));",
        "pm.expect(tok.value).to.eql('#abcdef');",
        "pm.expect(tok.label).to.eql('Newman accent 2');")),
    req('DELETE tokens/own/{name} (non-admin) is refused', 'DELETE', N, REFUSED_NONADMIN, who=USER),
    req('DELETE tokens/own/{name} removes it', 'DELETE', N, status(200) + t(
        'removed', "pm.expect(pm.response.json()).to.eql({status: 'ok', token: null});")),
    req('GET tokens/own no longer lists it', 'GET', O, status(200) + t(
        'gone', "pm.expect(pm.response.json().tokens.map(x => x.name)).to.not.include(pm.collectionVariables.get('own_token'));")),
    req('DELETE tokens/own/{name} again is 404', 'DELETE', N, status(404) + t(
        'unknown', "pm.expect(pm.response.json().field).to.eql('unknown');")),
]}]

W = S + '/scheduled-switches'
folders.append({'name': '20 scheduled switch: plan, list, cancel', 'item': [
    req('POST scheduled-switches refuses an end before the start', 'POST', W, status(400) + t(
        'the order is refused', "pm.expect(pm.response.json().error).to.include('after the start');"),
        body={'tokenSet': 'nextcloud', 'startAt': '2099-01-01T08:00:00Z', 'endAt': '2098-01-01T08:00:00Z'}),
    req('POST scheduled-switches refuses an unknown token set', 'POST', W, status(400) + t(
        'the set is named', "pm.expect(pm.response.json().error).to.include('does not exist');"),
        body={'tokenSet': 'newman-no-such-set', 'startAt': '2099-02-01T08:00:00Z'}),
    req('POST scheduled-switches (non-admin) is refused', 'POST', W, REFUSED_NONADMIN, who=USER,
        body={'tokenSet': 'nextcloud', 'startAt': '2099-01-01T08:00:00Z'}),
    req('POST scheduled-switches plans a switch', 'POST', W, status(201) + t(
        'a planned switch by the admin',
        "const sw = pm.response.json().switch;",
        "pm.expect(sw.id).to.be.a('string').and.not.empty;",
        "pm.expect(sw.tokenSet).to.eql('nextcloud');",
        "pm.expect(sw.startAt).to.eql('2099-01-01T08:00:00Z');",
        "pm.expect(sw.endAt).to.eql('2099-01-02T08:00:00Z');",
        "pm.expect(sw.status).to.eql('planned');",
        "pm.expect(sw.createdBy).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.collectionVariables.set('switch_id', sw.id);"),
        body={'tokenSet': 'nextcloud', 'startAt': '2099-01-01T08:00:00Z', 'endAt': '2099-01-02T08:00:00Z'}),
    req('GET scheduled-switches lists it', 'GET', W, status(200) + t(
        'listed as planned; the active set did not change',
        "const b = pm.response.json();",
        "const sw = b.switches.find(s => s.id === pm.collectionVariables.get('switch_id'));",
        "pm.expect(sw, 'switch').to.be.an('object');",
        "pm.expect(sw.status).to.eql('planned');",
        "pm.expect(b.status.runningTokenSet).to.eql(null);")),
    req('DELETE scheduled-switches/{id} (non-admin) is refused', 'DELETE', W + '/{{switch_id}}', REFUSED_NONADMIN, who=USER),
    req('DELETE scheduled-switches/{id} cancels it', 'DELETE', W + '/{{switch_id}}', status(200) + t(
        'ok', "pm.expect(pm.response.json().status).to.eql('ok');")),
    req('GET scheduled-switches no longer lists it', 'GET', W, status(200) + t(
        'gone', "pm.expect(pm.response.json().switches.map(s => s.id)).to.not.include(pm.collectionVariables.get('switch_id'));")),
    req('DELETE scheduled-switches/{id} again is 404', 'DELETE', W + '/{{switch_id}}', status(404) + t(
        'the refusal says it is gone', "pm.expect(pm.response.json().error).to.include('does not exist');")),
]})

G = S + '/login-grid/nextcloud'
GRID = {'grid': {'formSide': 'end', 'widgets': [{'widgetKey': 'login-text', 'gridX': 0, 'gridY': 0, 'gridWidth': 6, 'gridHeight': 1, 'props': {'title': 'Newman', 'markdown': 'Welkom'}}]}}
folders.append({'name': '30 login grid: override, read, reset', 'item': [
    req('GET login-grid/nextcloud: no override', 'GET', G, status(200) + t(
        'the widget types and no override',
        "const b = pm.response.json();",
        "pm.expect(b.tokenSet).to.eql('nextcloud');",
        "pm.expect(b.types).to.include('login-text');",
        "pm.expect(b.override).to.eql(null);")),
    req('PUT login-grid refuses an unknown widget', 'PUT', G, status(400) + t(
        'the refusal names the widget',
        "const b = pm.response.json();",
        "pm.expect(b.error).to.eql('invalid_grid');",
        "pm.expect(b.errors).to.deep.include({path: 'widgets[0].widgetKey', reason: 'unknown'});"),
        body={'grid': {'widgets': [{'widgetKey': 'newman-nope'}]}}),
    req('PUT login-grid on an unknown set is 404', 'PUT', S + '/login-grid/newman-no-such-set', status(404) + t(
        'unknown_set', "pm.expect(pm.response.json().error).to.eql('unknown_set');"), body=GRID),
    req('PUT login-grid (non-admin) is refused', 'PUT', G, REFUSED_NONADMIN, who=USER, body=GRID),
    req('PUT login-grid stores the override', 'PUT', G, status(200) + t(
        'the override as sent',
        "const b = pm.response.json();",
        "pm.expect(b.status).to.eql('ok');",
        "pm.expect(b.override.formSide).to.eql('end');",
        "pm.expect(b.override.widgets).to.have.lengthOf(1);",
        "pm.expect(b.override.widgets[0].props.title).to.eql('Newman');"), body=GRID),
    req('GET login-grid/nextcloud shows the override', 'GET', G, status(200) + t(
        'stored', "const o = pm.response.json().override;", "pm.expect(o.formSide).to.eql('end');",
        "pm.expect(o.widgets[0].widgetKey).to.eql('login-text');")),
    req('DELETE login-grid (non-admin) is refused', 'DELETE', G, REFUSED_NONADMIN, who=USER),
    req('DELETE login-grid resets it', 'DELETE', G, status(200) + t(
        'ok', "pm.expect(pm.response.json().status).to.eql('ok');")),
    req('GET login-grid/nextcloud: override gone', 'GET', G, status(200) + t(
        'no override', "pm.expect(pm.response.json().override).to.eql(null);")),
]})

coll = {
    'info': {'_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'thematiq-api-flows')),
             'name': 'Thematiq API: seeded success paths',
             'description': 'Creates an own design token, plans a scheduled token-set switch and stores a login-grid override, reads each back, changes it, and removes it again, asserting the stored state after every write and the non-admin and anonymous refusals on the real objects. Leaves the instance as it found it. 00 setup creates its own user and app passwords; 99 teardown revokes them. Nothing depends on demo data.',
             'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'item': [SETUP] + folders + [TEARDOWN],
    'variable': src['variable'] + [{'key': k, 'value': ''} for k in ('run', 'own_token', 'switch_id')],
}
out = f'{REPO}/tests/integration/thematiq-api-flows.postman_collection.json'
json.dump(coll, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in coll['item']), 'requests')
