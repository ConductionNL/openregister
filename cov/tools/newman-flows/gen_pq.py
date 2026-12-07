"""portaliq-api-flows: seeded success paths (cov-newman-1, 7 Dec 2026). Usage: python3 gen_pq.py <portaliq repo>"""
import json, sys, uuid
from flowlib import req, t, status, ADMIN, USER, REFUSED_ADMIN, REFUSED_ANON

repo = sys.argv[1]
read = json.load(open(f'{repo}/tests/integration/portaliq-api-read.postman_collection.json'))
setup = read['item'][0]
teardown = read['item'][-1]
assert setup['name'] == '00 setup' and teardown['name'] == '99 teardown'

A = '/index.php/apps/portaliq'
OR = '/index.php/apps/openregister/api/objects'
JSON = t('answers JSON', "pm.response.to.be.json;")
NOT_FOUND = status(404) + t('says not_found', "pm.expect(pm.response.json().error).to.eql('not_found');")
TARGET = {'schoolRef': 'newman-flow-school'}


def keep(var, expr):
    return f"pm.collectionVariables.set('{var}', {expr});"


# ---------- 10 article lifecycle ----------
art = []
art.append(req('create an article (title, body, tags) -> 201 draft', 'POST', A + '/api/articles',
    status(201) + JSON + t('the article is a draft written by the caller',
        "const a = pm.response.json().article;",
        "pm.expect(a.id).to.be.a('string').and.not.empty;",
        "pm.expect(a.title).to.eql(pm.collectionVariables.get('article_title'));",
        "pm.expect(a.status).to.eql('draft');",
        "pm.expect(a.author).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.expect(a.tags).to.eql(['newman']);",
        "pm.expect(a.slug).to.be.a('string').and.not.empty;",
        keep('article_id', 'a.id'),
        keep('article_register', 'a[\'@self\'].register'),
        keep('article_schema', 'a[\'@self\'].schema')),
    body='{"title": "{{article_title}}", "body": "Eerste versie van het artikel.", "tags": ["newman"]}',
    pre="pm.collectionVariables.set('article_title', 'Newman artikel ' + Date.now());"))
art.append(req('create an article without a title -> 400 title_required', 'POST', A + '/api/articles',
    status(400) + t('names the missing field', "const b = pm.response.json();", "pm.expect(b.error).to.eql('title_required');", "pm.expect(b.field).to.eql('title');"),
    body={'body': 'Geen titel'}))
art.append(req('create an article as non-admin -> 403', 'POST', A + '/api/articles', REFUSED_ADMIN, who=USER,
    body={'title': 'Niet toegestaan', 'body': 'x'}))
art.append(req('read the article back', 'GET', A + '/api/articles/{{article_id}}',
    status(200) + t('returns the stored draft',
        "const a = pm.response.json().article;",
        "pm.expect(a.id).to.eql(pm.collectionVariables.get('article_id'));",
        "pm.expect(a.body).to.eql('Eerste versie van het artikel.');",
        "pm.expect(a.status).to.eql('draft');",
        "pm.expect(a.publishedAt).to.eql(null);")))
art.append(req('the article list holds the new article', 'GET', A + '/api/articles?limit=100',
    status(200) + t('lists it', "const ids = pm.response.json().data.map(a => a.id);", "pm.expect(ids).to.include(pm.collectionVariables.get('article_id'));")))
art.append(req('the real article as non-admin -> 403', 'GET', A + '/api/articles/{{article_id}}', REFUSED_ADMIN, who=USER))
art.append(req('the real article anonymously -> refused', 'GET', A + '/api/articles/{{article_id}}',
    REFUSED_ANON + t('no article data', "pm.expect(pm.response.text()).to.not.include(pm.collectionVariables.get('article_id'));"), who=None))
