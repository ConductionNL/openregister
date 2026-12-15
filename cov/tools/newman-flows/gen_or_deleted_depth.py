"""openregister-api-deleted-depth (cb-2, 15 Dec 2026): the deleted-objects (recycle bin) routes with real soft-deleted objects.
BEFORE: /api/deleted had guards only (anonymous/user refusals, an unknown id) and the single restore; no request listed a seeded
deleted object, paged or filtered it, read the statistics and top deleters of a delete, previewed a restore or a destruction,
read the destruction record, was refused a purge inside the recovery window, bulk-purged, or bulk-restored.
Seeds a register + schema + three objects and deletes them. Statistics are global, so they are asserted as deltas over a
reading taken before the seed. Window: retention is instance-wide (default 730 days), so only 'not lapsed' and
'days remaining <= retention' are asserted. Everything created is removed again.
usage: python3 gen_or_deleted_depth.py <openregister checkout>
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from flowlib import req, t, status  # noqa: E402
repo = sys.argv[1]
AD = ('{{username}}', '{{password}}')
A = '/index.php/apps/openregister'
V = lambda k: "pm.collectionVariables.get('%s')" % k
SET = lambda k, e: "pm.collectionVariables.set('%s', %s);" % (k, e)


def adm(name, m, p, tests, body=None, pre=None):
    return req(name, m, A + p, tests, who=AD, body=body, pre=pre)


def body_has(*lines):
    return ["const b = pm.response.json();"] + list(lines)


KEYS = "pm.collectionVariables.set('dl_slug', 'deldepth' + Date.now());"
setup = [
    adm('setup: random slug', 'GET', '/api/health', status(200), pre=KEYS),
    adm('setup: reading of the statistics before the seed', 'GET', '/api/deleted/statistics',
        status(200) + t('kept', "const b = pm.response.json();", SET('dl_base_total', 'b.totalDeleted'), SET('dl_base_today', 'b.deletedToday'),
                        "pm.expect(b.totalDeleted).to.be.a('number');")),
    adm('setup: register', 'POST', '/api/registers', status(201) + t('id', "const b = pm.response.json();", SET('dl_reg', 'String(b.id)')), body={'title': 'deleted depth', 'slug': '{{dl_slug}}'}),
    adm('setup: schema', 'POST', '/api/schemas', status(201) + t('id', "const b = pm.response.json();", SET('dl_schema', 'String(b.id)')),
        body={'title': 'deleted depth', 'slug': '{{dl_slug}}-s', 'properties': {'name': {'type': 'string'}}}),
    adm('setup: the register carries the schema', 'PUT', '/api/registers/{{dl_reg}}', status(200), body={'title': 'deleted depth', 'slug': '{{dl_slug}}', 'schemas': ['{{dl_schema}}']}),
]
for n in (1, 2, 3):
    setup.append(adm('setup: object %d' % n, 'POST', '/api/objects/{{dl_reg}}/{{dl_schema}}', status(201) + t('id', "const b = pm.response.json();", SET('dl_o%d' % n, 'b.id')), body={'name': 'del-%d' % n}))
for n in (1, 2, 3):
    setup.append(adm('setup: delete object %d' % n, 'DELETE', '/api/objects/{{dl_reg}}/{{dl_schema}}/{{dl_o%d}}' % n, status(204)))

LIST = '/api/deleted?register={{dl_reg}}&schema={{dl_schema}}'
reads = [
    adm('statistics count the three deletes over the reading before', 'GET', '/api/deleted/statistics',
        status(200) + t('plus three', *body_has("pm.expect(b.totalDeleted).to.eql(%s + 3);" % V('dl_base_total'), "pm.expect(b.deletedToday).to.eql(%s + 3);" % V('dl_base_today'),
                                               "pm.expect(b.deletedThisWeek).to.be.at.least(3);", "pm.expect(b.oldestDays).to.be.a('number');"))),
    adm('top deleters name the admin with at least the three', 'GET', '/api/deleted/top-deleters',
        status(200) + t('admin on the list', "const b = pm.response.json();", "const row = b.find(r => r.user === 'admin');", "pm.expect(row).to.be.an('object');", "pm.expect(row.count).to.be.at.least(3);")),
    adm('the list filtered on register and schema holds exactly the three', 'GET', LIST,
        status(200) + t('three rows', *body_has("pm.expect(b.total).to.eql(3);", "pm.expect(b.results).to.have.lengthOf(3);", "pm.expect(b.page).to.eql(1);", "pm.expect(b.pages).to.eql(1);",
                                               "pm.expect(b.results.map(r => r.name).sort()).to.eql(['del-1', 'del-2', 'del-3']);", "pm.expect(b.results.map(r => r.id)).to.have.members([%s, %s, %s]);" % (V('dl_o1'), V('dl_o2'), V('dl_o3')),
                                               "pm.expect(b.syncWatermark).to.be.a('string');"))),
    adm('a register that does not exist is a 404 naming the parameter', 'GET', '/api/deleted?register=no-such-register',
        status(404) + t('says why', *body_has("pm.expect(b.error).to.eql('Unknown register');", "pm.expect(b.parameter).to.eql('register');"))),
    adm('a schema that does not exist is a 404 naming the parameter', 'GET', '/api/deleted?schema=no-such-schema',
        status(404) + t('says why', *body_has("pm.expect(b.error).to.eql('Unknown schema');", "pm.expect(b.parameter).to.eql('schema');"))),
    adm('deletedSince that is not ISO 8601 is a 400 naming the parameter', 'GET', '/api/deleted?deletedSince=yesterday',
        status(400) + t('says why', *body_has("pm.expect(b.parameter).to.eql('deletedSince');", "pm.expect(b.error).to.include('must be an ISO 8601 date-time');"))),
    adm('deletedSince in the past keeps the three', 'GET', LIST + '&deletedSince=2000-01-01T00:00:00%2B00:00', status(200) + t('three', "pm.expect(pm.response.json().total).to.eql(3);")),
    adm('deletedSince in the future leaves none', 'GET', LIST + '&deletedSince=2999-01-01T00:00:00%2B00:00', status(200) + t('none', *body_has("pm.expect(b.total).to.eql(0);", "pm.expect(b.results).to.eql([]);"))),
    adm('page 2 of 2 per page carries the third row', 'GET', LIST + '&limit=2&page=2',
        status(200) + t('last page', *body_has("pm.expect(b.total).to.eql(3);", "pm.expect(b.pages).to.eql(2);", "pm.expect(b.page).to.eql(2);", "pm.expect(b.limit).to.eql(2);", "pm.expect(b.offset).to.eql(2);", "pm.expect(b.results).to.have.lengthOf(1);"))),
    adm('page 1 of 2 per page carries two rows', 'GET', LIST + '&limit=2&page=1',
        status(200) + t('first page', *body_has("pm.expect(b.total).to.eql(3);", "pm.expect(b.results).to.have.lengthOf(2);"))),
    adm('restore preview of a deleted object names it as the root', 'GET', '/api/deleted/{{dl_o1}}/restore-preview',
        status(200) + t('preview shape', *body_has("pm.expect(b.root).to.eql(%s);" % V('dl_o1'), "pm.expect(b.restore).to.be.an('array');", "pm.expect(b.relink).to.be.an('array');", "pm.expect(b.gone).to.be.an('array');",
                                                  "pm.expect(b.already).to.be.an('array');", "pm.expect(b.forbidden.count).to.eql(0);"))),
    adm('restore preview of an unknown id is 404', 'GET', '/api/deleted/no-such-object/restore-preview', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Object not found');")),
    adm('destruction preview: destroyable, recovery window open and not lapsed', 'GET', '/api/deleted/{{dl_o1}}/destruction-preview',
        status(200) + t('window open', *body_has("pm.expect(b.objectUuid).to.eql(%s);" % V('dl_o1'), "pm.expect(b.preview.destroyable).to.eql(true);", "pm.expect(b.deletionWindow.lapsed).to.eql(false);",
                                                "pm.expect(b.deletionWindow.daysRemaining).to.be.within(1, b.deletionWindow.retentionDays);", "pm.expect(b.deletionWindow.retentionSource).to.be.a('string');",
                                                "pm.expect(b.deletionWindow.deletedAt).to.be.a('string');", "pm.expect(b.deletionWindow.destroyableFrom).to.be.a('string');", "pm.expect(b.clocks.legalHold).to.eql(false);"))),
    adm('destruction preview of an unknown id is 404', 'GET', '/api/deleted/no-such-object/destruction-preview', status(404) + t('says why', "pm.expect(pm.response.json().error).to.eql('Object not found');")),
    adm('destruction record of an object that was never destroyed is empty', 'GET', '/api/deleted/{{dl_o1}}/destruction',
        status(200) + t('no record', *body_has("pm.expect(b.objectUuid).to.eql(%s);" % V('dl_o1'), "pm.expect(b.total).to.eql(0);", "pm.expect(b.results).to.eql([]);"))),
]
purge = [
    adm('purging one inside the recovery window is refused 409 with the rule', 'DELETE', '/api/deleted/{{dl_o3}}',
        status(409) + t('refused', *body_has("pm.expect(b.error).to.eql('DESTRUCTION_REFUSED');", "pm.expect(b.rule).to.eql('recovery-window-open');", "pm.expect(b.message).to.include('can still be restored until');", "pm.expect(b.detail).to.eql(b.message);"))),
    adm('the refused purge left it in the bin', 'GET', LIST, status(200) + t('still three', "pm.expect(pm.response.json().total).to.eql(3);")),
    adm('bulk purge inside the window destroys nothing and counts the unknown id', 'DELETE', '/api/deleted',
        status(200) + t('nothing destroyed', *body_has("pm.expect(b.success).to.eql(true);", "pm.expect(b.deleted).to.eql(0);", "pm.expect(b.failed).to.eql(2);", "pm.expect(b.notFound).to.eql(1);",
                                                      "pm.expect(b.message).to.eql('Permanently deleted 0 objects, 2 failed (1 not found)');")),
        body={'ids': ['{{dl_o2}}', 'no-such-object']}),
    adm('bulk purge without ids is 400', 'DELETE', '/api/deleted', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('No object IDs provided');"), body={}),
    adm('bulk restore without ids is 400', 'POST', '/api/deleted/restore', status(400) + t('says why', "pm.expect(pm.response.json().error).to.eql('No object IDs provided');"), body={}),
    adm('bulk restore brings back the known one and counts the unknown id', 'POST', '/api/deleted/restore',
        status(200) + t('one restored', *body_has("pm.expect(b.success).to.eql(true);", "pm.expect(b.restored).to.eql(1);", "pm.expect(b.failed).to.eql(1);", "pm.expect(b.notFound).to.eql(1);",
                                                 "pm.expect(b.message).to.eql('Restored 1 objects, 1 failed (1 not found)');")),
        body={'ids': ['{{dl_o1}}', 'no-such-object']}),
    adm('the restored object is live again with its data', 'GET', '/api/objects/{{dl_reg}}/{{dl_schema}}/{{dl_o1}}', status(200) + t('back', "pm.expect(pm.response.json().name).to.eql('del-1');")),
    adm('the bin now holds two and the statistics follow', 'GET', LIST, status(200) + t('two rows', *body_has("pm.expect(b.total).to.eql(2);", "pm.expect(b.results.map(r => r.name).sort()).to.eql(['del-2', 'del-3']);"))),
    adm('statistics: plus two over the reading before', 'GET', '/api/deleted/statistics', status(200) + t('plus two', "pm.expect(pm.response.json().totalDeleted).to.eql(%s + 2);" % V('dl_base_total'))),
    adm('restoring one that is live again fails and says so', 'POST', '/api/deleted/restore',
        status(200) + t('failed', *body_has("pm.expect(b.restored).to.eql(0);", "pm.expect(b.failed).to.eql(1);", "pm.expect(b.notFound).to.eql(0);", "pm.expect(b.message).to.eql('Restored 0 objects, 1 failed');")), body={'ids': ['{{dl_o1}}']}),
]
clean = [
    adm('teardown: delete the restored object', 'DELETE', '/api/objects/{{dl_reg}}/{{dl_schema}}/{{dl_o1}}', status(204)),
    adm('teardown: delete the schema', 'DELETE', '/api/schemas/{{dl_schema}}', status(200)),
    adm('teardown: delete the register', 'DELETE', '/api/registers/{{dl_reg}}', status(200)),
]
F = lambda n, i: {'name': n, 'item': i}
col = {'info': {'_postman_id': 'or-api-deleted-depth-2026-12-15', 'name': 'OpenRegister deleted objects depth',
        'description': 'The recycle-bin routes with real soft-deleted objects: statistics deltas, top deleters, filtered and paged list, restore and destruction previews, destruction record, the purge refused inside the recovery window (single and bulk), bulk restore with an unknown id, restore of a live object. Seeds and removes its own register, schema and objects.',
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'auth': {'type': 'basic', 'basic': [{'key': 'username', 'value': '{{username}}', 'type': 'string'}, {'key': 'password', 'value': '{{password}}', 'type': 'string'}]},
    'variable': [{'key': k, 'value': v, 'type': 'string'} for k, v in [('baseUrl', 'http://localhost'), ('base_url', 'http://localhost'), ('username', 'admin'), ('password', 'admin')]],
    'item': [F('00 - Setup', setup), F('01 - Reads', reads), F('02 - Purge and restore', purge), F('03 - Cleanup', clean)]}
out = os.path.join(repo, 'tests/integration/openregister-api-deleted-depth.postman_collection.json')
json.dump(col, open(out, 'w'), indent='\t'); print(out)
