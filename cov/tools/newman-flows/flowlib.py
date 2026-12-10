import json
from urllib.parse import urlsplit
ADMIN = ("{{admin_user}}", "{{admin_token}}")
USER = ("{{user_name}}", "{{user_token}}")
def req(name, method, path, tests, who=ADMIN, body=None, pre=None):
    raw = '{{base_url}}' + path
    parts = urlsplit('http://x' + path)
    url = {'raw': raw, 'host': ['{{base_url}}'], 'path': [p for p in parts.path.split('/') if p]}
    if parts.query:
        url['query'] = [dict(zip(('key', 'value'), q.split('=', 1))) for q in parts.query.split('&')]
    headers = [{'key': 'OCS-APIRequest', 'value': 'true'}, {'key': 'Accept', 'value': 'application/json'}]
    r = {'method': method, 'header': headers, 'url': url}
    if body is not None:
        headers.append({'key': 'Content-Type', 'value': 'application/json'})
        r['body'] = {'mode': 'raw', 'raw': body if isinstance(body, str) else json.dumps(body)}
    if who is None:
        r['auth'] = {'type': 'noauth'}
    else:
        r['auth'] = {'type': 'basic', 'basic': [
            {'key': 'username', 'value': who[0], 'type': 'string'},
            {'key': 'password', 'value': who[1], 'type': 'string'}]}
    ev = [{'listen': 'test', 'script': {'type': 'text/javascript', 'exec': tests.strip('\n').split('\n')}}]
    if pre:
        ev.insert(0, {'listen': 'prerequest', 'script': {'type': 'text/javascript', 'exec': pre.strip('\n').split('\n')}})
    return {'name': name, 'protocolProfileBehavior': {'disableCookies': True}, 'request': r, 'event': ev}


def t(title, *lines):
    return "pm.test(%s, function () {\n%s\n});\n" % (json.dumps(title), '\n'.join('    ' + l for l in lines))


def status(*codes):
    if len(codes) == 1:
        return t(f'answers {codes[0]}', f'pm.response.to.have.status({codes[0]});')
    return t(f'answers one of {", ".join(map(str, codes))}', f'pm.expect(pm.response.code).to.be.oneOf({list(codes)});')


REFUSED_ADMIN = status(403) + t('the refusal says why', "pm.expect(pm.response.json().message).to.be.a('string').and.not.empty;")
REFUSED_ANON = status(401, 403)

