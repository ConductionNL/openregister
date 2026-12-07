# integration-company-lookup Specification (delta)

## ADDED Requirements

### Requirement: A company lookup without a usable source reads the mock KvK register

When the instance carries the `kvk` register as a mock register (`type: mock`), `KvkProvider` MUST answer
`lookupByKvkNumber()`, `searchCompanies()` and `list()` from that register if the `kvk` source is flagged `mock`, or if no
source is usable because the connector is not installed or declares no `kvk` source. The rows MUST have the shape of a
KvK search result (`kvkNummer`, `naam`, `type`, `actief`, and the main branch's `adres` when known). A configured,
non-mock source MUST NOT be bypassed, and an upstream outage MUST NOT be answered from the mock register.

#### Scenario: a demo instance without a connector
- **GIVEN** the mock KvK register holds Groenwerk Van Dijk B.V. with KvK number 90733105 and no connector is installed
- **WHEN** a consuming app looks up 90733105
- **THEN** the answer is `{ results, total: 1 }` with that company's row, and no `unavailable` flag
- @e2e exclude backend provider call; covered by PHPUnit and the kvk-demo smoke test

#### Scenario: a source flagged mock
- **GIVEN** the `kvk` source has `mock: true` with a canned body
- **WHEN** a consuming app searches "Groenwerk"
- **THEN** the rows come from the mock register, paged by the asked limit and page
- @e2e exclude backend provider call; covered by PHPUnit

#### Scenario: a real source
- **GIVEN** the `kvk` source is a configured, non-mock source
- **WHEN** a consuming app looks up a KvK number
- **THEN** the connector is asked and the mock register is not read, also when it is installed
- @e2e exclude backend provider call; covered by PHPUnit

#### Scenario: no mock register
- **GIVEN** no connector and no mock KvK register
- **WHEN** a consuming app looks up a KvK number
- **THEN** the answer degrades as before: `{ unavailable: true, cause: openconnector-down, results: [], total: 0 }`
- @e2e exclude backend provider call; covered by PHPUnit
