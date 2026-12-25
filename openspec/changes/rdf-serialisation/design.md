# Design: RDF serialisation and RDF data ingest

Paths are relative to the openregister app root. Facts about the code were verified on `main` on 25 Dec 2026; facts about packages on packagist.org the same day.

Hard constraint (Ruben, 25 Dec 2026): **no sidecars**. Every parser, serialiser and mapper in this design is a PHP class loaded by the app's own autoloader. There is no ExApp, no external service, no triple store, no SPARQL engine and no process other than the PHP request or the Nextcloud background job.

## 1. Reuse analysis

| Exists | Where | Kept, changed or retired |
|---|---|---|
| `JsonLdSerializer::serializeIn()`, `serializeCollectionIn()`, `wantsJsonLd()` | `lib/Service/JsonLd/JsonLdSerializer.php` | Kept. Every RDF syntax is produced **from** its output (section 4). `wantsJsonLd()` becomes a thin call on the new negotiator so the existing tests keep passing. |
| `JsonLdContextService::buildSchemaContext()`, `buildRegisterContext()`, `getTypeForSchema()`, `getImplementedTypes()`, `validateMapping()` | `lib/Service/JsonLd/JsonLdContextService.php` | Kept. The context is the single source of the IRIs; the vocabulary builder and the reverse mapper read it, never a second table. `getTypeForSchema()` gains one fallback (section 3.3). |
| `ContextsController::register()`, `schema()` with ETag and anonymous access for published schemas | `lib/Controller/ContextsController.php` | Changed: content negotiation added. Default stays the JSON-LD context document, byte for byte. |
| `ObjectsController::show()`, `index()` JSON-LD branch (`wantsJsonLd()` at 1925, 2476, 4225) | `lib/Controller/ObjectsController.php` | Changed: the branch asks the negotiator for a format and hands the JSON-LD document to the serialiser registry. |
| `ObjectsController::create()`, `update()` | same | Changed: an RDF `Content-Type` routes the body through the reverse mapper before the existing create and update code. |
| Signed-in export: `ExportCall::format()` (`format`, else `type`), `ObjectExportFormats` (csv, tsv, json, xml, pdf, spreadsheets) | `lib/Controller/Support/` | Changed: the RDF formats are added to the match; the parameter stays `format` there (section 6.4). |
| Record import: `recordImport#mapping`, `#dryRun`, `#import`, `#progress/{token}`; `RecordFileReader::formatOf()` | `lib/Controller/RecordImportController.php`, `lib/Service/Import/RecordImport/` | Changed: RDF file formats become readers. The dry-run report shape and the progress token are reused for bulk ingest (section 8). |
| `SafeFetchUrl::assert`, `SchemaDocumentFetcher` (redirect hops, byte cap, credentials per host) | `lib/Service/Security/`, `lib/Service/SchemaImport/` | Reused for ingest by URL and for the JSON-LD document loader allowlist. |
| `UrnService::buildForObject()` and the `or:urn` term | `lib/Service/Urn/` | Kept; the URN is a literal, never the IRI (section 3). |
| `configuration.jsonld` (`@vocab`, `type`, `properties`), `configuration['x-rdf-class']`, `configuration['x-schema-org']`, `configuration.implements`, `configuration.importSource` | schema configuration | Read by the vocabulary builder, the type dispatcher and the GGM profile. One key added: `jsonld.properties[<name>]` may be an object (section 3.4). |
| `sweetrdf/easyrdf` `^1.19` | added by `schema-import-external-sources` | Reused for Turtle and RDF/XML serialisation of single objects and pages, and for RDF/XML parsing. Raised to `^1.20`. |
| `PropertyRbacHandler`, the rendered object after `RenderObject` | `lib/Service/PropertyRbacHandler.php` | Not touched. RDF reads start from the rendered array; no second data path. |
| `AnonRateLimit(limit: 120, period: 60)` on `objects#show` and contexts | controllers | Copied onto the new public routes. |

## 2. Architecture in one picture

```
read:   ObjectEntity -> RenderObject (RBAC, property RBAC, _extend) -> array
        -> JsonLdSerializer -> JSON-LD document (as today)
        -> QuadsFromJsonLd (context inlined, no fetch) -> quads
        -> RdfSerialiserRegistry -> text/turtle | application/n-triples | application/n-quads
                                   | application/trig | application/rdf+xml | application/ld+json

write:  body -> RdfParserRegistry -> quads
        -> SubjectGrouper -> one quad set per subject
        -> TypeDispatcher (rdf:type vs schema class IRIs) -> (register, schema) per subject
        -> ObjectFromQuads (JSON-LD fromRdf + compact with the schema context, @id to uuid, blank nodes) -> JSON object + report rows
        -> existing ObjectService save pipeline (validation, RBAC, audit, events) -> saved object or error row
```

Two invariants follow from the picture and every lane tests them:

1. **One meaning, six syntaxes.** Turtle of an object parsed back to quads equals the JSON-LD of the same object converted to quads. A golden test in `tests/Unit/Service/Rdf/` asserts isomorphism (blank nodes aside) for every format.
2. **No second data path.** No RDF class reads `ObjectEntity`, the mapper or the database. The read side starts at the rendered array; the write side ends at the JSON object the JSON API would have received.

## 3. IRI scheme

Decision: **keep every IRI that is emitted today, make all of them dereference in every syntax, and add one IRI for the register.** A migration of `@id` values would break every consumer that has stored one and buy nothing that negotiation does not.

