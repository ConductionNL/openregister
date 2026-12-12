#!/usr/bin/env python3
"""Add recorded body-shape assertions to status-only requests (cov-newman-n1, 12 Dec 2026).

A request whose tests check only the status code proves the route answers, not what it answers.
This reads two or more newman JSON reports of the same collection on a clean NC34+PG16 stack, and for
every status-only request adds one test, guarded on the recorded status, that pins what came back:
- an error (4xx/5xx) JSON object: `error` or `message` is a non-empty string, plus the keys every run had;
- a 2xx JSON object: the top-level keys every run had (at most 10), with their JSON types;
- a 2xx JSON array: an array;
- an OCS envelope: ocs.meta status and statuscode as recorded, a non-empty message when it had one, the data type;
- anything else: the Content-Type every run had (media type only), and a non-JSON body for an HTML page.
Requests whose status or shape differed between the runs are left alone (they are not stable).

    python3 strengthen.py <collection.json> <report1.json> <report2.json> [...]
Rewrites the collection in place and prints how many requests it strengthened.
"""
import json
import re
import sys

BODY = re.compile(r'json\(\)|\.text\(\)|to\.have\.property|to\.include|jsonBody|responseBody|headers\.get')
MARK = 'the body has the recorded shape'


def walk(items):
    for it in items:
        if 'item' in it:
            yield from walk(it['item'])
        else:
            yield it


def tests_of(r):
    return [e for e in r.get('event', []) if e.get('listen') == 'test']


def jtype(v):
    if v is None:
        return 'null'
    if isinstance(v, bool):
        return 'boolean'
    if isinstance(v, (int, float)):
        return 'number'
    if isinstance(v, str):
        return 'string'
    if isinstance(v, list):
        return 'array'
    return 'object'


def shape(code, ctype, body):
    media = (ctype or '').split(';')[0].strip().lower()
    try:
        data = json.loads(body) if body.strip() else None
        is_json = body.strip() != ''
    except ValueError:
        data, is_json = None, False
    if not is_json:
        return ('raw', code, media)
    if isinstance(data, list):
        return ('array', code, media)
    if isinstance(data, dict) and set(data) == {'ocs'} and isinstance(data['ocs'], dict) and isinstance(data['ocs'].get('meta'), dict):
        meta = data['ocs']['meta']
        return ('ocs', code, media, (meta.get('status'), meta.get('statuscode'), bool(meta.get('message')), jtype(data['ocs'].get('data'))))
    if isinstance(data, dict):
        return ('object', code, media, tuple(sorted((k, jtype(v)) for k, v in data.items())))
    return ('scalar', code, media, jtype(data))


def assertion(shapes):
    kind, code, media = shapes[0][:3]
    lines = [f'if (pm.response.code !== {code}) {{ return; }}']
    if kind == 'raw':
        if not media:
            return None
        lines.append(f"pm.expect((pm.response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase()).to.eql({json.dumps(media)});")
        return lines
    lines.append('const b = pm.response.json();')
    if kind == 'array':
        lines.append("pm.expect(b).to.be.an('array');")
        return lines
    if kind == 'ocs':
        status, statuscode, has_msg, dtype = shapes[0][3]
        lines.append("pm.expect(b.ocs.meta).to.be.an('object');")
        lines.append(f"pm.expect(b.ocs.meta.status).to.eql({json.dumps(status)});")
        lines.append(f"pm.expect(b.ocs.meta.statuscode).to.eql({json.dumps(statuscode)});")
        if has_msg:
            lines.append("pm.expect(b.ocs.meta.message).to.be.a('string').and.not.empty;")
        if dtype in ('array', 'object'):
            lines.append(f"pm.expect(b.ocs.data).to.be.an({json.dumps(dtype)});")
        else:
            lines.append("pm.expect(b.ocs).to.have.property('data');")
        return lines
    if kind == 'scalar':
        lines.append(f"pm.expect(b).to.be.a({json.dumps(shapes[0][3])});")
        return lines
    common = set(shapes[0][3])
    for s in shapes[1:]:
        common &= set(s[3])
    lines.append("pm.expect(b).to.be.an('object');")
    keys = sorted(common)
    if code >= 400:
        names = {k for k, _ in keys}
        if not ({'error', 'message'} & names):
            return None
        lines.append("pm.expect(b.error || b.message).to.be.a('string').and.not.empty;")
    for k, t in keys[:10]:
        if t == 'null':
            lines.append(f'pm.expect(b).to.have.property({json.dumps(k)});')
        elif t == 'array':
            lines.append(f"pm.expect(b[{json.dumps(k)}]).to.be.an('array');")
        elif t == 'object':
            lines.append(f"pm.expect(b[{json.dumps(k)}]).to.be.an('object');")
        else:
            lines.append(f"pm.expect(b[{json.dumps(k)}]).to.be.a({json.dumps(t)});")
    return lines


def main(coll_path, reports):
    coll = json.load(open(coll_path))
    items = list(walk(coll['item']))
    seen = [[] for _ in items]
    for rp in reports:
        execs = json.load(open(rp))['run']['executions']
        # Align executions to items in order; an execution that repeats an earlier item (a setNextRequest
        # loop, e.g. polling) counts as one more observation of that item, so a loop step whose answer
        # changes between passes is left alone as unstable.
        slots, p = [], 0
        for e in execs:
            name = e['item']['name']
            if p < len(items) and items[p]['name'] == name:
                slots.append(p)
                p += 1
                continue
            # A forward jump: setNextRequest skipped items (a conditional branch). The skipped items get no
            # observation in this report, so they are left alone unless every report ran them.
            ahead = [q for q in range(p, len(items)) if items[q]['name'] == name]
            if ahead:
                slots.append(ahead[0])
                p = ahead[0] + 1
                continue
            back = [q for q in range(p - 1, -1, -1) if items[q]['name'] == name]
            if not back:
                sys.exit(f'{rp}: executions do not match the collection order (a different file?)')
            slots.append(back[0])
        if p != len(items):
            print(f'{rp}: {len(items) - p} trailing requests never ran (setNextRequest ended the run early?)', file=sys.stderr)
        for n, ex in zip(slots, execs):
            resp = ex.get('response') or {}
            body = bytes((resp.get('stream') or {}).get('data') or []).decode('utf-8', 'replace')
            ctype = next((h['value'] for h in resp.get('header', []) if h['key'].lower() == 'content-type'), '')
            seen[n].append(shape(resp.get('code'), ctype, body))
    done = skipped = 0
    for n, r in enumerate(items):
        tev = tests_of(r)
        src = '\n'.join(l for e in tev for l in (e['script'].get('exec') or []))
        if not tev or BODY.search(src) or MARK in src:
            continue
        shapes = seen[n]
        if len(shapes) < len(reports) or len({s[:3] for s in shapes}) != 1 or shapes[0][1] in (429, None):
            skipped += 1
            continue
        if shapes[0][0] in ('array', 'raw', 'scalar', 'ocs') and len(set(shapes)) != 1:
            skipped += 1
            continue
        lines = assertion(shapes)
        if not lines:
            skipped += 1
            continue
        block = f'pm.test({json.dumps(MARK)}, function () {{\n' + '\n'.join('    ' + l for l in lines) + '\n});'
        ex = tev[0]['script'].setdefault('exec', [])
        ex.extend(block.split('\n'))
        done += 1
    with open(coll_path, 'w') as f:
        json.dump(coll, f, indent='\t', ensure_ascii=False)
        f.write('\n')
    print(f'{coll_path}: {done} requests strengthened, {skipped} left (unstable, 429 or no recorded shape)')


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2:])
