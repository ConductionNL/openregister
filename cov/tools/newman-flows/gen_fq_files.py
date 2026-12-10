"""filinq-api-file-flows: the per-file routes (fileId \\d+) on seeded files.

Usage: python3 gen_fq_files.py <filinq checkout>
Writes tests/integration/filinq-api-file-flows.postman_collection.json.
"""
import json, sys, os
sys.path.insert(0, os.path.dirname(__file__))
from pdf import minimal_pdf

API = '{{base_url}}/index.php/apps/filinq/api'
DAV = '{{base_url}}/remote.php/dav/files/{{admin_user}}/{{ff_folder}}'
USER, UPASS = 'newman-ff-user', 'NewmanFf-Pass-2026x'
items = []
folder = None

def auth(who):
    if who == 'anon':
        return {'type': 'noauth'}
    if who == 'admin-pw':
        u, p = '{{admin_user}}', '{{admin_password}}'
    elif who == 'user-pw':
        u, p = '{{ff_user}}', '{{ff_password}}'
    else:
        u, p = ('{{admin_user}}', '{{ff_admin_token}}') if who == 'admin' else ('{{ff_user}}', '{{ff_user_token}}')
    return {'type': 'basic', 'basic': [{'key': 'username', 'value': u, 'type': 'string'}, {'key': 'password', 'value': p, 'type': 'string'}]}