| Thing | IRI | Dereferences to | Why this shape |
|---|---|---|---|
| Object | `ObjectEntity.uri`, else the absolute `objects#show` URL: `{base}/index.php/apps/openregister/api/objects/{register}/{schema}/{uuid}` | The object itself, negotiated: JSON (default), JSON-LD or any RDF syntax, `200` | Unchanged from `json-ld-output`. The object record is an information resource, so a `200` with the representation is correct and no `303` is needed. Hash IRIs would make ten thousand objects share one document. |
| Object version | `{object IRI}?_version={n}` | That version, read only | Follows `urn-resource-addressing` versioning; the URN of the version is `or:urn`. |
| Schema class | `{base}/.../api/contexts/{register}/{schema}#{schemaSlug}` (zero config), or `configuration.jsonld.type` when set, else `configuration['x-rdf-class']` when set | The context URL answers the vocabulary in RDF; the fragment selects the class | This is what `JsonLdContextService::schemaContextHead()` emits already. A hash IRI on the vocabulary document is the W3C "hash" recipe for small vocabularies. |
| Schema property | `{context URL}#{propertyName}` (zero config) or the mapped IRI from `jsonld.properties` | Same document | Same as the class. |
| Register | `{base}/.../api/ld/{register}` (new) | VoID and DCAT description, negotiated | Also the **graph name** in N-Quads and TriG. The existing `/api/contexts/{register}` is the register's context document and stays what it is. |
| Register vocabulary | `{base}/.../api/contexts/{register}` | Negotiated: the context (default) or the union of its schema vocabularies in RDF | Exists today as JSON-LD only. |
| SHACL shapes | `{base}/.../api/shapes/{register}/{schema}` | Produced by `shacl-validation` | Only referenced here (`Link` header, `void:` and `dcterms:` triples). If that change picks another route the `Link` target changes and nothing else. |
| OpenRegister metadata terms | `https://openregister.app/ns#...` (`or:` prefix) | Not served by the instance | Unchanged (`JsonLdContextService::OR_NAMESPACE`). Making `openregister.app/ns` dereferenceable is a documentation task outside this app. |
| URN | `urn:nl-or:{instance}:{register}:{schema}:{uuid}` | Not an IRI for triples; emitted as the literal object of `or:urn` | `json-ld-output` already decided this: the `@id` must be dereferenceable, URNs are not. |

### 3.1 Relations

A relation property holds a UUID, a URL or a URN today. In RDF it is an IRI object:

- a UUID of an object in a register the serialiser can resolve becomes that object's IRI (the `objects#show` URL, as the JSON-LD `"@type": "@id"` term already implies);
- an absolute URL stays that URL;
- a URN is resolved through `UrnService` when it is local, else emitted as the literal of `or:urn` on a blank node with `or:unresolved true`, so a consumer sees that a link exists and that it did not resolve.

On ingest the reverse applies: an object IRI that matches the instance's own `objects#show` pattern is reduced to the UUID; a foreign IRI is kept as the URL string the JSON API accepts today.

### 3.2 Files

A file attached to an object (a property of OpenRegister type `file`, or the `_extend=files` list) is a node whose IRI is the file's download URL, typed `schema:MediaObject`, with `schema:name`, `schema:encodingFormat`, `schema:contentSize` and `schema:dateModified`. File bytes never travel in RDF. On ingest a `schema:MediaObject` node is reported as `skipped: files are not ingested through RDF` and the object is saved without it.

### 3.3 `@type` resolution order

`JsonLdContextService::getTypeForSchema()` returns `configuration.jsonld.type` when set, else the schema slug term. One fallback is inserted between them: `configuration['x-rdf-class']`, which the importer writes for every RDF-sourced schema. So a GGM or schema.org import gets the source class as `@type` with no extra configuration, and a schema where a person set `jsonld.type` keeps that. `getImplementedTypes()` is unchanged; its union is what the vocabulary emits as `owl:equivalentClass` and what the type dispatcher matches on ingest.

### 3.4 Property terms, language maps and containers

`jsonld.properties[<name>]` is a string IRI today. It may now also be an object with `@id` and optionally `@container` (`@language` or `@set`) and `@type`. `validateMapping()` accepts the object form and rejects a `@container` other than those two. A property with `@container: @language` is a **language map**: its JSON value is an object keyed by BCP 47 tag, it serialises as language-tagged literals and ingest collects every language-tagged literal of that predicate into the map. Without the container, a language-tagged literal on ingest is handled per section 8.4.

## 4. Read side: from JSON-LD to quads to syntax

### 4.1 Negotiation

`lib/Service/Rdf/RdfFormatNegotiator::negotiate(IRequest $request): ?RdfFormat` replaces the body of `JsonLdSerializer::wantsJsonLd()`, which stays as `negotiate() !== null && format is jsonld` so no caller changes.

Order: (1) `_format` query parameter when present: a known key wins, an unknown key is `400 unknown_format` with the list of known keys; (2) `Accept` header: the highest-weighted media type in the table below wins, ties broken by table order; `application/json`, `*/*`, an absent header or no match return `null`, which means "the plain JSON of today". An `Accept` that lists only unsupported concrete types (for example `text/csv` on `objects#show`) returns `null` as well; `406` is not raised there because `objects#show` served JSON for such headers before this change and must keep doing so.

### 4.2 Format table

