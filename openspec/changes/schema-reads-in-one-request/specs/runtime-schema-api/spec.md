# runtime-schema-api

## ADDED Requirements

### Requirement: Several schema reads can be asked in one request

OpenRegister SHALL serve `POST /api/schemas/reads` to an authenticated caller
with a body `{reads: [{schema, register?, _extend?}]}`. It SHALL answer
`{results: [{status, data}]}` with one result per read in the order asked,
each read answered as its `GET /api/schemas/{schema}?register={register}`
with that `_extend` would be answered for the same caller: the same
resolution inside the named register, the same read guard, the same refusal
status and body, the same schema body. The batch request's `_lang` and
`Accept-Language` SHALL apply to every read. Identical reads SHALL run once.
A batch that is not a non-empty list, carries more than 50 reads, or has a
read without a scalar schema, with a register that is not a scalar, or with
an `_extend` that is not a list of strings SHALL be refused whole with 400
and run nothing. The route SHALL NOT be a public page.

#### Scenario: a board asks the schemas of its lists together
- **GIVEN** a register `crm` carrying schemas `lead` and `deal`
- **WHEN** a caller posts reads of `lead` and `deal` in register `crm`
- **THEN** the reply SHALL carry two results in that order, each with the status and body its GET returns
- @e2e exclude {no screen of its own; covered by SchemaReadBatchTest, SchemasControllerReadsTest and the live comparison against the GETs}

#### Scenario: a schema the register does not carry
- **WHEN** a caller posts a read of `invoice` in register `crm`, which does not carry it
- **THEN** that read's result SHALL be the 404 and diagnosis its GET returns, and the other reads SHALL be answered
- @e2e exclude {API contract; covered by SchemasControllerReadsTest}

#### Scenario: a malformed batch runs nothing
- **WHEN** a caller posts 51 reads, or a read without a schema
- **THEN** the reply SHALL be 400 and no read SHALL run
- @e2e exclude {API contract; covered by SchemaReadBatchTest}

### Requirement: A client can tell whether the schema batch is served

The platform capability SHALL carry `schemaReadBatch: true`, so a client
sends schema reads together only to an OpenRegister that serves the batch.

#### Scenario: the capability names the batch
- **WHEN** a client reads the capabilities
- **THEN** `openregister.platform.schemaReadBatch` SHALL be true
- @e2e exclude {capability contract; covered by PlatformCapabilityTest}