art.append(req('update title and summary', 'PATCH', A + '/api/articles/{{article_id}}',
    status(200) + t('the change is in the answer', "const a = pm.response.json().article;",
        "pm.expect(a.title).to.eql(pm.collectionVariables.get('article_title') + ' bijgewerkt');",
        "pm.expect(a.summary).to.eql('Korte samenvatting');",
        "pm.expect(a.body).to.eql('Eerste versie van het artikel.');"),
    body='{"title": "{{article_title}} bijgewerkt", "summary": "Korte samenvatting"}'))
art.append(req('read back after the update', 'GET', A + '/api/articles/{{article_id}}',
    status(200) + t('the stored article carries the update', "const a = pm.response.json().article;",
        "pm.expect(a.title).to.eql(pm.collectionVariables.get('article_title') + ' bijgewerkt');",
        "pm.expect(a.summary).to.eql('Korte samenvatting');",
        "pm.expect(a.tags).to.eql(['newman']);")))
art.append(req('update with an empty title -> 400', 'PATCH', A + '/api/articles/{{article_id}}',
    status(400) + t('says title_required', "pm.expect(pm.response.json().error).to.eql('title_required');"), body={'title': ''}))
art.append(req('the real article updated by a non-admin -> 403', 'PATCH', A + '/api/articles/{{article_id}}', REFUSED_ADMIN, who=USER,
    body={'title': 'Overgenomen'}))
art.append(req('the title did not change after the refusals', 'GET', A + '/api/articles/{{article_id}}',
    status(200) + t('title still the admin update', "pm.expect(pm.response.json().article.title).to.eql(pm.collectionVariables.get('article_title') + ' bijgewerkt');")))
art.append(req('usages of a new article -> empty list', 'GET', A + '/api/articles/{{article_id}}/usages',
    status(200) + t('no usages yet', "pm.expect(pm.response.json().data).to.eql([]);")))
art.append(req('an unknown transition -> 400', 'POST', A + '/api/articles/{{article_id}}/transition',
    status(400) + t('says unknown_transition', "pm.expect(pm.response.json().error).to.eql('unknown_transition');"), body={'transition': 'nonsense'}))
art.append(req('publish the real article as non-admin -> 403', 'POST', A + '/api/articles/{{article_id}}/publish', REFUSED_ADMIN, who=USER))
art.append(req('publish the article', 'POST', A + '/api/articles/{{article_id}}/publish',
    status(200) + t('published with a date', "const a = pm.response.json().article;",
        "pm.expect(a.status).to.eql('published');", "pm.expect(a.publishedAt).to.be.a('string').and.not.empty;",
        keep('article_published_at', 'a.publishedAt'))))
art.append(req('read back: published', 'GET', A + '/api/articles/{{article_id}}',
    status(200) + t('stored as published', "const a = pm.response.json().article;",
        "pm.expect(a.status).to.eql('published');", "pm.expect(a.publishedAt).to.eql(pm.collectionVariables.get('article_published_at'));")))
art.append(req('publish it again -> 400 transition_not_allowed', 'POST', A + '/api/articles/{{article_id}}/publish',
    status(400) + t('says transition_not_allowed', "pm.expect(pm.response.json().error).to.eql('transition_not_allowed');")))
art.append(req('archive the article', 'POST', A + '/api/articles/{{article_id}}/archive',
    status(200) + t('archived, publication date kept', "const a = pm.response.json().article;",
        "pm.expect(a.status).to.eql('archived');", "pm.expect(a.publishedAt).to.eql(pm.collectionVariables.get('article_published_at'));")))
art.append(req('publish from archived via transition -> 400', 'POST', A + '/api/articles/{{article_id}}/transition',
    status(400) + t('says transition_not_allowed', "pm.expect(pm.response.json().error).to.eql('transition_not_allowed');"), body={'transition': 'publish'}))
art.append(req('read back: archived', 'GET', A + '/api/articles/{{article_id}}',
    status(200) + t('stored as archived', "pm.expect(pm.response.json().article.status).to.eql('archived');")))