| Key (`_format`) | Media type | Serialiser | Streams | Named graph |
|---|---|---|---|---|
| `jsonld` | `application/ld+json` | `JsonLdSerializer` (unchanged) | no | no |
| `turtle` (alias `ttl`) | `text/turtle` | single object and page: `EasyRdf\Serialiser\Turtle` (grouped, prefixed); dump: hardf `TriGWriter` in `turtle` mode | dump only | no |
| `ntriples` (alias `nt`) | `application/n-triples` | hardf `TriGWriter`, `n-triples` | yes | no |
| `nquads` (alias `nq`) | `application/n-quads` | hardf `TriGWriter`, `n-quads` | yes | register IRI |
| `trig` | `application/trig` | hardf `TriGWriter`, `trig` | yes | register IRI |
| `rdfxml` (alias `rdf`) | `application/rdf+xml` | `EasyRdf\Serialiser\RdfXml` | no | no |

Every RDF response carries `Content-Type` with `charset=utf-8`, `Vary: Accept`, `ETag`, `Cache-Control: private, max-age=0, must-revalidate` (or `public, max-age=300` for anonymous reads of published objects, matching the contexts controller), and the `Link` headers of section 7.

### 4.3 Quads from JSON-LD

`QuadsFromJsonLd::quads(array $jsonLdDocument, string $graph = null): array` does three things:

1. Replaces the `@context` URL in the document by the array `JsonLdContextService::buildSchemaContext()` (or `buildRegisterContext()` for a mixed graph) returns. The processor therefore never fetches a context.
2. Installs a `ML\JsonLD\DocumentLoaderInterface` that resolves the instance's own context URLs from `JsonLdContextService` and throws `RdfRemoteContextRefused` for every other IRI. This is a second fence behind step 1 and the only loader the app ever installs. (`sweetrdf/json-ld` keeps the `ML\JsonLD` namespace; it `replace`s `ml/json-ld`.)
3. Calls `JsonLD::toRdf()` and returns the quads in hardf's array shape (`subject`, `predicate`, `object`, `graph`), with the graph set to the register IRI when the format is N-Quads or TriG and left empty otherwise.

Datatypes follow the context's coercions: `xsd:date`, `xsd:dateTime`, `xsd:boolean`, `xsd:integer`, `xsd:decimal` as the context already declares, `@id` for relations. A JSON number without a coercion becomes `xsd:integer` or `xsd:double` per the JSON-LD algorithm. `or:` metadata (`or:register`, `or:schema`, `or:published`, `or:urn`, `or:version`...) is emitted unless `_meta=false`, which strips the `or:` triples before serialisation; the GGM profile (section 10) sets that default.

Per-page cost: one `toRdf()` over a document of at most `_limit` nodes (the API caps `_limit`; ADR-058 default 100). Lane L2 measures a 100-object page in Turtle against the same page as JSON and reports the ratio; the budget is a factor of 3 or less and under 500 ms added at p95 on the reference instance.

### 4.4 Collections

A page of `objects#index` in RDF is the page's nodes plus a pagination node: the page IRI (the request URL) typed `hydra:PartialCollectionView` with `hydra:next`, `hydra:previous`, `hydra:first`, `hydra:last` and `hydra:totalItems`, which is how the JSON-LD `or:total`, `or:page` and `or:next` terms of `json-ld-output` map onto a vocabulary that linked-data clients already read. The `or:` terms are kept in JSON-LD so that spec stays true; in the other syntaxes both are emitted. `hydra:` is `http://www.w3.org/ns/hydra/core#`.

### 4.5 Streaming dump

`GET /api/ld/{register}/dump?_format=nquads|trig|ntriples|turtle&schema=<slug>&...filters` returns a Nextcloud `ICallbackResponse`. `RegisterDumpStreamer` walks the readable objects of the register through the existing paginated search (page size 200, the same RBAC and filters as `objects#index`) and for each page: renders, serialises to JSON-LD, converts to quads, writes them through one hardf `TriGWriter` opened at the start (prefixes once, graph name once per TriG block), flushes. Peak memory is one page. A dump of `jsonld` or `rdfxml` is refused with `400 format_not_streamable` and the list of streamable keys, because both syntaxes need the whole graph to write a well-formed document. The dump sets `Content-Disposition: attachment; filename="{register}.{ext}"` and no `Content-Length`.

The signed-in export route `GET /api/objects/{register}/{schema}/export?format=turtle|ntriples|nquads|trig` writes through the same streamer and keeps the export bookkeeping (`ServedExport`, row count = subjects written).

## 5. Library decision

All three are PHP, in process, no binary, no service. Verified on packagist.org on 25 Dec 2026 (`repo.packagist.org/p2/<name>.json`).

