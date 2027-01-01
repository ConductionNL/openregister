---
status: in-progress
---

# unified-search-provider Specification

## OpenSpec changes

- `unified-search-index` (in-progress) — fixes cross-schema unified search
  over the magic tables (correct per-schema register resolution + bounded
  batched UNION fan-out with PHP merge/sort/paginate); no secondary index,
  no Solr.
- `unified-search-index-table` (archived 2026-12-05): an opt-in per-object
  index (`search_index_enabled`) that tells unified search which searchable
  schemas can hold a hit, so a selective term opens only those tables.

## Purpose

OpenRegister provides Nextcloud unified search (top-bar magnifier) over
register objects for the entire fleet, centrally, via
`lib/Search/ObjectsProvider.php` (id `openregister_objects`). Leaf apps do
NOT register their own `OCP\Search\IProvider`; they participate by claiming
(register, schema) pairs through the deep-link registry, which supplies
result URLs, icons, and display names. The provider enforces OR RBAC, tenant
isolation, the published predicate, and schema-level search exposure in one
place, and returns labeled, excerpted, paginated results.

@e2e exclude The unified-search surface is rendered entirely by Nextcloud's own top-bar search chrome (no OpenRegister Vue component); the provider is a server-side OCP\Search\IProvider. Its observable behaviour is covered by PHPUnit (tests/Unit/Search/ObjectsProviderTest.php) and by Newman against the OCS search endpoint (tests/integration/openregister-unified-search.postman_collection.json), per the Playwright-UI-only / Newman-for-API rule.

## Requirements

### Requirement: OpenRegister MUST be the single fleet-wide unified search provider for register objects

OpenRegister MUST register exactly one `OCP\Search\IProvider`
(`ObjectsProvider`, id `openregister_objects`) covering objects in all
registers. Consuming apps MUST NOT register their own search provider
for objects stored in OpenRegister; they declare themselves via the
deep-link registry instead.

#### Scenario: One provider serves results for objects owned by multiple apps
- GIVEN pipelinq objects (register `pipelinq`) and procest objects (register `case-management`) exist
- WHEN a user searches a term matching one object of each app in Nextcloud unified search
- THEN both results appear under the single `openregister_objects` provider section
- AND neither pipelinq nor procest contributes its own provider section

#### Scenario: Standalone install keeps working
- GIVEN OpenRegister is installed without any consuming apps
- WHEN a user searches in unified search
- THEN the provider returns matching objects with OpenRegister's own labeling and object-view URLs
- @e2e exclude covered by tests/Unit/Search/ObjectsProviderTest.php::testUnclaimedResultKeepsOpenRegisterLabel and tests/Unit/Search/ObjectsProviderTest.php::testUnclaimedResultUrlFallsBackToTheObjectPage (phpunit)

### Requirement: Search results MUST respect OR RBAC, tenant isolation, and the published predicate

The provider MUST execute cross-schema unified search over the
OpenRegister magic tables themselves (no secondary/denormalised index,
and no Solr/Elasticsearch), and MUST delegate access control to the
existing OR search pipeline by querying with `_rbac: true` and
`_multitenancy: true`. It MUST NOT apply a weaker (or duplicate) access
filter of its own. The result set MUST contain only objects the searching
user may read: objects granted via RBAC scopes, plus objects readable
through the published predicate (`@self.published` set and in the past,
`@self.depublished` unset or in the future), scoped to the user's active
organisation. Soft-deleted objects MUST never be returned. The
batched-fan-out, merge, sort, and pagination layer MUST only re-merge
rows the pipeline already authorised — it MUST NOT widen the result set.

#### Scenario: User only sees objects they may read
- GIVEN user `alice` has an RBAC read grant on schema `client` but not on schema `salary`
- AND a `salary` object and a `client` object both match the term `Jansen`
- WHEN `alice` searches for `Jansen`
- THEN the `client` object is in the results
- AND the `salary` object is NOT in the results
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; the pipeline applies the rule and the provider only switches it on and re-merges; asserted by phpunit:Search\ObjectsProviderTest::testTheProviderListsOnlyWhatThePipelineAuthorisesForTheReader

#### Scenario: Published objects are findable without an explicit grant
- GIVEN user `bob` has no RBAC grant on schema `publication`
- AND a `publication` object matching `subsidieregeling` has `@self.published` in the past and no `@self.depublished`
- WHEN `bob` searches for `subsidieregeling`
- THEN the published object IS in the results
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; the pipeline applies the rule and the provider only switches it on and re-merges; asserted by phpunit:Search\ObjectsProviderTest::testTheProviderListsOnlyWhatThePipelineAuthorisesForTheReader

