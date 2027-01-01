---
status: done
---

# Search Trail Recording

## Purpose

OpenRegister records a *search trail* — the term searched, the result and total counts, the response time, and the execution backend — for paginated searches so that the dashboard's "Popular Search Terms" widget and "Searches" KPI have data to display. The read side (`SearchTrailService`, `SearchTrailMapper`, popular-terms and statistics aggregations) already existed; this capability supplies the write path that feeds it.

Recording is governed by an admin-configurable retention setting `searchTrailRecordingMode` (`all` | `_search` | `none`, default `_search`), combined with the existing `searchTrailsEnabled` master switch into an effective mode. Recording is best-effort: a write failure logs a warning and never degrades search availability.

**Standards**: BIO (audit logging), AVG/GDPR Article 30 (processing register context).
**Cross-references**:
- **zoeken-filteren** — the paginated search path (`ObjectService::searchObjectsPaginated()`) where recording is invoked, covering both the SOLR/index and database backends.
- **search-index** — `IndexService::searchObjectsPaginated()` is one of the recorded backends (execution type identifies it).

**OpenSpec changes**: [search-trail-recording](../../changes/archive/2026-06-22-search-trail-recording/) _(archived 2026-06-22)_

## Requirements

### Requirement: A configurable recording mode admin setting controls which searches are recorded

The system SHALL expose an admin retention setting `searchTrailRecordingMode` with the three string values `all`, `_search`, and `none`, defaulting to `_search`. The setting SHALL be persisted in the retention settings, returned by the retention read path, accepted by the retention update path, and honored by the recording gate. The system SHALL combine `searchTrailRecordingMode` with the existing `searchTrailsEnabled` master switch into an effective mode: WHEN `searchTrailsEnabled` is false the effective mode SHALL be `none`; otherwise the effective mode SHALL be the configured `searchTrailRecordingMode`.

#### Scenario: Default recording mode is text-only
- @e2e exclude server-side mode resolution with no screen of its own; asserted per settings shape by PHPUnit SearchQueryHandlerRecordingModeTest::testTheSettingsDecide ('nothing set' resolves to _search); an API check is Newman's job, Playwright tests the UI only

- **WHEN** no `searchTrailRecordingMode` has been configured and `searchTrailsEnabled` is true
- **THEN** the effective mode is `_search` and only free-text searches are recorded

#### Scenario: Changing the mode in admin changes which searches are recorded

- **WHEN** an administrator sets `searchTrailRecordingMode` to `all` via the retention admin page and saves
- **THEN** the setting persists and every subsequent paginated search is recorded, not only free-text searches
- @e2e exclude the admin page only calls the settings endpoint; the stored value is asserted by phpunit:Service\Settings\ObjectRetentionHandlerGoldenTest::testSettingsGolden (updateRetentionSettingsOnly stores a submitted mode normalised, 'None' as `none`, and falls back to `_search` for a non-text mode; a stored 'ALL' reads back as `all`) and the recording it decides by phpunit:Service\Object\SearchQueryHandlerRecordingModeTest::testTheSettingsDecide ('all' records every search)

#### Scenario: Master switch overrides the configured mode
- @e2e exclude server-side mode resolution with no screen of its own; PHPUnit SearchQueryHandlerRecordingModeTest::testTheSettingsDecide ('disabled wins': searchTrailsEnabled false with mode all resolves to none)

- **WHEN** `searchTrailsEnabled` is false while `searchTrailRecordingMode` is `all`
- **THEN** the effective mode is `none` and no search-trail entry is created for any paginated search

### Requirement: Recording behavior follows the effective mode

WHEN a paginated search executes, the system SHALL record search-trail entries according to the effective mode: in `_search` mode it SHALL record only searches with a non-empty `_search` value; in `all` mode it SHALL record every paginated search call; in `none` mode it SHALL record nothing. Each recorded entry SHALL capture the search term, the result count on the returned page, the total number of matching results, the response time, and the execution type.