| Package | Latest | Released | Licence | PHP | Role here | Verdict |
|---|---|---|---|---|---|---|
| `sweetrdf/easyrdf` | 1.20.0 | 22 Dec 2026 | BSD-3-Clause | `^8.0` | `EasyRdf\Serialiser\Turtle` and `RdfXml` for single objects and pages; `EasyRdf\Parser\RdfXml` for RDF/XML ingest; `EasyRdf\Graph` as the in-memory model where a whole graph is needed | **Chosen**, already the importer's dependency. Repository pushed 22 Dec 2026, 2 open issues. Registers no N-Quads or TriG serialiser (`EasyRdf\Format`: json, jsonld, n3, ntriples, php, rdfxml, turtle, plus GraphViz), and its graph has no named-graph notion, hence hardf for those. |
| `sweetrdf/json-ld` | 1.5.0 | 23 Dec 2026 | MIT | `>=8.1` | `JsonLD::toRdf()`, `fromRdf()`, `compact()`, `expand()`; the `DocumentLoaderInterface` hook | **Chosen.** It `replace`s `ml/json-ld` (1.2.1, Sep 2022, PHP `>=5.3`) under the same `ML\JsonLD` namespace, so easyrdf's `Parser\JsonLd` and `Serialiser\JsonLd` work against it. Requires `sweetrdf/iri`. |
| `pietercolpaert/hardf` | 0.6.3 | 2 Nov 2026 | MIT | `^8.2` | `TriGParser` (streaming, `parseChunk()`; Turtle, TriG, N-Triples, N-Quads, N3) and `TriGWriter` (streaming; Turtle, TriG, N-Triples, N-Quads) | **Chosen.** Zero dependencies, repository pushed 22 Dec 2026. It is the parser underneath `sweetrdf/quick-rdf-io` as well. Streaming in both directions is what makes the dump and the bulk ingest bounded in memory. |
| `sweetrdf/quick-rdf-io` + `sweetrdf/rdf-interface` + `sweetrdf/quick-rdf` | 1.4.0 / 3.3.1 / 2.0.6 | Oct 2026 / Sep 2026 / Oct 2025 | MIT | `>=8.0` | A unified parser and serialiser facade over hardf and json-ld | Rejected for now: three more packages for a facade over two we use directly; 2 GitHub stars; nothing it adds that the two chosen packages lack. Revisit if a fourth RDF consumer appears in the app. |
| `semsol/arc2` | 3.1.0 | Aug 2024 | GPL-2.0-or-later / W3C | `^8.0` | Parser, serialiser and a MySQL triple store with SPARQL | Rejected: GPL-2.0 is not compatible with this app's licence, and the store is exactly the sidecar-shaped thing the constraint forbids. |
| `digitalbazaar/json-ld` | 0.4.8 | Jul 2023 | BSD-3-Clause | `>=5.3` | JSON-LD processor | Rejected: unmaintained since 2023 and no PHP 8 typing. |
| Own serialiser | | | | | | Rejected for Turtle, TriG and RDF/XML (escaping, prefix handling, literal quoting and XML names are where hand-written writers fail). N-Triples alone would be trivial, and hardf writes it anyway. |

`composer.json` on `main` (25 Dec 2026) requires `php: ^8.4` and lists none of these yet; the importer change adds easyrdf. Lane L1 adds all three with `composer require` so this change builds whether or not the importer has merged, and `composer audit` runs in the lane (`hydra-gate-composer-audit`). ADR-093 cooldown: all three releases are older than two days at build time.

## 6. API contract

### 6.1 Routes

| Route | Verb | Posture | Guard in the body | Formats |
|---|---|---|---|---|
| `/api/objects/{register}/{schema}` | GET | unchanged (`PublicPage`, `NoCSRFRequired`, `AnonRateLimit`) | unchanged: RBAC, multitenancy, published predicate; the RDF branch runs after them | all six by `Accept` or `_format` |
| `/api/objects/{register}/{schema}/{id}` | GET | unchanged | unchanged | all six |
| `/api/objects/{register}/{schema}` | POST | unchanged | unchanged create right, checked **before** parsing proceeds past the first subject | request body in any of the six (`Content-Type`) |
| `/api/objects/{register}/{schema}/{id}` | PUT | unchanged | unchanged update right | request body in any of the six |
| `/api/objects/{register}/{schema}/export` | GET | unchanged (signed in) | unchanged | `format=turtle|ntriples|nquads|trig` added |
| `/api/contexts/{register}` | GET | unchanged (`PublicPage` for published, `AnonRateLimit`) | unchanged (published schemas only for anonymous) | default JSON-LD context; `turtle`, `ntriples`, `rdfxml`, `jsonld` (as RDF, `_format=jsonld&_as=vocabulary`) |
| `/api/contexts/{register}/{schema}` | GET | unchanged | unchanged | same |
| `/api/ld/{register}` | GET | `NoAdminRequired`, `NoCSRFRequired`, `PublicPage`, `AnonRateLimit(120/60)` | anonymous: register has at least one published schema, else 404; signed in: register readable | `turtle` (default when `Accept` is absent), `jsonld`, `ntriples`, `rdfxml` |
| `/api/ld/{register}/dump` | GET | same as above | same; objects filtered by the caller's rights exactly as `objects#index` | `nquads` (default), `trig`, `ntriples`, `turtle` |
| `/api/ld/{register}/ingest/dry-run` | POST | `NoAdminRequired` | create right on every target schema the document touches (section 8.2), checked before any row is written; nothing is written in a dry run | body in any of the six, or multipart `file`, or `url` |
| `/api/ld/{register}/ingest` | POST | `NoAdminRequired` | same; audit row per saved object; `409 ingest_not_dry_run_first` is **not** raised: a dry run is recommended, not required | same |
| `/api/ld/ingest/progress/{token}` | GET | `NoAdminRequired` | token issued to the caller's user id | JSON |
| `/api/record-import/{register}/{schema}/dry-run`, `.../{register}/{schema}` | POST | unchanged | unchanged | `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` accepted as record files |

`/api/ld/{register}/ingest` lives under `/api/ld/` and not under `/api/record-import/{register}/` because `/api/record-import/{register}/dry-run` would match the existing `{register}/{schema}` route with `dry-run` as the schema slug.

### 6.2 Query parameters

`_format` (section 4.1), `_meta` (`true` default, `false` strips `or:` triples), `_as=vocabulary` on the contexts routes when JSON-LD of the vocabulary rather than the context document is wanted. The underscore prefix follows `_page`, `_limit`, `_extend` and `_search` on the object routes, where a bare `format` could be a property filter. The signed-in export keeps its existing `format` parameter.