#### Scenario: Unpublished and depublished objects are hidden from ungranted users
- GIVEN user `bob` has no RBAC grant on schema `publication`
- AND one matching object has `@self.published` unset and another has `@self.depublished` in the past
- WHEN `bob` searches for the matching term
- THEN neither object is in the results
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; the pipeline applies the rule and the provider only switches it on and re-merges; asserted by phpunit:Search\ObjectsProviderTest::testTheProviderListsOnlyWhatThePipelineAuthorisesForTheReader

#### Scenario: Tenant isolation in search results
- GIVEN organisations `gemeente-a` and `gemeente-b` each have objects matching `kerkstraat`
- WHEN a user whose active organisation is `gemeente-a` searches for `kerkstraat`
- THEN only `gemeente-a` objects are returned
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; the pipeline applies the rule and the provider only switches it on and re-merges; asserted by phpunit:Search\ObjectsProviderTest::testTheProviderNeverWidensToAnotherOrganisationOrToDeletedRows

#### Scenario: Soft-deleted objects never appear
- GIVEN an object matching the term has been soft-deleted
- WHEN any user searches for the term
- THEN the deleted object is NOT in the results
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; the pipeline applies the rule and the provider only switches it on and re-merges; asserted by phpunit:Search\ObjectsProviderTest::testTheProviderNeverWidensToAnotherOrganisationOrToDeletedRows

### Requirement: Schemas MUST control their unified-search exposure via the `searchable` flag

The provider MUST honour the existing `Schema.searchable` boolean
(default `true`). Objects of a schema with `searchable = false` MUST
NOT appear in unified search results, and the exclusion MUST be applied
inside the search query (not by post-filtering a result page). An
explicit `schema` custom filter targeting a non-searchable schema MUST
return an empty result set.

#### Scenario: Opted-out schema disappears from search
- GIVEN schema `internal-note` has `searchable = false`
- AND an `internal-note` object matches the term `reorganisatie`
- WHEN a user with full RBAC grants searches for `reorganisatie`
- THEN no `internal-note` object is in the results
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testNonSearchableSchemasConstrainedToAllowList

#### Scenario: Default schemas remain searchable
- GIVEN a newly created schema with no explicit `searchable` value
- WHEN its objects match a search term
- THEN they appear in unified search (default is `true`)
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testDefaultSchemasRemainSearchable

#### Scenario: Explicit schema filter cannot bypass opt-out
- GIVEN schema `internal-note` (id 17) has `searchable = false`
- WHEN a search is performed with the custom filter `schema=17`
- THEN the provider returns an empty result set
- @e2e exclude covered by tests/Unit/Search/ObjectsProviderTest.php::testExplicitSchemaFilterCannotBypassOptOut (phpunit)

### Requirement: The provider MUST bound the number of schemas one pipeline query spans

Every schema is its own table, and the pipeline answers a cross-schema
search with one statement that unions all of them; the database holds a
lock on every table and every index for the whole statement. On an
instance with 1,272 searchable schemas that exhausted Postgres's lock
table (`max_locks_per_transaction`) and the section went blank. The
provider MUST always pass the searchable allow-list (even when no schema
opted out), split into chunks of at most 50 schemas, query each chunk
separately, merge the chunk pages in the pipeline's order (relevance
descending, then uuid ascending) and slice the requested page from the
merge. A chunk that fails MUST be logged at error level, naming the
schemas it spanned, and skipped; the other chunks MUST still answer.
Raising the database setting is not the fix.

#### Scenario: A many-schema instance still answers
- GIVEN 120 searchable schemas
- WHEN a user searches for `Dakkapel`
- THEN the provider issues three pipeline queries, none spanning more than 50 schemas, together covering every searchable schema exactly once
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testManySchemasAreSearchedInBoundedChunks

#### Scenario: Chunk pages are merged in pipeline order
- GIVEN two chunks answer rows in their own order and one row carries a higher relevance
- WHEN the first page of three is handled
- THEN the entries are the most relevant row first, then the rest by uuid, cut at three, with cursor `3`
- @e2e exclude covered by tests/Unit/Search/ObjectsProviderTest.php::testChunkPagesAreMergedInPipelineOrderAndSliced (phpunit)

