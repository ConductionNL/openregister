## ADDED Requirements

### Requirement: An audit trail section may use the fields an entry recorded

A report template's audit trail source MUST be able to filter on, group by and aggregate the fields an entry recorded in its `changed` payload, named `changed.<path>`. It MUST be able to count only the entries whose referenced object the reader may read.

#### Scenario: A section filters on a recorded field
- **GIVEN** audit trail entries whose `changed` payload records `agentId`, `status`, `durationMs`, `dryRun` and `usage`
- **WHEN** a template's audit trail source filters on `changed.dryRun` not being true and on `action` being one of a list
- **THEN** only the matching entries are counted
- @e2e exclude {a report data contract with no screen of its own; asserted by the unit tests ReportAuditTrailCountsTest recorded-field filter tests}

#### Scenario: A section groups by a recorded field
- **GIVEN** the same entries
- **WHEN** a section is grouped by `changed.status` or `changed.agentId`
- **THEN** it shows one row per value with its count, and an entry without the field counts under an empty key
- @e2e exclude {a report data contract with no screen of its own; asserted by the unit tests ReportAuditTrailCountsTest recorded-field grouping tests}

#### Scenario: A section aggregates a recorded number
- **GIVEN** the same entries
- **WHEN** a section asks for the sum of `changed.usage.promptTokens`, or MEDIAN, P95 and the mean of `changed.durationMs`
- **THEN** it gives those figures over the counted entries, and an entry without the field is left out of that figure, not counted as zero
- @e2e exclude {a report data contract with no screen of its own; asserted by the unit tests ReportAuditTrailCountsTest and ReportRecordedMetricTest}

#### Scenario: Entries are scoped to the objects the reader may see
- **GIVEN** a source that names a recorded field holding an object reference (`changed.agentId`, schema `agent` of register `hermiq`)
- **WHEN** a reader who is neither administrator nor auditor renders the template
- **THEN** only entries whose referenced object that reader may read are counted, and the render is not refused
- @e2e exclude {a report data contract with no screen of its own; asserted by the unit tests ReportAuditTrailReferenceScopeTest, ReportReferenceScopeTest, ReferencedAuditTrailEntriesTest and ReportSectionSourceTest}

#### Scenario: A scoped section reads only a closed set of recorded paths
- **GIVEN** a source with a reference scope
- **WHEN** a section filters, groups or aggregates on a `changed.<path>` other than the scope field and the run paths the engine allows (status, duration, dry run, token usage)
- **THEN** the render is refused with a 400, so a template author cannot read a payload property the reader could not see
- @e2e exclude {a report data contract with no screen of its own; asserted by ReportAuditTrailReferenceScopeTest}