#### Scenario: Text search in `_search` mode through the database path records a trail entry
- @e2e exclude the trail row a database search writes is an API outcome (term, totals, execution type), not a screen; the browser half (the entry shown on the search trail page) is the e2e of 'An empty search stands out' and 'Changing the mode in admin'

- **WHEN** the effective mode is `_search` and a search with a non-empty `_search` term is served by the database backend
- **THEN** the system creates exactly one search-trail entry whose recorded term equals the `_search` value, whose total-results equals the search's total, and whose execution type identifies the database backend

#### Scenario: Text search in `_search` mode through the SOLR/index path records a trail entry
- @e2e exclude needs a running Solr index backend, which the e2e stack (Nextcloud + PostgreSQL, no Solr) does not run; the execution type it records is an API field with no screen

- **WHEN** the effective mode is `_search` and a search with a non-empty `_search` term is served by the SOLR/index backend
- **THEN** the system creates exactly one search-trail entry whose recorded term equals the `_search` value and whose execution type identifies the index backend

#### Scenario: Non-search list and pagination calls record nothing in `_search` mode
- @e2e exclude an absence of rows written by API calls, no screen of its own; PHPUnit SearchQueryHandlerRecordingModeTest decides the gate, Newman checks the API

- **WHEN** the effective mode is `_search` and a paginated request runs with no `_search` value (or an empty `_search`), including a subsequent page of a non-search listing
- **THEN** no search-trail entry is created for that request

#### Scenario: Every paginated call records a trail entry in `all` mode
- @e2e exclude the 'one entry per call' count is an API outcome; the browser half (a list call without a term shown on the search trail page in all mode) is the e2e of 'Changing the mode in admin changes which searches are recorded'

- **WHEN** the effective mode is `all` and a paginated search executes, whether or not it carries a `_search` value
- **THEN** the system creates exactly one search-trail entry for that call

#### Scenario: No recording in `none` mode
- @e2e exclude an absence of rows written by API calls, no screen of its own; PHPUnit SearchTrailDeferralTest::testDisabledTrailsBufferNothing and SearchQueryHandlerRecordingModeTest ('none')

- **WHEN** the effective mode is `none` and any paginated search (with or without `_search`) executes
- **THEN** no search-trail entry is created

#### Scenario: Recorded entries surface in popular terms and the searches KPI

- **WHEN** one or more searches have been recorded
- **THEN** the "Popular Search Terms" widget lists the recorded terms with their counts and the "Searches" KPI reflects the recorded total
- @e2e exclude the figures the widget and KPI show are computed in the service, asserted by phpunit:Service\SearchTrailStatisticsGoldenTest::testPopularTerms and ::testDerivedMetricsWithoutPeriod; the widget rendering is not proven here

### Requirement: Search-trail recording honors the enabled setting

WHEN search trails are disabled in the retention settings (`searchTrailsEnabled` false), the system SHALL NOT record search-trail entries even for text searches, regardless of `searchTrailRecordingMode`; WHEN the enabled setting cannot be read, the system SHALL default to recording enabled.

#### Scenario: Disabled setting suppresses recording
- @e2e exclude an absence of rows written by API calls, no screen of its own; PHPUnit SearchTrailDeferralTest::testNoShutdownCallbackIsRegisteredWhenTrailsAreDisabled and SearchQueryHandlerRecordingModeTest ('disabled wins')

- **WHEN** the `searchTrailsEnabled` retention setting is false and a text search executes
- **THEN** no search-trail entry is created

#### Scenario: Unreadable setting defaults to enabled
- @e2e exclude needs the settings store to fail mid-request, which a browser cannot cause; PHPUnit SearchQueryHandlerRecordingModeTest::testUnreadableSettingsDefaultAndWarn

- **WHEN** the retention setting cannot be read and a text search executes
- **THEN** the system records the search-trail entry (fails safe to enabled) under the default `_search` mode