#### Scenario: A failed chunk does not blank the section
- GIVEN one chunk's query fails with `out of shared memory`
- WHEN a user searches
- THEN an error naming the chunk and its schema ids is logged and the other chunk's rows are returned
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testAFailedChunkIsLoggedAsAnErrorAndTheOthersStillAnswer

### Requirement: Results MUST be labeled per owning app and register

Each `SearchResultEntry` MUST identify its owner: for a (register,
schema) pair claimed in the deep-link registry, the entry icon MUST be
the registered app icon (rendered rounded) and the subline MUST start
with `{App display name} · {Register title} · {Schema title}`. For
unclaimed pairs the entry keeps the OpenRegister icon and the subline
starts with `Open Register · {Register title} · {Schema title}`.

#### Scenario: Claimed result carries the owning app's label and icon
- GIVEN pipelinq registered `pipelinq::client` with `displayName: 'Pipelinq'`
- WHEN a search returns a client object
- THEN the entry icon is pipelinq's registered icon (rounded)
- AND the subline starts with `Pipelinq · `
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testClaimedResultCarriesAppLabelAndRoundedIcon

#### Scenario: Display name defaults to the app id
- GIVEN procest registered `case-management::case` without a `displayName`
- WHEN a search returns a case object
- THEN the subline starts with `procest · `
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testDisplayNameDefaultsAreOwnerLabel

#### Scenario: Unclaimed result keeps the OpenRegister label
- GIVEN no app has claimed `case-management::audit-log`
- WHEN a search returns an `audit-log` object
- THEN the entry icon is `icon-openregister`
- AND the subline starts with `Open Register · `
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testUnclaimedResultKeepsOpenRegisterLabel

#### Scenario: Mixed result page labels every entry by its own owner
- GIVEN one matching object each from `pipelinq::client` (claimed), `case-management::case` (claimed), and `case-management::audit-log` (unclaimed)
- WHEN a single search returns all three
- THEN each entry carries its own owner's label and icon independently
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testMixedPageLabelsEachEntryByItsOwner

### Requirement: Result URLs MUST deep-link to the owning app's object detail route

The provider MUST resolve each entry URL through
`DeepLinkRegistryService::resolveUrl()` using the object's `@self`
data; when no registration exists for the (register, schema) pair, the
URL MUST fall back to
`IURLGenerator::linkToRoute('openregister.ui.objectDetail', ...)`. Apps
declare their detail-route pattern exclusively via the existing
boot-time `DeepLinkRegistrationEvent`; this capability introduces no
second declaration mechanism.

#### Scenario: Claimed result links into the owning app
- GIVEN pipelinq registered `urlTemplate: '/apps/pipelinq/#/clients/{uuid}'` for `pipelinq::client`
- WHEN a search returns the client object with UUID `abc-123`
- THEN the entry URL is `/apps/pipelinq/#/clients/abc-123`
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ObjectsProviderTest::testAClaimedHitLinksToTheConsumingAppsPage

#### Scenario: Unclaimed result links to OpenRegister's object view
- GIVEN no registration exists for the matched object's (register, schema) pair
- WHEN the entry is built
- THEN its URL is the `openregister.ui.objectDetail` route for that register, schema, and UUID
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testUnclaimedResultUrlFallsBackToTheObjectPage

### Requirement: A deep-link template may name an object property

The data handed to `DeepLinkRegistryService::resolveUrl()` SHALL carry the
object's own top-level scalar properties beside the `@self` metadata, so a
template such as `/apps/dossiq/cases/{case}` is filled. Each property value
SHALL be URL-encoded, because it is record data and must not change which page
the link opens. On a name clash the metadata (`uuid`, `register`, `schema` and
the `@self` keys) SHALL win. A property whose value is not scalar SHALL NOT be
offered as a link value.

#### Scenario: A template names a property of the object
- GIVEN dossiq registered `urlTemplate: '/apps/dossiq/cases/{case}'`
- AND a matched object carries `case: "c-42"`
- WHEN the entry is built
- THEN its URL is `/apps/dossiq/cases/c-42`
- @e2e exclude covered by tests/Unit/Service/Search/ObjectSearchResultFormatterTest.php::testADeepLinkTemplateCanNameAnOwnProperty (phpunit)

