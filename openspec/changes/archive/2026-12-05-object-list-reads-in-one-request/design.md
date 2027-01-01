# Design: object list reads in one request

## Why not swap the request for every service

The object read path reads the request below the controller (about 30
`lib/Service` and `lib/Db` classes inject `IRequest`). The obvious way to give
a batched read its own request everywhere, registering a decorating `IRequest`
in OpenRegister's container and switching it per read, does not work:
Nextcloud's `SameSiteCookieMiddleware` is built from the app container's
`IRequest` and types its constructor on the concrete
`OC\AppFramework\Http\Request`, so a decorator breaks every OpenRegister
request.

So a batched read gets its own request only where it is handed one, the
controller (`ObjectReadRequest`: the read's parameters, method GET, the GET's
path and URI; headers, cookies, address and token checks of the batch). The
readers below the controller keep the batch request. What they read was
inventoried (30 Nov 2026):

| Reader | Reads | Batched read |
| --- | --- | --- |
| RenderObject | `_translationMeta` | refused (422, sent as GET) |
| RecurrenceOccurrences | `recurrenceOccurrences` | refused |
| PurposeContext | `_purpose`, `X-Processing-Purpose` | param refused; header is the caller's |
| LanguageMiddleware | `_translations`, `_lang`, `language`, Accept-Language | params refused unless the batch request carries the same value itself (the middleware runs once, on the batch request); header is the caller's |
| OasValidationMiddleware | `_validate`, body | param refused; a GET has no body |
| PortalPropertyMiddleware | `X-Portal-Subject` + `schema` | the whole batch refused when the header is set |
| AuthorizationService, JsonLdSerializer, ObjectEventDeferral, RateLimitMiddleware | headers | the caller's, identical |
| AuditTrailMapper, UserActivityStamper | id, address, script name | the batch's, identical in meaning |
| SearchTrailMapper | URI, method | records the batch POST (known difference) |
| SchemaChangeHeaderMiddleware | `schema` | the breaking-change header is not carried (known difference) |

`ObjectReadList::UNBATCHABLE_PARAMS` is that list; a new reader of a request parameter on the
list path must add its parameter there.

## Middlewares

Nextcloud hands an exception to the middlewares in reverse registration
order (first response wins, a throw hands on), and then every response,
also one made of an exception, through `afterController()` in reverse order.
The batch replays both over OpenRegister's own middlewares
(`MiddlewareReplay::MIDDLEWARE_ORDER` behind the kernel contract
`ControllerMiddlewareReplayInterface`, kept equal to `MiddlewareWiring` by a
unit test), so a refusal is the same problem+json (its `instance` set to the
read's path), and anonymous and portal redaction, version and language
headers apply. Middlewares that record the HTTP request itself (call
records, metrics, load-shedding pressure, rate-limit success, bandwidth
owner) are not replayed: they record the one batch request once.

`beforeController()` is not replayed: it ran once for the batch, with the same
caller, and the before-checks that depend on the action (rate limit) are done
per read explicitly.

## Rate limit

Nextcloud's rate-limit middleware keys a GET on `ObjectsController::index`.
Each batched read registers under that key with `index()`'s own
`#[UserRateLimit]`, so a batch never widens the limit; a read over it answers
429 and the others still answer.

## Measured (sandbox reference stack, dossiq Dashboard)

Each list read 350-820 ms in the page, 2-24 ms inside one batch request.
With the page's same-task list reads sent as one batch (in-page shim, 4
interleaved rounds x 7 warm): last API answer 1440/1530/1523/1498 ->
1330/1229/1282/1432 ms, 28 -> 21 requests per load.

With nextcloud-vue#2558 (the client collecting same-task list GETs), same
JavaScript, OpenRegister's `objectReadBatch` switched off/on (3 interleaved
rounds x 7 warm): last API answer 1439/1380/1452 -> 1289/1233/1253 ms, 28 ->
21-22 requests per load, rendered text identical.
