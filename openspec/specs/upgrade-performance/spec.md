# upgrade-performance Specification

## Purpose
An upgrade of OpenRegister, or of an app built on it, has to finish within the time, memory and log space of an ordinary Nextcloud upgrade, on an instance that holds a thousand registers and schemas as well as on an empty one. This spec sets what the app's own upgrade code may cost. What the stored tables themselves cost every upgrade is set in `magic-table-columns` (REQ-MTC-003); what an import may write to the log is set in `data-import-export`.

Measured before these requirements, on Nextcloud 35 and MariaDB 10.6 with 1,067 magic tables: one read of the database schema took 235 to 290 seconds, Nextcloud core alone makes six of them in every `occ upgrade`, and each migration step of any app makes three (#10612). An upgrade from the last stable release ran 78 migration steps.

## Requirements

### Requirement: A migration step reads only the tables it changes

A migration step added after release 2.1.0 SHALL extend `TargetedMigrationStep` and implement `changeTargetedSchema()`, `beforeTargetedSchemaChange()` and `afterTargetedSchemaChange()` in place of `changeSchema()`, `preSchemaChange()` and `postSchemaChange()`.

When Nextcloud's migration service runs such a step on its own, which is how an upgrade runs every step, the step SHALL be handed a schema that reads a table from the database the first time the step names it and reads no other table, and the change the step made SHALL be applied from those tables alone: the tables as they were compared with the tables as the step left them, a string column longer than 4000 turned into text, and a dropped table dropped after the other statements, as Nextcloud's own migrator does. Nextcloud SHALL then be told there is nothing left to apply, so it reads the whole schema for neither the comparison nor its name checks. The resulting tables SHALL be the ones Nextcloud's own path produces.

The statements of a step SHALL run in one transaction on every database but MySQL and MariaDB, which commit on each DDL statement; that is the rule Nextcloud's own migrator applies. When the database refuses one of them, the transaction SHALL be rolled back before the refusal is passed on: the step is undone as a whole where DDL is transactional (PostgreSQL, SQLite), and the connection is left without an open transaction. Left open, PostgreSQL refuses every later statement of the process ("current transaction is aborted") and SQLite discards them at disconnect.

On a fresh install, where Nextcloud hands every step one shared schema and applies the sum once, and in a schema check, which replays the steps against a schema of its own, a step SHALL work on the schema it is given, unchanged. A hook called with a closure that is not Nextcloud's migration service's SHALL be given that closure. A step that returns a schema it did not get from the closure, or null, SHALL be left to Nextcloud.

#### Scenario: an upgrade runs a step that adds a column
- **GIVEN** an instance with a thousand magic tables and a pending step that adds a column to one table
- **WHEN** `occ upgrade` runs the step
- **THEN** only that table SHALL be read, the column SHALL be added, and Nextcloud SHALL make no read of the whole schema for the step
- @e2e exclude {database migration has no screen of its own; covered by TargetedMigrationStepTest and the targeted-migration database test}

#### Scenario: a fresh install
- **GIVEN** an instance without the app
- **WHEN** the app is installed
- **THEN** every step SHALL work on the one schema Nextcloud shares between them, and Nextcloud SHALL apply it once
- @e2e exclude {database migration has no screen of its own; covered by TargetedMigrationStepTest}

#### Scenario: a step drops a table
- **GIVEN** a pending step that drops a table
- **WHEN** an upgrade runs it
- **THEN** the table SHALL be dropped after the step's other statements, and no other table SHALL be touched
- @e2e exclude {database migration has no screen of its own; covered by the targeted-migration database test}

#### Scenario: the database refuses a statement of a step
- **GIVEN** a pending step that creates a table and adds a unique index the existing rows violate
- **WHEN** an upgrade runs it on PostgreSQL or SQLite
- **THEN** the refusal SHALL reach Nextcloud, the created table SHALL be gone again, and the connection SHALL have no open transaction
- @e2e exclude {database migration has no screen of its own; covered by the targeted-migration database test}

#### Scenario: a step asks for every table
- **GIVEN** a step that lists the tables of the schema
- **WHEN** an upgrade runs it
- **THEN** it SHALL be given every table of the database
- @e2e exclude {database migration has no screen of its own; covered by the targeted-migration database test}

### Requirement: A new magic table gets its standard indexes in one statement

On MariaDB the ten indexes every magic table carries (uuid, register and schema, organisation, owner, created, updated, name, slug, uri, last user activity) SHALL be added to a table created just now in one `ALTER TABLE` statement, with the names and columns they have always had. Each index statement is a DDL transaction of its own there: installing an app with 538 schemas took 270 seconds, 206 of them in those statements (#9945). A table that already existed SHALL keep one statement per index, so a column an older table lacks refuses that one index and not all ten. Other databases SHALL keep one statement per index.

#### Scenario: an app with many schemas is installed on MariaDB
- **GIVEN** an app configuration whose schemas have no table yet
- **WHEN** it is imported
- **THEN** each new table SHALL get its standard indexes in one statement
- @e2e exclude {DDL has no screen of its own; covered by MagicTableIndexerNewTableTest}

#### Scenario: an existing table is synchronised
- **GIVEN** a magic table that already exists
- **WHEN** its indexes are synchronised
- **THEN** each standard index SHALL be created by a statement of its own, as before
- @e2e exclude {DDL has no screen of its own; covered by MagicTableIndexerNewTableTest and MagicMapperCreateTableIndexesGoldenTest}

### Requirement: A catalogue query reads the instance's own database only

Every query on `information_schema` SHALL be limited to the schema the connection works in: `table_schema = DATABASE()` on MySQL and MariaDB, `table_schema = current_schema()` on PostgreSQL. The catalogue describes every database on the server. Without the condition a table listing returns the magic tables of a neighbouring Nextcloud as this instance's own, and a column lookup by table name returns the columns of every same-named table. Measured on a server holding two instances: 38 tables of the neighbour in every sweep of an upgrade, each failing, and 40,202 "Error searching table" log entries from one background job once the neighbour held a thousand. The only exception is code that reads a database other than the instance's own on purpose.

#### Scenario: a second Nextcloud shares the database server
- **GIVEN** two instances with OpenRegister in two databases on one server
- **WHEN** one of them lists its magic tables, or the columns of one
- **THEN** it SHALL get its own tables and columns only
- @e2e exclude {catalogue query has no screen of its own; covered by CatalogueQueryScopeTest}

### Requirement: The search-term dictionary reads its rows without a total

Loading the administered search-term dictionary (the synonym and stopword
schemes and their concepts) SHALL read rows only and SHALL NOT run a count
statement for any of its reads. Its reads SHALL stay unscoped (`_rbac` and
`_multitenancy` off) and capped by `_limit`, and the dictionary built from
them SHALL be the same as before.

#### Scenario: a cross-table search loads the dictionary
- **GIVEN** a vocabulary register with a synonym scheme and a stopword scheme
- **WHEN** a caller searches `GET /api/objects?_search=e`
- **THEN** the dictionary load SHALL issue four row reads and no count
- **AND** the expansion of the search term SHALL be unchanged
- @e2e exclude {the count has no screen of its own; covered by SearchDictionaryProviderTest::testTheDictionaryReadsWithoutCounting and the live query count}

### Requirement: A search across many magic tables reads their catalogue in one query

A search that reads more than one magic table SHALL read the columns of all
of them with one `information_schema.columns` query, limited to the instance's
own schema, before it builds its per-table SQL. That read SHALL answer both
whether each table exists and which columns it has for the rest of the
request. A table the read does not return SHALL NOT be recorded as missing: it
keeps the one-table lookup. The search's answer SHALL be the same as with the
one-table lookups.

#### Scenario: a text search over every readable table
- **GIVEN** 32 magic tables a caller may read
- **WHEN** the caller searches `GET /api/objects?_search=e`
- **THEN** the catalogue SHALL be read once for the columns of all 32 tables
- **AND** no table SHALL be probed on its own for its existence or its columns
- @e2e exclude {catalogue query count has no screen of its own; covered by MagicMapperCatalogueBatchTest}

#### Scenario: a table that does not exist yet
- **GIVEN** a register+schema pair whose table does not exist and has magic mapping enabled
- **WHEN** a cross-table search includes it
- **THEN** the batched read SHALL not record the table as missing
- **AND** the one-table path SHALL create it and read its columns as before
- @e2e exclude {DDL has no screen of its own; covered by MagicMapperCatalogueBatchTest}

### Requirement: A global text search counts its total in one statement

The total of a text search across every readable magic table SHALL be counted
with one statement per batch of UNION arms (a `SUM` over one `COUNT(*)` arm per
table, built from the same WHERE as the search arms), not with one count query
per table. When the search itself ran as one UNION statement and returned
rows, that statement SHALL carry the total (a window count over the arms) and
no count statement SHALL run. When that statement returned no row for the
first page (offset 0) of a page size above 0, nothing matched: the total SHALL
be 0 and no count statement SHALL run. The total SHALL be the same as the sum
of the per-table counts. This SHALL hold for the multi-schema search of the
unified-search provider too. A search that filters on a property, or carries a
`_where` tree, SHALL be counted per table before the search runs, so a filter
on an encrypted property is refused as before.

#### Scenario: a filter on an encrypted property is still refused
- **GIVEN** a schema with an encrypted property `title` among the searched tables
- **WHEN** a caller searches `GET /api/objects?_search=e&title=x`
- **THEN** the per-table count SHALL run first and refuse the filter, as before
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperSearchObjectsPaginatedTest.php::testAFilterOnAnEncryptedPropertyIsStillRefusedBeforeTheSearch (phpunit)

#### Scenario: the total of a search over 32 tables
- **GIVEN** 32 magic tables a caller may read
- **WHEN** the caller searches `GET /api/objects?_search=e`
- **THEN** the total SHALL come from the search statement's window count
- **AND** it SHALL equal the number of rows the search matches before paging
- @e2e exclude {query count has no screen of its own; covered by MagicMapperSearchObjectsPaginatedTest and MagicMapperUnionBatchGoldenTest}

#### Scenario: a page past the last row
- **GIVEN** a global text search whose page (offset above 0) is past its last row
- **WHEN** the page comes back empty
- **THEN** the total SHALL come from one count statement across the same tables
- @e2e exclude {query count has no screen of its own; covered by MagicMapperUnionBatchGoldenTest and MagicMapperCrossTableCountTest}

#### Scenario: a search without hits runs no count statement
- **GIVEN** magic tables a caller may read, none holding the term `case`
- **WHEN** the caller searches `GET /api/objects?_search=case`
- **THEN** the search runs as one UNION statement that returns no row
- **AND** the answer's total SHALL be 0
- **AND** no count statement SHALL run
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperSearchObjectsPaginatedTest.php::testASearchWithoutHitsRunsNoCountStatement (phpunit)

### Requirement: A search across every table loads its registers and schemas in one query each

Before a global text search loads the register and the schema of each table
it may read, it SHALL read all of those registers with one query and all of
those schemas with one query, without the organisation filter, and answer
each find by id from them. A schema SHALL be the same entity the find by id
would have loaded (the stored row, its composition resolved). Lookups by uuid
or slug, and lookups with the organisation filter, SHALL keep their own query.

#### Scenario: a global search over 32 tables of 26 registers
- **GIVEN** 32 magic tables of 26 registers a caller may read
- **WHEN** the caller searches `GET /api/objects?_search=e`
- **THEN** the registers SHALL be read with one query and the schemas with one query
- **AND** the response SHALL be the same as when each was read on its own
- @e2e exclude {query count has no screen of its own; covered by RegisterMapperFindGoldenTest, SchemaMapperFindGoldenTest and RequestIdentityMapTest}

### Requirement: Reading many schemas by id loads them in one query

SchemaMapper::findMultiple() and a register's linked-schema read SHALL load the numeric ids they are
given in one query per 1,000 ids before they look each one up: with the caller's organisation filter
when the read applies it (SchemaMapper::preloadFiltered), without it otherwise (preloadUnfiltered). Each
lookup SHALL then return the schema find() returns for that id, from the request's find cache; a refused,
unknown or non-numeric id SHALL be looked up and skipped as before, and the result SHALL keep the order
and the members it had. A schema whose composition cannot be resolved (circular, self-referencing or a
missing parent) SHALL NOT fail the preload: it is left out of the find cache, so find() reads it and
fails, or is caught by its caller, exactly as without the preload.

#### Scenario: the OpenAPI document of every register on a fleet install
- **GIVEN** 27 registers naming 369 schemas
- **WHEN** GET /api/registers/oas builds the document
- **THEN** the schemas SHALL be read in one query, not one per schema, and the document SHALL be unchanged
- @e2e exclude {a read path with no screen of its own; covered by SchemaMapperFindMultipleTest, RegisterMapper tests and the live byte comparison}

#### Scenario: one schema with a broken composition among many
- **GIVEN** an audit-trail export, retention scan or name warm-up whose schemas include one that references itself in oneOf
- **WHEN** the walk preloads the schema ids
- **THEN** the other schemas SHALL be preloaded, the broken one SHALL be left to find(), and the walk SHALL answer as it did before the preload
- @e2e exclude {a read path with no screen of its own; covered by SchemaMapperFindGoldenTest}

### Requirement: The retention scan reads only the tables that hold a retention row

The retention scan (GET /api/transfers/eligible and the archival jobs that use it) SHALL first ask,
in one UNION ALL of `LIMIT 1` probes per 50 magic tables, which tables hold a row with a retention
value, and page through only those, in the same order as before. A table the probe leaves out would
have contributed no row, so the scan SHALL answer exactly as before (matches, rows inspected,
truncation). When the probe cannot run, every table SHALL be paged as before.

#### Scenario: the archival transfer list on a fleet install
- **GIVEN** 366 magic tables of which none or few hold a retention value
- **WHEN** GET /api/transfers/eligible scans them
- **THEN** it SHALL run one probe statement per 50 tables and page only the tables that hold a retention row, with the same answer
- @e2e exclude covered by tests/Unit/Service/Archival/RetentionRowScannerGoldenTest.php::testTheArchivalTransferListOnAFleetInstall (phpunit)

### Requirement: An ordered search across many tables runs on every supported database

A search across several magic tables SHALL read its UNION arms as one derived
table, so that its ordering (which may sort on expressions of the columns)
is valid on PostgreSQL as well as on MariaDB and MySQL.

#### Scenario: a case-insensitive order on PostgreSQL
- **GIVEN** an instance on PostgreSQL with more than one readable magic table
- **WHEN** a caller searches `GET /api/objects?_search=a&_order[title]=asc`
- **THEN** the search SHALL answer with the ordered page and its total
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperUnionBatchGoldenTest.php::testACaseInsensitiveOrderOnPostgresqlAnswersWithTheOrderedPageAndItsTotal (phpunit)

### Requirement: A plain text search across many tables leaves out the tables without rows

A plain text search across more than one magic table (a query whose keys are
only `@self`, `_search`, `_limit`, `_offset`, `_page`, `_rbac`,
`_multitenancy`, `_multitenancy_explicit`, `_snippet`, `_order`, `_fields`,
`_unset`, `_extend` and `_content_search`) SHALL find out in one statement per
50 tables which of its tables hold at least one row, and SHALL build search
and count arms only for those tables and for tables this request does not know
to exist. Its page and its total SHALL be the same as when every table has an
arm. A query with any other key SHALL keep an arm for every table. A failed
probe SHALL keep an arm for every table. An order on an encrypted property
SHALL be refused whether or not that property's table holds rows.

#### Scenario: a text search where most tables are empty
- **GIVEN** 43 magic tables a caller may read, 12 of which hold rows
- **WHEN** the caller searches `GET /api/objects?_search=e`
- **THEN** one probe statement SHALL name all 43 tables
- **AND** the search statement SHALL have an arm for each of the 12 tables only
- **AND** the results and the total SHALL be byte-identical to a search with 43 arms
- @e2e exclude {arm count has no screen of its own; covered by MagicMapperUnionRowProbeTest and the live byte-identical comparison}

#### Scenario: an ordered search where most tables are empty
- **GIVEN** the same tables
- **WHEN** the caller searches `GET /api/objects?_search=e&_order[title]=asc&_fields=title`
- **THEN** the probe SHALL run and the search SHALL have an arm for each of the 12 tables only
- **AND** the results and the total SHALL be byte-identical to a search with 43 arms
- @e2e exclude {arm count has no screen of its own; covered by MagicMapperUnionRowProbeTest and the live byte-identical comparison}

#### Scenario: a search that filters on a property
- **GIVEN** the same tables
- **WHEN** the caller searches with `_search=e` and a property filter or `_where`
- **THEN** every table SHALL keep its arm and no probe SHALL run
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperUnionRowProbeTest.php::testAnyOtherQueryKeyKeepsEveryArm (phpunit)

#### Scenario: no table holds a row
- **GIVEN** a search whose tables are all empty
- **WHEN** the caller searches
- **THEN** the answer SHALL be an empty page with total 0
- @e2e exclude {a search result with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicMapperUnionRowProbeTest::testASearchOverTablesWithoutRowsIsEmptyWithoutAUnion (no table holds a row: the page is empty and the total 0, and only the row probe ran)}

#### Scenario: a global text search where most tables are empty
- **GIVEN** the same tables, 31 of them without rows
- **WHEN** the caller searches `GET /api/objects?_search=e` without a register or schema
- **THEN** the registers and schemas of the 31 empty tables SHALL be neither loaded nor listed in the answer
- **AND** the probe SHALL run before the registers and schemas are loaded, and a failed probe or a query key outside the plain search keys SHALL keep every table
- @e2e exclude {no screen of its own; asserted by phpunit:Db\MagicMapper\MagicMapperGlobalSearchEmptyTablesTest}

### Requirement: A request that writes nothing in bulk does not read the packet size

OpenRegister SHALL read the database's `max_allowed_packet` only when a bulk
write first needs it to size its chunks, at most once per handler, and SHALL
run no statement for it while building its mappers.

#### Scenario: a list read asks nothing about packets

- GIVEN OpenRegister on MariaDB
- WHEN a client reads a list of objects
- THEN no `SHOW VARIABLES LIKE 'max_allowed_packet'` statement runs in that request
- @e2e exclude statements run per request, no screen of its own; a read only builds the bulk handler; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicBulkHandlerPacketSizeLazyTest::testBuildingTheHandlerReadsNothing

#### Scenario: a bulk write sizes its chunks from the database once

- GIVEN a request that writes two batches in bulk
- WHEN the chunks are sized
- THEN the packet size is read once and both batches use it
- @e2e exclude statements run per request, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicBulkHandlerPacketSizeLazyTest::testTheFirstBulkSizingReadsThePacketSizeOnceAndSizesFromIt

### Requirement: A render resolves each schema reference once

The object render SHALL look up each schema reference at most once while its
caches live, whether the reference resolves to a schema or not. A reference
that names no schema SHALL be remembered as unresolved, so that the rows and
extended properties after the first do not query for it again. Clearing the
render caches SHALL forget unresolved references as well as resolved ones.

#### Scenario: a list whose extended property names no schema

- GIVEN a schema whose extended property carries `$ref: "#/components/schemas/casetype"`, which resolves to no schema
- WHEN a page of 20 objects is read with that property extended
- THEN the reference is looked up once for the page, not once per object
- @e2e exclude covered by tests/Unit/Service/Object/RenderObjectTest.php::testGetSchemaRemembersAMiss (phpunit)

#### Scenario: clearing the caches asks again

- GIVEN a reference remembered as unresolved
- WHEN the render caches are cleared and the reference is asked for again
- THEN it is looked up again
- @e2e exclude covered by tests/Unit/Service/Object/RenderObjectTest.php::testClearCacheForgetsARememberedMiss (phpunit)

### Requirement: A save builds the object's URI without loading the route table

When OpenRegister stores a new object's `@self.uri`, it SHALL build the URL
from a template of the object route that the router has generated (and
cached) once with fixed placeholder values, putting the object's register,
schema and uuid in their place, so that a create does not make the router
load and compile the whole route table for a URL it has never seen. The URL
SHALL be the one the router itself generates for those values. A value with
any character outside the RFC 3986 unreserved set, or a template that does
not carry each placeholder exactly once, SHALL be generated by the router.

#### Scenario: creating an object loads no routes

- GIVEN OpenRegister with a warm route cache
- WHEN a client creates an object
- THEN the object's `@self.uri` is `<base>/apps/openregister/api/objects/<register>/<schema>/<uuid>`
- AND the request does not load OpenRegister's route table to build it
- @e2e exclude covered by tests/Unit/Support/RouteUrlTemplateTest.php::testAUuidUrlIsTheRoutersAndOnlyTheFixedTemplateIsAskedFor (phpunit)

#### Scenario: a value the router would encode

- GIVEN a route value containing a character the router percent-encodes
- WHEN its URL is built
- THEN the router generates it, exactly as before
- @e2e exclude covered by tests/Unit/Support/RouteUrlTemplateTest.php::testAValueTheRouterWouldEncodeIsGeneratedByTheRouter (phpunit)

### Requirement: An update that runs on the previous release's registrations stops before it changes anything

Nextcloud's own updater (`occ app:update`, the Update button on the Apps page) replaces the app's files and runs the new release's repair steps and migrations in the process that already ran the previous release's `Application::register()` (#11363). The first pre-migration step, `RefuseInProcessUpdate`, SHALL compare the version `Application::register()` recorded in this process with the version now in `appinfo/info.xml`. When the application class is loaded and the two differ, or no version was recorded, it SHALL stop the update with an Error (Nextcloud's repair runner logs an Exception and carries on), before any other repair step or migration runs, with a message that names the release on disk and tells the admin to run `occ upgrade` or update through VersionIQ 1.6.7 or newer. In a fresh process (`occ upgrade`) and on install it SHALL pass. The step SHALL depend on core services only, so it can be built from any release's registrations.

#### Scenario: Nextcloud's updater updates the app in place
- **GIVEN** OpenRegister 2.1.47-beta.2 registered in the running process
- **WHEN** the files of a newer release are put in place and `upgradeApp('openregister')` runs in the same process
- **THEN** the update SHALL stop at `RefuseInProcessUpdate` with the `occ upgrade` instruction, before any migration
- **AND** `installed_version` SHALL still name the previous release
- @e2e exclude {an app update has no screen of its own; covered by RefuseInProcessUpdateTest and the NC34 + PostgreSQL 16 in-process update rig in the PR}

#### Scenario: the update finishes in a fresh process
- **GIVEN** the stopped update above
- **WHEN** the admin runs `occ upgrade`
- **THEN** the update SHALL finish and `installed_version` SHALL name the new release
- @e2e exclude {an app update has no screen of its own; verified on the NC34 + PostgreSQL 16 rig in the PR}

### Requirement: A search across many tables reads only its page in full

A text search across several magic tables SHALL pick its page with UNION arms
that project the metadata columns, the property columns the search is ordered
on and the search score, not the whole property superset of the searched
schemas. The WHERE and the score of each arm SHALL be the same as before. The
rows of the page SHALL then be read from their own tables, narrowed to the
page's ids, and returned with the same columns, in the same order and with the
same values as a union projecting the whole superset would return them. The
column catalogue SHALL be read only for the tables that get an arm; whether
the other tables exist SHALL come from one read of the table list. A
search over several batches SHALL take its total from the first statement of
each batch and SHALL NOT run a separate count across the tables, unless a
batch's first statement cannot tell its total.

#### Scenario: a search page over 228 tables
- **GIVEN** a fleet install with 228 magic tables a caller may read
- **WHEN** the caller searches `GET /api/objects?_search=aan&_limit=20`
- **THEN** no UNION arm SHALL project a property column the search is not ordered on
- **AND** the page's rows SHALL be read again only from the tables that hold them
- **AND** the answer SHALL be identical to the answer of a union projecting every column
- @e2e exclude {statement shape has no screen of its own; covered by MagicMapperUnionBatchGoldenTest}

#### Scenario: an ordered search over several batches
- **GIVEN** a search ordered on `title` across more than 50 tables
- **WHEN** the caller searches `GET /api/objects?_search=e&_order[title]=asc`
- **THEN** the arms SHALL project `title` and no other property column
- **AND** the total SHALL be the sum of each batch's window count
- **AND** no count statement SHALL run
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperUnionBatchGoldenTest.php::testAnOrderedSearchOverSeveralBatchesProjectsTheOrderAndSumsTheWindowCounts (phpunit)

#### Scenario: a row removed between picking and reading the page
- **GIVEN** a row on the picked page that is deleted before the page is read
- **WHEN** the page is read in full
- **THEN** that row SHALL be left out of the page
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\MagicMapperUnionBatchGoldenTest::testARowGoneBeforeItIsReadIsLeftOut