#### Scenario: A property cannot override the metadata
- GIVEN a matched object carries a property named `uuid` with another value
- WHEN the entry is built
- THEN `{uuid}` is filled from the object's `@self.id`
- @e2e exclude covered by tests/Unit/Service/Search/ObjectSearchResultFormatterTest.php::testMetadataWinsOverAnOwnPropertyOfTheSameName (phpunit)

### Requirement: Result sublines MUST contain an excerpt of the matched content

When the search was term-driven, the subline MUST end with an excerpt:
up to ±60 characters of context around the first case-insensitive
occurrence of the term across the object's top-level scalar string
values (in schema property order, `@self` excluded), ellipsised, with
the matched substring included verbatim. When no string field contains
the term (numeric/relational match) or the search is filter-only, the
excerpt MUST fall back to the object's `summary`, then a truncated
`description`, then be omitted. Excerpts MUST be derived from the
rendered object the user is allowed to read, so row/field-level
security applies to excerpt content.

#### Scenario: Excerpt around the matched term
- GIVEN an object whose `notes` field contains `…afspraak met mevrouw Jansen over de vergunning…`
- WHEN a user searches for `Jansen`
- THEN the entry subline ends with an ellipsised fragment containing the verbatim substring `Jansen`
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testExcerptAroundMatchedTerm

#### Scenario: Fallback when the match is not in a string field
- GIVEN an object matched on a numeric field and having `summary = 'Kapvergunning eik Kerkstraat'`
- WHEN the entry is built
- THEN the subline excerpt is `Kapvergunning eik Kerkstraat`
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testExcerptFallsBackToSummaryWhenMatchNotInString

#### Scenario: Field-level security redacts excerpt sources
- GIVEN a field hidden from the searching user by field-level security contains the matched term
- WHEN the entry is built
- THEN the excerpt MUST NOT reveal the hidden field's content
- AND the excerpt falls back per the summary/description chain

### Requirement: The unified-search provider MUST search extracted file text