def req(name, who, method, url, tests, body=None, raw=None, headers=None, pre=None):
    h = [{'key': 'OCS-APIRequest', 'value': 'true'}]
    r = {'method': method, 'header': h, 'url': url, 'auth': auth(who)}
    if body is not None:
        h.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': json.dumps(body)}
    if raw is not None:
        r['body'] = {'mode': 'raw', 'raw': raw}
    for k, v in (headers or {}).items():
        h.append({'key': k, 'value': v})
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip().split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip().split('\n')}})
    folder['item'].append({'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'event': ev, 'request': r})

def group(name):
    global folder
    folder = {'name': name, 'item': []}
    items.append(folder)

def status(code, extra=''):
    codes = code if isinstance(code, list) else [code]
    return ("pm.test('status %s', () => pm.expect(pm.response.code).to.be.oneOf(%s));\n" % ('/'.join(map(str, codes)), json.dumps(codes))) + extra

JSONB = "const b = pm.response.json();\n"
ERR = JSONB + "pm.test('error says why', () => { pm.expect(b.error).to.be.a('string').and.not.empty; });\n"

def refusals(label, method, path, body=None, user_code=404, user_msg="File not found"):
    """Non-admin (the file is not in their folder) and anonymous must be refused and get no data."""
    req(label + ' - other user refused', 'user', method, API + path,
        status(user_code, ERR + ("pm.test('names the refusal', () => pm.expect(b.error).to.eql(%s));\n" % json.dumps(user_msg) if user_msg else '')
               + "pm.test('no file data', () => { pm.expect(b).to.not.have.property('fileId'); pm.expect(b).to.not.have.property('report'); });"),
        body=body)
    req(label + ' - anonymous refused', 'anon', method, API + path,
        status(401, "pm.test('no file data', () => { const t = pm.response.text(); pm.expect(t).to.not.include('ff-letter'); pm.expect(t).to.not.include('fileId'); });"),
        body=body)

# ---------------------------------------------------------------- setup
group('00 setup')
req('create other user', 'admin-pw', 'POST', '{{base_url}}/ocs/v2.php/cloud/users?format=json',
    "pm.test('user exists', () => pm.expect(pm.response.code).to.be.oneOf([200, 400]));",
    body={'userid': USER, 'password': UPASS},
    pre="pm.collectionVariables.set('ff_user', '%s');\npm.collectionVariables.set('ff_password', '%s');\npm.collectionVariables.set('ff_folder', 'newman-ff-' + Date.now());" % (USER, UPASS))
for who, var in (('admin-pw', 'ff_admin_token'), ('user-pw', 'ff_user_token')):
    req(('first login of the file-flows user, app password' if who == 'user-pw' else 'app password for admin'), who, 'GET', '{{base_url}}/ocs/v2.php/core/getapppassword?format=json',
        status(200, "const t = pm.response.json().ocs.data.apppassword;\npm.test('a token', () => pm.expect(t).to.be.a('string').and.not.empty);\npm.collectionVariables.set('%s', t);" % var))
req('the other user is no admin', 'user', 'GET', '{{base_url}}/ocs/v2.php/cloud/user?format=json',
    status(200, "pm.test('refusals are tested as the other user', () => pm.expect(pm.response.json().ocs.data.id).to.eql(pm.collectionVariables.get('ff_user')));\npm.test('not in the admin group', () => pm.expect(pm.response.json().ocs.data.groups).to.not.include('admin'));"))
req('make folder', 'admin', 'MKCOL', DAV, status(201))
req('upload PDF', 'admin', 'PUT', DAV + '/ff-letter.pdf', status([201, 204]), raw=minimal_pdf(), headers={'Content-Type': 'application/pdf'})
req('upload text', 'admin', 'PUT', DAV + '/ff-note.txt', status([201, 204]),
    raw='Klacht van Jan Jansen, Dorpsstraat 1, 1234 AB Demostad.\n', headers={'Content-Type': 'text/plain'})
PROP = '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>'
for fname, var in (('ff-letter.pdf', 'pdf_id'), ('ff-note.txt', 'txt_id')):
    req('file id of ' + fname, 'admin', 'PROPFIND', DAV + '/' + fname,
        status(207, "const m = pm.response.text().match(/<oc:fileid>(\\d+)<\\/oc:fileid>/);\npm.test('has a file id', () => pm.expect(m).to.not.be.null);\npm.collectionVariables.set('%s', m[1]);" % var),
        raw=PROP, headers={'Depth': '0', 'Content-Type': 'application/xml'})

# ---------------------------------------------------------------- conformance
group('01 PDF/A conformance')
req('report of the PDF', 'admin', 'GET', API + '/validation/conformance/{{pdf_id}}',
    status(200, JSONB + "pm.test('shape', () => { pm.expect(b.available).to.be.a('boolean'); pm.expect(b.reports).to.be.an('object'); });"))
req('check a text file - 400 not a PDF', 'admin', 'POST', API + '/validation/conformance/{{txt_id}}',
    status(400, ERR + "pm.test('says PDF only', () => pm.expect(b.error).to.include('Only a PDF'));"))
req('check the PDF - report, or 503 without veraPDF', 'admin', 'POST', API + '/validation/conformance/{{pdf_id}}',
    status([200, 503], JSONB + "if (pm.response.code === 200) { pm.test('a report', () => pm.expect(b.report).to.be.an('object')); }\nelse { pm.test('says the validator is missing', () => pm.expect(b.reason).to.eql('unavailable')); }"))
refusals('report', 'GET', '/validation/conformance/{{pdf_id}}')
refusals('check', 'POST', '/validation/conformance/{{pdf_id}}')

group('02 PDF/UA accessibility')
req('accessibility of the PDF', 'admin', 'GET', API + '/validation/accessibility/{{pdf_id}}',
    status(200, JSONB + "pm.test('heuristic verdict on an untagged PDF', () => { pm.expect(b.conformance.state).to.be.a('string'); pm.expect(b.conformance.validated).to.be.a('boolean'); pm.expect(b.heuristicFindings.map(f => f.checkId)).to.include('pdf-not-tagged'); });"))
req('check a text file - 400 not a PDF', 'admin', 'POST', API + '/validation/accessibility/{{txt_id}}',
    status(400, ERR + "pm.test('says PDF only', () => pm.expect(b.error).to.include('Only a PDF'));"))
req('check the PDF - report, or 503 without veraPDF', 'admin', 'POST', API + '/validation/accessibility/{{pdf_id}}',
    status([200, 503], JSONB + "if (pm.response.code === 200) { pm.test('validated', () => { pm.expect(b.validated).to.eql(true); pm.expect(b.report).to.be.an('object'); }); }\nelse { pm.test('says the validator is missing', () => { pm.expect(b.validated).to.eql(false); pm.expect(b.reason).to.eql('unavailable'); }); }"))
req('regenerate an imported PDF - 409', 'admin', 'POST', API + '/validation/accessibility/{{pdf_id}}/regenerate',
    status(409, ERR + "pm.test('not generated by filinq', () => pm.expect(b.reason).to.eql('not-generated-by-filinq'));"))
refusals('accessibility', 'GET', '/validation/accessibility/{{pdf_id}}')
refusals('accessibility check', 'POST', '/validation/accessibility/{{pdf_id}}')
refusals('regenerate', 'POST', '/validation/accessibility/{{pdf_id}}/regenerate')

group('03 PDF password removal')
req('a text file - 400 not a PDF', 'admin', 'POST', API + '/documents/{{txt_id}}/remove-password',
    status(400, ERR + "pm.test('says not a PDF', () => pm.expect(b.error).to.include('not a PDF'));"), body={'password': 'secret'})
req('no password - 400', 'admin', 'POST', API + '/documents/{{pdf_id}}/remove-password',
    status(400, ERR + "pm.test('asks for the password', () => pm.expect(b.error).to.include('password'));"), body={})
refusals('remove password', 'POST', '/documents/{{pdf_id}}/remove-password', body={'password': 'secret'})

group('04 document review')
req('review state', 'admin', 'GET', API + '/review/{{pdf_id}}',
    status(200, JSONB + "pm.test('unreviewed, nothing extracted', () => { pm.expect(b.fileId).to.eql(Number(pm.collectionVariables.get('pdf_id'))); pm.expect(b.checked).to.eql(false); pm.expect(b.extracted).to.eql(false); pm.expect(b.thresholds).to.be.an('object'); });"))
req('mark reviewed before detection - 409', 'admin', 'POST', API + '/review/{{pdf_id}}/check',
    status(409, ERR + "pm.test('asks for detection first', () => pm.expect(b.error).to.include('detection'));"), body={'note': 'newman'})
req('remove the mark', 'admin', 'DELETE', API + '/review/{{pdf_id}}/check',
    status(200, JSONB + "pm.test('still unchecked, says what it removed', () => { pm.expect(b.checked).to.eql(false); pm.expect(b).to.have.property('removed'); });"))
refusals('review state', 'GET', '/review/{{pdf_id}}')
refusals('mark reviewed', 'POST', '/review/{{pdf_id}}/check', body={'note': 'x'})
refusals('remove mark', 'DELETE', '/review/{{pdf_id}}/check')

group('05 redaction output checked')
req('mark the redaction output checked', 'admin', 'POST', API + '/redaction/documents/{{pdf_id}}/checked',
    status(200, JSONB + "pm.test('records who and when', () => { pm.expect(b.checkedBy).to.eql(pm.variables.get('admin_user')); pm.expect(Date.parse(b.checkedAt)).to.not.be.NaN; pm.expect(b.entityCount).to.be.a('number'); });"),
    body={'note': 'newman'})
refusals('mark checked', 'POST', '/redaction/documents/{{pdf_id}}/checked', body={'note': 'x'})

group('06 entity relation decision')
req('unknown relation - 404', 'admin', 'PATCH', API + '/anonymization/relations/987654321',
    status(404, ERR + "pm.test('names the relation', () => pm.expect(b.error).to.include('relation'));"), body={'decision': 'confirmed'})
refusals('relation', 'PATCH', '/anonymization/relations/987654321', body={'decision': 'confirmed'}, user_msg='Entity relation not found')

group('07 page and document scope redaction')
req('scope before any decision', 'admin', 'GET', API + '/anonymization/scope/{{pdf_id}}',
    status(200, JSONB + "pm.test('no decisions, one page', () => { pm.expect(b.decisions).to.eql([]); pm.expect(b.pageCount).to.eql(1); pm.expect(b.pageScopesAvailable).to.be.a('boolean'); });"))
req('decide without a ground - 400', 'admin', 'POST', API + '/anonymization/scope/{{pdf_id}}',
    status(400, ERR + "pm.test('needs a ground', () => pm.expect(b.error).to.include('ground'));"), body={'scope': 'page', 'fromPage': 1})
req('decide an unknown scope - 400', 'admin', 'POST', API + '/anonymization/scope/{{pdf_id}}',
    status(400, ERR + "pm.test('names the scopes', () => pm.expect(b.error).to.include('Unknown scope'));"), body={'scope': 'chapter', 'bases': ['5.1.2e']})
req('decide pages past the end - 400', 'admin', 'POST', API + '/anonymization/scope/{{pdf_id}}',
    status(400, ERR + "pm.test('names the page count', () => pm.expect(b.error).to.include('1 pages'));"), body={'scope': 'pageRange', 'fromPage': 1, 'toPage': 3, 'bases': ['5.1.2e']})
req('decide page 1', 'admin', 'POST', API + '/anonymization/scope/{{pdf_id}}',
    status(201, JSONB + "pm.test('the decision as stored', () => { pm.expect(b.scope).to.eql('page'); pm.expect(b.fromPage).to.eql(1); pm.expect(b.toPage).to.eql(1); pm.expect(b.bases).to.eql(['5.1.2e']); pm.expect(b.decidedBy).to.be.a('string').and.not.empty; });"),
    body={'scope': 'page', 'fromPage': 1, 'bases': ['5.1.2e', '5.1.2e']})
req('scope lists the decision', 'admin', 'GET', API + '/anonymization/scope/{{pdf_id}}',
    status(200, JSONB + "pm.test('one decision, page 1', () => { pm.expect(b.decisions.length).to.eql(1); pm.expect(b.decisions[0].scope).to.eql('page'); pm.expect(b.decisions[0].fromPage).to.eql(1); });"))
req('commit page 1 - a burned copy, or 400 without the burn seam', 'admin', 'POST', API + '/anonymization/scope/{{pdf_id}}/commit',
    status([200, 400], JSONB + "if (pm.response.code === 200) { pm.test('page 1 burned into a new file', () => { pm.expect(b.withheld).to.eql(false); pm.expect(b.outputFileId).to.be.a('number').and.not.eql(Number(pm.collectionVariables.get('pdf_id'))); pm.expect(b.burnedPages).to.eql([1]); }); pm.collectionVariables.set('burned_id', String(b.outputFileId)); }\nelse { pm.test('says why', () => pm.expect(b.error).to.be.a('string').and.not.empty); pm.collectionVariables.set('burned_id', ''); }"),
    body={'scope': 'page', 'fromPage': 1, 'bases': ['5.1.2e']})
req('commit without a ground - 400, nothing written', 'admin', 'POST', API + '/anonymization/scope/{{txt_id}}/commit',
    status(400, ERR), body={'scope': 'document'})
req('withhold the whole text file', 'admin', 'POST', API + '/anonymization/scope/{{txt_id}}/commit',
    status(200, JSONB + "pm.test('withheld, no copy', () => { pm.expect(b.scope).to.eql('document'); pm.expect(b.withheld).to.eql(true); pm.expect(b.outputFileId).to.eql(null); pm.expect(b.burnedPages).to.eql([]); });"),
    body={'scope': 'document', 'bases': ['5.1.2e']})
refusals('scope', 'GET', '/anonymization/scope/{{pdf_id}}')
refusals('decide', 'POST', '/anonymization/scope/{{pdf_id}}', body={'scope': 'document', 'bases': ['5.1.2e']})
refusals('commit', 'POST', '/anonymization/scope/{{pdf_id}}/commit', body={'scope': 'document', 'bases': ['5.1.2e']})

group('08 pseudonymisation status')
req('a file that is no anonymised copy - 404', 'admin', 'GET', API + '/pseudonymisation/status/{{pdf_id}}',
    status(404, ERR + "pm.test('no link', () => pm.expect(b.error).to.eql('Document not found'));"))
req('the burned copy - its link, not reversible', 'admin', 'GET', API + '/pseudonymisation/status/{{burned_id}}',
    "if (pm.collectionVariables.get('burned_id') === '0') { pm.test('skipped: no burned copy on this instance', () => {}); } else {\n"
    + status(200, JSONB + "pm.test('the link of the copy', () => { pm.expect(b.linkId).to.match(/^[0-9a-f-]{36}$/); pm.expect(b.reversible).to.eql(false); pm.expect(b.entryCount).to.eql(0); pm.expect(b.mayRestore).to.eql(false); });") + "\n}",
    pre="if (!pm.collectionVariables.get('burned_id')) { pm.collectionVariables.set('burned_id', '0'); }")
refusals('status', 'GET', '/pseudonymisation/status/{{pdf_id}}', user_msg='Document not found')

group('09 OCR')
req('OCR state of the PDF', 'admin', 'GET', API + '/ocr/{{pdf_id}}',
    status(200, JSONB + "pm.test('not processed yet', () => { pm.expect(b.fileId).to.eql(Number(pm.collectionVariables.get('pdf_id'))); pm.expect(b.ocrProcessed).to.eql(false); pm.expect(b.ocrAvailable).to.be.a('boolean'); pm.expect(b.result).to.eql(null); });"))
req('run OCR - result, or 503 without Tesseract', 'admin', 'POST', API + '/ocr/{{pdf_id}}',
    status([200, 503], JSONB + "if (pm.response.code === 200) { pm.test('processed', () => pm.expect(b.ocrProcessed).to.eql(true)); }\nelse { pm.test('says Tesseract is missing', () => { pm.expect(b.reason).to.eql('tesseract_unavailable'); pm.expect(b.ocrProcessed).to.eql(false); }); }"))
refusals('OCR state', 'GET', '/ocr/{{pdf_id}}')

group('10 sanitization')
req('sanitize a text file - 415', 'admin', 'POST', API + '/sanitization/{{txt_id}}',
    status(415, ERR + "pm.test('unsupported format', () => pm.expect(b.error).to.eql('unsupported_format'));"))
req('sanitize the PDF - a clean copy beside it', 'admin', 'POST', API + '/sanitization/{{pdf_id}}',
    status(200, JSONB + "pm.test('copy written with a report', () => { pm.expect(b.sanitized).to.eql(true); pm.expect(b.fileId).to.eql(Number(pm.collectionVariables.get('pdf_id'))); pm.expect(b.sanitizedFileId).to.be.a('number'); pm.expect(b.sanitizedFileName).to.include('_sanitized'); pm.expect(b.report).to.be.an('object'); });\npm.collectionVariables.set('sanitized_id', String(b.sanitizedFileId));"))
req('status lists the run', 'admin', 'GET', API + '/sanitization/{{pdf_id}}',
    status(200, JSONB + "pm.test('one manual run, pointing at the copy', () => { pm.expect(b.runs.length).to.be.at.least(1); const r = b.runs[b.runs.length - 1]; pm.expect(String(r.sanitizedFileId)).to.eql(pm.collectionVariables.get('sanitized_id')); pm.expect(r.trigger).to.eql('manual'); });"))
req('status of an untouched file', 'admin', 'GET', API + '/sanitization/{{txt_id}}',
    status(200, JSONB + "pm.test('no runs', () => { pm.expect(b.sanitized).to.eql(false); pm.expect(b.runs).to.eql([]); });"))
refusals('sanitize', 'POST', '/sanitization/{{pdf_id}}', user_msg='not_found')
refusals('sanitization status', 'GET', '/sanitization/{{pdf_id}}', user_msg='not_found')

group('11 classification suggestion')
for verb, path in (('GET', ''), ('POST', '/confirm'), ('POST', '/reject')):
    req('%s %s without a suggestion - 404' % (verb, path or 'show'), 'admin', verb, API + '/classification/{{pdf_id}}' + path,
        status(404, ERR + "pm.test('no suggestion', () => pm.expect(b.error).to.eql('No suggestion for this file'));"), body={} if verb == 'POST' else None)
    refusals('classification ' + (path or 'show'), verb, '/classification/{{pdf_id}}' + path, body={} if verb == 'POST' else None, user_msg='No suggestion for this file')

group('12 contract suggestion decision')
req('unknown contract - 404', 'admin', 'PUT', API + '/contracts/newman-missing-contract/suggestions/0',
    status(404, ERR), body={'decision': 'accept'})
refusals('decide suggestion', 'PUT', '/contracts/newman-missing-contract/suggestions/0', body={'decision': 'accept'}, user_msg='not_found')

group('13 report render (bearer token)')
for path in ('/v1/documents/render', '/v1/documents/render/batch'):
    req('POST %s with a wrong token - 401' % path, 'anon', 'POST', API + path,
        status(401, ERR + "pm.test('no render output', () => pm.expect(pm.response.json()).to.not.have.property('fileId'));"),
        body={'templateSlug': 'newman-missing'}, headers={'Authorization': 'Bearer newman-wrong-token'})
    req('POST %s as a logged-in admin without a token - 401' % path, 'admin', 'POST', API + path,
        status(401, ERR), body={'templateSlug': 'newman-missing'})
    req('POST %s anonymous - 401' % path, 'anon', 'POST', API + path, status(401, ERR), body={})

# ---------------------------------------------------------------- teardown
group('99 teardown')
for who in ('user', 'admin'):
    req('revoke the app password of ' + who, who, 'DELETE', '{{base_url}}/ocs/v2.php/core/apppassword?format=json', status([200, 403]))
req('delete the folder and every copy in it', 'admin-pw', 'DELETE', DAV, status([204, 404]))
req('delete the other user', 'admin', 'DELETE', '{{base_url}}/ocs/v2.php/cloud/users/{{ff_user}}?format=json', status([200, 404]))
folder['item'][-1]['request']['auth'] = auth('admin-pw')

coll = {
    'info': {'name': 'filinq-api-file-flows', 'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
             'description': "The per-file routes of filinq (fileId is \\d+, so the reach collections' made-up uuid never reaches them) on seeded files: a one-page PDF and a text file uploaded over WebDAV into a fresh folder. Every route: the admin answer with its body shape, an error path, a second user who cannot open the file (refused, no data) and an anonymous call (401). Routes that need a tool CI may lack (veraPDF, Tesseract) accept the tool's answer or its documented 503. Seeds its own user and files; teardown removes them. Generated by gen_fq_files.py (cov-newman-5)."},
    'item': items,
    'variable': [{'key': k, 'value': v} for k, v in (('base_url', 'http://localhost:8080'), ('admin_user', 'admin'), ('admin_password', 'admin'),
                 ('ff_user', ''), ('ff_password', ''), ('ff_admin_token', ''), ('ff_user_token', ''), ('ff_folder', ''), ('pdf_id', ''), ('txt_id', ''), ('burned_id', ''), ('sanitized_id', ''))],
}
out = os.path.join(sys.argv[1], 'tests/integration/filinq-api-file-flows.postman_collection.json')
open(out, 'w').write(json.dumps(coll, indent='\t') + '\n')
print(out, sum(len(f['item']) for f in items), 'requests')
