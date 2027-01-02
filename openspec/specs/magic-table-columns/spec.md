# magic-table-columns Specification

## Purpose
A schema with its own magic table stores each property in a typed column. This spec sets the column type a property maps to, so a column holds every value the property accepts, and when an existing column is widened.

## Requirements

### Requirement: A number column holds every value its property accepts (REQ-MTC-001)

The magic-table column of a schema property of `type: number` SHALL be a DECIMAL with 14 digits before the point. Its scale SHALL be the number of decimals of the property's `multipleOf` when the property declares one, and 6 otherwise. An existing column whose scale or digits before the point are smaller SHALL be widened in place without changing a stored value, and SHALL never be narrowed. Widening SHALL happen only on an explicit path: the upgrade repair step (every table to at least `DECIMAL(20,6)`, table by table, reporting each table and continuing past a failure), `openregister:tables:reconcile --apply`, and a table-structure update. A plain read or save SHALL NOT alter a table.

#### Scenario: a weight in kilograms keeps its grams
- **GIVEN** a schema property `weight` of `type: number` without `multipleOf`
- **WHEN** its column is mapped
- **THEN** the column SHALL be `DECIMAL(20,6)`, and 0.005 SHALL be stored and read back as 0.005
- @e2e exclude {column mapping has no screen of its own; covered by MagicNumberColumnTest and MagicMapperNumberColumnTest}

#### Scenario: multipleOf sets the scale
- **GIVEN** a schema property of `type: number` with `multipleOf: 0.001`
- **WHEN** its column is mapped
- **THEN** the column SHALL be `DECIMAL(17,3)`
- @e2e exclude {column mapping has no screen of its own; covered by MagicNumberColumnTest}

#### Scenario: an existing two-decimal column is widened
- **GIVEN** a magic table whose `weight` column is `DECIMAL(10,2)` and the property now maps to `DECIMAL(20,6)`
- **WHEN** the upgrade repair step or `openregister:tables:reconcile --apply` runs
- **THEN** the column SHALL become `DECIMAL(20,6)` and its stored values SHALL be unchanged
- @e2e exclude {DDL migration has no screen of its own; covered by MagicMapperNumberColumnTest and WidenMagicNumberColumnsTest}

#### Scenario: a plain use of a table does not alter it
- **GIVEN** a magic table whose `weight` column is still `DECIMAL(10,2)`
- **WHEN** the table is first used in a process, to read or to save
- **THEN** no ALTER SHALL run on it
- @e2e exclude {DDL timing has no screen of its own; covered by MagicTableHandlerTest and MagicMapperNumberColumnTest}

### Requirement: A number the column cannot hold is refused, not rounded (REQ-MTC-002)

A save SHALL be refused with a validation error naming the column when a `number` value has more decimals than its column's actual scale, read from the table, or more digits before the point than the column holds. This SHALL apply to the single-object and the bulk write path, and to a table not yet widened.

#### Scenario: a table not yet widened refuses what it would round
- **GIVEN** a magic table whose `weight` column is still `DECIMAL(10,2)`
- **WHEN** an object is saved with `weight` 0.005
- **THEN** the save SHALL be refused with a validation error naming `weight`, and nothing SHALL be stored
- @e2e exclude {write preparation has no screen of its own; covered by MagicMapperNumberColumnTest}

#### Scenario: too many decimals
- **GIVEN** a `number` property without `multipleOf` (scale 6)
- **WHEN** an object is saved with the value 0.0000001
- **THEN** the save SHALL be refused with a validation error naming the property, and nothing SHALL be stored
- @e2e exclude {write preparation has no screen of its own; covered by MagicNumberColumnTest and MagicMapperNumberColumnTest}

### Requirement: A JSON column does not slow every schema read of the instance (REQ-MTC-003)