`ObjectsProvider` SHALL let a term match text extracted from attached files
as well as object fields. With the file arm wired (the default), the file text
is searched by its own bounded chunk query and answered as a file hit that
links to its owning object ("The provider searches file content beside object
data"); the object query then no longer carries `_content_search`. Without the
file arm, the provider passes `_content_search: true` to
`searchObjectsPaginated()`, so the owning object itself is returned. A result
SHALL never be a bare chunk without its owning object.

#### Scenario: A term found only inside an attached file returns its object

- **GIVEN** an object whose own fields do not contain a term, with an attached
  file whose extracted text does
- **WHEN** an entitled user searches Nextcloud for that term
- **THEN** the result links to the owning object's deep-link URL: as one file
  hit naming the file when the file arm is wired, or as the object itself,
  through `_content_search`, when it is not
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject and OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testWithoutTheFileArmTheOlderWideningStays

#### Scenario: Object-field matches are unaffected

- **GIVEN** the searches that worked before this change
- **THEN** they return the same objects, in the same order, ahead of any file hit
- **NOTE** content search widens a result set. A change that reorders or drops
  existing hits is a regression in the fleet's main search bar, and would be
  noticed as "search got worse" rather than as this change
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testAnObjectHitIsMarkedAsAnObjectBesideTheFileHit

#### Scenario: A user gets no file-text hit from an object they may not read

- **GIVEN** an attached file on an object outside the user's RBAC or tenant
  scope
- **THEN** its text produces no result
- **AND** an entitled user searching the same term DOES get it — both in one
  test, because a content search that matched nothing at all would satisfy the
  refusal by itself
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testTheSameFileTextIsAHitForAReaderAndNoneForAnOutsider

### Requirement: Excerpts MUST continue to derive from the rendered object

An excerpt on an object hit SHALL be derived from the object as rendered for
that user, never from file text. Field-level redaction SHALL therefore apply
to object-hit excerpts unchanged. The excerpt of a file hit is the matching
passage of the file itself and is governed by the user's right to read that
file, not by field redaction on the owning object.

#### Scenario: A redacted field does not appear in an excerpt via file text

- **GIVEN** a user redacted out of a field, and an attached file whose
  extracted text contains that field's value
- **WHEN** the object is returned as a content-search hit
- **THEN** the object hit's excerpt does not contain the redacted value
- **AND** the file hit's excerpt is the file's own passage, shown because the
  user may read the file
- **NOTE** decided 28 Dec 2026: the file's own read right governs its text, so
  a file hit discloses nothing the user cannot already open
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ContentSearchFileHitsTest::testARedactedFieldValueInAFileIsNotInTheObjectHitExcerpt

### Requirement: Content search MUST be bounded and measured

The provider SHALL bound the chunk-candidate set and SHALL NOT issue an
unbounded keyword pass. The latency cost SHALL be measured before and after.

#### Scenario: The candidate set is capped

- **GIVEN** a term matching a very large number of chunks
- **THEN** the provider returns within its declared bound rather than scanning
  the corpus: the chunk query carries an explicit candidate limit
- @e2e exclude the search bar is Nextcloud's own; the bound on the chunk query is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject

#### Scenario: The cost is recorded, not assumed

- **GIVEN** a representative corpus
- **WHEN** the same query set runs with and without `_content_search`
- **THEN** both latencies are recorded in the change
- **AND** the comparison is like-for-like — same corpus, same warm/cold state,
  same query set. A single run against a warm cache is not a measurement, and
  this provider runs in the global search bar where regressions are felt by
  every user at once

### Requirement: The provider MUST paginate results with a cursor

The provider MUST read the query limit (capped at 25 per page) and the
cursor (integer offset serialised as string) from `ISearchQuery`, pass
them as `_limit`/`_offset`, and return `SearchResult::paginated()` with
the next-offset cursor when a full page was returned, or
`SearchResult::complete()` when the page was short or empty.

#### Scenario: Full first page returns a cursor
- GIVEN 60 objects match the term
- WHEN the first search request (no cursor) is handled
- THEN 25 entries are returned with a paginated result carrying cursor `25`
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testFullFirstPageReturnsCursor

#### Scenario: Requesting the next page continues without duplicates
- GIVEN the previous page returned cursor `25`
- WHEN the search is repeated with cursor `25`
- THEN entries 26–50 are returned and no UUID from the first page reappears
- @e2e exclude search provider output logic asserted in unit tests, no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testSecondPageUsesCursorOffset

#### Scenario: Short page completes the result
- GIVEN 10 objects match the term
- WHEN the first page is handled
- THEN all 10 entries are returned as a complete (non-paginated) result
- @e2e exclude asserted on the provider the Nextcloud search bar calls; asserted by phpunit:Search\ObjectsProviderTest::testShortPageCompletesResult

### Requirement: Cross-schema search MUST resolve each schema's owning register correctly

For a cross-schema search the provider/mapper MUST pair every searchable
schema with its OWN owning register — the register whose `getSchemas()`
contains that schema id — by building a `schema_id → register` map across
all candidate registers. It MUST NOT fall back to an arbitrary register
(e.g. `reset($registers)`) when no register filter is supplied. The query
for each schema MUST target that schema's real magic table
`oc_openregister_table_{register}_{schema}`. A schema whose owning
register cannot be resolved, or whose magic table does not exist, MUST be
skipped (logged), not fail the whole search. The cross-schema path MUST be
reached even when the query carries only a searchable-schema set and no
register filter.

#### Scenario: Object links to its real register, not a fallback
- GIVEN schema `case` belongs to register `case-management` (not the first-loaded register)
- AND a `case` object matches the term
- WHEN a user with the right to read it searches for that term
- THEN the result is found in `case-management`'s magic table
- AND the result links to the `case-management` register/route, not a fallback register
- @e2e exclude the search bar is Nextcloud's own; the pairing of each schema with the register that lists it (never the first loaded one, and a schema whose register cannot be resolved is skipped and logged) is asserted by phpunit:Db\MagicMapper\MagicMapperMultiSchemaSearchGoldenTest::testMultiSchemaSearchMatchesGolden (cases "membership, lazy registers" and "given registers")

#### Scenario: Schema-only query (no register filter) still searches cross-schema
- GIVEN the provider passes the searchable-schema set with no register filter
- WHEN a user searches for a matching term
- THEN the cross-schema path executes and returns matches across schemas
- @e2e exclude the search bar is Nextcloud's own; a schema set with no register filter reaching the cross-schema search is asserted by phpunit:Db\MagicMapper\MagicMapperMultiSchemaSearchGoldenTest::testMultiSchemaSearchMatchesGolden (cases "membership, lazy registers" and "membership, no rbac")

#### Scenario: Schema with a missing table is skipped, not fatal
- GIVEN one searchable schema has no corresponding magic table
- WHEN a cross-schema search runs
- THEN that schema is skipped and logged
- AND results from the other searchable schemas are still returned
- @e2e exclude the search bar is Nextcloud's own; a table whose search fails (as a missing table's does) being logged as an error and skipped while the other tables still answer is asserted by phpunit:Db\MagicMapper\MagicMapperSequentialPairsGoldenTest::testSequentialPairsMatchGolden (pair case "failing-middle")