### Requirement: A recording failure never fails the search

WHEN creating a search-trail entry fails for any reason, the system SHALL log a warning and return the search results normally, so that analytics recording never degrades search availability.

#### Scenario: Trail write error does not break the search
- @e2e exclude needs the trail insert to fail, which a browser cannot cause; PHPUnit SearchQueryHandlerRecordingModeTest::testAFailedTrailIsWarnedAboutAndNotCounted

- **WHEN** the search-trail write raises an error while serving a text search
- **THEN** the search response is returned unchanged to the caller and the failure is logged as a warning

### Requirement: The effective recording mode MUST be resolved from settings at most once per request

The system SHALL memoize the resolved effective recording mode for the lifetime of the request-scoped handler. Both the recording-mode gate applied before buffering and the enabled check inside the trail-logging path SHALL consult the memoized value, so a search costs at most one settings read for trail recording — not one per check.

#### Scenario: Repeated mode checks read settings once
- **WHEN** the effective recording mode is consulted multiple times while recording a single search (mode gate plus logging gate)
- **THEN** the retention settings are read exactly once and every check observes the same resolved mode
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SearchTrailDeferralTest::testRecordingModeIsMemoizedAcrossCalls

### Requirement: Search-trail entries MUST be persisted after the response, not inside the search request

The system SHALL buffer recorded search-trail entries in-request and persist them after the response has been generated (deferred flush registered at first buffering). The persisted entries SHALL carry the same fields as before (query, result count, total results, response time, execution type) — the trail schema is unchanged. The flush SHALL be fail-soft per entry: a failed insert is logged and dropped without surfacing an error, and entries buffered when the process terminates fatally MAY be lost (the trail is best-effort by contract).

#### Scenario: The search response does not wait for the trail write
- **WHEN** a recordable search executes
- **THEN** no trail insert is issued while producing the search response
- **AND** the buffered entry is persisted by the deferred flush with the values captured at search time
- @e2e exclude request timing, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SearchTrailDeferralTest::testLogSearchTrailDoesNotWriteSynchronously and phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SearchTrailDeferralTest::testFlushPersistsBufferedEntries

#### Scenario: A failing deferred insert never surfaces
- @e2e exclude needs the trail storage to reject an insert, which a browser cannot cause; PHPUnit SearchTrailDeferralTest::testFlushIsFailSoftPerEntry
- **GIVEN** the trail storage rejects the insert during the deferred flush
- **WHEN** the flush runs
- **THEN** the failure is logged as a warning, the entry is dropped, and no error reaches any caller

#### Scenario: Disabled recording buffers nothing
- **WHEN** the effective mode is `none` and a search executes
- **THEN** no entry is buffered and the deferred flush persists nothing
- @e2e exclude {a background write with no screen of its own; asserted by phpunit:Service\Object\SearchTrailDeferralTest::testDisabledTrailsBufferNothing (with recording off no trail is created and the flush persists 0)}

### Requirement: The search trail picks out the searches that found nothing

The search trail page SHALL mark each recorded search that returned no results, and the trail
statistics SHALL count the searches that found something, so an administrator can see which
searches found nothing.

#### Scenario: An empty search stands out
- **GIVEN** a recorded search for `afvalkalender` with 0 results and one for `paspoort` with 12 results
- **WHEN** an administrator opens the search trail page
- **THEN** the `afvalkalender` row is marked as a search that found nothing
- **AND** the `paspoort` row is not

#### Scenario: The statistics count the searches with results
- @e2e exclude the searches-with-results count is a field of GET /api/search-trails/statistics that no screen shows (the page shows a success rate); PHPUnit SearchTrailStatisticsTest and SearchTrailQueriesGoldenTest (non_empty_searches), the API check is Newman's job
- **GIVEN** the same two recorded searches
- **WHEN** an administrator reads the search trail statistics
- **THEN** the total is 2 and the number of searches with results is 1
