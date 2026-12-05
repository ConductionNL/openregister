# objects-crud

## ADDED Requirements

### Requirement: Several object list reads can be asked in one request

OpenRegister SHALL serve `POST /api/objects/reads` to an authenticated caller
with a body `{reads: [{register, schema, query}]}`, `query` the query string
of the read's `GET /api/objects/{register}/{schema}`. It SHALL answer
`{results: [{status, data, headers}]}` with one result per read in the order
asked. Identical reads SHALL run once. A batch that is not a list, carries
more than 50 reads, or has a read without a scalar register and schema or
with a query that is not a string SHALL be refused whole with 400 and run
nothing. The route SHALL be sheddable under database pressure, like the
reads it carries.

#### Scenario: a dashboard asks its lists together
- **GIVEN** a register `crm` with schemas `lead` and `deal`
- **WHEN** a caller posts reads of `crm/lead` with `_limit=3&_order[created]=desc` and of `crm/deal` with `_limit=1&stage=won`
- **THEN** the reply SHALL carry two results in that order, each with the status and body its GET returns
- @e2e exclude {no screen of its own; covered by ObjectReadBatchTest and the live comparison against the GETs}

#### Scenario: a malformed batch runs nothing
- **WHEN** a caller posts 51 reads, or a read without a schema
- **THEN** the reply SHALL be 400 and no read SHALL run
- @e2e exclude {API contract; covered by ObjectReadBatchTest}

### Requirement: A batched read answers what its GET answers

Each read SHALL be answered by the action its GET reaches, as the same
caller, with the read's own parameters, path and URI, so RBAC, multitenancy,
paging links and refusals are its GET's. Its exception and its response SHALL
pass through OpenRegister's middlewares in the order Nextcloud's dispatcher
uses, so a refusal is the same problem document (its `instance` the read's
path) and a redacted read stays redacted. Each read SHALL count against the
user rate limit of its GET; a read over it SHALL answer 429 while the others
still answer. A read that fails SHALL answer its own status; a read that
throws unanswered SHALL answer 500 without the exception's message.

#### Scenario: a read of an unknown schema
- **WHEN** a batch carries a read of `crm/nosuchschema` next to a read of `crm/lead`
- **THEN** the first result SHALL be the 404 problem document its GET returns, and the second the list
- @e2e exclude {API contract; covered by ObjectReadBatchTest and the live comparison}

### Requirement: A read the batch cannot answer like its GET is sent as its GET

A read whose query carries a parameter that is read from the request below
the controller (`_translations`, `_translationMeta`, `_lang`, `language`,
`_purpose`, `_validate`, `recurrenceOccurrences`) with a value the batch
request does not carry itself, a read that lacks such a parameter the batch
request carries, a read with a route key, and every read of a batch sent with
the portal subject header, SHALL answer 422 with `batchable: false` and SHALL
NOT run, so the client sends it as its GET. A read whose request-read
parameters are exactly the batch request's own (for example
`POST /api/objects/reads?_lang=nl` with reads carrying `_lang=nl`) SHALL be
batched: the code below the controller reads the batch request and so sees the
read's own values.

#### Scenario: a translated list
- **WHEN** a batch carries a read with `_translations=all`
- **THEN** that result SHALL be 422 with `batchable: false` and the other reads SHALL still answer
- @e2e exclude {API contract; covered by ObjectReadBatchTest}

#### Scenario: a list in the page's language
- **WHEN** a batch is posted to `/api/objects/reads?_lang=nl` with one read carrying `_lang=nl`, one carrying `_lang=en` and one carrying no `_lang`
- **THEN** the first SHALL be answered like its GET and the other two SHALL be 422 with `batchable: false`
- @e2e exclude {API contract; covered by ObjectReadBatchTest}

### Requirement: A client can tell whether the batch is served

The platform capability SHALL publish `objectReadBatch: true`, so a client
only posts the batch to an OpenRegister that serves it.

#### Scenario: the capability names the batch
- **WHEN** a client reads the capabilities
- **THEN** the OpenRegister platform block SHALL carry `objectReadBatch: true`
- @e2e exclude {capability; covered by PlatformCapabilityTest}