On MariaDB a JSON column of a magic table SHALL be `MEDIUMTEXT` in the `utf8mb4_bin` collation with a `json_valid` check on the column, never `JSON` or `LONGTEXT`. MariaDB stores `JSON` as `LONGTEXT` with that check, and Doctrine tells the two apart with a query that scans the constraints of every table once per `longtext` column, on every read Nextcloud makes of the database schema: three per migration step of any app. Measured with 1,067 magic tables: about four minutes a read before, 16 seconds after (#10612). The check SHALL close the column definition, after `NOT NULL` and `DEFAULT`, and every statement that restates a JSON column SHALL restate the check. MySQL, PostgreSQL and SQLite SHALL keep their native type.

An existing `LONGTEXT` JSON column SHALL be narrowed by the upgrade, before its migrations run, one statement per table, in strict SQL mode so a value that does not fit refuses the statement instead of being cut short. The upgrade SHALL leave a table holding more than 256 MB of data, SHALL stop starting on new tables after five minutes, SHALL report what it left, and SHALL never fail because of this step; `occ openregister:tables:narrow-json` SHALL narrow whatever is left. A `LONGTEXT` column without the `json_valid` check SHALL NOT be touched.

#### Scenario: a new table on MariaDB
- **GIVEN** a schema with an `array` property on MariaDB
- **WHEN** its magic table is created
- **THEN** that column and the JSON metadata columns SHALL be `MEDIUMTEXT` with a `json_valid` check, and the table SHALL hold no `longtext` column
- @e2e exclude {DDL has no screen of its own; covered by MagicColumnSqlTypesTest and MagicMapperCreateTableGoldenTest}

#### Scenario: a column added to an existing table
- **GIVEN** an existing magic table on MariaDB
- **WHEN** a JSON column is added to it, or its nullability changes
- **THEN** the statement SHALL declare `MEDIUMTEXT` and end with the `json_valid` check
- @e2e exclude {DDL has no screen of its own; covered by MagicColumnAdderTest, MagicColumnNullabilityTest and MagicMapperAddJsonColumnTest}

#### Scenario: an upgrade narrows the existing tables
- **GIVEN** magic tables created with `JSON` columns on MariaDB
- **WHEN** the app is upgraded
- **THEN** each table under the size limit SHALL be narrowed in one statement before the migrations run, and a larger one SHALL be reported with the command that narrows it
- @e2e exclude {upgrade repair step has no screen of its own; covered by MagicJsonColumnNarrowerTest and NarrowMagicJsonColumnsTest}

#### Scenario: a value too large for the column
- **GIVEN** a `LONGTEXT` JSON column holding a value larger than `MEDIUMTEXT` can hold
- **WHEN** its table is narrowed
- **THEN** the statement SHALL be refused, the table SHALL be left as it was and reported, and the other tables SHALL still be narrowed
- @e2e exclude {DDL failure path has no screen of its own; covered by MagicJsonColumnNarrowerTest}

### Requirement: An integer column holds every value its property accepts (REQ-MTC-003)

The magic-table column of a schema property of `type: integer` SHALL be a `bigint` when the property's `maximum` is above 2147483647. An existing `smallint` or `integer` column whose property now maps to `bigint` SHALL be widened in place on the same explicit paths as a number column (a table-structure update and `openregister:tables:reconcile --apply`), and a `bigint` column SHALL never be narrowed.

#### Scenario: a microsecond timestamp column is widened
- **GIVEN** a magic table whose `started_at_us` column is `integer`, and its property now declares `maximum: 9007199254740991`
- **WHEN** `openregister:tables:reconcile --apply` runs
- **THEN** the column SHALL become `bigint` and a value of 1794903368121960 SHALL be stored
- @e2e exclude {DDL migration has no screen of its own; covered by MagicDecimalWidenerMySqlTest and a live reconcile run}

#### Scenario: a bigint column is not narrowed
- **GIVEN** a magic table whose column is `bigint` and whose property maps to `integer`
- **WHEN** the table structure is updated
- **THEN** the column SHALL stay `bigint`
- @e2e exclude {DDL migration has no screen of its own; covered by MagicDecimalWidenerMySqlTest}

### Requirement: A property column's default follows its schema (REQ-MTC-004)

The DEFAULT of a magic-table property column SHALL follow the `default` its schema property declares now, not only the one it declared when the table or column was created. A table-structure update SHALL set a new or changed scalar default and SHALL drop the column default when the property no longer declares one, so a row inserted afterwards gets the schema's current default or none. Metadata columns (`_` prefix), autoincrement columns, non-scalar defaults and MySQL/MariaDB TEXT/JSON/BLOB columns SHALL be left alone. A default that already matches in the platform's own spelling (`'open'::character varying`, `false`, `0`, MariaDB's `'open'` and `NULL`) SHALL run no statement; a refused statement SHALL be logged and not reported as changed.

#### Scenario: a property that drops `default: false` lets the role decide
- **GIVEN** a magic table whose `may_post_journal_entries` column has `DEFAULT 0`, and its property no longer declares a `default`
- **WHEN** the table structure is updated
- **THEN** the column SHALL have no default, and a new row that omits the property SHALL store null
- @e2e exclude {DDL migration has no screen of its own; covered by MagicColumnDefaultsTest and MagicTableAltererTest}

#### Scenario: a changed default is applied
- **GIVEN** a magic table whose `status` column has `DEFAULT 'open'`, and its property now declares `default: closed`
- **WHEN** the table structure is updated
- **THEN** the column default SHALL be `'closed'`
- @e2e exclude {DDL migration has no screen of its own; covered by MagicColumnDefaultsTest}

### Requirement: A translatable string column holds its language map (REQ-MTC-004)

The magic-table column of a schema property of `type: string` with `translatable: true` SHALL be TEXT, whatever its
`maxLength` or `format`, because it stores a language map. The property's `maxLength` SHALL keep bounding each text.

#### Scenario: a short name near its limit is stored
- **GIVEN** a schema property `shortName` of `type: string`, `maxLength: 30` and `translatable: true`
- **WHEN** its column is mapped and an object with shortName "Stichting of vereniging" is saved
- **THEN** the column SHALL be TEXT and the save SHALL succeed on PostgreSQL
- @e2e exclude {column mapping has no screen of its own; covered by MagicSchemaColumnsTranslatableStringTest}

#### Scenario: a plain string keeps its length
- **GIVEN** a schema property of `type: string` and `maxLength: 30` without `translatable`
- **WHEN** its column is mapped
- **THEN** the column SHALL be VARCHAR(30)
- @e2e exclude {column mapping has no screen of its own; covered by MagicSchemaColumnsTranslatableStringTest}

### Requirement: The catalogue of a magic table is read on SQLite too (REQ-MTC-005)

SQLite has no `information_schema`. Every read of the magic tables' catalogue
that an object write, a list or the trash makes SHALL answer on SQLite from
SQLite's own catalogue (`sqlite_master` for the tables and their indexes,
`pragma_table_info()` for a table's columns), in the shape the
`information_schema` read answers on MySQL, MariaDB and PostgreSQL: which
tables exist, which columns a table has with their type, size, nullability
and default, and the precision and scale of a decimal column. MySQL, MariaDB
and PostgreSQL SHALL keep their `information_schema` read.

#### Scenario: an object is saved on SQLite

- **GIVEN** a Nextcloud on SQLite with a register and a schema with a string, an integer and a date property
- **WHEN** an object is created, updated, listed and deleted, and the trash statistics are asked
- **THEN** the create answers 201, the update 200, the list returns the object, the delete 204 and the statistics count it, with no "no such table: information_schema" in the log
- @e2e exclude {covered in part: the catalogue reads that failed on SQLite are asserted by SqliteCatalogueTest (tables, columns and sizes read from sqlite_master and pragma_table_info in the information_schema shape) and MagicStatisticsHandlerSqliteCatalogTest::testSqliteReadsSqliteMasterWithAnEscapeCharacter (the statistics catalogue query names sqlite_master on SQLite); the full create, update, list, delete and statistics round trip on a live SQLite instance and its log are not driven here}

#### Scenario: a decimal column's size on SQLite

- **GIVEN** a magic table on SQLite with a column declared `NUMERIC(20, 6)` and one declared `VARCHAR(255)`
- **WHEN** its columns are read
- **THEN** the decimal column answers precision 20 and scale 6, and the string column a maximum length of 255
- @e2e exclude {catalogue read has no screen of its own; covered by SqliteCatalogueTest}

### Requirement: An untyped property keeps the JSON type of its values (REQ-MTC-006)

A property that declares no `type`, `format`, `$ref`, `items`, `properties`, translation or encryption SHALL accept any JSON value. Its column SHALL be a JSON column, nullable unless the property is required. A save, single or bulk, SHALL store the value as its JSON text, and a read SHALL decode that text, so a value reads back with the JSON type it was written with. On PostgreSQL an existing text column of an untyped property is retyped to JSON with every old value kept as a JSON string. Elsewhere a row written before this holds the value as plain text; a read that cannot decode it SHALL return the text as it is.

An empty string SHALL be stored as NULL on both save paths, except in a NOT NULL column (a required property), which SHALL keep it as the JSON string `""` so the save does not fail with a database error. Only a column marked untyped SHALL be retyped this way: an array, object or other JSON-declared column stored as text holds JSON documents and SHALL be left as it is. An untyped property SHALL get no equality index, since PostgreSQL has no btree index on a JSON column.

Required forms: "required" counts the same way it does for an `array` column, so a property listed in the schema's `required` list gets a NOT NULL column, where the earlier text column of an untyped property did not. A table that already holds NULL in such a column can fail that NOT NULL change on sync; the column then stays nullable and the sync logs the refusal (MagicColumnNullability), as for any other property made required later.

Filtering and faceting on an untyped property SHALL compare and group its column as the JSON text it holds, so `lts=true` finds the value `true` and a facet counts `true`, `false` and `"2024-11-01"` once each (ConductionNL/openregister#22635). Free-text `_search` does not include an untyped property, because only `string` properties take part.

#### Scenario: an untyped property gets a JSON column

- **GIVEN** a schema property `lts` with only a title and a description
- **WHEN** its column is derived
- **THEN** the column is `json` and nullable, and not nullable when the property is required
- @e2e exclude {column derivation has no screen of its own; covered by UntypedPropertyTest::testAnUntypedPropertyGetsANullableJsonColumn}

#### Scenario: untyped values of any scalar shape round-trip

- **GIVEN** that property
- **WHEN** objects are saved with `lts: false`, `lts: true` and `lts: "2024-11-01"`
- **THEN** the column holds `false`, `true` and `"2024-11-01"`, and a read returns `false`, `true` and `"2024-11-01"`
- @e2e exclude {storage behaviour with no screen of its own; covered by UntypedPropertyTest::testASaveStoresTheJsonTextAndAReadReturnsTheSameType and testABulkSaveStoresTheSameJsonText}

#### Scenario: an empty string for a required untyped property

- **GIVEN** a required untyped property, whose column is NOT NULL
- **WHEN** an object is saved with `""` for it, on the single or the bulk save path
- **THEN** the column holds the JSON string `""`, and the save does not fail
- **AND** an optional untyped property still stores an empty string as NULL
- @e2e exclude {storage behaviour with no screen of its own; covered by UntypedPropertyEdgesTest::testARequiredUntypedPropertyKeepsAnEmptyStringOnTheSingleSavePath and testARequiredUntypedPropertyKeepsAnEmptyStringOnTheBulkSavePath}

#### Scenario: a plain-text value from before the JSON column reads as the JSON it spells

- **GIVEN** a row written before the JSON column, on MySQL or SQLite where no retype runs, holding the plain text `5`, `true` or a word that is no JSON
- **WHEN** it is read
- **THEN** `5` reads as the number 5, `true` as true and `null` as null, and text that is no JSON reads as that text; this decoded reading is the accepted behaviour, and only PostgreSQL retypes old values to JSON strings
- @e2e exclude {storage behaviour with no screen of its own; covered by UntypedPropertyEdgesTest::testALegacyPlainTextValueReadsAsTheJsonItSpells and UntypedPropertyStorageTest::testAnOlderPlainTextValueReadsAsStored}

#### Scenario: no btree index on an untyped JSON column

- **GIVEN** an untyped property with `indexed: true`, or named in `x-openregister-indexes`
- **WHEN** the table is synced on PostgreSQL
- **THEN** no sort index is declared for the property, and a composite index that names it is left out while the other composite indexes are kept
- @e2e exclude {DDL declaration with no screen of its own; covered by UntypedPropertyEdgesTest::testAnIndexedUntypedPropertyGetsNoSortIndex and testACompositeIndexNamingAnUntypedPropertyDeclaresNoIndex}

#### Scenario: a row written before reads as its text

- **GIVEN** an untyped column holding the plain text `2024-11-01` from before this change
- **WHEN** it is read
- **THEN** the read returns the string `2024-11-01`
- @e2e exclude {storage behaviour with no screen of its own; covered by UntypedPropertyTest::testARowWrittenBeforeTheChangeReadsAsItsText}