### 6.3 Request bodies on ingest

| Parameter | Where | Meaning |
|---|---|---|
| body with RDF `Content-Type` | single-object routes, bulk routes | the document |
| `file` (multipart) | bulk routes | a file up to 8 MiB synchronously; up to 64 MiB goes to a background job and answers `202` with a progress token |
| `url` | bulk routes | fetched through `SchemaDocumentFetcher` with `SafeFetchUrl::assert` on every hop, `Accept` listing the six media types, 8 MiB cap |
| `schema` | bulk routes, optional | restricts dispatch to one schema; subjects of another type are reported `skipped: outside the requested schema` |
| `strict` | all ingest routes, default `false` | `true` turns every `dropped` row into a `422` for the whole request; nothing is written |
| `createRelated` | all ingest routes, default `false` | `true` lets a typed blank node or a typed foreign subject that matches another schema of the register be created as its own object and linked (section 8.5) |
| `language` | all ingest routes, default the register's language, else `nl` | which language-tagged literal wins for a plain string property (section 8.4) |
| `_dryRun` | single-object routes, default `false` | returns the report and the mapped JSON without saving |

### 6.4 Responses and error codes

Success: the single-object routes answer as the JSON API does today, in the negotiated format (`201` on create, `200` on update, body is the saved object; `Accept` picks the syntax). Bulk `dry-run` and `ingest` answer `200` with the report (section 8.6), or `202` with `{token, progressUrl}` when the file went to a background job.

| Status | `error` slug | When |
|---|---|---|
| 400 | `unknown_format` | `_format` not in the table; body lists the keys |
| 400 | `format_not_streamable` | dump or export asked for `jsonld` or `rdfxml` |
| 400 | `ingest_no_input` | none of body, `file`, `url` present, or more than one |
| 403 | as the JSON API | caller lacks the create or update right on a target; same message and slug as the JSON route |
| 404 | `register_not_found`, `schema_not_found` | as today; anonymous callers get 404 for unpublished |
| 406 | `not_acceptable` | only on `/api/ld/*`, where no plain-JSON default exists and `Accept` names no supported type |
| 409 | as the JSON API | `@id` or URN already exists on create; same slug as the JSON route |
| 413 | `rdf_too_large` | body over 8 MiB on a synchronous route, file over 64 MiB on a bulk route |
| 415 | `unsupported_media_type` | `Content-Type` not in the table on a write; body lists the types |
| 422 | `rdf_parse_failed` | parser error; body has `line`, `column`, `message` from the parser |
| 422 | `rdf_no_subject` | document parsed but holds no subject of the target schema's class |
| 422 | `rdf_multiple_subjects` | single-object route, more than one subject carries the schema's class and none is the route's `{id}` |
| 422 | `rdf_type_mismatch` | single-object route: the subject carries `rdf:type` values and none is the target schema's class IRI. An untyped single subject is not a mismatch: the route types it |
| 422 | `rdf_ambiguous_type` | bulk: a subject's types match more than one schema of the register and `schema` is not given |
| 422 | `rdf_dropped_values` | `strict=true` and the report has `dropped` rows; the report is the body |
| 422 | `rdf_remote_context_refused` | a JSON-LD body references a remote `@context` that is not the instance's own |
| 422 | as the JSON API | schema validation failed for a mapped object; the JSON validation error, with the subject IRI added |

Every error body is `{message, error, ...}` per ADR-050, `message` localised.

## 7. Dereferencing, Link headers, LDP, VoID and DCAT

### 7.1 What is claimed and what is not

The object IRI, the class and property IRIs and the register IRI dereference with `200` in six syntaxes. That is Linked Data as in the four rules (IRIs, HTTP, useful RDF on lookup, links). **W3C LDP conformance is not claimed.** LDP requires `ldp:contains` containers with LDP create semantics, `If-Match` on every PUT, `Prefer` handling and the `Accept-Post` header, and claiming the `ldp:` interaction model while implementing a subset is worse than not claiming it: clients then rely on behaviour that is absent. The `rel="type"` link to `ldp:Resource` or `ldp:BasicContainer` is therefore **not** sent. Should Ruben want LDP, it is its own change over the write semantics, not a header.

Hash versus 303: hash IRIs for vocabulary terms (already the case), slash IRIs with `200` for objects and registers because the representation **is** the thing addressed (a record, a dataset description). No `303`.

### 7.2 Link headers

On `objects#show` and `objects#index` in any format (JSON included, the header is cheap):

```
Link: <{context URL}>; rel="http://www.w3.org/ns/json-ld#context"; type="application/ld+json"
Link: <{context URL}>; rel="describedby"; type="text/turtle"
Link: <{shapes URL}>; rel="http://www.w3.org/ns/shacl#shapesGraph"
Link: <{object IRI}?_format=turtle>; rel="alternate"; type="text/turtle"   (one per format)
```

On `/api/ld/{register}`: `rel="describedby"` to the register context, `rel="alternate"` per format, and `rel="http://rdfs.org/ns/void#dataDump"` to the dump.

### 7.3 Register description (`/api/ld/{register}`)

One node, the register IRI, typed `void:Dataset` and `dcat:Dataset`:

- `dcterms:title`, `dcterms:description` from the register; `dcterms:identifier` the register slug; `dcterms:modified` the register's `updated`; `dcterms:publisher` the organisation when the register has one (an `org:Organization` or `schema:Organization` node from the register's organisation object), else omitted;
- `void:vocabulary` for every schema vocabulary IRI and every `@vocab` the schemas declare; `void:class` per schema class IRI with `void:classPartition` carrying `void:entities` = the count of objects **readable by the caller** (anonymous: published only), so the description never leaks a count the caller could not see through the list;
- `void:dataDump` the dump URL; `void:uriSpace` the `objects#show` prefix for the register;
- one `dcat:Distribution` per format with `dcat:accessURL` (the dump or the collection route), `dcat:mediaType` (IANA IRI), `dcterms:format`, `dcterms:conformsTo` the vocabulary;
- `dcterms:conformsTo` the GGM release IRI when every schema of the register is a GGM import of the same release.

DCAT-AP-NL is a catalogue profile. OpenCatalogi already renders `dcat:Catalog` with `dcat:Dataset` and `dcat:Distribution` for its publications under `data.overheid.nl/dcat-ap-nl/3.0` (`GET /api/dcat`, `GET /api/catalogs/{slug}/dcat`). This change does not render a catalogue and does not duplicate the profile's mandatory catalogue fields. It emits the dataset-level properties DCAT-AP-NL expects of a `dcat:Dataset` (`title`, `description`, `publisher`, `identifier`, `modified`, `distribution` with `accessURL` and `mediaType`), so OpenCatalogi can list a register as a dataset by its IRI instead of re-describing it. The hand-off is a follow-up in opencatalogi: its catalogue gets a `dcat:dataset <register IRI>` for registers the catalogue publishes. Nothing in this change depends on it.

## 8. Ingest

### 8.1 Parsers

`RdfParserRegistry::parse(string $mediaType, StreamInterface|string $body): QuadStream`. Turtle, TriG, N-Triples and N-Quads through hardf `TriGParser` in streaming mode (`parseChunk()` per 64 KiB, subjects emitted when complete); RDF/XML through `EasyRdf\Parser\RdfXml` with `libxml_set_external_entity_loader` returning `null` and `LIBXML_NONET` so no entity or DTD is fetched (XXE); JSON-LD through `JsonLD::toRdf()` with the no-fetch document loader of section 4.3, which turns a remote `@context` into `422 rdf_remote_context_refused`. A remote context equal to the instance's own context URL is served from `JsonLdContextService`, never over HTTP. Blank node identifiers are made unique per request.

### 8.2 Subject grouping and type dispatch

Quads are grouped by subject. For each subject:

1. Collect its `rdf:type` objects. Match them against every schema of the register through `JsonLdContextService::getImplementedTypes()` plus the zero-config class IRI and `x-rdf-class`. Exactly one schema: dispatch there. Several schemas: `rdf_ambiguous_type` for the subject (row in the report; the request fails only when `strict`). None: on a bulk route the subject is `skipped: no schema declares this type`; on a single-object route the route's schema is used and the row says `typed by route`.
2. The right check runs per target schema, once, before any mapping, with the same service call the JSON `create()` or `update()` uses. A document that touches a schema the caller may not write to fails the whole request with the JSON route's `403`; a dry run reports it per subject instead.
3. A subject whose IRI matches the instance's `objects#show` pattern with an existing UUID is an **update**; a subject whose IRI is foreign, a blank node, or an own-pattern IRI with an unknown UUID is a **create**. On create the UUID is minted; the foreign IRI is kept in `or:sameAs` (a new `or:` term, an `owl:sameAs` the instance asserts) so a re-import of the same document updates rather than duplicates: the second pass matches `or:sameAs` before minting.

### 8.3 From quads to a JSON object

`ObjectFromQuads::map(array $quads, Schema $schema): MappedSubject`: `JsonLD::fromRdf()` on the subject's quads, then `JsonLD::compact()` against `buildSchemaContext()` with `@base` the instance base, then:

- `@id` is removed (it became the UUID or `or:sameAs` in 8.2); `@type` is removed; `@context` is removed.
- Relation terms (`"@type": "@id"` in the context) are reduced to UUIDs when they match the own pattern, else kept as URL strings.
- A term the context does not know (a predicate IRI that compacted to a full IRI or a foreign prefix) is a **dropped** row: `{subject, predicate, value, reason: "no property maps to this predicate"}`. This is the trap in the brief: OpenRegister drops undeclared properties on save without a word, so the mapper must say it first.
- A literal whose datatype the property's type cannot hold (`xsd:dateTime` into an `integer`) is passed through to validation, which answers with the JSON validation error, so the mapper does not duplicate the validator. A literal with a datatype the context does not coerce is passed as its lexical string.
- Nested `type: object` properties absorb a blank node whose predicates compact to the nested properties; an array property with `@set` or several values collects every value in order of appearance (RDF has no order; a `rdf:List` is unrolled in list order, and the report says `list order used`).

### 8.4 Language tags

For a property that is a language map (section 3.4) every tagged literal is collected. For a plain `string` property with several tagged literals the one tagged `language` (request parameter, default register language, then `nl`, then `en`) wins and the others are `dropped: language not stored` rows. One untagged literal always wins over tagged ones. A single tagged literal is stored as its string and the tag is a `note` row, not a drop.

### 8.5 Blank nodes and related subjects

- A blank node that is the object of a nested-object property: inlined (8.3).
- A blank node or a foreign subject with a type matching another schema of the register, as the object of a relation property: with `createRelated=true` it is created first (same rules, same rights) and the relation holds its new UUID; without it the relation is `dropped: related subject not created (createRelated is false)`.
- A blank node with no type and no nested property to land in: `dropped: untyped blank node`.
- A typed subject of another **register**: never created; `dropped: outside this register`.