art.append(req('cleanup: delete the article object', 'DELETE', OR + '/{{article_register}}/{{article_schema}}/{{article_id}}', status(200, 204)))
art.append(req('the deleted article -> 404', 'GET', A + '/api/articles/{{article_id}}', NOT_FOUND))
art.append(req('publish the deleted article -> 404', 'POST', A + '/api/articles/{{article_id}}/publish', NOT_FOUND))

# ---------- 11 news item + newsletter ----------
news = []
news.append(req('create a news item for a school -> draft', 'POST', A + '/api/news',
    status(200) + JSON + t('a draft by the caller with the target', "const n = pm.response.json();",
        "pm.expect(n.id).to.be.a('string').and.not.empty;",
        "pm.expect(n.status).to.eql('draft');",
        "pm.expect(n.authorRef).to.eql(pm.collectionVariables.get('admin_user'));",
        "pm.expect(n.target).to.eql({schoolRef: 'newman-flow-school'});",
        "pm.expect(n.readReceipts).to.eql([]);",
        keep('news_id', 'n.id'), keep('news_register', "n['@self'].register"), keep('news_schema', "n['@self'].schema")),
    body={'title': 'Newman nieuws', 'body': 'Eerste bericht', 'target': TARGET}))
news.append(req('create a news item without a target -> 400', 'POST', A + '/api/news',
    status(400) + t('says invalid_target', "pm.expect(pm.response.json().error).to.eql('invalid_target');"),
    body={'title': 'Zonder doelgroep', 'body': 'x', 'target': {}}))
news.append(req('create a news item as non-admin -> 403', 'POST', A + '/api/news', REFUSED_ADMIN, who=USER,
    body={'title': 'x', 'body': 'y', 'target': TARGET}))
news.append(req('update the news item', 'PUT', A + '/api/news/{{news_id}}',
    status(200) + t('the change is in the answer, still a draft', "const n = pm.response.json();",
        "pm.expect(n.title).to.eql('Newman nieuws bijgewerkt');", "pm.expect(n.body).to.eql('Tweede versie');",
        "pm.expect(n.status).to.eql('draft');"),
    body={'title': 'Newman nieuws bijgewerkt', 'body': 'Tweede versie', 'target': TARGET}))
news.append(req('update with an empty title -> 400', 'PUT', A + '/api/news/{{news_id}}',
    status(400) + t('says invalid_target', "pm.expect(pm.response.json().error).to.eql('invalid_target');"),
    body={'title': '', 'body': 'x', 'target': TARGET}))
news.append(req('the real news item updated by a non-admin -> 403', 'PUT', A + '/api/news/{{news_id}}', REFUSED_ADMIN, who=USER,
    body={'title': 'Overgenomen', 'body': 'x', 'target': TARGET}))
news.append(req('read the stored news item (OpenRegister)', 'GET', OR + '/{{news_register}}/{{news_schema}}/{{news_id}}',
    status(200) + t('stored with the admin update only', "const n = pm.response.json();",
        "pm.expect(n.title).to.eql('Newman nieuws bijgewerkt');", "pm.expect(n.body).to.eql('Tweede versie');",
        "pm.expect(n.status).to.eql('draft');")))
news.append(req('publish the real news item as non-admin -> 403', 'PUT', A + '/api/news/{{news_id}}/publish', REFUSED_ADMIN, who=USER))
news.append(req('publish the news item', 'PUT', A + '/api/news/{{news_id}}/publish',
    status(200) + t('published with a date', "const n = pm.response.json();",
        "pm.expect(n.status).to.eql('published');", "pm.expect(n.publishedAt).to.be.a('string').and.not.empty;")))
news.append(req('read back: published', 'GET', OR + '/{{news_register}}/{{news_schema}}/{{news_id}}',
    status(200) + t('stored as published', "const n = pm.response.json();", "pm.expect(n.status).to.eql('published');",
        "pm.expect(n.publishedAt).to.be.a('string').and.not.empty;")))
news.append(req('unpublish the news item', 'PUT', A + '/api/news/{{news_id}}/unpublish',
    status(200) + t('back to draft without a date', "const n = pm.response.json();",
        "pm.expect(n.status).to.eql('draft');", "pm.expect(n.publishedAt).to.eql(null);")))