### Requirement: Cross-schema search MUST use bounded, batched fan-out that stays under database limits

The cross-schema search MUST split the resolved (register, schema) pairs
into batches small enough that each batch's `UNION` statement stays under
the database's limits (target-list column count, `IN`-list size, and
statement-size / UNION-arm count). Each batch MUST be executed, then the
per-batch result sets MUST be merged, sorted by relevance/score with a
stable tiebreaker, and paginated (offset/limit) in PHP across all batches.
Only schemas flagged `searchable = true` whose magic table exists MUST be
included. The search MUST NOT issue a single `UNION` over all searchable
tables when that would exceed a database limit.

#### Scenario: Very high searchable-schema count does not trip DB limits
- GIVEN an instance with more than 1000 searchable schemas
- AND an object matching `bestemmingsplan` exists in one of them
- WHEN a user with the right to read it searches for `bestemmingsplan`
- THEN the object is returned
- AND the query does not raise the 1664-column (`54011`) or >1000-expression `IN` errors
- @e2e exclude asserted on the provider the Nextcloud search bar calls; asserted by phpunit:Search\ObjectsProviderTest::testManySchemasAreSearchedInBoundedChunks

#### Scenario: Results are ordered and paginated across batches
- GIVEN matching objects exist across schemas spread over multiple batches
- WHEN the first page of results is requested
- THEN the page contains the top-ranked matches across all batches in relevance order
- AND requesting the next page continues without duplicating earlier entries
- @e2e exclude asserted on the provider the Nextcloud search bar calls; asserted by phpunit:Search\ObjectsProviderTest::testChunkPagesAreMergedInPipelineOrderAndSliced and Search\ObjectsProviderTest::testSecondPageAcrossChunksSlicesTheMergedHead

#### Scenario: Only searchable schemas with an existing table are queried
- GIVEN schema `internal-note` has `searchable = false`
- AND schema `ghost` is searchable but has no magic table
- WHEN a cross-schema search runs
- THEN neither `internal-note` nor `ghost` contributes a UNION arm

### Requirement: Nextcloud search finds the flow tasks a user may see

OpenRegister SHALL register a unified-search provider for flow tasks. For a term it SHALL return the tasks the current user would see in their task inbox (assigned to them, offered to one of their groups, or watched by them) whose title or description matches the term, case and accent insensitively, open tasks before finished ones, paged with a cursor.

#### Scenario: a caseworker finds the callback task

- **GIVEN** a task "Terugbellen mevrouw Jansen" assigned to the caseworker
- **WHEN** the caseworker searches "terugbellen jansen" in Nextcloud's search bar
- **THEN** the Tasks section lists the task, and the result opens its task page
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\FlowTasksProviderTest::testAMatchIsListedWithItsSublineAndPage

### Requirement: A flow task search result names the task and opens it

Each result SHALL carry the task title, a subline with state, due date and the subject's title when the user may read the subject, and a link that opens the task: the subject's owning app's registered task route when there is one, otherwise `/apps/openregister/flow-tasks/{uuid}`.

#### Scenario: an app's own task view wins

- **GIVEN** a task whose subject belongs to an app that registered a task route in the deep link registry
- **WHEN** the task is found
- **THEN** the result links to that app's route
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\FlowTasksProviderTest::testAnAppsOwnTaskRouteWins

### Requirement: Flow task search never shows more than the inbox

The provider SHALL NOT return a task the inbox would not show the user, an administrator included.

#### Scenario: someone else's task is not found

- **GIVEN** a task assigned to another user, not offered to any of the searcher's groups and not watched by the searcher
- **WHEN** the searcher searches its exact title
- **THEN** the Tasks section does not list it
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\FlowTasksProviderTest::testTheInboxQueryIsTheAccessRule

### Requirement: The provider searches file content beside object data

The unified search provider SHALL return hits from the extracted text of
files attached to register objects beside hits from object data, in one
result list, each hit carrying a `kind` of `object` or `file`, the owning
object's deep link and, for a file hit, the file name and a matching excerpt.
File hits SHALL respect the same RBAC and `searchable` predicate as object
hits.