### 8.6 The report

Returned by every dry run and every import, and shown by the UI:

```json
{
  "format": "text/turtle",
  "subjects": 12, "triples": 341,
  "created": [{"subject": "...", "schema": "persoon", "uuid": "...", "uri": "..."}],
  "updated": [{"subject": "...", "schema": "persoon", "uuid": "..."}],
  "skipped": [{"subject": "...", "reason": "no schema declares this type", "types": ["..."]}],
  "failed":  [{"subject": "...", "schema": "...", "status": 422, "error": "validation_failed", "message": "...", "details": {}}],
  "dropped": [{"subject": "...", "predicate": "...", "value": "...", "reason": "no property maps to this predicate"}],
  "notes":   [{"subject": "...", "predicate": "...", "note": "list order used"}],
  "dryRun": true
}
```

Counts in equal counts out: `subjects` = `created` + `updated` + `skipped` + `failed`. An import is not transactional across subjects (each save is its own write, as the record import behaves); `failed` rows name what did not land and the HTTP status is `200` with the report, or `207` when any row failed, so a client sees partial success in the status line.

### 8.7 Bulk size and the background job

Up to 8 MiB is parsed in the request. A larger upload (to 64 MiB) is stored in the user's app data folder and `RdfIngestJob` (a `QueuedJob`) runs it with the same code path, writing the report to the progress token store that `recordImport#progress` uses; `GET /api/ld/ingest/progress/{token}` returns `{state, processed, total, report?}`. The job runs as the user who uploaded (ADR-099: it acts on behalf of a user and carries that user id, not a system identity). Beyond 64 MiB the answer is `413` with the advice to split by schema.

## 9. Security

- **No new data path on reads.** The serialisers consume the rendered array after RBAC, multitenancy, the published predicate and `PropertyRbacHandler`. A property hidden from the caller is absent from every syntax. Tested per format against the fixture the JSON-LD tests already use.
- **Posture per route** in section 6.1. New public routes (`/api/ld/{register}`, `/dump`) take `AnonRateLimit(120/60)` like the contexts routes and answer 404 to anonymous callers for registers with no published schema. Dump output for anonymous callers is published objects only, through the same filter as `objects#index`.
- **Counts do not leak.** `void:entities` is computed through the caller's filtered query.
- **Writes check rights first.** Dispatch (8.2 step 2) runs the create or update check before the first subject is mapped. Parsing a hostile body cannot write.
- **SSRF.** Ingest by `url` goes through `SchemaDocumentFetcher` (`SafeFetchUrl::assert` on the URL and each redirect hop, max 3, private ranges refused, 8 MiB cap). JSON-LD remote contexts are refused outright (4.3, 8.1). No RDF library in this design is allowed to open a socket: hardf has no HTTP code; easyrdf's `Graph::load()` is never called; the JSON-LD document loader is replaced.
- **XXE.** RDF/XML parsing with no external entity loader and `LIBXML_NONET`; a document with a DTD is refused with `rdf_parse_failed`.
- **Size and time.** 8 MiB synchronous, 64 MiB background, parser streaming so a 64 MiB file never sits in memory at once; hardf's parser is linear; the JSON-LD processor is bounded by the 8 MiB body on the synchronous path.
- **Blank node and IRI injection.** Subject IRIs never become UUIDs unless they match the instance's own pattern and the UUID exists; a foreign IRI is a string in `or:sameAs`. Predicate IRIs never become property names unless the context maps them.
- **Audit.** Every saved object gets the audit row the JSON route writes, with `source: rdf-ingest` and the document's sha256 in the audit metadata so a bulk import is traceable to its file.

## 10. GGM profile

A schema imported from a GGM release has `importSource.provider = "ggm"`, `configuration['x-rdf-class']` = the GGM class IRI from the release Turtle, and `configuration.jsonld.properties` filled with the GGM property IRIs by the importer. The importer today writes `@vocab` and the term map "as today"; lane L3 asserts that the GGM importer writes **every** mapped property IRI, and adds the ones it does not, so this profile has no table of its own.

GGM-conformant output means: `@type` is the GGM class (section 3.3 fallback), every mapped property uses the GGM IRI, `_meta=false` is the default for the GGM profile so no `or:` triples appear unless asked (`_meta=true`), `dcterms:conformsTo <release IRI>` is added once per object from `importSource.upstream.iri` (or `url`), and `rdfs:subClassOf` from `allOf` parents appears in the vocabulary, not on the objects. An unmapped property (added locally after import) is emitted under the schema's own hash IRI and the vocabulary marks it `rdfs:isDefinedBy <schema vocabulary>` so a GGM validator can tell local extensions from GGM terms. Which GGM IRIs are the "class and property IRIs of the GGM release" is whatever the release's Turtle declares; this design does not hard-code a GGM namespace.

The profile is selected by `importSource.provider`, and the same mechanism gives a schema.org import (`provider: schemaorg`) its `@type` and property IRIs with `_meta` left on.

## 11. Performance and caching

