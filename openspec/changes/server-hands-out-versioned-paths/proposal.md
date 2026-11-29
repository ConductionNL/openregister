# The server hands out versioned paths

## What was wrong

The unversioned API paths retire on 1 March 2027 (RFC 8594 `Sunset`, decision
(a) of 27 Nov 2026; `callers-use-the-versioned-api` moved OpenRegister's own
frontend and `@conduction/nextcloud-vue`). The paths the server itself hands
out still named the unversioned paths: flow node `optionsFrom`, the incoming
webhook address a flow shows an administrator (and the administrator gives to
an outside system), the RFC 9253 `LINK` of every task and calendar event an
object writes, the collaboration resource card and the object URL of a URN
resolution. Every one of them stops answering at the sunset; a webhook address
configured in an outside system fails silently.

Worse, since the frontend calls `/api/v1/`, the places that RECOGNISE an object
path missed the versioned one: a CloudEvent for a write through
`/api/v1/objects/...` carried no `subject`, a pasted `/api/v1/objects/...` link
got no Smart Picker preview and resolved to no URN, and the breaking-change gate
of a schema counted no caller that uses `/api/v1/`.

## What changes

- Emitted paths name `/api/v1/`: flow node `optionsFrom`, the flow webhook
  address, task and event `LINK`s, the collaboration resource reference and the
  URN resolver's object URL. Stored values (links in existing calendar items,
  webhook addresses already handed out) keep working until the sunset.
- Recognisers accept both paths: CloudEvent subjects, the object reference
  patterns (parse and cache invalidation), the URN resolver, and the schema
  breaking-change gate's caller prefixes.

## Not in this change

Response headers that name a successor or a contract path (`Link`
successor-version, `/api/versions/`), and fleet apps' raw `fetch(generateUrl())`
calls (their own lanes).
