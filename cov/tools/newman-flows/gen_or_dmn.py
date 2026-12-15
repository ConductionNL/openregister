"""openregister-api-dmn-interchange-depth (cb-3, 15 Dec 2026): DMN 1.3 interchange of stored decision tables
(GET /api/decision-tables/{id}/dmn, POST /api/decision-tables/import/dmn) and the CMMN export of a case plan
(GET /api/cases/{objectUuid}/cmmn). BEFORE: 1 request each (reach collections only).
Import: JSON body {xml}, a raw application/xml body, success 201 with the mapped table + a report, the key must match
^[a-z0-9][a-z0-9._-]*$ (a camelCase decision id is a 422 from the schema), a second import of the same key is 409, an export read back
by key and by uuid, a re-import of an exported file is 409 (round trip keeps the key), every refusal (empty, not well-formed, wrong root,
no decision, unknown `decision`, hit policy outside the evaluator's five, cell that cannot run) 422 with the reason in report.refusals.
Anonymous 401. A non-admin imports and exports too (NoAdminRequired). Unknown table 404, unknown case plan 404.
Creates one non-admin user and three decision tables, removes them.
usage: python3 gen_or_dmn.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}'); US = ('{{dm_user}}', '{{dm_pass}}')
A = '/index.php/apps/openregister/api'
NS = 'https://www.omg.org/spec/DMN/20191111/MODEL/'


def dmn(key='{{dm_key}}', hit='FIRST', cell='&lt; 2', decision=True):
    d = ('<decision id="%s" name="Parcel carrier"><decisionTable id="dt" hitPolicy="%s">'
         '<input id="i1" label="Weight"><inputExpression id="ie1" typeRef="double"><text>weight</text></inputExpression></input>'
         '<input id="i2" label="Country"><inputExpression id="ie2" typeRef="string"><text>country</text></inputExpression></input>'
         '<output id="o1" label="Carrier" name="carrier" typeRef="string"/><output id="o2" label="Days" name="days" typeRef="integer"/>'
         '<rule id="r_light"><description>Letterbox parcels</description><inputEntry id="u1"><text>%s</text></inputEntry><inputEntry id="u2"><text>-</text></inputEntry>'
         '<outputEntry id="l1"><text>"letterbox"</text></outputEntry><outputEntry id="l2"><text>2</text></outputEntry></rule>'
         '<rule id="r_heavy"><inputEntry id="u3"><text>&gt;= 2</text></inputEntry><inputEntry id="u4"><text>"NL","BE"</text></inputEntry>'
         '<outputEntry id="l3"><text>"freight"</text></outputEntry><outputEntry id="l4"><text>3</text></outputEntry></rule>'
         '</decisionTable></decision>') % (key, hit, cell) if decision else ''
    return '<?xml version="1.0" encoding="UTF-8"?><definitions xmlns="%s" id="defs" name="DRD" namespace="http://example.org/dmn">%s</definitions>' % (NS, d)


def imp(name, xml, tests, who=AD, extra=None):
    body = {'xml': xml}
    if extra:
        body.update(extra)
    return req(name, 'POST', A + '/decision-tables/import/dmn', tests, who=who, body=body)


def refused(name, xml, reason_part, extra=None, element=None):
    chk = ["const b = pm.response.json();", "pm.expect(b.error).to.eql('The DMN file was not imported.');", "pm.expect(b.report.refusals).to.be.an('array').with.lengthOf(1);",
           "pm.expect(b.report.refusals[0].reason).to.include(%s);" % json.dumps(reason_part)]
    if element:
        chk.append("pm.expect(b.report.refusals[0].element).to.eql(%s);" % json.dumps(element))
    return imp(name, xml, status(422) + t('refusal names why', *chk), extra=extra)


KEYS = ("pm.collectionVariables.set('dm_key', 'dmnd-' + Date.now());\npm.collectionVariables.set('dm_key_u', 'dmnu-' + Date.now());\n"
        "pm.collectionVariables.set('dm_key_raw', 'dmnr-' + Date.now());\npm.collectionVariables.set('dm_user', 'dmndepth' + Date.now());\n"
        "pm.collectionVariables.set('dm_pass', 'Dm-' + Date.now() + '-Xy9!');")
setup = [
    req('setup: random names', 'GET', A + '/health', status(200), who=AD, pre=KEYS),
    req('setup: create a non-admin user', 'POST', '/ocs/v2.php/cloud/users?format=json', status(200), who=AD, body={'userid': '{{dm_user}}', 'password': '{{dm_pass}}'}),
]
anon = [
    req('export: anonymous -> 401', 'GET', A + '/decision-tables/nothing/dmn', status(401), who=None),
    req('import: anonymous -> 401', 'POST', A + '/decision-tables/import/dmn', status(401), who=None, body={'xml': dmn()}),
    req('cmmn export: anonymous -> 401', 'GET', A + '/cases/nothing/cmmn', status(401), who=None),
]
NOT_FOUND = lambda p, tag: req('export of an unknown table -> 404 names it (%s)' % tag, 'GET', A + '/decision-tables/' + p + '/dmn',
                               status(404) + t('says which', "pm.expect(pm.response.json().error).to.eql('No decision table: %s');" % p), who=AD if tag == 'admin' else US)
imports = [
    NOT_FOUND('no-such-table-zz', 'admin'), NOT_FOUND('no-such-table-zz', 'a non-admin'),
    imp('import: empty body -> 422, file is not well-formed', '', status(422) + t('refusal', "const b = pm.response.json();", "pm.expect(b.error).to.eql('The DMN file was not imported.');",
        "pm.expect(b.report.refusals[0]).to.eql({element: 'document', reason: 'The file is not well-formed XML.'});")),
    imp('import: broken XML -> 422', 'garbage <', status(422) + t('refusal', "pm.expect(pm.response.json().report.refusals[0].reason).to.eql('The file is not well-formed XML.');")),
    refused('import: wrong root element -> 422 names the root', '<not-dmn/>', 'Not a DMN 1.3 document: the root must be definitions', element='not-dmn'),
    refused('import: no decision in the file -> 422', dmn(decision=False), 'The file holds no decision.', element='definitions'),
    refused('import: a hit policy the evaluator does not run -> 422', dmn(key='dmnh', hit='RULE ORDER'), 'The hit policy RULE ORDER is not one the evaluator runs', element='decisionTable@hitPolicy'),
    refused('import: a cell that cannot run -> 422 names rule and column', dmn(key='dmnc', cell='this is ( not valid'), 'rule r_light, column "weight"', element='decisionTable'),
    refused('import: `decision` names none in the file -> 422', dmn(key='dmnd'), 'No decision has the id or name "zzz".', extra={'decision': 'zzz'}, element='definitions'),
    imp('import: a camelCase decision id breaks the key pattern -> 422', dmn(key='parcelCarrier'), status(422) + t('schema says why', "const b = pm.response.json();",
        "pm.expect(b.error).to.include(\"Property 'key' should match pattern\");", "pm.expect(b.error).to.include('parcelCarrier');", "pm.expect(b.report.refusals).to.be.an('array').that.is.empty;")),
    req('import: a decision table is created (201) with the mapped columns and rules', 'POST', A + '/decision-tables/import/dmn', status(201) + t('table + report',
        "const b = pm.response.json();", "pm.expect(b.uuid).to.match(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/);", "pm.collectionVariables.set('dm_uuid', b.uuid);",
        "pm.expect(b.table.key).to.eql(pm.collectionVariables.get('dm_key'));", "pm.expect(b.table.name).to.eql('Parcel carrier');", "pm.expect(b.table.hitPolicy).to.eql('FIRST');",
        "pm.expect(b.table.inputs).to.eql([{name: 'weight', type: 'number'}, {name: 'country', type: 'string'}]);",
        "pm.expect(b.table.outputs).to.eql([{name: 'carrier', type: 'string'}, {name: 'days', type: 'integer'}]);",
        "pm.expect(b.table.rules).to.have.lengthOf(2);", "pm.expect(b.table.rules[0].id).to.eql('r_light');", "pm.expect(b.table.rules[0].description).to.eql('Letterbox parcels');",
        "pm.expect(b.table.rules[0].inputEntries).to.eql(['< 2', '']);", "pm.expect(b.table.rules[0].outputEntries).to.eql(['letterbox', 2]);",
        "pm.expect(b.table.rules[1].inputEntries).to.eql(['>= 2', 'in (\"NL\", \"BE\")']);", "pm.expect(b.table.rules[1].outputEntries).to.eql(['freight', 3]);",
        "pm.expect(b.report.refusals).to.be.an('array').that.is.empty;"), who=AD, body='{"xml": %s}' % json.dumps(dmn())),
    imp('import: the same key again -> 409 names the key', dmn(), status(409) + t('clash', "const b = pm.response.json();",
        "pm.expect(b.error).to.eql('A decision table with the key \"' + pm.collectionVariables.get('dm_key') + '\" already exists; change the decision id or update that table.');",
        "pm.expect(b.report.refusals).to.be.an('array').that.is.empty;")),
    req('export by key: the DMN file with the table inside', 'GET', A + '/decision-tables/{{dm_key}}/dmn', status(200) + t('xml download', "const x = pm.response.text();",
        "pm.expect(x).to.include('<definitions xmlns=\"https://www.omg.org/spec/DMN/20191111/MODEL/\"');", "pm.expect(x).to.include('<decision id=\"' + pm.collectionVariables.get('dm_key') + '\" name=\"Parcel carrier\">');",
        "pm.expect(x).to.include('<decisionTable id=\"' + pm.collectionVariables.get('dm_key') + '-table\" hitPolicy=\"FIRST\">');", "pm.expect(x).to.include('Letterbox parcels');",
        "pm.expect((x.match(/<rule /g) || []).length).to.eql(2);", "pm.expect((x.match(/<input /g) || []).length).to.eql(2);", "pm.expect((x.match(/<output /g) || []).length).to.eql(2);",
        "pm.expect(pm.response.headers.get('Content-Type')).to.include('application/xml');",
        "pm.expect(pm.response.headers.get('Content-Disposition')).to.include(pm.collectionVariables.get('dm_key') + '.dmn');", "pm.collectionVariables.set('dm_export', x);"), who=AD),
    req('export by uuid: the same table', 'GET', A + '/decision-tables/{{dm_uuid}}/dmn', status(200) + t('same decision', "pm.expect(pm.response.text()).to.include('<decision id=\"' + pm.collectionVariables.get('dm_key') + '\"');",
        "pm.expect(pm.response.headers.get('Content-Disposition')).to.include(pm.collectionVariables.get('dm_key') + '.dmn');"), who=AD),
    req('export: a non-admin reads the table too', 'GET', A + '/decision-tables/{{dm_key}}/dmn', status(200) + t('xml', "pm.expect(pm.response.text()).to.include('<decision id=\"' + pm.collectionVariables.get('dm_key') + '\"');"), who=US),
    req('round trip: importing the exported file again -> 409 (the file keeps the key)', 'POST', A + '/decision-tables/import/dmn', status(409) + t('clash',
        "const b = pm.response.json();", "pm.expect(b.error).to.include('already exists');", "pm.expect(b.error).to.include(pm.collectionVariables.get('dm_key'));"), who=AD,
        body='{"xml": ""}', pre="pm.request.body.raw = JSON.stringify({xml: pm.collectionVariables.get('dm_export')});"),
    req('import: a non-admin may import (201), the key is theirs', 'POST', A + '/decision-tables/import/dmn', status(201) + t('created', "const b = pm.response.json();",
        "pm.expect(b.table.key).to.eql(pm.collectionVariables.get('dm_key_u'));", "pm.collectionVariables.set('dm_uuid_u', b.uuid);", "pm.expect(b.table.rules).to.have.lengthOf(2);"), who=US,
        body='{"xml": %s}' % json.dumps(dmn(key='{{dm_key_u}}'))),
    req('import: a raw application/xml body works as well (201)', 'POST', A + '/decision-tables/import/dmn', status(201) + t('created', "const b = pm.response.json();",
        "pm.expect(b.table.key).to.eql(pm.collectionVariables.get('dm_key_raw'));", "pm.collectionVariables.set('dm_uuid_raw', b.uuid);", "pm.expect(b.table.inputs).to.have.lengthOf(2);"), who=AD,
        body=dmn(key='{{dm_key_raw}}')),
    req('export: the raw-imported table reads back by key', 'GET', A + '/decision-tables/{{dm_key_raw}}/dmn', status(200) + t('xml', "pm.expect(pm.response.text()).to.include('<decision id=\"' + pm.collectionVariables.get('dm_key_raw') + '\"');"), who=AD),
]
cmmn = []
for who, tag in ((AD, 'admin'), (US, 'a non-admin')):
    cmmn += [
        req('cmmn export of an unknown object -> 404 (%s)' % tag, 'GET', A + '/cases/no-such-object-zz/cmmn', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Not found');"), who=who),
        req('cmmn export of a well-formed unknown uuid -> 404 (%s)' % tag, 'GET', A + '/cases/00000000-0000-0000-0000-000000000000/cmmn', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Not found');"), who=who),
    ]
OBJ = A + '/objects/decision-tables/decision-table/'
clean = [req('teardown: delete %s' % n, 'DELETE', OBJ + '{{%s}}' % v, status(204, 404), who=AD) for n, v in (('admin import', 'dm_uuid'), ('non-admin import', 'dm_uuid_u'), ('raw import', 'dm_uuid_raw'))] + [
    req('teardown: the deleted table is gone from the export', 'GET', A + '/decision-tables/{{dm_key}}/dmn', status(404) + t('says which', "pm.expect(pm.response.json().error).to.eql('No decision table: ' + pm.collectionVariables.get('dm_key'));"), who=AD),
    req('teardown: delete the user', 'DELETE', '/ocs/v2.php/cloud/users/{{dm_user}}?format=json', status(200), who=AD)]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-dmn-interchange-depth-2026-12-15', 'name': 'OpenRegister DMN interchange depth',
        'description': 'DMN 1.3 import/export of stored decision tables and the CMMN export of a case plan: anonymous 401, every import refusal with its reason, key clash 409, round trip, non-admin allowed, raw XML body. Creates and removes one non-admin user and three decision tables.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')] + [(x, '') for x in ('dm_user', 'dm_pass', 'dm_key', 'dm_key_u', 'dm_key_raw', 'dm_uuid', 'dm_uuid_u', 'dm_uuid_raw', 'dm_export')]],
    'item': [F('00 - Setup', setup), F('01 - Anonymous', anon), F('02 - Import and export', imports), F('03 - CMMN export', cmmn), F('04 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-dmn-interchange-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
