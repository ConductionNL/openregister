# Tasks: RDF serialisation and RDF data ingest

Lanes are independently buildable PRs against `main`, each at most 8 points (Fibonacci). Each lane runs the diff check while building and `composer check:strict` plus `npm run lint` once before push. Every changed method carries `@spec openspec/changes/rdf-serialisation/specs/<capability>/spec.md#requirement-...`. No lane opens a socket in tests: the HTTP client is a fake that fails on every call. No lane adds a store, a table or a right: every read is the engine's rendered object, every write is `ObjectService`, every right is the engine's answer (design section 2, invariant 3).

Dependency graph: L0 first and alone (it is the one breaking change). L1 after L0. L2, L3, L4 and L5 depend on L1. L6 and L7 depend on L5. L10 depends on L2 and L6. L8 depends on L2, L4 and L7. L9 last.

## L0. IRI migration: thing and document split (5 points)

- [x] 0.1 `JsonLdSerializer::resolveId()` returns `{doc}#this`; `buildNode()` emits two nodes per object: the thing (`@id`, `@type`, data properties, `foaf:isPrimaryTopicOf`) and the document (`@id = {doc}`, `@type` `foaf:Document` and `or:ObjectDocument`, `foaf:primaryTopic`, the lifted `@self` terms). Relation values render as `{related doc}#this`; URL and URN handling per design 3.4. @spec json-ld-output "`@id` MUST be the object's thing IRI, distinct from its document IRI"
- [x] 0.2 Contexts gain `foaf` and the terms `or:ObjectDocument`, `or:sameAs`; `JsonLdContextService` schema and register context heads updated; ETag changes once.
- [x] 0.3 Release notes entry "Breaking: object `@id` now ends in `#this`" (one paragraph: the suffix, the fetch that still works, the document node, a before and after example) in `CHANGELOG.md`, and the same paragraph under "Identity" in `docs/Features/json-ld.md`; `Docs\JsonLdBreakingNoteTest` asserts both strings are present. No configuration restores the old shape. @spec json-ld-output (scenario "The break is written down")
- [x] 0.4 Input tolerance: a helper `OwnObjectIri::uuidOf(string $iri): ?string` that reduces `{doc}` and `{doc}#this` alike (used later by L5); unit tested here.
- [x] 0.5 Tests: `JsonLdSerializerTest` rewritten for the two nodes (thing and document, fallback IRI, relation thing IRI), `JsonLdContextServiceTest` for the new terms; the existing `openregister-jsonld` Newman collection updated to the new shape; `docs/Features/json-ld.md` section "Identity" rewritten; PR body lists every consumer the grep over apps-extra found (none on 25 Dec 2026). @spec linked-data-description "Things and documents MUST have distinct IRIs, joined by a hash"

Acceptance: `json-ld-output` scenarios green; `git grep -n "resolveId"` shows one implementation; no fleet app test red on the shape change (grep over apps-extra for `@id` consumers repeated at build time).

## L1. Dependencies, format registry, negotiation, quads from JSON-LD (8 points)