news.append(req('create a newsletter with the news item', 'POST', A + '/api/newsletters',
    status(200) + t('not sent, holds the item', "const l = pm.response.json();",
        "pm.expect(l.id).to.be.a('string').and.not.empty;",
        "pm.expect(l.itemRefs).to.eql([pm.collectionVariables.get('news_id')]);",
        "pm.expect(l.sentAt).to.eql(null);", "pm.expect(l.archived).to.eql(false);",
        keep('newsletter_id', 'l.id'), keep('newsletter_schema', "l['@self'].schema")),
    body='{"title": "Newman nieuwsbrief", "itemRefs": ["{{news_id}}"], "target": {"schoolRef": "newman-flow-school"}}'))
news.append(req('create a newsletter without items -> 400', 'POST', A + '/api/newsletters',
    status(400) + t('says invalid_request', "pm.expect(pm.response.json().error).to.eql('invalid_request');"),
    body={'title': 'Leeg', 'itemRefs': [], 'target': TARGET}))
news.append(req('preflight: no recipients for the made-up school', 'GET', A + '/api/newsletters/{{newsletter_id}}/preflight',
    status(200) + t('recipientCount is 0', "pm.expect(pm.response.json().recipientCount).to.eql(0);")))
news.append(req('preflight of the real newsletter as non-admin -> 403', 'GET', A + '/api/newsletters/{{newsletter_id}}/preflight', REFUSED_ADMIN, who=USER))
news.append(req('send to an empty audience -> 422 empty-audience', 'POST', A + '/api/newsletters/{{newsletter_id}}/send',
    status(422) + t('says empty-audience', "pm.expect(pm.response.json().error).to.eql('empty-audience');")))
news.append(req('the refused send left the newsletter unsent', 'GET', OR + '/{{news_register}}/{{newsletter_schema}}/{{newsletter_id}}',
    status(200) + t('sentAt still empty', "pm.expect(pm.response.json().sentAt == null).to.be.true;")))
news.append(req('send the real newsletter as non-admin -> 403', 'POST', A + '/api/newsletters/{{newsletter_id}}/send', REFUSED_ADMIN, who=USER))
news.append(req('cleanup: delete the newsletter', 'DELETE', OR + '/{{news_register}}/{{newsletter_schema}}/{{newsletter_id}}', status(200, 204)))
news.append(req('preflight of the deleted newsletter -> 404', 'GET', A + '/api/newsletters/{{newsletter_id}}/preflight', NOT_FOUND))
news.append(req('cleanup: delete the news item', 'DELETE', OR + '/{{news_register}}/{{news_schema}}/{{news_id}}', status(200, 204)))
news.append(req('publish the deleted news item -> 404', 'PUT', A + '/api/news/{{news_id}}/publish', NOT_FOUND))

# ---------- 12 event ----------
ev = []
ev.append(req('create an event with RSVP -> draft', 'POST', A + '/api/events',
    status(200) + t('a draft by the caller', "const e = pm.response.json();",
        "pm.expect(e.id).to.be.a('string').and.not.empty;", "pm.expect(e.status).to.eql('draft');",
        "pm.expect(e.title).to.eql(pm.collectionVariables.get('event_title'));",
        "pm.expect(e.rsvpEnabled).to.eql(true);", "pm.expect(e.authorRef).to.eql(pm.collectionVariables.get('admin_user'));",
        keep('event_id', 'e.id'), keep('event_register', "e['@self'].register"), keep('event_schema', "e['@self'].schema")),
    body='{"title": "{{event_title}}", "start": "2027-01-15T19:00:00+00:00", "target": {"schoolRef": "newman-flow-school"}, "rsvpEnabled": true}',
    pre="pm.collectionVariables.set('event_title', 'Newman ouderavond ' + Date.now());"))
ev.append(req('create an event without a start -> 400', 'POST', A + '/api/events',
    status(400) + t('says invalid_target', "pm.expect(pm.response.json().error).to.eql('invalid_target');"),
    body={'title': 'Zonder start', 'start': '', 'target': TARGET}))