#### Scenario: a word that occurs only inside an attached file is found

- **GIVEN** an object of a searchable schema with an attached text file containing "waterschapsheffing" and no object field containing that word
- **WHEN** the user searches "waterschapsheffing"
- **THEN** the result list holds one hit of kind `file` naming the file and linking to the object
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject

#### Scenario: a file hit names its passage and its owning object apart

- **GIVEN** the file hit for "waterschapsheffing" above
- **WHEN** a client reads the hit's attributes
- **THEN** `excerpt` holds the matching passage alone, without the owner's title
- **AND** `object`, `register` and `schema` name the object the file is attached to, so an app listing its own records puts the passage on that record's row (dossiq#6607)
- @e2e exclude a hit's attributes, no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject

### Requirement: The provider accepts scopes and advertises them

The unified search provider SHALL accept zero or more scopes of the form
`app:<id>`, `register:<slug>`, `schema:<slug>` or `files`, SHALL narrow the
searched schemas to the scopes before the chunked schema loop, and SHALL
advertise the scopes available to the current user in its OCS capability.

#### Scenario: a schema scope hides other schemas

- **GIVEN** two searchable schemas `case` and `contact` each holding an object titled "Vergunning"
- **WHEN** the user searches "Vergunning" with scope `schema:case`
- **THEN** only the `case` hit is returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Search\SearchScopesTest::testASchemaScopeHidesTheOtherSchemas

### Requirement: The same contract holds with and without a search backend

The provider SHALL answer the same query shape whether a search backend is
configured or not, using the database full-text path and the file-chunk
table when none is, and SHALL name the backend used in the response.

#### Scenario: an instance without a backend still returns file hits

- **GIVEN** an instance with no search backend configured and an object with an attached file containing "dijkgraaf"
- **WHEN** the user searches "dijkgraaf"
- **THEN** a file hit is returned and the response names the database backend
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ContentSearchFileHitsTest::testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject (backend database)

### Requirement: Timeline entries are searched across objects (REQ-TER-006)

The provider SHALL search timeline entries as their own result kind,
indexed with their object, kind, author, time, visibility and declared
fields. Results SHALL be resolved with the same access as the object and
SHALL honour the entry's internal or public visibility. A hit SHALL name
both the object and the entry.

#### Scenario: a Woo request finds every mention of a subject

- **GIVEN** entries on three objects mentioning one subject
- **WHEN** a user who may read all three searches for it
- **THEN** three entry hits are returned, each naming its object

#### Scenario: an internal entry stays out of a public reader's results

- **GIVEN** an internal entry matching a term
- **WHEN** a subject-scoped portal reader searches for it
- **THEN** it is not returned

#### Scenario: an entry on an unreadable object is absent

- **GIVEN** an entry matching a term on an object the searcher may not read
- **WHEN** they search
- **THEN** it is not returned
- @e2e exclude covered by tests/Unit/Notifications/Service/Timeline/TimelineEntrySearchServiceTest.php::testAnEntryOnAnUnreadableObjectIsAbsent (phpunit)

### Requirement: A claiming app has its own search provider identity (REQ-PSP-001)

For each app that claims a (register, schema) pair, the system SHALL
expose a search provider identity carrying that app's id, display name and
order, over the one shared query implementation. A user SHALL be able to
search within one such identity and receive only that app's claimed pairs.
An unclaimed pair SHALL keep the OpenRegister identity.

#### Scenario: a user searches one app alone

- **GIVEN** two apps each claiming their own register and schema
- **WHEN** a user searches within the first app's provider
- **THEN** only objects of that app's claimed pairs are returned
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ObjectsProviderTest::testSearchingWithinOneIdentityReturnsOnlyThatAppsPairs

#### Scenario: an unclaimed pair is unchanged

- **GIVEN** a register and schema no app claims
- **WHEN** a user searches everything
- **THEN** its objects appear under the OpenRegister identity, as before
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ObjectsProviderTest::testAnUnclaimedPairKeepsTheOpenRegisterIdentity

### Requirement: A schema declares its result title, subline and ordering date (REQ-PSP-002)

A schema MAY declare which property provides a search result's title,
which provides its subline, and which date property orders results. Where
a schema declares none, the provider SHALL keep its current derivation.

#### Scenario: a case reads as a case in the search bar