- [x] 1.1 `composer require sweetrdf/easyrdf:^1.20 sweetrdf/json-ld:^1.5 pietercolpaert/hardf:^0.6.3` (skip easyrdf if `schema-import-external-sources` landed it); `composer audit` green; licences recorded as the app does for other dependencies. @spec rdf-serialisation "RDF support MUST run without a sidecar"
- [x] 1.2 `lib/Service/Rdf/RdfFormat` (enum: key, aliases, media type, streamable, named graph) and `RdfFormatRegistry` with the six formats of design section 4.2. @spec rdf-serialisation "Object reads MUST serve six RDF syntaxes"
- [x] 1.3 `RdfFormatNegotiator::negotiate(IRequest): ?RdfFormat` (`_format` wins, then `Accept` by weight then table order; unknown `_format` throws `UnknownRdfFormat` for the controller's 400); `JsonLdSerializer::wantsJsonLd()` delegates to it; existing negotiation tests stay green unchanged.
- [x] 1.4 `QuadsFromJsonLd::quads(array $document, ?string $graph, bool $meta = true): array`: inline the context from `JsonLdContextService`, install `LocalOnlyDocumentLoader` (serves own context URLs, throws `RdfRemoteContextRefused` for any other), `JsonLD::toRdf()`, hardf array shape, `_meta=false` strips `or:` predicates of the document node and keeps the two `foaf:` links. Verify the loader hook name on the installed `sweetrdf/json-ld` first and record it in the class docblock. The class takes an array and returns quads; no entity, no mapper, no request.
- [x] 1.5 `RdfSerialiserRegistry::serialise(array $quads, RdfFormat $format): string` for the non-streaming path: easyrdf Turtle and RdfXml (graph loaded from N-Triples written by hardf), hardf writer for N-Triples, N-Quads, TriG; `RdfStreamWriter` wrapping hardf `TriGWriter` with `open(prefixes, graph)`, `write(quads)`, `close()` for the streaming path.
- [x] 1.6 Relation, file and URN handling of design section 3.4 inside `QuadsFromJsonLd` (own UUID to thing IRI through the route generator; local URN through `UrnService`; unresolved URN blank node; `schema:MediaObject` for files).
- [x] 1.7 Unit tests: `RdfFormatNegotiatorTest` (every row of the table, aliases, `_format` over `Accept`, wildcard and absent return null, unknown key), `QuadsFromJsonLdTest` (datatypes per context coercion, relation IRIs, URN cases, files, `_meta`, metadata on document and data on thing, graph name, remote context refused with a failing fake client), `RdfIsomorphismGoldenTest` (every format parsed back equals the JSON-LD quads on a fixture with string, date, boolean, integer, relation, file, array, nested object, language map; thing IRI stable), `NoSidecarTest`, `NoOwnRbacTest` (static scan of `lib/Service/Rdf/` for `IUserSession`, `IGroupManager`, authorization classes).

Built in #17111 (L1). Notes on how it landed: `ml/json-ld` is removed from `composer.json`, since `sweetrdf/json-ld` replaces it under the same namespace; all three packages are MIT or BSD-3-Clause, which the licence check allows without an override. `QuadsFromJsonLd` takes the own contexts through `withContexts()` (the L2 caller passes the context `JsonLdContextService` builds for the context URL in the document) and applies `_meta=false` through `withoutMeta()`, so no method takes more than two parameters. A UUID relation is already the thing IRI from L0 (`RelatedDocumentIris`); URN relations go through `UrnRelationTerms` and files through `FileNodeQuads`, both on the quads.

Acceptance: every L1 scenario of `rdf-serialisation` that names a `Service\Rdf\*` test is green; no class under `lib/Service/Rdf/` references `ObjectEntity`, a mapper or `IDBConnection`.

## L2. Object and collection reads in RDF (5 points)

- [ ] 2.1 `ObjectsController::show()` and `index()`: the three `wantsJsonLd()` branches ask the negotiator for a format; `jsonld` keeps today's path; other formats run `QuadsFromJsonLd` then `RdfSerialiserRegistry`; headers `Content-Type ...; charset=utf-8`, `Vary: Accept`, `ETag` (design section 11), `Cache-Control` per caller, `Link` headers for context and alternates (L4 and L10 add the rest through the same `LinkHeaderBuilder`). `400 unknown_format`. @spec rdf-serialisation "Object reads MUST serve six RDF syntaxes", "RDF responses MUST be cacheable with ETag", "Access control MUST be identical across every syntax"
- [ ] 2.2 Collection document: container node (`ldp:BasicContainer`, `hydra:Collection`, `ldp:contains` per document IRI on the page) and pagination node (`hydra:PartialCollectionView`, `hydra:totalItems`, `hydra:next` and friends) added before conversion; graph name on N-Quads and TriG. @spec rdf-serialisation "Collections MUST serialise as a container with a pagination node"
- [ ] 2.3 `If-None-Match` answering 304 on show and index for RDF formats.
- [ ] 2.4 `ObjectExportFormats`: `turtle`, `ntriples`, `nquads`, `trig` through `RegisterDumpStreamer` (L4) or, until L4 lands, through the non-streaming registry with the API's `_limit` cap, stated in the PR; `ServedExport` row count = subjects. @spec rdf-serialisation "A register dump MUST stream in bounded memory"
- [ ] 2.5 Tests `Controller\ObjectsControllerRdfTest`: Turtle by Accept (thing and document triples), `_format` over Accept, unknown format 400, unsupported Accept keeps plain JSON byte for byte, property RBAC per format, forbidden equals JSON, TriG page with graph, containment and next link, 304, schema change changes ETag. Measure: 100-object page Turtle versus JSON wall time on the reference fixture, ratio in the PR body (budget 3x, under 500 ms added).

Acceptance: all `Controller\ObjectsControllerRdfTest` scenarios green; the `json-ld-output` Newman collection still green.

## L3. Schema as vocabulary and the GGM profile (8 points)

- [ ] 3.1 `SchemaVocabularyBuilder::build(Register, Schema): array` (quads): class with `rdfs:Class`, `owl:Class`, labels; properties with `rdf:Property` plus `owl:DatatypeProperty` or `owl:ObjectProperty`, `rdfs:domain`, `rdfs:range` from the type and format table of `schema-import-external-sources` design section 6b (extract the table into `lib/Service/Rdf/XsdTypeMap` and point the importer at it), `rdfs:subClassOf` from `allOf`, `rdfs:isDefinedBy`, `owl:equivalentClass` and `dcterms:conformsTo` from `x-rdf-class`, `implements` and `importSource`, `owl:minCardinality 1` restrictions for `required`. @spec rdf-vocabulary "The context URL MUST serve the schema as RDFS/OWL when negotiated as RDF"
- [ ] 3.2 `ContextsController::register()` and `schema()`: negotiation; default byte for byte the context document; vocabulary in Turtle, N-Triples, RDF/XML, JSON-LD with `_as=vocabulary`; same ETag source plus format; anonymous rules unchanged. Register vocabulary = union over the schemas the engine lets the caller read.
- [ ] 3.3 `JsonLdContextService::getTypeForSchema()` fallback to `x-rdf-class`; `validateMapping()` and `propertyTerms()` accept the object form with `@id`, `@container` (`@language`, `@set`), `@type`; `SchemasController` save path rejects other containers with 400. @spec rdf-vocabulary "`@type` MUST fall back to the imported class IRI", "Property mappings MUST accept term definitions with a container"
- [ ] 3.4 GGM profile: `RdfProfile` selected by `importSource.provider` (`ggm`: `dcterms:conformsTo` per thing; `schemaorg`: `@type` and terms only; no profile changes the `_meta` default); the GGM importer writes a `jsonld.properties` entry for every mapped property (assert on a real GGM v3 diagram fixture under `tests/fixtures/schema-import/`, complete the importer where it does not). @spec rdf-vocabulary "GGM schemas MUST serialise GGM-conformant RDF"
- [ ] 3.5 Round trip: `VocabularyRoundTripTest` exports a schema's vocabulary (with the shapes graph when `shacl-validation` is present, else the `owl:minCardinality` restrictions), imports it through the `rdf` dialect importer into a second register, compares `properties`, `required` and `x-rdf-class`. @spec rdf-vocabulary "The vocabulary MUST round-trip through the schema importer"
- [ ] 3.6 Tests: `SchemaVocabularyBuilderTest`, `ContextsControllerTest` additions, `JsonLdContextServiceTest` additions, `SchemasControllerJsonLdMappingTest::testUnknownContainerIsRejected`, `GgmProfileTest` (thing predicates GGM only; `_meta=false` removes every `or:` predicate).

Acceptance: every `rdf-vocabulary` scenario except the schema-page panel green; the existing `ContextsControllerTest` unchanged and green.

## L4. Register description, Link headers, streaming dump, anonymous switch (8 points)

- [ ] 4.1 `LinkedDataController` with `GET /api/ld/{register}` (`NoAdminRequired`, `NoCSRFRequired`, `PublicPage`, `AnonRateLimit(120/60)`): `RegisterDescriptionBuilder` (VoID, DCAT and `ldp:BasicContainer` node of design section 7.4; `ldp:contains` readable schema collections; counts through the engine's filtered search; published-only for anonymous; 404 without a published schema; 406 on no acceptable type). Routes in `appinfo/routes.php`. @spec linked-data-description "A register MUST have a dereferenceable description"
- [ ] 4.2 `LinkHeaderBuilder` used by `ObjectsController` show and index (context, describedby, shapes when the route `openregister.shapes.schema` exists, alternates) and by `LinkedDataController` (describedby, alternates, `void#dataDump` when the caller may dump). LDP type links are added by L10 through the same builder. @spec linked-data-description "Object reads MUST send Link headers"
- [ ] 4.3 `RegisterDumpStreamer` over the engine's paginated object search (page 200, `objects#index` filters and rights), one `RdfStreamWriter`, `ICallbackResponse`, `Content-Disposition`, graph = register IRI; `GET /api/ld/{register}/dump` with `400 format_not_streamable` for `jsonld` and `rdfxml`; `ObjectExportFormats` RDF formats switched onto the streamer. @spec rdf-serialisation "A register dump MUST stream in bounded memory and be closed to anonymous callers by default"; linked-data-description "The register IRI MUST be the named graph"
- [ ] 4.4 Anonymous switch: `Register.configuration['linkedData']['anonymousDump']` (default absent = `false`) read by the dump route; anonymous callers get 404 unless on, then published objects only; `void:dataDump` and the `Link` omitted for callers who may not dump; `RegistersController` update path accepts the key (and the register configuration validator, if one exists by then, lists it).
- [ ] 4.5 Tests: `LinkedDataControllerTest` (shape with `ldp:contains`, caller-dependent count, anonymous 404, 406, DCAT-AP-NL dataset fields, dump refuses RDF/XML, anonymous dump 404 by default, anonymous dump published-only when on), `RegisterDumpStreamerTest` (10,000-object fixture through a fake search, peak memory under baseline + 128 MiB, every quad's graph), `ObjectsControllerRdfTest::testLinkHeadersOnPlainJson`.
- [ ] 4.6 Newman folder "dereference" in `tests/integration/openregister-rdf.postman_collection.json`: thing IRI (fragment stripped), class IRI, document IRI, register IRI each 200 in Turtle, none a 303. @spec linked-data-description "Things and documents MUST have distinct IRIs, joined by a hash"

Acceptance: all `linked-data-description` scenarios except the LDP write scenarios green; a dump of the Newman fixture register parses with hardf.

## L5. Ingest core: parsers, dispatch, reverse mapping, report (8 points)

- [ ] 5.1 `RdfParserRegistry::parse(mediaType, body, base): QuadStream`: hardf `TriGParser` streaming for Turtle, TriG, N-Triples, N-Quads with the request URL as base; easyrdf `RdfXml` with `libxml_set_external_entity_loader(fn() => null)`, `LIBXML_NONET`, DTD refused; JSON-LD through `JsonLD::toRdf()` with `LocalOnlyDocumentLoader`; per-request unique blank node labels; `RdfParseFailed` with line and column. @spec rdf-ingest "RDF/XML ingest MUST be safe against external entities", "Write routes MUST accept one object in any RDF syntax"
- [ ] 5.2 `SubjectGrouper` (folds document-node triples into a `note`, never stores them) and `TypeDispatcher::dispatch(Register, quads, ?Schema $only, bool $anyRegister = false): array<SubjectPlan>`: class IRIs per schema from `getImplementedTypes()`, zero-config term and `x-rdf-class`; `create`/`update` decision through `OwnObjectIri::uuidOf()` (L0) and `or:sameAs` lookup for foreign IRIs; `ambiguous`, `skipped` reasons; `$anyRegister` for related subjects. @spec rdf-ingest "Subject IRIs MUST map to identity without inventing one", "A register-level bulk ingest MUST dispatch subjects by type"
- [ ] 5.3 `ObjectFromQuads::map(quads, Schema, IngestOptions): MappedSubject`: `fromRdf`, `compact` against the schema context with `@base`, strip `@id`, `@type`, `@context`; relations to UUID (either IRI form) or URL; language rules (design 8.4); blank node inlining; `rdf:List` unrolled with note; `dropped` rows for unknown predicates, unstored languages, untyped blank nodes, uncreated related subjects, `schema:MediaObject`. @spec rdf-ingest "Unknown predicates and unstorable values MUST be reported", "Language-tagged literals MUST be mapped by property kind", "Blank nodes MUST land in nested properties or be created on request through the engine"
- [ ] 5.4 `IngestReport` value object (design 8.6, `register` on every row) with the `subjects = created + updated + skipped + failed` invariant asserted in its constructor; `RdfIngestService::run(Register, QuadStream, IngestOptions, bool $dryRun): IngestReport` that asks the engine for the create or update right per subject through the same service call `ObjectsController::create()` and `update()` use **before** mapping, then saves each subject through `ObjectService` with `source: rdf-ingest` and the document sha256 in the audit metadata; `createRelated` resolves the target across registers, asks the engine, creates related first, links by UUID (same register) or document URL (other register). Strict mode turns drops into `RdfDroppedValues`.
- [ ] 5.5 Tests: `RdfParserRegistryTest` (each syntax, `<>` resolves to base, parse error position, XXE refused, remote context refused with a failing fake client), `TypeDispatcherTest` (one, several, none, `or:sameAs` idempotence, document and thing IRI same object, cross-register target, ambiguous target), `ObjectFromQuadsTest` (every mapping scenario of the spec, document metadata never stored), `RdfIngestServiceTest` (rights before writes, createRelated across registers, engine refusal becomes a dropped row, strict, report invariant).

Acceptance: every `rdf-ingest` scenario that names a `Service\Rdf\*` or `RdfIngestServiceTest` test is green.

## L6. Single-object RDF writes on the object routes (5 points)

- [ ] 6.1 `ObjectsController::create()` and `update()`: when `Content-Type` is an RDF media type, parse with the request URL as base, select the subject (single, typed with the class, `<>` or blank node on POST, the route's thing or document IRI on PUT; `rdf_no_subject`, `rdf_multiple_subjects`, `rdf_type_mismatch`), map, and continue into the existing code with the mapped JSON; `415` outside the table; `_dryRun=true` returns report plus mapped JSON; `strict`; `createRelated`; response in the negotiated format with `Location` on create. The engine's right check stays where it is today, before the body is used. @spec rdf-ingest "Write routes MUST accept one object in any RDF syntax"
- [ ] 6.2 `json-ld-output` MODIFIED requirement on writes: the "read-side only" requirement replaced; `Accept` still never changes a write. @spec json-ld-output "JSON-LD write support MUST be the RDF ingest path"
- [ ] 6.3 Tests `Controller\ObjectsControllerRdfIngestTest`: create from Turtle with `Location` and the audit row, update from JSON-LD with the own context resolved locally, remote context 422, parse error position, forbidden equals JSON, validation error with subject, strict refuses, `Accept` never changes the write, `_dryRun`, metadata in body ignored. Measure a 50-triple Turtle create against the JSON create; delta in the PR body.

Acceptance: all single-object `rdf-ingest` scenarios green; the plain JSON create and update tests unchanged and green.

## L7. Bulk ingest: register routes, file readers, URL source, background job (8 points)

- [ ] 7.1 `LinkedDataController::ingestDryRun()` and `ingest()` (`NoAdminRequired`): exactly one of body, `file`, `url` (`400 ingest_no_input`); `url` through `SchemaDocumentFetcher` with `SafeFetchUrl::assert` per hop and the RDF `Accept` list; `schema=`, `strict`, `createRelated`, `language`; `200` or `207`; `413 rdf_too_large` over 64 MiB. @spec rdf-ingest "A register-level bulk ingest MUST dispatch subjects by type and report every outcome"
- [ ] 7.2 `RecordFileReader::formatOf()` and the record-import dry run and import accept `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` for one schema by delegating to `RdfIngestService` with `$only = schema`; the mapping step answers "not needed" for RDF so the wizard skips it.
- [ ] 7.3 `RdfIngestJob` (`QueuedJob`) for files over 8 MiB: stored in the uploader's app data, runs as the uploader (ADR-099) so the engine applies that user's rights, writes progress and the report to the record-import progress store; `GET /api/ld/ingest/progress/{token}` per user (404 for others); streaming parse so the file is never fully in memory. @spec rdf-ingest "Large files MUST run as a background job on behalf of the uploader"
- [ ] 7.4 Tests `Controller\LinkedDataControllerIngestTest` (dry run writes nothing and dispatches, 207 on partial failure, one refused schema fails before writes, private URL refused, progress token per user, no input 400, too large 413), `BackgroundJob\RdfIngestJobTest` (20 MiB fixture generated in the test, runs as uploader, report). Newman folder "ingest" with a mixed Turtle fixture.

Acceptance: every bulk `rdf-ingest` scenario green except the wizard e2e (L8).

## L10. LDP: container and resource semantics (5 points)

- [ ] 10.1 `LinkHeaderBuilder` adds `ldp:Resource` plus `ldp:RDFSource` on documents and `ldp:BasicContainer` plus `ldp:Resource` on collections and the register; `Allow` from the engine's grants (which verbs the caller may use on this object or collection), `Accept-Post` on collections, `Accept-Put` on documents; `HEAD` and `OPTIONS` routes for `objects#index` and `objects#show` (`PublicPage`, `NoCSRFRequired`; OPTIONS returns headers only). @spec linked-data-description "Objects MUST be LDP RDF Sources and collections paged LDP Basic Containers"
- [ ] 10.2 Create semantics: `Location: {doc}` on 201 (L6 sets it; L10 asserts it), `Slug` passed to the engine as the proposed slug when the schema has a slug property, else ignored; `ldp:constrainedBy` link on every `4xx` of a container POST or document PUT, pointing at the schema vocabulary.
- [ ] 10.3 Replace and delete: `If-Match` compared against the object ETag on PUT and DELETE (`412 precondition_failed`), absence accepted; `DELETE` through the engine's delete answers 204; a GET on a trashed object's IRI answers `410 gone`, after purge 404; `PATCH` answers 405 with `Allow`; binary POST to a collection answers 415.
- [ ] 10.4 Docs sentence of design 7.1 in `docs/Features/json-ld.md` (what is claimed, what is not); `Capabilities` advertises `rdf.ldp: "basic-container, rdf-source; paged containment"`.
- [ ] 10.5 Tests `Controller\ObjectsControllerLdpTest`: container headers and paged containment, POST creates with `Location` and `Slug`, If-Match mismatch 412, delete then gone then not found, OPTIONS `Allow` follows the engine, constrained-by on validation error, unclaimed parts refuse (415, 405).

Acceptance: every LDP scenario of `linked-data-description` green; no new right or write path (the test of invariant 3 stays green).

## L8. UI: export formats, import wizard, schema panel, register switch (5 points)

- [ ] 8.1 Export dialog: Turtle, N-Triples, N-Quads, TriG with one line of help each, mapped onto `format=`; `.ttl`, `.nt`, `.nq`, `.trig` file names. Copy through the writing voice rules. @spec rdf-serialisation (scenario "Export menu offers RDF")
- [ ] 8.2 Record import wizard: accept the RDF extensions in the drop target and picker, a URL field for RDF, skip the mapping step when the reader says so, render `IngestReport` as counts on top plus tables for `created`, `updated`, `skipped`, `failed` (with register and schema) and an expandable `dropped` table with predicate, value and reason; switches `strict` and `createRelated` (the latter lists the target registers from the dry run); language select; "Import" posts the same file. @spec rdf-ingest (scenario "Import wizard shows the report")
- [ ] 8.3 Schema detail page: "Linked data" panel (class IRI, vocabulary link, shapes link when present, copy `curl` button). Components in their own files per `hydra-gate-modal-isolation`; `NcSelect` with `inputLabel`. @spec rdf-vocabulary "The schema page MUST show its linked-data identity"
- [ ] 8.4 Register settings: switch "Allow anonymous linked-data dump" (off by default) writing `configuration.linkedData.anonymousDump`, with one line of help. @spec rdf-serialisation (scenario "Register settings switch")
- [ ] 8.5 Playwright `tests/e2e/rdf-export.spec.ts`, `tests/e2e/rdf-import-wizard.spec.ts`, `tests/e2e/schema-linked-data-panel.spec.ts`, `tests/e2e/register-anonymous-dump-switch.spec.ts`; vitest for the report table component.

Acceptance: the four `@e2e` scenarios green in the nightly; `npm run lint` clean.

## L9. OAS, docs, Newman, capabilities (3 points)

- [ ] 9.1 `OasService`: `objects#show` and `objects#index` document the six response media types, `_format`, `_meta`, the `Link` headers, HEAD and OPTIONS; `create` and `update` document the six request media types, `Slug`, `If-Match`, `Location`; `/api/ld/*` and the negotiated `/api/contexts/*` appear.
- [ ] 9.2 `docs/Features/json-ld.md` becomes "Linked data: JSON-LD, RDF, LDP and ingest" with the IRI scheme (thing and document, hash IRIs, why not 303), the breaking-change note, the format table, `curl` examples per syntax, the LDP claim sentence, the ingest report, the GGM profile, the anonymous dump switch and the no-sidecar statement; README "Standards & Compliance" lists what now ships.
- [ ] 9.3 `tests/integration/openregister-rdf.postman_collection.json` complete (formats, dereference, LDP, ingest) and registered in the Newman workflow; `Capabilities` advertises `rdf.formats`, `rdf.ingest`, `rdf.ldp`.

Acceptance: Newman collection green against the reference instance; OAS validates.

## Points

| Lane | Points |
|---|---|
| L0 IRI migration | 5 |
| L1 dependencies, registry, negotiation, quads | 8 |
| L2 object and collection reads | 5 |
| L3 vocabulary and GGM profile | 8 |
| L4 register description, Link headers, dump, anonymous switch | 8 |
| L5 ingest core | 8 |
| L6 single-object RDF writes | 5 |
| L7 bulk ingest | 8 |
| L10 LDP semantics | 5 |
| L8 UI | 5 |
| L9 OAS, docs, Newman | 3 |
| **Total** | **68** |