ev.append(req('create an event as non-admin -> 403', 'POST', A + '/api/events', REFUSED_ADMIN, who=USER,
    body={'title': 'x', 'start': '2027-01-15T19:00:00+00:00', 'target': TARGET}))
ev.append(req('the event list holds the draft', 'GET', A + '/api/events',
    status(200) + t('listed as draft', "const e = pm.response.json().events.find(x => x.id === pm.collectionVariables.get('event_id'));",
        "pm.expect(e, 'event in list').to.be.an('object');", "pm.expect(e.status).to.eql('draft');",
        "pm.expect(e.start).to.eql('2027-01-15T19:00:00+00:00');")))
ev.append(req('publish the real event as non-admin -> 403', 'PUT', A + '/api/events/{{event_id}}/publish', REFUSED_ADMIN, who=USER))
ev.append(req('publish the event', 'PUT', A + '/api/events/{{event_id}}/publish',
    status(200) + t('published', "pm.expect(pm.response.json().status).to.eql('published');")))
ev.append(req('the event list shows it published', 'GET', A + '/api/events',
    status(200) + t('listed as published', "const e = pm.response.json().events.find(x => x.id === pm.collectionVariables.get('event_id'));",
        "pm.expect(e, 'event in list').to.be.an('object');", "pm.expect(e.status).to.eql('published');")))
ev.append(req('the event list as non-admin -> 403', 'GET', A + '/api/events', REFUSED_ADMIN, who=USER))
ev.append(req('cleanup: delete the event', 'DELETE', OR + '/{{event_register}}/{{event_schema}}/{{event_id}}', status(200, 204)))
ev.append(req('the deleted event is gone from the list', 'GET', A + '/api/events',
    status(200) + t('not listed', "pm.expect(pm.response.json().events.map(x => x.id)).to.not.include(pm.collectionVariables.get('event_id'));")))
ev.append(req('publish the deleted event -> 404', 'PUT', A + '/api/events/{{event_id}}/publish', NOT_FOUND))

# ---------- 13 preferences (per user) ----------
pref = []
P = A + '/api/preferences/newman-flow'
pref.append(req('start clean: the other user has no value', 'PUT', P, status(200) + t('cleared', "pm.expect(pm.response.json().value).to.eql(null);"), who=USER, body={'value': ''}))
pref.append(req('admin stores a preference', 'PUT', P, status(200) + t('echoes the value', "pm.expect(pm.response.json().value).to.eql('admin-waarde');"), body={'value': 'admin-waarde'}))
pref.append(req('admin reads it back', 'GET', P, status(200) + t('stored', "pm.expect(pm.response.json().value).to.eql('admin-waarde');")))
pref.append(req('another user does not see it', 'GET', P, status(200) + t('null for the other user', "pm.expect(pm.response.json().value).to.eql(null);"), who=USER))
pref.append(req('the other user stores their own value', 'PUT', P, status(200) + t('echoes the value', "pm.expect(pm.response.json().value).to.eql('user-waarde');"), who=USER, body={'value': 'user-waarde'}))
pref.append(req('the admin value is untouched', 'GET', P, status(200) + t('still the admin value', "pm.expect(pm.response.json().value).to.eql('admin-waarde');")))
pref.append(req('a key with only invalid characters -> 400', 'GET', A + '/api/preferences/%21%21', status(400) + t('says Invalid key', "pm.expect(pm.response.json().message).to.eql('Invalid key');")))
pref.append(req('anonymous read -> 401', 'GET', P, status(401) + t('no value', "pm.expect(pm.response.json()).to.not.have.property('value');"), who=None))
pref.append(req('anonymous write -> 401', 'PUT', P, status(401), who=None, body={'value': 'anoniem'}))
pref.append(req('admin clears with an empty value', 'PUT', P, status(200) + t('null after clearing', "pm.expect(pm.response.json().value).to.eql(null);"), body={'value': ''}))
pref.append(req('admin reads null after clearing', 'GET', P, status(200) + t('cleared', "pm.expect(pm.response.json().value).to.eql(null);")))
pref.append(req('the other user clears theirs', 'PUT', P, status(200) + t('null after clearing', "pm.expect(pm.response.json().value).to.eql(null);"), who=USER, body={'value': ''}))
pref.append(req('the other user reads null', 'GET', P, status(200) + t('cleared', "pm.expect(pm.response.json().value).to.eql(null);"), who=USER))

