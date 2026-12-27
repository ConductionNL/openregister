---
status: proposed
---

# sparql-federation Specification

## Purpose

`SERVICE` lets a query join register data with a remote SPARQL endpoint. A query is user input and `SERVICE` is a URL fetch from inside the instance, so the remote side is an administrator allowlist checked by `SafeFetchUrl` at call time, bounded in calls, rows and time. Remote data never enters the engine; it is joined to engine results in PHP.

## ADDED Requirements

### Requirement: Only allowlisted endpoints MAY be called, and every call MUST pass SafeFetchUrl (REQ-SPF-001)

Administrators MUST maintain `sparql.service_allowlist`, a list of endpoint IRIs. A `SERVICE` IRI not on the list MUST be refused `400 service_not_allowed` before any call, also under `SERVICE SILENT`. At call time every IRI MUST pass `SafeFetchUrl::assert()`; a refusal MUST answer `400 service_not_allowed`. Outbound calls MUST carry no cookies or credentials and MUST identify OpenRegister in `User-Agent`.

#### Scenario: Not on the allowlist
- GIVEN an empty allowlist
- WHEN a query with `SERVICE <https://query.wikidata.org/sparql> { … }` runs
- THEN the response is 400 `service_not_allowed` and no HTTP request was made
- @e2e exclude {protocol surface; PHPUnit with a stub client}

#### Scenario: Allowlisted but resolving to a private address
- GIVEN `https://sparql.example/` on the allowlist whose DNS now points to `10.0.0.5`
- WHEN a query calls it
- THEN `SafeFetchUrl` refuses, the response is 400 `service_not_allowed`, no request was made
- @e2e exclude {protocol surface; PHPUnit}

#### Scenario: SILENT does not hide a refusal
- GIVEN the same query with `SERVICE SILENT`
- WHEN it runs
- THEN the response is still 400 `service_not_allowed`
- @e2e exclude {protocol surface; PHPUnit}

### Requirement: Remote calls MUST be bound joins within caps (REQ-SPF-002)

The adapter MUST send the solutions so far as a `VALUES` block of at most 500 rows per call and join the remote JSON results in PHP. Per query at most 2 `SERVICE` clauses and 10 remote calls; per call a 5 s timeout and 10,000 rows. A tripped cap MUST answer `422 service_limit_exceeded`.

#### Scenario: Bound join
- GIVEN 1,200 local solutions feeding a `SERVICE`
- WHEN the query runs
- THEN three remote calls are made, each with a `VALUES` block of at most 500 rows
- @e2e exclude {federation; PHPUnit with a stub endpoint}

#### Scenario: Too many calls
- GIVEN 6,000 local solutions feeding a `SERVICE`
- WHEN the query runs
- THEN the response is 422 `service_limit_exceeded` with `limit: 10`
- @e2e exclude {federation; PHPUnit}

### Requirement: SILENT MUST swallow remote failures only (REQ-SPF-003)

Under `SERVICE SILENT` a timeout, a 5xx or an unparseable response MUST yield an empty remote result. Without `SILENT` the same failures MUST answer `422 service_limit_exceeded` (timeout) or `502 service_failed`.

#### Scenario: Remote timeout under SILENT
- GIVEN an allowlisted stub that never answers
- WHEN a `SERVICE SILENT` query runs
- THEN the response is 200 with the local solutions unjoined
- @e2e exclude {federation; PHPUnit}

### Requirement: The service description MUST advertise federation only when it is possible (REQ-SPF-004)

`sd:feature sd:BasicFederatedQuery` MUST be present when the allowlist is non-empty and absent otherwise.

#### Scenario: Empty allowlist
- GIVEN no allowlisted endpoint
- WHEN the service description is fetched
- THEN `sd:BasicFederatedQuery` is absent
- @e2e exclude {protocol surface; Newman}
