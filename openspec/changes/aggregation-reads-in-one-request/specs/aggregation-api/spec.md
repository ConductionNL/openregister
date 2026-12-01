# aggregation-api

## ADDED Requirements

### Requirement: Aggregation reads can be asked in one request

OpenRegister SHALL serve `POST /api/objects/aggregations/batch` with a body
`{reads: [{kind, register, schema, query}]}`, `kind` one of `value`,
`grouped`, `timeseries` and `query` the query string of the read's GET. It
SHALL answer `{results: [{status, data, cache}]}` with one result per read in
the order asked, where `status` is the status that read's GET answers for the
same caller (the same validation, filter spellings, RBAC, multitenancy and
cache), `data` is the body its GET answers on success and the action's own
`{error}` body on a refusal (the problem-details envelope of the API wraps an
HTTP response, not an item of the batch), and `cache` is its `X-OR-Cache`
verdict. Identical
reads SHALL run once. A batch that is not a list, carries more than 50 reads,
or has a read without a known kind, a scalar register and schema or a string
query SHALL be refused whole with 400 and run nothing. A read that fails
SHALL answer its own status while the other reads still answer; a read that
throws SHALL answer 500 without the exception's message. The route SHALL be
sheddable under database pressure, like the reads it carries.

#### Scenario: a dashboard asks its tiles together
- **GIVEN** a register `crm` with schemas `lead` and `deal`
- **WHEN** a caller posts reads `value` of `crm/lead` with `metric=count` and `value` of `crm/deal` with `metric=sum&field=amount`
- **THEN** the reply SHALL carry two results in that order, each the body its GET returns
- @e2e exclude {no screen of its own; covered by AggregationControllerBatchTest and the live comparison against the GETs}

#### Scenario: one read is refused
- **GIVEN** a caller who may not aggregate schema `secret`
- **WHEN** the batch carries a read of `secret` and a read of `lead`
- **THEN** the first result SHALL be 403 and the second SHALL answer its value
- @e2e exclude {covered by AggregationControllerBatchTest::testAReadThatIsRefusedAnswersItsGetsRefusalAndTheOthersStillAnswer}

### Requirement: A client can tell whether the batch is served

The platform capability (`openregister.platform`) SHALL carry
`aggregationBatch: true` on every OpenRegister that serves the batch route, so
a client never posts it to one that does not.

#### Scenario: the capability names the batch
- **WHEN** a client reads the capabilities
- **THEN** `openregister.platform.aggregationBatch` SHALL be true
- @e2e exclude {covered by PlatformCapabilityTest::testTheAggregationBatchIsAdvertised}