# ---------- 14 staff quiet hours (per user) ----------
qh = []
Q = A + '/api/staff/quiet-hours'
qh.append(req('the default window', 'GET', Q, status(200) + t('22:00-07:00', "pm.expect(pm.response.json()).to.eql({start: '22:00', end: '07:00'});"), who=USER))
qh.append(req('set an own window -> 204', 'POST', Q, status(204), who=USER, body={'start': '21:30', 'end': '06:45'}))
qh.append(req('read back the own window', 'GET', Q, status(200) + t('21:30-06:45', "pm.expect(pm.response.json()).to.eql({start: '21:30', end: '06:45'});"), who=USER))
qh.append(req('another user keeps the default', 'GET', Q, status(200) + t('22:00-07:00', "pm.expect(pm.response.json()).to.eql({start: '22:00', end: '07:00'});")))
qh.append(req('an impossible time -> 400', 'POST', Q, status(400) + t('says invalid_request', "pm.expect(pm.response.json().error).to.eql('invalid_request');"), who=USER, body={'start': '25:00', 'end': '06:45'}))
qh.append(req('the refused change left the window', 'GET', Q, status(200) + t('still 21:30-06:45', "pm.expect(pm.response.json()).to.eql({start: '21:30', end: '06:45'});"), who=USER))
qh.append(req('anonymous change -> 401', 'POST', Q, status(401), who=None, body={'start': '20:00', 'end': '06:00'}))
qh.append(req('restore the default window', 'POST', Q, status(204), who=USER, body={'start': '22:00', 'end': '07:00'}))
qh.append(req('read back the default', 'GET', Q, status(200) + t('22:00-07:00', "pm.expect(pm.response.json()).to.eql({start: '22:00', end: '07:00'});"), who=USER))

col = {
    'info': {
        '_postman_id': str(uuid.uuid5(uuid.NAMESPACE_URL, 'portaliq-api-flows')),
        'name': 'Portaliq API: seeded success paths',
        'description': "Seeded flows over portaliq's admin API: each folder creates its own objects, reads them back after every write, asserts the business refusals (400/422) and the non-admin and anonymous refusals on the real objects, and deletes what it made so the collection reruns on the same instance. 10 article lifecycle (create, update, publish, archive, transitions), 11 news item + newsletter (create, update, publish, unpublish, preflight, refused send), 12 event (create, publish, list), 13 preferences and 14 staff quiet hours (stored per user, isolated, restored). 00 setup and 99 teardown are the same as portaliq-api-read's. Needs no demo data.",
        'schema': 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'},
    'variable': read['variable'] + [{'key': k, 'value': ''} for k in (
        'article_title', 'article_id', 'article_register', 'article_schema', 'article_published_at',
        'news_id', 'news_register', 'news_schema', 'newsletter_id', 'newsletter_schema',
        'event_title', 'event_id', 'event_register', 'event_schema')],
    'item': [setup,
             {'name': '10 seeded: article lifecycle', 'item': art},
             {'name': '11 seeded: news item and newsletter', 'item': news},
             {'name': '12 seeded: event', 'item': ev},
             {'name': '13 seeded: preferences per user', 'item': pref},
             {'name': '14 seeded: staff quiet hours per user', 'item': qh},
             teardown],
}
out = f'{repo}/tests/integration/portaliq-api-flows.postman_collection.json'
json.dump(col, open(out, 'w'), indent='\t', ensure_ascii=False)
open(out, 'a').write('\n')
print(out, sum(len(f['item']) for f in col['item']))
