"""pipelinq-api-route-gaps: the pipelinq API routes no CI-run collection reached (10 Dec 2026).

Note templates, holiday calendar, lead score criteria, own client fields, estimation scales,
the single-note delete and the SLA term of a new request. Seeds what it needs (a client through
the OpenRegister objects API, per-run field labels and scale scope) and removes it again.

Usage: python3 gen_pq_gaps.py <pipelinq checkout>
"""
import json, sys, os
API = '{{baseUrl}}/index.php/apps/pipelinq/api'
OR = '{{baseUrl}}/index.php/apps/openregister/api'
OCS = '{{baseUrl}}/ocs/v2.php'
items = []; folder = None


def auth(who):
    if who == 'anon':
        return {'type': 'noauth'}
    u, p = {'admin-pw': ('{{username}}', '{{password}}'), 'user-pw': ('{{nonAdminUsername}}', '{{nonAdminPassword}}'),
            'admin': ('{{username}}', '{{rg_admin_token}}'), 'user': ('{{nonAdminUsername}}', '{{rg_user_token}}')}[who]
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}


def group(n):
    global folder
    folder = {'name': n, 'item': []}; items.append(folder)


def req(name, who, method, url, tests, body=None, pre=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    r = {'method': method, 'header': h, 'url': url, 'auth': auth(who)}
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': body if isinstance(body, str) else json.dumps(body)}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip().split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip().split('\n')}})
    folder['item'].append({'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'event': ev, 'request': r})


def st(codes, extra=''):
    codes = codes if isinstance(codes, list) else [codes]
    return "pm.test('status %s', () => pm.expect(pm.response.code).to.be.oneOf(%s));\n%s" % ('/'.join(map(str, codes)), json.dumps(codes), extra)


J = "const b = pm.response.json();\n"


def refused(who, method, url, marker, body=None, label=''):
    code = 403 if who == 'user' else 401
    req('%s%s %s - %d' % (label, method, 'as a non-admin' if who == 'user' else 'anonymous', code), who, method, url,
        st(code, "pm.test('no data', () => pm.expect(pm.response.text()).to.not.include(%s));" % json.dumps(marker)), body=body)


def guards(method, url, marker, body=None, label=''):
    refused('user', method, url, marker, body, label)
    refused('anon', method, url, marker, body, label)


def err(code, text):
    return st(code, J + "pm.test('says why', () => pm.expect(b.error).to.include(%s));" % json.dumps(text))


# ---------------------------------------------------------------- setup
group('00 setup')
req('app password for the admin', 'admin-pw', 'GET', OCS + '/core/getapppassword?format=json',
    st(200, "pm.collectionVariables.set('rg_admin_token', pm.response.json().ocs.data.apppassword);"),
    pre="pm.collectionVariables.set('rg_run', String(Date.now()));")
req('app password for the non-admin', 'user-pw', 'GET', OCS + '/core/getapppassword?format=json',
    st(200, "pm.collectionVariables.set('rg_user_token', pm.response.json().ocs.data.apppassword);"))
req('the non-admin is no admin', 'user', 'GET', OCS + '/cloud/user?format=json',
    st(200, "pm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))
req('seed a client (OpenRegister objects API)', 'admin', 'POST', OR + '/objects/pipelinq/client',
    st(201, J + "pm.test('an id', () => pm.expect(b.id).to.be.a('string').and.not.empty);\npm.collectionVariables.set('rg_client', b.id);"),
    body={'name': 'Newman route-gaps klant {{rg_run}}', 'type': 'person', 'contactsUid': 'newman-rg-{{rg_run}}'})

# ---------------------------------------------------------------- note templates
group('01 note templates')
req('every template', 'admin', 'GET', API + '/note-templates',
    st(200, J + "pm.test('a list of templates', () => { pm.expect(b.results).to.be.an('array').that.is.not.empty; b.results.forEach(t => { ['id', 'name', 'for', 'kind', 'body'].forEach(k => pm.expect(t[k], k).to.be.a('string')); }); });\npm.collectionVariables.set('rg_tpl_all', JSON.stringify(b.results.map(t => t.id)));\npm.collectionVariables.set('rg_tpl_scope', (b.results.find(t => t.for !== 'all') || {for: 'lead'}).for);"))
req('for one scope: that scope and the general ones only', 'admin', 'GET', API + '/note-templates?for={{rg_tpl_scope}}',
    st(200, J + "const scope = pm.collectionVariables.get('rg_tpl_scope');\nconst all = JSON.parse(pm.collectionVariables.get('rg_tpl_all'));\npm.test('only general or this scope', () => b.results.forEach(t => pm.expect(['all', scope]).to.include(t.for)));\npm.test('a subset of every template', () => b.results.forEach(t => pm.expect(all).to.include(t.id)));"))
req('an unknown scope: the general ones only', 'admin', 'GET', API + '/note-templates?for=newman-no-such-scope',
    st(200, J + "pm.test('only general templates', () => b.results.forEach(t => pm.expect(t.for).to.eql('all')));"))
req('for=all is every template', 'admin', 'GET', API + '/note-templates?for=all',
    st(200, J + "pm.test('same as no scope', () => pm.expect(b.results.map(t => t.id)).to.eql(JSON.parse(pm.collectionVariables.get('rg_tpl_all'))));"))
guards('GET', API + '/note-templates', 'results')

# ---------------------------------------------------------------- holidays
group('02 holiday calendar (admin setting)')
req('upcoming holidays', 'admin', 'GET', API + '/settings/holidays',
    st(200, J + "pm.test('a calendar and its days', () => { pm.expect(b.calendar).to.be.a('string').and.not.empty; pm.expect(b.days).to.be.an('array'); });\n"
            "const today = new Date().toISOString().slice(0, 10);\n"
            "pm.test('each day dated, named and from today on', () => b.days.forEach(d => { pm.expect(d.date).to.match(/^\\d{4}-\\d{2}-\\d{2}$/); pm.expect(d.date >= today, d.date).to.eql(true); pm.expect(d.name).to.be.a('string').and.not.empty; pm.expect(d.kind).to.be.a('string'); }));\n"
            "pm.test('in date order', () => { const ds = b.days.map(d => d.date); pm.expect(ds).to.eql([...ds].sort()); });"))
guards('GET', API + '/settings/holidays', 'calendar')

# ---------------------------------------------------------------- lead score
LS = API + '/settings/lead-score'
group('03 lead score criteria (admin setting)')
req('read the criteria', 'admin', 'GET', LS,
    st(200, J + "pm.test('seven criteria, threshold, qualified from', () => { pm.expect(b.criteria).to.have.lengthOf(7); b.criteria.forEach(c => { pm.expect(c.id).to.be.a('string'); pm.expect(c.enabled).to.be.a('boolean'); pm.expect(c.points).to.be.a('number'); }); pm.expect(b.valueThreshold).to.be.a('number'); pm.expect(b.qualifiedFrom).to.be.a('number'); });\n"
            "pm.collectionVariables.set('rg_ls_orig', JSON.stringify({criteria: b.criteria, valueThreshold: b.valueThreshold, qualifiedFrom: b.qualifiedFrom}));"))
for name, body, why in (
        ('no list', {'criteria': 'x', 'valueThreshold': 1, 'qualifiedFrom': 1}, 'not a list'),
        ('an unknown criterion', {'criteria': [{'id': 'newman', 'enabled': True, 'points': 1}], 'valueThreshold': 1, 'qualifiedFrom': 1}, 'not one of the known'),
        ('points over 100', {'criteria': [{'id': 'value', 'enabled': True, 'points': 101}], 'valueThreshold': 1, 'qualifiedFrom': 1}, 'whole number from 0 to 100'),
        ('a negative threshold', {'criteria': [{'id': 'value', 'enabled': True, 'points': 1}], 'valueThreshold': -1, 'qualifiedFrom': 1}, 'value threshold'),
        ('qualified from over 100', {'criteria': [{'id': 'value', 'enabled': True, 'points': 1}], 'valueThreshold': 1, 'qualifiedFrom': 101}, 'Qualified from'),
        ('the criteria sent add up over 100', {'criteria': [{'id': 'value', 'enabled': True, 'points': 90}, {'id': 'largeValue', 'enabled': True, 'points': 20}], 'valueThreshold': 1, 'qualifiedFrom': 1}, 'more than 100'),
        ('criteria left out keep their defaults and push it over 100', {'criteria': [{'id': 'value', 'enabled': True, 'points': 30}, {'id': 'longDescription', 'enabled': True, 'points': 5}], 'valueThreshold': 12345, 'qualifiedFrom': 40}, 'more than 100')):
    req('%s - 400' % name, 'admin', 'PUT', LS, err(400, why), body=body)
req('the refusals stored nothing', 'admin', 'GET', LS,
    st(200, J + "pm.test('unchanged', () => pm.expect(JSON.stringify({criteria: b.criteria, valueThreshold: b.valueThreshold, qualifiedFrom: b.qualifiedFrom})).to.eql(pm.collectionVariables.get('rg_ls_orig')));"))
NEW = {'criteria': [{'id': 'value', 'enabled': True, 'points': 5}, {'id': 'largeValue', 'enabled': True, 'points': 20}, {'id': 'client', 'enabled': False, 'points': 15},
                    {'id': 'source', 'enabled': True, 'points': 15}, {'id': 'closeDateSoon', 'enabled': True, 'points': 10}, {'id': 'priority', 'enabled': True, 'points': 10},
                    {'id': 'longDescription', 'enabled': False, 'points': 5}], 'valueThreshold': 12345, 'qualifiedFrom': 40}
CHECK_NEW = ("pm.test('the new set', () => { pm.expect(b.valueThreshold).to.eql(12345); pm.expect(b.qualifiedFrom).to.eql(40); pm.expect(b.criteria.find(c => c.id === 'value').points).to.eql(5); pm.expect(b.criteria.find(c => c.id === 'client').enabled).to.eql(false); });")
req('save a set', 'admin', 'PUT', LS, st(200, J + CHECK_NEW + "\npm.test('scores are recalculated', () => pm.expect(['queued', 'on-next-save']).to.include(b.recalculation));"), body=NEW)
req('read it back', 'admin', 'GET', LS, st(200, J + CHECK_NEW))
req('a partial set within 100 keeps the others', 'admin', 'PUT', LS,
    st(200, J + "pm.test('value changed, the rest as stored', () => { pm.expect(b.criteria.find(c => c.id === 'value').points).to.eql(8); pm.expect(b.criteria.find(c => c.id === 'largeValue').points).to.eql(20); pm.expect(b.valueThreshold).to.eql(12345); });"),
    body={'criteria': [{'id': 'value', 'enabled': True, 'points': 8}], 'valueThreshold': 12345, 'qualifiedFrom': 40})
req('read the partial set back (not the defaults)', 'admin', 'GET', LS,
    st(200, J + "pm.test('stored as answered', () => { pm.expect(b.criteria.find(c => c.id === 'value').points).to.eql(8); pm.expect(b.valueThreshold).to.eql(12345); });"))
guards('GET', LS, 'criteria')
guards('PUT', LS, 'criteria', body={'criteria': [], 'valueThreshold': 0, 'qualifiedFrom': 0})
req('the refused writes changed nothing', 'admin', 'GET', LS, st(200, J + "pm.test('still ours', () => pm.expect(b.valueThreshold).to.eql(12345));"))
req('restore the original set', 'admin', 'PUT', LS,
    st(200, J + "pm.test('restored', () => pm.expect(JSON.stringify({criteria: b.criteria, valueThreshold: b.valueThreshold, qualifiedFrom: b.qualifiedFrom})).to.eql(pm.collectionVariables.get('rg_ls_orig')));"),
    body='{{rg_ls_orig}}')

# ---------------------------------------------------------------- client fields
CF = API + '/settings/client-fields'
group('04 own client fields (admin setting)')
req('the fields', 'admin', 'GET', CF, st(200, J + "pm.test('a list', () => pm.expect(b.fields).to.be.an('array'));\npm.collectionVariables.set('rg_cf_before', String(b.fields.length));"))
req('no label - 400', 'admin', 'POST', CF, err(400, 'label'), body={'type': 'text'})
req('an unknown type - 400', 'admin', 'POST', CF, err(400, 'Choose a type'), body={'label': 'Newman {{rg_run}}', 'type': 'colour'})
req('a choice with one option - 400', 'admin', 'POST', CF, err(400, 'options'), body={'label': 'Newman {{rg_run}}', 'type': 'choice', 'options': 'Rood'})
req('a name the client schema already has - 409', 'admin', 'POST', CF, err(409, 'already has a field'), body={'label': 'name', 'type': 'text'})
req('the refusals stored nothing', 'admin', 'GET', CF, st(200, J + "pm.test('same count', () => pm.expect(String(b.fields.length)).to.eql(pm.collectionVariables.get('rg_cf_before')));"))
req('add a choice field', 'admin', 'POST', CF,
    st(201, J + "pm.test('key from the label, options as a list', () => { pm.expect(b.key).to.match(/^newmanKleur/); pm.expect(b.type).to.eql('choice'); pm.expect(b.options).to.eql(['Rood', 'Groen']); });\npm.collectionVariables.set('rg_cf_key', b.key);"),
    body={'label': 'Newman kleur {{rg_run}}', 'type': 'choice', 'options': 'Rood, Groen'})
req('add a text field with a maximum length', 'admin', 'POST', CF,
    st(201, J + "pm.test('text with maxLength', () => { pm.expect(b.type).to.eql('text'); pm.expect(b.maxLength).to.eql(40); });\npm.collectionVariables.set('rg_cf_text', b.key);"),
    body={'label': 'Newman tekst {{rg_run}}', 'type': 'text', 'maxLength': 40})
req('the same label again - 409', 'admin', 'POST', CF, err(409, 'already has a field'), body={'label': 'Newman kleur {{rg_run}}', 'type': 'text'})
req('both are listed', 'admin', 'GET', CF,
    st(200, J + "const keys = b.fields.map(f => f.key);\npm.test('both keys', () => { pm.expect(keys).to.include(pm.collectionVariables.get('rg_cf_key')); pm.expect(keys).to.include(pm.collectionVariables.get('rg_cf_text')); });"))
req('no client uses it yet', 'admin', 'GET', CF + '/{{rg_cf_key}}/usage',
    st(200, J + "pm.test('count 0', () => { pm.expect(b.key).to.eql(pm.collectionVariables.get('rg_cf_key')); pm.expect(b.count).to.eql(0); });"))
req('the client schema refuses a value outside the options', 'admin', 'PUT', OR + '/objects/pipelinq/client/{{rg_client}}',
    st(400, "pm.test('the enum refusal', () => pm.expect(pm.response.text()).to.include('should be one of'));"),
    pre="const b = {name: 'Newman route-gaps klant ' + pm.collectionVariables.get('rg_run'), type: 'person', contactsUid: 'newman-rg-' + pm.collectionVariables.get('rg_run')};\nb[pm.collectionVariables.get('rg_cf_key')] = 'Paars';\npm.request.body.raw = JSON.stringify(b);", body='{}')
req('the seeded client takes a value', 'admin', 'PUT', OR + '/objects/pipelinq/client/{{rg_client}}',
    st(200, J + "pm.test('stored', () => pm.expect(b[pm.collectionVariables.get('rg_cf_key')]).to.eql('Rood'));"),
    pre="const b = {name: 'Newman route-gaps klant ' + pm.collectionVariables.get('rg_run'), type: 'person', contactsUid: 'newman-rg-' + pm.collectionVariables.get('rg_run')};\nb[pm.collectionVariables.get('rg_cf_key')] = 'Rood';\npm.request.body.raw = JSON.stringify(b);", body='{}')
req('one client uses it', 'admin', 'GET', CF + '/{{rg_cf_key}}/usage', st(200, J + "pm.test('count 1', () => pm.expect(b.count).to.eql(1));"))
req('usage of an unknown field - 404', 'admin', 'GET', CF + '/newmanNoSuchField/usage', err(404, 'does not exist'))
req('change label and options, the key stays', 'admin', 'PUT', CF + '/{{rg_cf_key}}',
    st(200, J + "pm.test('same key, new label and options', () => { pm.expect(b.key).to.eql(pm.collectionVariables.get('rg_cf_key')); pm.expect(b.label).to.eql('Newman kleur gewijzigd'); pm.expect(b.options).to.eql(['Rood', 'Groen', 'Blauw']); });"),
    body={'label': 'Newman kleur gewijzigd', 'type': 'choice', 'options': 'Rood, Groen, Blauw'})
req('the new option is accepted on a client', 'admin', 'PUT', OR + '/objects/pipelinq/client/{{rg_client}}',
    st(200, J + "pm.test('stored', () => pm.expect(b[pm.collectionVariables.get('rg_cf_key')]).to.eql('Blauw'));"),
    pre="const b = {name: 'Newman route-gaps klant ' + pm.collectionVariables.get('rg_run'), type: 'person', contactsUid: 'newman-rg-' + pm.collectionVariables.get('rg_run')};\nb[pm.collectionVariables.get('rg_cf_key')] = 'Blauw';\npm.request.body.raw = JSON.stringify(b);", body='{}')
req('change with an empty label - 400', 'admin', 'PUT', CF + '/{{rg_cf_key}}', err(400, 'label'), body={'label': '', 'type': 'choice'})
req('change an unknown field - 404', 'admin', 'PUT', CF + '/newmanNoSuchField', err(404, 'does not exist'), body={'label': 'x', 'type': 'date'})
req('the refused change stored nothing', 'admin', 'GET', CF,
    st(200, J + "pm.test('label as changed', () => pm.expect(b.fields.find(f => f.key === pm.collectionVariables.get('rg_cf_key')).label).to.eql('Newman kleur gewijzigd'));"))
guards('GET', CF, 'fields')
guards('POST', CF, 'key', body={'label': 'Newman inbreker', 'type': 'text'})
guards('GET', CF + '/{{rg_cf_key}}/usage', '"count":')
guards('PUT', CF + '/{{rg_cf_key}}', 'options', body={'label': 'Newman inbreker', 'type': 'text'})
guards('DELETE', CF + '/{{rg_cf_key}}', 'purge')
req('the refused writes changed nothing', 'admin', 'GET', CF,
    st(200, J + "const f = b.fields.find(x => x.key === pm.collectionVariables.get('rg_cf_key'));\npm.test('still there, still ours', () => { pm.expect(f.label).to.eql('Newman kleur gewijzigd'); pm.expect(b.fields.map(x => x.label)).to.not.include('Newman inbreker'); });"))
req('delete the choice field', 'admin', 'DELETE', CF + '/{{rg_cf_key}}',
    st(200, J + "pm.test('purge queued', () => { pm.expect(b.key).to.eql(pm.collectionVariables.get('rg_cf_key')); pm.expect(b.purge).to.eql('queued'); });"))
req('delete it again - 404', 'admin', 'DELETE', CF + '/{{rg_cf_key}}', err(404, 'does not exist'))
req('delete the text field', 'admin', 'DELETE', CF + '/{{rg_cf_text}}', st(200, J + "pm.test('purge queued', () => pm.expect(b.purge).to.eql('queued'));"))
req('neither is listed', 'admin', 'GET', CF,
    st(200, J + "const keys = b.fields.map(f => f.key);\npm.test('gone', () => { pm.expect(keys).to.not.include(pm.collectionVariables.get('rg_cf_key')); pm.expect(keys).to.not.include(pm.collectionVariables.get('rg_cf_text')); });\npm.test('back to the count before', () => pm.expect(String(b.fields.length)).to.eql(pm.collectionVariables.get('rg_cf_before')));"))

# ---------------------------------------------------------------- estimation scales
ES = API + '/settings/estimation-scales'
FIND = "const mine = b.scales.filter(s => s.scope === pm.collectionVariables.get('rg_es_scope'));\nconst a = mine.find(s => s.name === 'Newman maten');\nconst c = mine.find(s => s.name === 'Newman getallen');\n"
group('05 estimation scales (admin setting)')
req('the scales', 'admin', 'GET', ES, st(200, J + "pm.test('a list', () => pm.expect(b.scales).to.be.an('array'));"),
    pre="pm.collectionVariables.set('rg_es_scope', 'newman-' + pm.collectionVariables.get('rg_run'));")
req('no values - 400', 'admin', 'POST', ES, err(400, 'at least one value'), body={'name': 'Newman leeg', 'scope': '{{rg_es_scope}}', 'values': ' , '})
req('no scope - 400', 'admin', 'POST', ES, err(400, 'scope'), body={'name': 'Newman leeg', 'scope': '', 'values': '1,2'})
req('add a scale of sizes', 'admin', 'POST', ES, st(201), body={'name': 'Newman maten', 'scope': '{{rg_es_scope}}', 'values': 'S, M, L, 8'})
req('add a scale of numbers', 'admin', 'POST', ES, st(201), body={'name': 'Newman getallen', 'scope': '{{rg_es_scope}}', 'values': '1,2,3'})
req('both listed, off, with their points', 'admin', 'GET', ES,
    st(200, J + FIND + "pm.test('exactly the two, refused ones not stored', () => pm.expect(mine).to.have.lengthOf(2));\n"
            "pm.test('labels weigh by position, a number by itself', () => pm.expect(a.points).to.eql([{label: 'S', weight: 1}, {label: 'M', weight: 2}, {label: 'L', weight: 3}, {label: '8', weight: 8}]));\n"
            "pm.test('created off', () => { pm.expect(a.active).to.eql(false); pm.expect(c.active).to.eql(false); });\n"
            "pm.collectionVariables.set('rg_es_a', a.id); pm.collectionVariables.set('rg_es_c', c.id);"))
req('switch the sizes on', 'admin', 'PUT', ES + '/{{rg_es_a}}/active', st(200), body={'active': True})
req('a second active scale in the scope - 409', 'admin', 'PUT', ES + '/{{rg_es_c}}/active',
    st(409, J + "pm.test('names the active one', () => { pm.expect(b.error).to.include('already has an active scale'); pm.expect(b.blocking).to.eql('Newman maten'); });"), body={'active': True})
req('an unknown scale - 404', 'admin', 'PUT', ES + '/newman-no-such-scale/active', err(404, 'No such estimation scale'), body={'active': True})
req('only the sizes are on', 'admin', 'GET', ES, st(200, J + FIND + "pm.test('sizes on, numbers off', () => { pm.expect(a.active).to.eql(true); pm.expect(c.active).to.eql(false); });"))
req('switch the sizes off', 'admin', 'PUT', ES + '/{{rg_es_a}}/active', st(200), body={'active': False})
req('now the numbers can go on', 'admin', 'PUT', ES + '/{{rg_es_c}}/active', st(200), body={'active': True})
req('read back: numbers on, sizes off', 'admin', 'GET', ES, st(200, J + FIND + "pm.test('swapped', () => { pm.expect(a.active).to.eql(false); pm.expect(c.active).to.eql(true); });"))
guards('GET', ES, 'scales')
guards('POST', ES, 'Newman inbreker', body={'name': 'Newman inbreker', 'scope': '{{rg_es_scope}}', 'values': '1'})
guards('PUT', ES + '/{{rg_es_c}}/active', 'blocking', body={'active': False})
req('the refused writes changed nothing', 'admin', 'GET', ES,
    st(200, J + FIND + "pm.test('two scales, numbers still on', () => { pm.expect(mine).to.have.lengthOf(2); pm.expect(c.active).to.eql(true); });"))

# ---------------------------------------------------------------- single note delete
NOTES = API + '/notes/pipelinq_client/{{rg_client}}'
group('06 deleting one note')
req('note one on the client', 'admin', 'POST', NOTES, st(200, J + "pm.collectionVariables.set('rg_note_1', b.note.id);\npm.test('stored', () => pm.expect(b.note.message).to.eql('Newman notitie een'));"), body={'message': 'Newman notitie een'})
req('note two on the client', 'admin', 'POST', NOTES, st(200, J + "pm.collectionVariables.set('rg_note_2', b.note.id);"), body={'message': 'Newman notitie twee'})
req('as a non-admin - 403, note kept', 'user', 'DELETE', API + '/notes/single/{{rg_note_1}}', st(403, "pm.test('not deleted', () => pm.expect(pm.response.text()).to.not.include('success'));"))
req('anonymous - 401, note kept', 'anon', 'DELETE', API + '/notes/single/{{rg_note_1}}', st(401, "pm.test('not deleted', () => pm.expect(pm.response.text()).to.not.include('success'));"))
req('delete note one', 'admin', 'DELETE', API + '/notes/single/{{rg_note_1}}', st(200, J + "pm.test('deleted', () => pm.expect(b.success).to.eql(true));"))
req('only note two is left', 'admin', 'GET', NOTES,
    st(200, J + "const ids = b.notes.map(n => n.id);\npm.test('one gone, the other kept', () => { pm.expect(ids).to.not.include(pm.collectionVariables.get('rg_note_1')); pm.expect(ids).to.include(pm.collectionVariables.get('rg_note_2')); });"))
req('delete note one again - 403 not found', 'admin', 'DELETE', API + '/notes/single/{{rg_note_1}}', err(403, 'note not found'))
req('delete note two', 'admin', 'DELETE', API + '/notes/single/{{rg_note_2}}', st(200, J + "pm.test('deleted', () => pm.expect(b.success).to.eql(true));"))
req('no notes left', 'admin', 'GET', NOTES, st(200, J + "pm.test('empty', () => pm.expect(b.notes).to.eql([]));"))

# ---------------------------------------------------------------- SLA term
TERM = ("pm.test('a term or none', () => { if (b.term !== null) { pm.expect(b.term.policy).to.be.a('string'); pm.expect(['resolution', 'firstResponse', 'acknowledgement']).to.include(b.term.kind);"
        " pm.expect(b.term.duration).to.be.a('string'); pm.expect(b.term.calendar).to.be.a('string'); pm.expect(Date.parse(b.term.dueAt) > Date.now(), 'due in the future').to.eql(true); } });")
group('07 SLA term of a new request')
req('a request: the term the policy gives', 'admin', 'GET', API + '/sla/term?type=request', st(200, J + "pm.test('has a term key', () => pm.expect(b).to.have.property('term'));\n" + TERM))
req('a kind the SLA engine does not track: no term', 'admin', 'GET', API + '/sla/term?type=complaint', st(200, J + "pm.test('null', () => pm.expect(b.term).to.eql(null));"))
req('no type: no term', 'admin', 'GET', API + '/sla/term', st(200, J + "pm.test('null', () => pm.expect(b.term).to.eql(null));"))
guards('GET', API + '/sla/term?type=request', 'term')

# ---------------------------------------------------------------- teardown
group('99 teardown')
req('delete the estimation scales', 'admin', 'DELETE', OR + '/objects/pipelinq/estimationScale/{{rg_es_a}}', st([200, 204]))
req('delete the second scale', 'admin', 'DELETE', OR + '/objects/pipelinq/estimationScale/{{rg_es_c}}', st([200, 204]))
req('delete the seeded client', 'admin', 'DELETE', OR + '/objects/pipelinq/client/{{rg_client}}', st([200, 204]))
req('revoke the non-admin app password', 'user', 'DELETE', OCS + '/core/apppassword?format=json', st(200))
req('revoke the admin app password', 'admin', 'DELETE', OCS + '/core/apppassword?format=json', st(200))

coll = {'info': {'name': 'pipelinq-api-route-gaps', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    'description': 'The pipelinq API routes no CI-run collection reached on 10 Dec 2026: note templates (scope filter), the holiday calendar, the lead score criteria (every refusal, a partial set that would be stored over 100 refused, save + read back, original restored), own client fields (refusals, add, usage counted on a seeded client, the client schema enforces the options, change, delete + purge), estimation scales (one active per scope, 409 naming the active one), deleting one note, and the SLA term of a new request. Each admin route also refuses a non-admin (403) and an anonymous caller (401) without data. Seeds a client through the OpenRegister objects API and per-run labels/scope; teardown removes them. Generated by gen_pq_gaps.py (cov-newman-5).'},
    'item': items,
    'variable': [{'key': k, 'value': ''} for k in ('rg_run', 'rg_admin_token', 'rg_user_token', 'rg_client', 'rg_tpl_all', 'rg_tpl_scope', 'rg_ls_orig', 'rg_cf_before', 'rg_cf_key', 'rg_cf_text',
                                                     'rg_es_scope', 'rg_es_a', 'rg_es_c', 'rg_note_1', 'rg_note_2')]}
out = os.path.join(sys.argv[1], 'tests/newman/pipelinq-api-route-gaps.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n'); print(out, sum(len(f['item']) for f in items), 'requests')