- **GIVEN** a schema declaring a title property and a subline property
- **WHEN** one of its objects matches a search
- **THEN** the entry shows those values
- @e2e exclude covered by tests/Unit/Service/Search/SearchResultDeclarationTest.php::testACaseReadsAsACaseInTheSearchBar (phpunit)

#### Scenario: an undeclared schema behaves as today

- **GIVEN** a schema declaring none of the three
- **WHEN** one of its objects matches
- **THEN** the entry is built exactly as before this change
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Search\SearchResultDeclarationTest::testAnUndeclaredSchemaBuildsTheEntryExactlyAsBefore

### Requirement: Unified search MUST ask a per-object index which schemas can hold a hit when it is enabled

When the index flag is on, the provider MUST first ask a per-object index table, in
one query, which of the searchable schemas can hold a hit for the term, and open
only those schemas' tables. The magic-table search then runs over the remaining
schemas exactly as before, so the searchable-schema allow-list, RBAC, tenant
isolation, the published predicate, ordering and paging stay in one place and
the index can never show a user an object the magic-table path would hide.

The narrowing MUST only ever drop a schema the index proves holds no match. A
schema the index does not cover in full (not yet backfilled) is always searched.
When the index is off, not supported by the database, the term uses operators,
quotes or wildcards, the administered dictionary rewrites the term with synonyms,
the file arm is not wired, or the index query fails, the provider MUST search
every searchable schema through the magic-table path, so search never silently
returns less during rollout or backfill.

#### Scenario: Provider asks the index when it is available
- **GIVEN** the search index is on and covers the searchable schemas
- **WHEN** a user searches a term that only objects of one schema match
- **THEN** the provider asks the index once and opens only that schema's table
- **AND** the search of that table still runs with RBAC and tenant isolation on
- @e2e exclude the search bar is Nextcloud's own; the provider's answer is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\ObjectsProviderTest::testTheIndexNarrowsTheSchemasSearchedAndKeepsRbac

#### Scenario: Provider falls back when the index is off or incomplete
- **GIVEN** the search index is disabled, or a schema is not yet backfilled
- **WHEN** a user searches a matching term
- **THEN** the provider searches every searchable schema (or the uncovered one) via the magic-table path
- @e2e exclude the narrowing has no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex\SearchIndexNarrowingTest::testFallsBackWithoutAskingTheIndex and OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex\SearchIndexNarrowingTest::testKeepsCandidatesAndUncoveredSchemasInOrder

#### Scenario: A synonym the index cannot see keeps every schema
- **GIVEN** the administered dictionary expands the term with a synonym
- **WHEN** a user searches that term
- **THEN** the provider does not narrow by the index
- @e2e exclude the narrowing has no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex\SearchIndexNarrowingTest::testASynonymTermIsNotNarrowed

### Requirement: Unified search MUST return results on magic-table storage

The provider MUST return matching objects regardless of whether objects are
stored in the central `oc_openregister_objects` table or in per-(register,schema)
magic tables (`oc_openregister_table_{reg}_{schema}`). When the provider
constrains a search to the searchable-schema allow-list without a register
scope, OpenRegister MUST resolve the owning register(s) of those schemas and
search the corresponding magic tables, rather than returning an empty result
from an unpopulated central table.

#### Scenario: Search finds a magic-table object with no register scope
- GIVEN objects are stored only in magic tables and the central objects table is empty
- AND the `pet` schema (in register `openbuild-pet-store-production`) is `searchable = true`
- WHEN an admin searches "Rex" in Nextcloud unified search
- THEN the `openregister_objects` provider returns the pet named "Rex"

#### Scenario: Direct register-scoped search and unified search agree
- GIVEN `GET /api/objects/{register}/pet?_search=Rex` returns one object
- WHEN the same term is searched via the unified-search provider
- THEN the same object is returned

### Requirement: Multi-schema search MUST NOT exceed the database column limit

When searching across many schemas whose combined property-column superset would
exceed the database target-list limit (Postgres caps a SELECT target list at
1664 columns), the search MUST fall back to a per-table strategy that merges,
sorts, and paginates results in application code, and MUST log that it did so.
It MUST NOT raise a fatal `SQLSTATE[54011]` error or return an empty result.

#### Scenario: Wide cross-schema search falls back instead of failing
- GIVEN a unified search spans enough searchable schemas that the UNION superset would exceed the column cap
- WHEN the search runs
- THEN results are returned via the per-table (sequential) path
- AND a fallback is logged
- AND no `target lists can have at most 1664 entries` error surfaces