- Read side only. `create()` and `update()` with a JSON body do not touch RDF code; the write budget (p95 under 500 ms) is unaffected by construction. An RDF body adds parsing and mapping before the same write; lane L6 measures a 50-triple Turtle create against the JSON create and reports the delta.
- `ETag` on object RDF responses: `W/"{uuid}-{version}-{format}-{context ETag}"`, where the context ETag is the one `ContextsController` already derives from the schema's `updated`. `If-None-Match` answers `304`. Collection pages: weak ETag over the page's `(uuid, version)` pairs and the format.
- The context is cached per schema in `JsonLdContextService` already. The vocabulary document is cached under the same key plus format; it changes when the schema changes.
- Dump: streaming, page of 200, one writer; L4 measures a 10,000-object register dump for peak memory (budget 128 MiB over the baseline) and throughput.
- Bulk ingest: per subject the cost of the JSON save; a file of 5,000 subjects at 8 MiB runs synchronously only when under the PHP time limit, else the lane lowers the synchronous cap to what finishes in 25 s on the reference instance and documents it.

## 12. Migration

None for data. No stored field changes, no IRI changes. `jsonld.properties` accepts an object form in addition to the string form; existing strings stay valid. One new `or:` term (`or:sameAs`) and one new optional configuration key per property (`jsonld.properties[x]["@container"]`). The `json-ld-output` spec's "read-side only" requirement is replaced; its "write verbs are unaffected by an `Accept: application/ld+json` header" scenario stays true (an `Accept` header never changes what a write does; only `Content-Type` does).

## 13. UI

Small, inside existing screens; see `screens.md`. Export dialog: the RDF formats appear in the format picker with one line of help per format. Import wizard (record import): `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` are accepted, the mapping step is skipped (the context is the mapping) and the dry-run report of 8.6 is shown as a table with the counts on top and the dropped rows expandable. Schema page: a "Linked data" panel listing the class IRI, the vocabulary link, the shapes link and a copy button for a `curl` line.

## 14. Risks

| Risk | Mitigation |
|---|---|
| `sweetrdf/json-ld` document-loader hook differs from what section 4.3 assumes | L1 verifies the hook on the installed version first. The fallback is inlining the context (step 1), which already removes every fetch; the loader is the second fence. |
| easyrdf's Turtle serialiser is slow on a 100-node page | L2 measures; if over budget, pages use hardf's writer (valid Turtle, less pretty) and easyrdf stays for single objects. |
| The importer change has not landed when L1 starts | L1 adds all three packages itself; the composer merge is a one-line conflict. |
| The sibling `shacl-validation` picks another shapes route | Only the `Link` target and one `void:` triple change; they read the route name, not a literal. |
| GGM importer writes fewer property IRIs than this profile needs | L3 asserts and completes the importer's term map; the test fixture is a real GGM diagram file. |
| A municipality's Turtle uses predicates GGM defines but the schema does not declare | Reported as `dropped` with the predicate IRI, visible in the dry run, never silent. `strict=true` for pipelines that must not lose data. |
| Partial success on bulk ingest confuses clients | `207` when any subject failed, `200` only when none did; the report is the body in both cases. |

## 15. Open questions for Ruben

Each with a recommendation. The lanes build the recommendation unless answered otherwise.

1. **Object IRIs stay the `objects#show` URL with a `200` on dereference, no `303`, no new `/ld/` object IRIs.** Recommendation: yes. Existing `@id` values stay valid and the record is an information resource.
2. **LDP: send no `ldp:` type links and claim no conformance in v1.** Recommendation: yes. A partial LDP claim misleads clients; full LDP is its own change over write semantics.
3. **DCAT: OpenRegister emits one `dcat:Dataset` description per register; OpenCatalogi stays the only `dcat:Catalog` (DCAT-AP-NL) and gets a follow-up to reference register IRIs.** Recommendation: yes; no catalogue logic in OpenRegister.
4. **`_format` on object routes, `format` kept on the signed-in export.** Recommendation: yes. The underscore avoids colliding with a property filter named `format`; the export parameter has callers.
5. **Unknown predicates on ingest: drop and report by default, `strict=true` to refuse.** Recommendation: lenient default, because the dry run always shows the drops and a pipeline can opt into strict.
6. **Related subjects: create them only with `createRelated=true`, and only inside the same register.** Recommendation: yes; cross-register creation needs rights the dispatcher cannot settle per subject.
7. **Language maps: allow `jsonld.properties[x] = {"@id": ..., "@container": "@language"}` so a property can store several languages.** Recommendation: yes; it is the JSON-LD native way and the context already carries the term definitions.
8. **Anonymous dump of a register with published schemas (published objects only), rate limited.** Recommendation: yes, matching the contexts routes; it is the open-data use case.
9. **Size caps: 8 MiB synchronous, 64 MiB through a background job.** Recommendation: yes; raise later with measurements.
10. **Vocabulary flavour: RDFS plus OWL typing (`rdfs:Class` and `owl:Class`; `rdf:Property` plus `owl:DatatypeProperty` or `owl:ObjectProperty`).** Recommendation: both types on each term; RDFS-only tools and OWL tools both read it.
11. **GGM profile defaults `_meta=false` (no `or:` triples) while every other schema defaults to `_meta=true`.** Recommendation: yes, so GGM output validates against GGM shapes without a filter; the metadata is one parameter away.
12. **Register IRI `/api/ld/{register}` as the N-Quads and TriG graph name.** Recommendation: yes; one IRI for the dataset, its description and its graph.
13. **Partial bulk success answers `207`.** Recommendation: yes; a `200` with failures inside hides them from anything that only reads the status.
14. **`or:sameAs` as the place for a foreign subject IRI on create** (instead of writing `owl:sameAs` into object data or requiring a schema property). Recommendation: yes; it keeps the schema untouched and makes re-import idempotent.
