# Tasks: RDF serialisation and RDF data ingest

Lanes are independently buildable PRs against `main`, each at most 8 points (Fibonacci). Each lane runs the diff check while building and `composer check:strict` plus `npm run lint` once before push. Every changed method carries `@spec openspec/changes/rdf-serialisation/specs/<capability>/spec.md#requirement-...`. No lane opens a socket in tests: the HTTP client is a fake that fails on every call.

Dependency graph: L1 first. L2, L3, L4 and L5 depend on L1's merged registry and quad conversion. L6 and L7 depend on L5. L8 depends on L2 (export) and L7 (wizard). L9 last.

## L1. Dependencies, format registry, negotiation, quads from JSON-LD (8 points)

- [ ] 1.1 `composer require sweetrdf/easyrdf:^1.20 sweetrdf/json-ld:^1.5 pietercolpaert/hardf:^0.6.3` (skip easyrdf if `schema-import-external-sources` landed it); `composer audit` green; licences recorded in `composer.json` `extra.licenses-of-dependencies` as the app does for others. @spec rdf-serialisation "RDF support MUST run without a sidecar"
- [ ] 1.2 `lib/Service/Rdf/RdfFormat` (enum: key, aliases, media type, streamable, named graph) and `RdfFormatRegistry` with the six formats of design section 4.2. @spec rdf-serialisation "Object reads MUST serve six RDF syntaxes"
- [ ] 1.3 `RdfFormatNegotiator::negotiate(IRequest): ?RdfFormat` (`_format` wins, then `Accept` by weight then table order; unknown `_format` throws `UnknownRdfFormat` for the controller's 400); `JsonLdSerializer::wantsJsonLd()` delegates to it; existing `JsonLdSerializerTest` negotiation cases stay green unchanged.
- [ ] 1.4 `QuadsFromJsonLd::quads(array $document, ?string $graph, bool $meta = true): array`: inline the context from `JsonLdContextService`, install `LocalOnlyDocumentLoader` (serves own context URLs, throws `RdfRemoteContextRefused` for any other), `JsonLD::toRdf()`, hardf array shape, `_meta=false` strips `or:` predicates. Verify the loader hook name on the installed `sweetrdf/json-ld` first and record it in the class docblock.
- [ ] 1.5 `RdfSerialiserRegistry::serialise(array $quads, RdfFormat $format): string` for the non-streaming path: easyrdf Turtle and RdfXml (graph loaded from N-Triples written by hardf), hardf writer for N-Triples, N-Quads, TriG; `RdfStreamWriter` wrapping hardf `TriGWriter` with `open(prefixes, graph)`, `write(quads)`, `close()` for the streaming path.
- [ ] 1.6 Relation, file and URN handling of design section 3.1 and 3.2 inside `QuadsFromJsonLd` (own UUID to IRI through the route generator; local URN through `UrnService`; unresolved URN blank node; `schema:MediaObject` for files).
- [ ] 1.7 Unit tests: `RdfFormatNegotiatorTest` (every row of the table, aliases, `_format` over `Accept`, wildcard and absent return null, unknown key), `QuadsFromJsonLdTest` (datatypes per context coercion, relation IRIs, URN cases, files, `_meta`, graph name, remote context refused with a failing fake client), `RdfIsomorphismGoldenTest` (every format parsed back equals the JSON-LD quads on a fixture with string, date, boolean, integer, relation, file, array, nested object, language map), `NoSidecarTest`.

Acceptance: every L1 scenario of `rdf-serialisation` that names a `Service\Rdf\*` test is green; no class under `lib/Service/Rdf/` references `ObjectEntity`, a mapper or `IDBConnection`.

## L2. Object and collection reads in RDF (5 points)

- [ ] 2.1 `ObjectsController::show()` and `index()`: the three `wantsJsonLd()` branches ask the negotiator for a format; `jsonld` keeps today's path; other formats run `QuadsFromJsonLd` then `RdfSerialiserRegistry`; headers `Content-Type ...; charset=utf-8`, `Vary: Accept`, `ETag` (design section 11), `Cache-Control` per caller, `Link` headers (L4 provides the builder; until it lands, L2 sends context and alternates only). `400 unknown_format`. @spec rdf-serialisation "Object reads MUST serve six RDF syntaxes", "RDF responses MUST be cacheable with ETag", "Access control MUST be identical across every syntax"
- [ ] 2.2 Pagination node (`hydra:PartialCollectionView`, `hydra:totalItems`, `hydra:next` and friends) added to the page document before conversion; graph name on N-Quads and TriG. @spec rdf-serialisation "Collections MUST serialise as a graph with a pagination node"
- [ ] 2.3 `If-None-Match` answering 304 on show and index for RDF formats.
- [ ] 2.4 `ObjectExportFormats`: `turtle`, `ntriples`, `nquads`, `trig` through `RegisterDumpStreamer` (L4) or, until L4 lands, through the non-streaming registry with the API's `_limit` cap and a TODO-free note in the PR; `ServedExport` row count = subjects. @spec rdf-serialisation "A register dump MUST stream in bounded memory"
- [ ] 2.5 Tests `Controller\ObjectsControllerRdfTest`: Turtle by Accept, `_format` over Accept, unknown format 400, unsupported Accept keeps plain JSON byte for byte, property RBAC per format, forbidden equals JSON, TriG page with graph and next link, 304, schema change changes ETag, Link headers on plain JSON. Measure: 100-object page Turtle versus JSON wall time on the reference fixture, ratio in the PR body (budget 3x, under 500 ms added).

Acceptance: all `Controller\ObjectsControllerRdfTest` scenarios green; the `json-ld-output` Newman collection still green unchanged.

## L3. Schema as vocabulary and the GGM profile (8 points)

- [ ] 3.1 `SchemaVocabularyBuilder::build(Register, Schema): array` (quads): class with `rdfs:Class`, `owl:Class`, labels; properties with `rdf:Property` plus `owl:DatatypeProperty` or `owl:ObjectProperty`, `rdfs:domain`, `rdfs:range` from the type and format table of `schema-import-external-sources` design section 6b (reused, not copied: extract the table into `lib/Service/Rdf/XsdTypeMap` and point the importer at it), `rdfs:subClassOf` from `allOf`, `rdfs:isDefinedBy`, `owl:equivalentClass` and `dcterms:conformsTo` from `x-rdf-class`, `implements` and `importSource`, `owl:minCardinality 1` restrictions for `required`. @spec rdf-vocabulary "The context URL MUST serve the schema as RDFS/OWL when negotiated as RDF"
- [ ] 3.2 `ContextsController::register()` and `schema()`: negotiation; default byte for byte the context document; vocabulary in Turtle, N-Triples, RDF/XML, JSON-LD with `_as=vocabulary`; same ETag source plus format; anonymous rules unchanged. Register vocabulary = union over readable schemas.
- [ ] 3.3 `JsonLdContextService::getTypeForSchema()` fallback to `x-rdf-class`; `validateMapping()` and `propertyTerms()` accept the object form with `@id`, `@container` (`@language`, `@set`), `@type`; `SchemasController` save path rejects other containers with 400. @spec rdf-vocabulary "`@type` MUST fall back to the imported class IRI", "Property mappings MUST accept term definitions with a container"
- [ ] 3.4 GGM profile: `RdfProfile` selected by `importSource.provider` (`ggm`: `_meta` default false, `dcterms:conformsTo` per object; `schemaorg`: `@type` and terms only); the GGM importer writes a `jsonld.properties` entry for every mapped property (assert on a real GGM v3 diagram fixture under `tests/fixtures/schema-import/`, complete the importer where it does not). @spec rdf-vocabulary "GGM schemas MUST serialise GGM-conformant RDF"
- [ ] 3.5 Round trip: `VocabularyRoundTripTest` exports a schema's vocabulary (with the shapes graph when `shacl-validation` is present, else the `owl:minCardinality` restrictions), imports it through the `rdf` dialect importer into a second register, compares `properties`, `required` and `x-rdf-class`. Document any importer gap found as a `dropped` reason, not a skipped assertion. @spec rdf-vocabulary "The vocabulary MUST round-trip through the schema importer"
- [ ] 3.6 Tests: `SchemaVocabularyBuilderTest`, `ContextsControllerTest` additions, `JsonLdContextServiceTest` additions, `SchemasControllerJsonLdMappingTest::testUnknownContainerIsRejected`, `GgmProfileTest`.

Acceptance: every `rdf-vocabulary` scenario except the schema-page panel green; the existing `ContextsControllerTest` unchanged and green.

## L4. Register description, Link headers, streaming dump (8 points)

- [ ] 4.1 `LinkedDataController` with `GET /api/ld/{register}` (`NoAdminRequired`, `NoCSRFRequired`, `PublicPage`, `AnonRateLimit(120/60)`): `RegisterDescriptionBuilder` (VoID and DCAT node of design section 7.3; counts through the caller's filtered search; published-only for anonymous; 404 without a published schema; 406 on no acceptable type). Routes in `appinfo/routes.php` with the `requirements` the register slug needs. @spec linked-data-description "A register MUST have a dereferenceable description"
- [ ] 4.2 `LinkHeaderBuilder` used by `ObjectsController` show and index (context, describedby, shapes when the route `openregister.shapes.schema` exists, alternates) and by `LinkedDataController` (describedby, alternates, `void#dataDump`); no `ldp:` link. @spec linked-data-description "Object reads MUST send Link headers"
- [ ] 4.3 `RegisterDumpStreamer` over the paginated object search (page 200, `objects#index` filters and rights), one `RdfStreamWriter`, `ICallbackResponse`, `Content-Disposition`, graph = register IRI; `GET /api/ld/{register}/dump` with `400 format_not_streamable` for `jsonld` and `rdfxml`; `ObjectExportFormats` RDF formats switched onto the streamer. @spec rdf-serialisation "A register dump MUST stream in bounded memory"; linked-data-description "The register IRI MUST be the named graph"
- [ ] 4.4 Tests: `LinkedDataControllerTest` (shape, caller-dependent count, anonymous 404, 406, DCAT-AP-NL dataset fields, dump refuses RDF/XML), `RegisterDumpStreamerTest` (10,000-object fixture through a fake search, peak memory under baseline + 128 MiB measured with `memory_get_peak_usage`, every quad's graph), `ObjectsControllerRdfTest::testLinkHeadersOnPlainJson`.
- [ ] 4.5 Newman folder "dereference" in `tests/integration/openregister-rdf.postman_collection.json`: object, class IRI, register IRI each 200 in Turtle. @spec linked-data-description "Every IRI the instance emits MUST dereference"

Acceptance: all `linked-data-description` scenarios green; a dump of the Newman fixture register parses with hardf.

## L5. Ingest core: parsers, dispatch, reverse mapping, report (8 points)

- [ ] 5.1 `RdfParserRegistry::parse(mediaType, body): QuadStream`: hardf `TriGParser` streaming for Turtle, TriG, N-Triples, N-Quads; easyrdf `RdfXml` with `libxml_set_external_entity_loader(fn() => null)`, `LIBXML_NONET`, DTD refused; JSON-LD through `JsonLD::toRdf()` with `LocalOnlyDocumentLoader`; per-request unique blank node labels; `RdfParseFailed` with line and column. @spec rdf-ingest "RDF/XML ingest MUST be safe against external entities", "Write routes MUST accept one object in any RDF syntax"
- [ ] 5.2 `SubjectGrouper` and `TypeDispatcher::dispatch(Register, quads, ?Schema $only): array<SubjectPlan>`: class IRIs per schema from `getImplementedTypes()`, zero-config term and `x-rdf-class`; `create`/`update` decision by own-pattern IRI and existing UUID, `or:sameAs` lookup for foreign IRIs; `ambiguous`, `skipped` reasons. @spec rdf-ingest "Subject IRIs MUST map to identity without inventing one", "A register-level bulk ingest MUST dispatch subjects by type"
- [ ] 5.3 `ObjectFromQuads::map(quads, Schema, IngestOptions): MappedSubject`: `fromRdf`, `compact` against the schema context with `@base`, strip `@id`, `@type`, `@context`; relations to UUID or URL; language rules (design 8.4); blank node inlining; `rdf:List` unrolled with note; `dropped` rows for unknown predicates, unstored languages, untyped blank nodes, uncreated related subjects, `schema:MediaObject`. @spec rdf-ingest "Unknown predicates and unstorable values MUST be reported", "Language-tagged literals MUST be mapped by property kind", "Blank nodes MUST land in nested properties or be created on request"
- [ ] 5.4 `IngestReport` value object (design 8.6) with the `subjects = created + updated + skipped + failed` invariant asserted in its constructor; `RdfIngestService::run(Register, QuadStream, IngestOptions, bool $dryRun): IngestReport` that checks the create or update right per target schema through the same service call `ObjectsController::create()` and `update()` use **before** mapping, then saves each subject through `ObjectService` with `source: rdf-ingest` and the document sha256 in the audit metadata; `createRelated` ordering (related first). Strict mode turns drops into `RdfDroppedValues`.
- [ ] 5.5 Tests: `RdfParserRegistryTest` (each syntax, parse error position, XXE refused, remote context refused with a failing fake client), `TypeDispatcherTest` (one, several, none, `or:sameAs` idempotence, other-register type), `ObjectFromQuadsTest` (every mapping scenario of the spec), `RdfIngestServiceTest` (rights before writes, createRelated, strict, report invariant).

Acceptance: every `rdf-ingest` scenario that names a `Service\Rdf\*` or `RdfIngestServiceTest` test is green.

## L6. Single-object RDF writes on the object routes (5 points)

- [ ] 6.1 `ObjectsController::create()` and `update()`: when `Content-Type` is an RDF media type, parse, select the subject (single, typed with the class, or the route's `{id}` IRI on PUT; `rdf_no_subject`, `rdf_multiple_subjects`, `rdf_type_mismatch`), map, and continue into the existing code with the mapped JSON; `415` outside the table; `_dryRun=true` returns report plus mapped JSON; `strict`; response in the negotiated format. The right check stays where it is today, before the body is used. @spec rdf-ingest "Write routes MUST accept one object in any RDF syntax"
- [ ] 6.2 `json-ld-output` MODIFIED requirements: the "read-side only" requirement replaced; `Accept` still never changes a write. @spec json-ld-output "JSON-LD write support MUST be the RDF ingest path"
- [ ] 6.3 Tests `Controller\ObjectsControllerRdfIngestTest`: create from Turtle with the audit row, update from JSON-LD with the own context resolved locally, remote context 422, parse error position, forbidden equals JSON, validation error with subject, strict refuses, `Accept` never changes the write, `_dryRun`. Measure a 50-triple Turtle create against the JSON create; delta in the PR body.

Acceptance: all single-object `rdf-ingest` scenarios green; the plain JSON create and update tests unchanged and green.

## L7. Bulk ingest: register routes, file readers, URL source, background job (8 points)

- [ ] 7.1 `LinkedDataController::ingestDryRun()` and `ingest()` (`NoAdminRequired`): exactly one of body, `file`, `url` (`400 ingest_no_input`); `url` through `SchemaDocumentFetcher` with `SafeFetchUrl::assert` per hop and the RDF `Accept` list; `schema=`, `strict`, `createRelated`, `language`; `200` or `207`; `413 rdf_too_large` over 64 MiB. @spec rdf-ingest "A register-level bulk ingest MUST dispatch subjects by type and report every outcome"
- [ ] 7.2 `RecordFileReader::formatOf()` and the record-import dry run and import accept `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` for one schema by delegating to `RdfIngestService` with `$only = schema`; the mapping step answers "not needed" for RDF so the wizard skips it.
- [ ] 7.3 `RdfIngestJob` (`QueuedJob`) for files over 8 MiB: stored in the uploader's app data, runs as the uploader (ADR-099), writes progress and the report to the record-import progress store; `GET /api/ld/ingest/progress/{token}` per user (404 for others); streaming parse so the file is never fully in memory. @spec rdf-ingest "Large files MUST run as a background job on behalf of the uploader"
- [ ] 7.4 Tests `Controller\LinkedDataControllerIngestTest` (dry run writes nothing and dispatches, 207 on partial failure, one forbidden schema fails before writes, private URL refused, progress token per user, no input 400, too large 413), `BackgroundJob\RdfIngestJobTest` (20 MiB fixture generated in the test, runs as uploader, report). Newman folder "ingest" with a mixed Turtle fixture.

Acceptance: every bulk `rdf-ingest` scenario green except the wizard e2e (L8).

## L8. UI: export formats, import wizard, schema panel (5 points)

- [ ] 8.1 Export dialog (`src/modals/object/ExportObjects.vue` or where the format picker lives today): Turtle, N-Triples, N-Quads, TriG with one line of help each, mapped onto `format=`; `.ttl`, `.nt`, `.nq`, `.trig` file names. Copy through the `writing` skill. @spec rdf-serialisation "A register dump MUST stream in bounded memory" (scenario "Export menu offers RDF")
- [ ] 8.2 Record import wizard: accept the RDF extensions in the drop target and picker, skip the mapping step when the reader says so, render `IngestReport` as counts on top plus tables for `created`, `updated`, `skipped`, `failed` and an expandable `dropped` table with predicate, value and reason; "Import" posts the same file. @spec rdf-ingest (scenario "Import wizard shows the report")
- [ ] 8.3 Schema detail page: "Linked data" panel (class IRI, vocabulary link, shapes link when present, copy `curl` button). Components in their own files per `hydra-gate-modal-isolation`; `NcSelect` with `inputLabel`. @spec rdf-vocabulary "The schema page MUST show its linked-data identity"
- [ ] 8.4 Playwright `tests/e2e/rdf-export.spec.ts`, `tests/e2e/rdf-import-wizard.spec.ts`, `tests/e2e/schema-linked-data-panel.spec.ts`; vitest for the report table component.

Acceptance: the three `@e2e` scenarios green in the nightly; `npm run lint` clean.

## L9. OAS, docs, Newman, capabilities (3 points)

- [ ] 9.1 `OasService`: `objects#show` and `objects#index` document the six response media types and `_format`; `create` and `update` document the six request media types; `/api/ld/*` and the negotiated `/api/contexts/*` appear; `OasRbacAnnotator` unchanged.
- [ ] 9.2 `docs/Features/json-ld.md` becomes "Linked data: JSON-LD, RDF and ingest" with the format table, IRI scheme, `curl` examples per syntax, the ingest report, the GGM profile and the no-sidecar statement; README "Standards & Compliance" lists the syntaxes that now ship. Copy through the `writing` skill.
- [ ] 9.3 `tests/integration/openregister-rdf.postman_collection.json` complete (formats, dereference, ingest) and registered in the Newman workflow; `Capabilities` advertises `rdf.formats` and `rdf.ingest`.

Acceptance: Newman collection green against the reference instance; OAS validates.
