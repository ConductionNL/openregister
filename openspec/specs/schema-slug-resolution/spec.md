# schema-slug-resolution Specification

## Purpose

Schema slugs are unique within a register, never across the instance. Every
path that resolves a schema by slug while it holds a register resolves inside
that register first, and a per-request cache never hands a global answer to a
scoped question. Built by the register-scoped-schema-slug-resolution change
(archived 2026-12-05).

## Requirements

### Requirement: A slug resolved with a register in context MUST return that register's schema

Schema slugs are unique within a register, never across the instance. Any resolution path that holds a register MUST restrict the slug lookup to that register's schema set before falling back to a global lookup. Returning another app's schema is a defect, not an acceptable ambiguity.

#### Scenario: Two registers own the same slug
- **WHEN** registers `hermiq` and `openbuild` each own a schema with slug `agent`, and a caller resolves `agent` with `hermiq` in context
- **THEN** hermiq's schema is returned, identified by its id — not openbuild's, and not "whichever row the database returned first"
- @e2e exclude server-side schema lookup with no screen of its own; covered by SchemaMapperScopedSlugTest::testAScopedSlugResolvesToTheRegistersOwnSchema and RegisterResolverPairSchemaScopeTest::testTheSlugResolvesToTheRegistersOwnSchemaTheCallerCanSee

#### Scenario: The slug is not in the register
- **WHEN** a caller resolves a slug with a register in context and that register owns no schema with that slug
- **THEN** the scoped lookup returns null and resolution falls through to the existing global lookup, so no previously-working caller starts failing
- @e2e exclude server-side lookup fallback with no screen; covered by SchemaMapperScopedSlugTest::testASlugTheRegisterDoesNotCarryIsNullSoTheCallerFallsThrough and RegisterResolverPairSchemaScopeTest::testASlugTheRegisterLacksResolvesAsBefore

#### Scenario: Identifier is a numeric id or a uuid
- **WHEN** the identifier is a numeric id or a uuid rather than a slug
- **THEN** resolution behaviour is unchanged, because a scoped slug lookup cannot match either and falls through cleanly
- @e2e exclude server-side lookup with no screen; covered by SchemaMapperFindAllByIdentifierTest::testANumericIdentifierAlsoMatchesTheId and SchemaMapperScopedLookupMemoTest::testTheSlugAndIdentifierLookupsDoNotShareAnswers

### Requirement: Resolution MUST NOT be poisoned by a per-request cache

`SchemaMapper::find()` caches resolutions for the lifetime of a request. A cache key that omits the register would let a global resolution earlier in a request satisfy a register-scoped resolution later in the same request, silently reinstating the defect.

#### Scenario: Global resolution happens first in the same request
- **WHEN** a single request resolves slug `agent` globally, and then resolves `agent` again with register `hermiq` in context
- **THEN** the second resolution returns hermiq's schema, not the cached global result
- @e2e exclude a per-request cache inside one PHP request cannot be observed from a browser; covered by SchemaMapperScopedSlugTest::testGlobalThenScopedInOneRequestStillReturnsTheRegistersSchema

#### Scenario: Scoped resolution happens first in the same request
- **WHEN** a single request resolves slug `agent` with register `hermiq` in context, and then resolves `agent` globally
- **THEN** the global resolution is unaffected by the scoped one
- @e2e exclude a per-request cache inside one PHP request cannot be observed from a browser; covered by SchemaMapperScopedSlugTest::testScopedThenGlobalInOneRequestDoesNotSeedTheGlobalCache and SchemaMapperScopedLookupMemoTest::testAScopedAnswerDoesNotServeTheUnscopedFind

### Requirement: Every slug-resolving path MUST be classified, and a deliberately global path MUST say why

The failure mode is silent — a wrong schema resolves successfully and returns plausible data — so a path that was missed is indistinguishable from one that was deliberately left alone. Every call site that resolves a schema by slug carries a recorded disposition.

#### Scenario: A path is left globally-resolving on purpose
- **WHEN** a slug-resolving path genuinely has no register available and is left global
- **THEN** an inline comment at that call site states why, and the path appears in the audit table in design.md with disposition `(c)`
- @e2e exclude a code-review rule about source comments and design.md, not product behaviour; checked in review of openspec/changes/archive/2026-12-05-register-scoped-schema-slug-resolution/design.md

#### Scenario: Reviewing the change
- **WHEN** a reviewer opens design.md
- **THEN** the audit table lists every slug-resolving call site with disposition `(a)` already scoped, `(b)` fixed, or `(c)` deliberately global, with no call site unclassified
- @e2e exclude a documentation rule checked in review (archive 2026-12-05-register-scoped-schema-slug-resolution/design.md audit table), not product behaviour

### Requirement: `GET /api/schemas/{id}` MUST accept an optional register scope

The public schema route takes no register and is the path that misresolves today. It gains an optional scope rather than a breaking one: this is a foundation repository consumed by 18 apps, and converting a silently-wrong response into an error for every existing consumer at once is disproportionate to this change.

#### Scenario: Register supplied
- **WHEN** a caller requests `GET /api/schemas/agent?register=hermiq`
- **THEN** hermiq's schema is returned
- @e2e exclude an API parameter with no screen (API contracts are Newman's); covered by SchemaMapperScopedSlugTest::testAScopedSlugResolvesToTheRegistersOwnSchema and SchemasControllerReadAndDialectCharacterisationTest::testOnlyAnUnscopedSlugIsCheckedForAmbiguity

#### Scenario: Register omitted
- **WHEN** a caller requests `GET /api/schemas/agent` with no register parameter
- **THEN** the response is byte-identical to the pre-change behaviour, so no existing consumer breaks
- @e2e exclude an API contract with no screen (Newman's); covered by SchemasControllerReadAndDialectCharacterisationTest::testOnlyAnUnscopedSlugIsCheckedForAmbiguity and SchemasControllerTest::testShowReturnsSchema

#### Scenario: Ambiguous slug, no register supplied
- **WHEN** a slug matches schemas in more than one register and no register parameter was supplied
- **THEN** the resolution is logged at debug level naming every candidate schema id, so the ambiguity leaves evidence instead of being silent
- @e2e exclude a debug log line is not visible in a browser; covered by SchemasControllerAmbiguousSlugLogTest::testAnAmbiguousSlugLogsEveryCandidateIdAndStillAnswers
