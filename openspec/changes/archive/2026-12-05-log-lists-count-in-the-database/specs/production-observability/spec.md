# production-observability

## ADDED Requirements

### Requirement: Delivery log lists count their totals without reading every log

The `total` of `GET /api/webhooks/logs` and `GET /api/endpoints/logs` SHALL be
counted by the database with the same filter as the listed page (all logs, one
webhook, or the endpoints the reader may see), without reading or hydrating every
log row. The total SHALL equal the number of rows the unbounded list returns.

#### Scenario: a long delivery log
- **GIVEN** 20,000 webhook delivery logs
- **WHEN** an administrator reads `GET /api/webhooks/logs?limit=50`
- **THEN** the answer SHALL hold 50 logs and `total` 20,000
- **AND** no more than the 50 listed rows SHALL be read from the database
- @e2e exclude {rows read have no screen; covered by LogListCountsTest and the live comparison}
