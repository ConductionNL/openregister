# Design: RDF serialisation and RDF data ingest

Paths are relative to the openregister app root. Facts about the code were verified on `main` on 25 Dec 2026; facts about packages on packagist.org the same day. Ruben's answers to the first draft's open questions (25 Dec 2026, PR #17092) are folded in; section 15 records them.

Two hard constraints from Ruben (25 Dec 2026):

1. **No sidecars.** Every parser, serialiser and mapper in this design is a PHP class loaded by the app's own autoloader. There is no ExApp, no external service, no triple store, no SPARQL engine and no process other than the PHP request or the Nextcloud background job.
2. **Adapters on the magic engine.** RDF output and RDF ingest are adapters that hook into the engine. They own no store and no RBAC. Output reads what the engine renders. Ingest writes through `ObjectService`, so the engine does RBAC and validation. The sibling SPARQL design drops its quad table and compiles to magic queries on the same principle; the quad conversion of section 4 is written so that design can reuse it.

## 1. Reuse analysis

| Exists | Where | Kept, changed or retired |
|---|---|---|
| `JsonLdSerializer::serializeIn()`, `serializeCollectionIn()`, `wantsJsonLd()` | `lib/Service/JsonLd/JsonLdSerializer.php` | Kept. Every RDF syntax is produced **from** its output (section 4). `resolveId()` changes for the thing and document split (section 3). `wantsJsonLd()` becomes a thin call on the new negotiator. |
| `JsonLdContextService::buildSchemaContext()`, `buildRegisterContext()`, `getTypeForSchema()`, `getImplementedTypes()`, `validateMapping()` | `lib/Service/JsonLd/JsonLdContextService.php` | Kept. The context is the single source of the IRIs; the vocabulary builder and the reverse mapper read it, never a second table. `getTypeForSchema()` gains one fallback (section 3.4). |
| `ContextsController::register()`, `schema()` with ETag and anonymous access for published schemas | `lib/Controller/ContextsController.php` | Changed: content negotiation added. Default stays the JSON-LD context document, byte for byte. |
| `ObjectsController::show()`, `index()` JSON-LD branch (`wantsJsonLd()` at 1925, 2476, 4225) | `lib/Controller/ObjectsController.php` | Changed: the branch asks the negotiator for a format and hands the JSON-LD document to the serialiser registry. |
| `ObjectsController::create()`, `update()`, `destroy()` | same | Changed: an RDF `Content-Type` routes the body through the reverse mapper before the existing create and update code; LDP headers (section 7) are added to the responses. The engine calls underneath are untouched. |
| Signed-in export: `ExportCall::format()` (`format`, else `type`), `ObjectExportFormats` (csv, tsv, json, xml, pdf, spreadsheets) | `lib/Controller/Support/` | Changed: the RDF formats are added to the match; the parameter stays `format` there (section 6.2). |
| Record import: `recordImport#mapping`, `#dryRun`, `#import`, `#progress/{token}`; `RecordFileReader::formatOf()` | `lib/Controller/RecordImportController.php`, `lib/Service/Import/RecordImport/` | Changed: RDF file formats become readers. The dry-run report shape and the progress token are reused for bulk ingest (section 8). |
| `SafeFetchUrl::assert`, `SchemaDocumentFetcher` (redirect hops, byte cap, credentials per host) | `lib/Service/Security/`, `lib/Service/SchemaImport/` | Reused for ingest by URL and for the JSON-LD document loader allowlist. |
| `UrnService::buildForObject()` and the `or:urn` term | `lib/Service/Urn/` | Kept; the URN is a literal on the document node, never an IRI (section 3). |
| `Register::configuration` (free JSON, today `schemas.<id>.magicMapping`...) | `lib/Db/Register.php:297` | One key added: `linkedData.anonymousDump` (section 6.1). |
| `configuration.jsonld` (`@vocab`, `type`, `properties`), `configuration['x-rdf-class']`, `configuration['x-schema-org']`, `configuration.implements`, `configuration.importSource` | schema configuration | Read by the vocabulary builder, the type dispatcher and the GGM profile. One key added: `jsonld.properties[<name>]` may be an object (section 3.5). |
| `sweetrdf/easyrdf` `^1.19` | added by `schema-import-external-sources` | Reused for Turtle and RDF/XML serialisation of single objects and pages, and for RDF/XML parsing. Raised to `^1.20`. |
| `PropertyRbacHandler`, the rendered object after `RenderObject` | `lib/Service/PropertyRbacHandler.php` | Not touched. RDF reads start from the rendered array; no second data path. |
| `AnonRateLimit(limit: 120, period: 60)` on `objects#show` and contexts | controllers | Copied onto the new public routes. |

## 2. Architecture in one picture

```
read:   ObjectEntity -> engine: RenderObject (RBAC, property RBAC, _extend) -> array
        -> JsonLdSerializer -> JSON-LD document (thing node + document node)
        -> QuadsFromJsonLd (context inlined, no fetch) -> quads
        -> RdfSerialiserRegistry -> text/turtle | application/n-triples | application/n-quads
                                    | application/trig | application/rdf+xml | application/ld+json

write:  body -> RdfParserRegistry -> quads
        -> SubjectGrouper -> one quad set per subject
        -> TypeDispatcher (rdf:type vs schema class IRIs) -> (register, schema) per subject
        -> ObjectFromQuads (JSON-LD fromRdf + compact with the schema context, IRI to uuid, blank nodes) -> JSON object + report rows
        -> engine: ObjectService save (RBAC, validation, audit, events) -> saved object or error row
```

Three invariants follow from the picture and every lane tests them:

1. **One meaning, six syntaxes.** Turtle of an object parsed back to quads equals the JSON-LD of the same object converted to quads. A golden test in `tests/Unit/Service/Rdf/` asserts isomorphism (blank nodes aside) for every format.
2. **No second data path.** No RDF class reads `ObjectEntity`, a mapper or the database. The read side starts at the rendered array; the write side ends at the JSON object the JSON API would have received, handed to `ObjectService`.
3. **No own RBAC.** No RDF class decides who may read or write. A right is asked of the engine (the same service call `ObjectsController` makes) and the answer is used; a count is the engine's filtered count.

## 3. IRI scheme

Ruben (25 Dec 2026): follow the standard even if it breaks what we do today. The standard is the W3C note *Cool URIs for the Semantic Web* and the httpRange-14 resolution: a thing (a person, a permit) is not an information resource, so its IRI must not answer `200` with a representation of the thing. The thing IRI and the IRI of the document that describes it are distinct, and either a `303 See Other` redirect or a hash IRI joins them.

### 3.1 Hash IRIs, not 303

Decision: **hash IRIs**. The thing IRI is the document IRI plus `#this`.

| | Hash (`{doc}#this`) | 303 (`/api/id/... -> 303 -> /api/objects/...`) |
|---|---|---|
| Round trips per dereference | one | two, for every object a crawler visits |
| Routes | none added | one redirect route per IRI kind, plus the redirect must negotiate `Accept` to pick the document |
| Streaming dumps | the writer emits IRIs, nothing else | the same |
| Existing class and property IRIs | already hash IRIs on the context URL; the scheme becomes uniform | would make objects the one 303 case in the app |
| Granularity | one document per object; the fragment selects the one thing in it | same document granularity |
| Risk | a client that strips the fragment and compares strings sees the document | none specific |

Hash IRIs cost nothing at runtime, add no route, and make the whole instance one convention. The fragment is `#this`: short, common (Solid profiles use `#me`, many vocabularies use `#this` for the primary topic), and not a property name.

### 3.2 The table

| Thing or document | IRI | Dereferences to | Notes |
|---|---|---|---|
| Object (the thing) | `{doc}#this` | the browser strips the fragment and fetches `{doc}`; the document's RDF describes `{doc}#this` | the new `@id` |
| Object document | `ObjectEntity.uri`, else the absolute `objects#show` URL: `{base}/index.php/apps/openregister/api/objects/{register}/{schema}/{uuid}` | the record, negotiated: JSON (default), JSON-LD or any RDF syntax, `200` | today's `@id`; unchanged as a URL |
| Object version | `{doc}?_version={n}` (document) and `{doc}?_version={n}#this` (the thing as described in that version) | that version, read only | follows `urn-resource-addressing` versioning |
| Schema class | `{base}/.../api/contexts/{register}/{schema}#{schemaSlug}` (zero config), or `configuration.jsonld.type`, else `configuration['x-rdf-class']` | the context URL answers the vocabulary in RDF | unchanged; already a hash IRI |
| Schema property | `{context URL}#{propertyName}` or the mapped IRI from `jsonld.properties` | same document | unchanged |
| Schema collection (LDP container) | `{base}/.../api/objects/{register}/{schema}` | the collection page, negotiated | an information resource: `200` |
| Register (dataset and LDP container) | `{base}/.../api/ld/{register}` (new) | VoID and DCAT description, negotiated | a dataset is an information resource, so no fragment; also the **graph name** in N-Quads and TriG |
| Register vocabulary | `{base}/.../api/contexts/{register}` | negotiated: the context (default) or the union of its schema vocabularies | exists today as JSON-LD only |
| SHACL shapes | `{base}/.../api/shapes/{register}/{schema}` | produced by `shacl-validation` | referenced here by route name only |
| OpenRegister metadata terms | `https://openregister.app/ns#...` (`or:`) | not served by the instance | unchanged |
| URN | `urn:nl-or:{instance}:{register}:{schema}:{uuid}` | not an IRI for triples; the literal object of `or:urn` on the document node | unchanged decision from `json-ld-output` |

### 3.3 Two nodes per object

Every object serialises as two nodes:

- **The thing** `{doc}#this`: `rdf:type` the schema class, every data property.
- **The document** `{doc}`: `a foaf:Document, or:ObjectDocument`; `foaf:primaryTopic <{doc}#this>`; the record metadata that `@self` carried, as `or:` terms (`or:register`, `or:schema`, `or:version`, `or:published`, `or:urn`, `or:created`, `or:updated`...), plus `dcterms:modified`. The thing carries `foaf:isPrimaryTopicOf <{doc}>`.

So metadata about the record is said of the record, and facts about the person are said of the person. `_meta=false` drops the `or:` terms from the document node; the two `foaf:` links stay, because without them a consumer cannot tell which node the document is about. In JSON-LD the document node is the second node of `@graph` (single object) or sits beside each thing node in the collection graph; the context gains `foaf` and `or:ObjectDocument`.

### 3.4 Relations, files, `@type`

- A relation property holds a UUID, a URL or a URN. In RDF the object is the related **thing** IRI: a local UUID becomes `{related doc}#this`; an absolute URL stays that URL (the author chose it); a local URN resolves through `UrnService` to `{doc}#this`; an unresolvable URN becomes a blank node carrying `or:urn` and `or:unresolved true`.
- On ingest the reverse applies: an IRI matching the instance's own document pattern, with or without `#this`, is reduced to the UUID; a foreign IRI is kept as the URL string the JSON API accepts today. Accepting both forms is what keeps stored references and old consumers working (section 12).
- A file attached to an object is a node whose IRI is the file's download URL, typed `schema:MediaObject`, with `schema:name`, `schema:encodingFormat`, `schema:contentSize`, `schema:dateModified`. Bytes never travel in RDF. On ingest such a node is reported `skipped: files are not ingested through RDF`.
- `JsonLdContextService::getTypeForSchema()` returns, in order, `configuration.jsonld.type`, else `configuration['x-rdf-class']` (new fallback, written by the importer for every RDF-sourced schema), else the schema slug term. `getImplementedTypes()` is unchanged; its union is what the vocabulary emits as `owl:equivalentClass` and what the type dispatcher matches on ingest.

### 3.5 Property terms, language maps and containers

`jsonld.properties[<name>]` is a string IRI today. It may now also be an object with `@id` and optionally `@container` (`@language` or `@set`) and `@type`. `validateMapping()` accepts the object form and rejects a `@container` other than those two. A property with `@container: @language` is a **language map**: its JSON value is an object keyed by BCP 47 tag, it serialises as language-tagged literals and ingest collects every language-tagged literal of that predicate into the map. Without the container, a language-tagged literal on ingest is handled per section 8.4.

## 4. Read side: from JSON-LD to quads to syntax

### 4.1 Negotiation

`lib/Service/Rdf/RdfFormatNegotiator::negotiate(IRequest $request): ?RdfFormat` replaces the body of `JsonLdSerializer::wantsJsonLd()`, which stays as `negotiate() !== null && format is jsonld` so no caller changes.

Order: (1) `_format` query parameter when present: a known key wins, an unknown key is `400 unknown_format` with the list of known keys; (2) `Accept` header: the highest-weighted media type in the table below wins, ties broken by table order; `application/json`, `*/*`, an absent header or no match return `null`, which means "the plain JSON of today". An `Accept` that lists only unsupported concrete types (for example `text/csv` on `objects#show`) returns `null` as well; `406` is not raised there because `objects#show` served JSON for such headers before this change and must keep doing so.

### 4.2 Format table

| Key (`_format`) | Media type | Serialiser | Streams | Named graph |
|---|---|---|---|---|
| `jsonld` | `application/ld+json` | `JsonLdSerializer` | no | no |
| `turtle` (alias `ttl`) | `text/turtle` | single object and page: `EasyRdf\Serialiser\Turtle` (grouped, prefixed); dump: hardf `TriGWriter` in Turtle mode | dump only | no |
| `ntriples` (alias `nt`) | `application/n-triples` | hardf `TriGWriter` | yes | no |
| `nquads` (alias `nq`) | `application/n-quads` | hardf `TriGWriter` | yes | register IRI |
| `trig` | `application/trig` | hardf `TriGWriter` | yes | register IRI |
| `rdfxml` (alias `rdf`) | `application/rdf+xml` | `EasyRdf\Serialiser\RdfXml` | no | no |

Every RDF response carries `Content-Type` with `charset=utf-8`, `Vary: Accept`, `ETag`, `Cache-Control: private, max-age=0, must-revalidate` (or `public, max-age=300` for anonymous reads of published objects, matching the contexts controller), and the `Link` headers of section 7.

### 4.3 Quads from JSON-LD

`QuadsFromJsonLd::quads(array $jsonLdDocument, ?string $graph = null, bool $meta = true): array` does three things:

1. Replaces the `@context` URL in the document by the array `JsonLdContextService::buildSchemaContext()` (or `buildRegisterContext()` for a mixed graph) returns. The processor therefore never fetches a context.
2. Installs a `ML\JsonLD\DocumentLoaderInterface` that resolves the instance's own context URLs from `JsonLdContextService` and throws `RdfRemoteContextRefused` for every other IRI. This is a second fence behind step 1 and the only loader the app ever installs. (`sweetrdf/json-ld` keeps the `ML\JsonLD` namespace; it `replace`s `ml/json-ld`.)
3. Calls `JsonLD::toRdf()` and returns the quads in hardf's array shape (`subject`, `predicate`, `object`, `graph`), with the graph set to the register IRI when the format is N-Quads or TriG and left empty otherwise.

Datatypes follow the context's coercions: `xsd:date`, `xsd:dateTime`, `xsd:boolean`, `xsd:integer`, `xsd:decimal` as the context already declares, `@id` for relations. A JSON number without a coercion becomes `xsd:integer` or `xsd:double` per the JSON-LD algorithm. `_meta=false` strips the `or:` triples of the document node before serialisation; the default is `_meta=true` for every schema (Ruben, 25 Dec 2026: one default everywhere, GGM users pass `_meta=false`).

The class takes a JSON-LD array and returns quads. It knows nothing of registers or entities, so the SPARQL design (`sparql-endpoint`, PR #17093) calls it on the rows a magic query returns: its `SparqlResultMapper` materialises CONSTRUCT and DESCRIBE results by rendering each matched object through `JsonLdSerializer` and `QuadsFromJsonLd`, then writes them with the `RdfSerialiserRegistry` of this change, so a DESCRIBE of an object and a GET of the same object in Turtle are isomorphic. Nested nodes that SPARQL needs to address get skolem IRIs on the document, `{doc}#this/{propertyPath}` (for example `{doc}#this/adres`), because a second `#` after `{doc}#this` would not be a valid IRI; `QuadsFromJsonLd` emits those IRIs for nested `type: object` values instead of blank nodes so both changes name a nested node the same way.

Per-page cost: one `toRdf()` over a document of at most `_limit` nodes (the API caps `_limit`; ADR-058 default 100). Lane L2 measures a 100-object page in Turtle against the same page as JSON and reports the ratio; the budget is a factor of 3 or less and under 500 ms added at p95 on the reference instance.

### 4.4 Collections

A page of `objects#index` in RDF is the page's thing and document nodes plus the container node (section 7.2): the collection IRI typed `ldp:BasicContainer` and `hydra:Collection`, `ldp:contains` each document IRI on the page, and a `hydra:PartialCollectionView` node (the request URL) with `hydra:totalItems`, `hydra:next`, `hydra:previous`, `hydra:first`, `hydra:last`. The JSON-LD page keeps its `or:total`, `or:page` and `or:next` terms so `json-ld-output` stays true. `hydra:` is `http://www.w3.org/ns/hydra/core#`, `ldp:` is `http://www.w3.org/ns/ldp#`.

### 4.5 Streaming dump

`GET /api/ld/{register}/dump?_format=nquads|trig|ntriples|turtle&schema=<slug>&...filters` returns a Nextcloud `ICallbackResponse`. `RegisterDumpStreamer` walks the readable objects of the register through the engine's paginated search (page size 200, the same RBAC and filters as `objects#index`) and for each page: renders, serialises to JSON-LD, converts to quads, writes them through one hardf `TriGWriter` opened at the start (prefixes once, graph name once per TriG block), flushes. Peak memory is one page. A dump of `jsonld` or `rdfxml` is refused with `400 format_not_streamable` and the list of streamable keys, because both syntaxes need the whole graph to write a well-formed document. The dump sets `Content-Disposition: attachment; filename="{register}.{ext}"` and no `Content-Length`.

The signed-in export route `GET /api/objects/{register}/{schema}/export?format=turtle|ntriples|nquads|trig` writes through the same streamer and keeps the export bookkeeping (`ServedExport`, row count = subjects written).

## 5. Library decision

All three are PHP, in process, no binary, no service. Verified on packagist.org on 25 Dec 2026 (`repo.packagist.org/p2/<name>.json`).

| Package | Latest | Released | Licence | PHP | Role here | Verdict |
|---|---|---|---|---|---|---|
| `sweetrdf/easyrdf` | 1.20.0 | 22 Dec 2026 | BSD-3-Clause | `^8.0` | `EasyRdf\Serialiser\Turtle` and `RdfXml` for single objects and pages; `EasyRdf\Parser\RdfXml` for RDF/XML ingest; `EasyRdf\Graph` as the in-memory model where a whole graph is needed | **Chosen**, already the importer's dependency. Repository pushed 22 Dec 2026, 2 open issues. Registers no N-Quads or TriG serialiser (`EasyRdf\Format`: json, jsonld, n3, ntriples, php, rdfxml, turtle, plus GraphViz), and its graph has no named-graph notion, hence hardf for those. |
| `sweetrdf/json-ld` | 1.5.0 | 23 Dec 2026 | MIT | `>=8.1` | `JsonLD::toRdf()`, `fromRdf()`, `compact()`, `expand()`; the `DocumentLoaderInterface` hook | **Chosen.** It `replace`s `ml/json-ld` (1.2.1, Sep 2022, PHP `>=5.3`) under the same `ML\JsonLD` namespace, so easyrdf's `Parser\JsonLd` and `Serialiser\JsonLd` work against it. Requires `sweetrdf/iri`. |
| `pietercolpaert/hardf` | 0.6.3 | 2 Nov 2026 | MIT | `^8.2` | `TriGParser` (streaming, `parseChunk()`; Turtle, TriG, N-Triples, N-Quads, N3) and `TriGWriter` (streaming; Turtle, TriG, N-Triples, N-Quads) | **Chosen.** Zero dependencies, repository pushed 22 Dec 2026. It is the parser underneath `sweetrdf/quick-rdf-io` as well. Streaming in both directions is what makes the dump and the bulk ingest bounded in memory. |
| `sweetrdf/quick-rdf-io` + `sweetrdf/rdf-interface` + `sweetrdf/quick-rdf` | 1.4.0 / 3.3.1 / 2.0.6 | Oct 2026 / Sep 2026 / Oct 2025 | MIT | `>=8.0` | A unified parser and serialiser facade over hardf and json-ld | Rejected for now: three more packages for a facade over two we use directly; 2 GitHub stars; nothing it adds that the two chosen packages lack. Revisit if a fourth RDF consumer appears in the app. |
| `semsol/arc2` | 3.1.0 | Aug 2024 | GPL-2.0-or-later / W3C | `^8.0` | Parser, serialiser and a MySQL triple store with SPARQL | Rejected: GPL-2.0 is not compatible with this app's licence, and the store is exactly what both constraints forbid. |
| `digitalbazaar/json-ld` | 0.4.8 | Jul 2023 | BSD-3-Clause | `>=5.3` | JSON-LD processor | Rejected: unmaintained since 2023 and no PHP 8 typing. |
| Own serialiser | | | | | | Rejected for Turtle, TriG and RDF/XML (escaping, prefix handling, literal quoting and XML names are where hand-written writers fail). N-Triples alone would be trivial, and hardf writes it anyway. |

`composer.json` on `main` (25 Dec 2026) requires `php: ^8.4` and lists none of these yet; the importer change adds easyrdf. Lane L1 adds all three with `composer require` so this change builds whether or not the importer has merged, and `composer audit` runs in the lane (`hydra-gate-composer-audit`). ADR-093 cooldown: all three releases are older than two days at build time.

## 6. API contract

### 6.1 Routes

| Route | Verb | Posture | Guard (always the engine's) | Formats |
|---|---|---|---|---|
| `/api/objects/{register}/{schema}` | GET | unchanged (`PublicPage`, `NoCSRFRequired`, `AnonRateLimit`) | unchanged: RBAC, multitenancy, published predicate; the RDF branch runs after them | all six by `Accept` or `_format`; LDP container headers |
| `/api/objects/{register}/{schema}/{id}` | GET | unchanged | unchanged | all six; LDP resource headers |
| `/api/objects/{register}/{schema}` | POST | unchanged | unchanged create right, asked of the engine **before** parsing proceeds past the first subject | request body in any of the six (`Content-Type`); LDP `Slug`, `Location` |
| `/api/objects/{register}/{schema}/{id}` | PUT | unchanged | unchanged update right; `If-Match` honoured (412 on mismatch), not required | request body in any of the six |
| `/api/objects/{register}/{schema}/{id}` | DELETE | unchanged | unchanged | LDP: `204`, afterwards `410 Gone` for the IRI while the deleted object is in the engine's trash, `404` after purge |
| `/api/objects/{register}/{schema}` and `.../{id}` | OPTIONS, HEAD | `PublicPage`, `NoCSRFRequired` | none needed for OPTIONS (no data); HEAD as GET | `Allow`, `Accept-Post`, LDP `Link` headers |
| `/api/objects/{register}/{schema}/export` | GET | unchanged (signed in) | unchanged | `format=turtle|ntriples|nquads|trig` added |
| `/api/contexts/{register}` | GET | unchanged (`PublicPage` for published, `AnonRateLimit`) | unchanged (published schemas only for anonymous) | default JSON-LD context; `turtle`, `ntriples`, `rdfxml`, `jsonld` as RDF with `_as=vocabulary` |
| `/api/contexts/{register}/{schema}` | GET | unchanged | unchanged | same |
| `/api/ld/{register}` | GET | `NoAdminRequired`, `NoCSRFRequired`, `PublicPage`, `AnonRateLimit(120/60)` | anonymous: register has at least one published schema, else 404; signed in: register readable per the engine | `turtle` (default when `Accept` is absent), `jsonld`, `ntriples`, `rdfxml`; LDP container headers |
| `/api/ld/{register}/dump` | GET | same attributes | signed in: objects filtered by the engine as `objects#index` filters them. Anonymous: only when `Register.configuration.linkedData.anonymousDump` is `true` (default `false`), and then published objects only; otherwise `404` | `nquads` (default), `trig`, `ntriples`, `turtle` |
| `/api/ld/{register}/ingest/dry-run` | POST | `NoAdminRequired` | create or update right on every target (register, schema) the document touches, asked of the engine per subject before any row is written; nothing is written in a dry run | body in any of the six, or multipart `file`, or `url` |
| `/api/ld/{register}/ingest` | POST | `NoAdminRequired` | same; audit row per saved object | same |
| `/api/ld/ingest/progress/{token}` | GET | `NoAdminRequired` | token issued to the caller's user id | JSON |
| `/api/record-import/{register}/{schema}/dry-run`, `.../{register}/{schema}` | POST | unchanged | unchanged | `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` accepted as record files |

`/api/ld/{register}/ingest` lives under `/api/ld/` and not under `/api/record-import/{register}/` because `/api/record-import/{register}/dry-run` would match the existing `{register}/{schema}` route with `dry-run` as the schema slug.

The anonymous-dump switch is a boolean at `Register.configuration['linkedData']['anonymousDump']`. `Register::configuration` is a free array today (its docblock lists `schemas.<id>.magicMapping`), so no vocabulary gate drops the key; lane L4 adds the key to the register configuration validation if one exists by then. The register settings panel exposes it as "Allow anonymous linked-data dump" (section 13).

### 6.2 Query parameters

`_format` (section 4.1), `_meta` (`true` default for every schema, `false` strips the `or:` triples of the document node), `_as=vocabulary` on the contexts routes when JSON-LD of the vocabulary rather than the context document is wanted. The underscore prefix follows `_page`, `_limit`, `_extend` and `_search` on the object routes, where a bare `format` could be a property filter. The signed-in export keeps its existing `format` parameter (Ruben, 25 Dec 2026).

### 6.3 Request bodies on ingest

| Parameter | Where | Meaning |
|---|---|---|
| body with RDF `Content-Type` | single-object routes, bulk routes | the document |
| `file` (multipart) | bulk routes | a file up to 8 MiB synchronously; up to 64 MiB goes to a background job and answers `202` with a progress token |
| `url` | bulk routes | fetched through `SchemaDocumentFetcher` with `SafeFetchUrl::assert` on every hop, `Accept` listing the six media types, 8 MiB cap |
| `schema` | bulk routes, optional | restricts dispatch to one schema; subjects of another type are reported `skipped: outside the requested schema` |
| `strict` | all ingest routes, default `false` | `true` turns every `dropped` row into a `422` for the whole request; nothing is written |
| `createRelated` | all ingest routes, default `false` | `true` lets a typed blank node or a typed foreign subject that matches a schema in **any** register be created as its own object and linked, when the engine grants the caller the create right there (section 8.5) |
| `language` | all ingest routes, default the register's language, else `nl` | which language-tagged literal wins for a plain string property (section 8.4) |
| `_dryRun` | single-object routes, default `false` | returns the report and the mapped JSON without saving |

### 6.4 Responses and error codes

Success: the single-object routes answer as the JSON API does today, in the negotiated format (`201` with `Location` on create, `200` on update, body is the saved object; `Accept` picks the syntax). Bulk `dry-run` and `ingest` answer `200` with the report (section 8.6), `207` when any subject failed, or `202` with `{token, progressUrl}` when the file went to a background job.

| Status | `error` slug | When |
|---|---|---|
| 400 | `unknown_format` | `_format` not in the table; body lists the keys |
| 400 | `format_not_streamable` | dump or export asked for `jsonld` or `rdfxml` |
| 400 | `ingest_no_input` | none of body, `file`, `url` present, or more than one |
| 403 | as the JSON API | the engine refused the create or update; same message and slug as the JSON route |
| 404 | `register_not_found`, `schema_not_found` | as today; anonymous callers get 404 for unpublished, and for a dump whose register has the anonymous switch off |
| 406 | `not_acceptable` | only on `/api/ld/*`, where no plain-JSON default exists and `Accept` names no supported type |
| 409 | as the JSON API | `@id` or URN already exists on create; same slug as the JSON route |
| 410 | `gone` | GET on a deleted object's IRI while it is in the trash |
| 412 | `precondition_failed` | `If-Match` given on PUT or DELETE and it does not match the current `ETag` |
| 413 | `rdf_too_large` | body over 8 MiB on a synchronous route, file over 64 MiB on a bulk route |
| 415 | `unsupported_media_type` | `Content-Type` not in the table on a write; body lists the types; also sent as `Accept-Post` |
| 422 | `rdf_parse_failed` | parser error; body has `line`, `column`, `message` from the parser |
| 422 | `rdf_no_subject` | document parsed but holds no subject of the target schema's class |
| 422 | `rdf_multiple_subjects` | single-object route, more than one subject carries the schema's class and none is the route's `{id}` thing IRI |
| 422 | `rdf_type_mismatch` | single-object route: the subject carries `rdf:type` values and none is the target schema's class IRI. An untyped single subject is not a mismatch: the route types it |
| 422 | `rdf_ambiguous_type` | bulk: a subject's types match more than one schema and `schema` is not given |
| 422 | `rdf_dropped_values` | `strict=true` and the report has `dropped` rows; the report is the body |
| 422 | `rdf_remote_context_refused` | a JSON-LD body references a remote `@context` that is not the instance's own |
| 422 | as the JSON API | schema validation failed for a mapped object; the JSON validation error, with the subject IRI added |

Every error body is `{message, error, ...}` per ADR-050, `message` localised. LDP asks that a `4xx` on a container POST or a resource PUT carry `Link: <constraints>; rel="http://www.w3.org/ns/ldp#constrainedBy"`; the constraints document is the schema vocabulary (and the shapes graph when present), so the header is sent on every such error.

## 7. Dereferencing, LDP, Link headers, VoID and DCAT

### 7.1 Partial LDP: what is claimed

Ruben (25 Dec 2026): partial LDP in v1. The app claims the following and nothing more.

**Claimed.**

- Every object document (`{doc}`) is an `ldp:RDFSource`. `GET` answers Turtle (the LDP default) and the other syntaxes; `HEAD` and `OPTIONS` work; the response carries `Link: <http://www.w3.org/ns/ldp#Resource>; rel="type"` and `Link: <http://www.w3.org/ns/ldp#RDFSource>; rel="type"`, an `ETag`, `Allow: GET, HEAD, OPTIONS, PUT, DELETE` (the verbs the engine grants the caller), and `Accept-Put` with the six media types.
- Every schema collection (`/api/objects/{register}/{schema}`) is an `ldp:BasicContainer` with `Link: <http://www.w3.org/ns/ldp#BasicContainer>; rel="type"` and `<ldp#Resource>; rel="type"`, `Accept-Post` with the six media types, `Allow: GET, HEAD, OPTIONS, POST`. Its representation contains `ldp:contains <{doc}>` for the members of the **current page** and `hydra:` paging links to the rest (section 7.4 says why that is a caveat).
- The register (`/api/ld/{register}`) is an `ldp:BasicContainer` whose members are its schema collections (`ldp:contains <{collection IRI}>`), restricted to the schemas the caller may read.
- **Create:** `POST` to a schema collection with an RDF body creates one member through `ObjectService`, answers `201` with `Location: {doc}` and the `Link` type headers. A `Slug` header is passed to the engine as the proposed slug when the schema has a slug property; otherwise it is ignored, which LDP permits. The subject in the body may be `<>` (the null relative IRI, which LDP clients send) or a blank node; it becomes the new thing.
- **Replace:** `PUT` to a document with an RDF body replaces the object through `ObjectService::update()`. `If-Match` is honoured: a mismatch is `412`; absence is accepted (LDP servers MAY require it; this one does not, because the JSON API never has).
- **Delete:** `DELETE` goes through the engine's delete (trash). The IRI answers `410 Gone` while the object is in the trash and `404` after purge, as LDP asks.
- `ldp:constrainedBy` link on `4xx` write failures, pointing at the schema vocabulary.

**Not claimed.**

- `Prefer: return=representation; include|omit=...` on containers (containment triples are always included, member triples never, which is the LDP default behaviour; the header is ignored, not honoured).
- `ldp:DirectContainer` and `ldp:IndirectContainer`.
- `ldp:NonRDFSource`: files are not created or replaced through LDP; a binary `POST` to a container is `415`.
- `PATCH` (LDP leaves the format open; SPARQL Update is out of scope).
- Complete containment in one representation. LDP says a container's representation lists all members; this app pages and says so with `hydra:` links. A client that reads only `ldp:contains` sees one page.
- Creating containers (POST of an `ldp:BasicContainer` to the register) and deleting containers. Schemas are managed through the schema API.
- `Accept-Post` on the register container (no POST there).

In one sentence for the docs: "OpenRegister serves objects as LDP RDF Sources and schema collections as paged LDP Basic Containers, with create, replace and delete through the standard verbs; it does not implement Prefer, Direct or Indirect containers, binary resources or PATCH."

### 7.2 Why these parts and not the rest

Each claimed part is a header or a thin mapping onto an engine call that exists: create is `ObjectService::save()`, replace is `update()`, delete is the trash, containment is the paginated search. Nothing claimed adds a write path, a store or a right. Each unclaimed part would: `Prefer` would need a second rendering mode, Direct and Indirect containers a membership model the engine does not have, binary resources a file write path beside the files API, full containment an unbounded query (ADR-058).

### 7.3 Link headers

On `objects#show` in every representation (plain JSON included, the header is cheap):

```
Link: <http://www.w3.org/ns/ldp#Resource>; rel="type"
Link: <http://www.w3.org/ns/ldp#RDFSource>; rel="type"
Link: <{context URL}>; rel="http://www.w3.org/ns/json-ld#context"; type="application/ld+json"
Link: <{context URL}>; rel="describedby"; type="text/turtle"
Link: <{shapes URL}>; rel="http://www.w3.org/ns/shacl#shapesGraph"
Link: <{doc}?_format=turtle>; rel="alternate"; type="text/turtle"   (one per format)
```

On `objects#index`: the two `ldp:` type links read `ldp:BasicContainer` and `ldp:Resource`; the rest as above with the collection URL. On `/api/ld/{register}`: `ldp:BasicContainer` and `ldp:Resource`, `rel="describedby"` to the register context, `rel="alternate"` per format, `rel="http://rdfs.org/ns/void#dataDump"` to the dump (omitted for anonymous callers when the switch is off).

### 7.4 Register description (`/api/ld/{register}`)

One node, the register IRI, typed `void:Dataset`, `dcat:Dataset` and `ldp:BasicContainer`:

- `dcterms:title`, `dcterms:description` from the register; `dcterms:identifier` the register slug; `dcterms:modified` the register's `updated`; `dcterms:publisher` the organisation when the register has one (a `schema:Organization` node from the register's organisation object), else omitted;
- `ldp:contains` each readable schema collection IRI;
- `void:vocabulary` for every schema vocabulary IRI and every `@vocab` the schemas declare; `void:class` per schema class IRI with `void:classPartition` carrying `void:entities` = the count the engine returns for the caller's filtered query (anonymous: published only), so the description never leaks a count the caller could not see through the list;
- `void:dataDump` the dump URL (only when the caller may use it); `void:uriSpace` the `objects#show` prefix for the register;
- one `dcat:Distribution` per format with `dcat:accessURL` (the dump or the collection route), `dcat:mediaType` (IANA IRI), `dcterms:format`, `dcterms:conformsTo` the vocabulary;
- `dcterms:conformsTo` the GGM release IRI when every schema of the register is a GGM import of the same release.

DCAT-AP-NL is a catalogue profile. OpenCatalogi renders `dcat:Catalog` with `dcat:Dataset` and `dcat:Distribution` for its publications under `data.overheid.nl/dcat-ap-nl/3.0` (`GET /api/dcat`, `GET /api/catalogs/{slug}/dcat`). Ruben (25 Dec 2026): `dcat:Dataset` per register only; OpenCatalogi stays the catalogue. This change emits the dataset-level properties DCAT-AP-NL expects of a `dcat:Dataset` (`title`, `description`, `publisher`, `identifier`, `modified`, `distribution` with `accessURL` and `mediaType`), so OpenCatalogi can list a register as a dataset by its IRI instead of re-describing it. The hand-off is a follow-up in opencatalogi: its catalogue gets `dcat:dataset <register IRI>` for registers the catalogue publishes. Nothing here depends on it.

## 8. Ingest

### 8.1 Parsers

`RdfParserRegistry::parse(string $mediaType, StreamInterface|string $body, string $base): QuadStream`. Turtle, TriG, N-Triples and N-Quads through hardf `TriGParser` in streaming mode (`parseChunk()` per 64 KiB, subjects emitted when complete), with `$base` the request URL so `<>` resolves to the container (POST) or the document (PUT); RDF/XML through `EasyRdf\Parser\RdfXml` with `libxml_set_external_entity_loader` returning `null` and `LIBXML_NONET` so no entity or DTD is fetched (XXE); JSON-LD through `JsonLD::toRdf()` with the no-fetch document loader of section 4.3, which turns a remote `@context` into `422 rdf_remote_context_refused`. A remote context equal to the instance's own context URL is served from `JsonLdContextService`, never over HTTP. Blank node identifiers are made unique per request.

### 8.2 Subject grouping and type dispatch

Quads are grouped by subject. A subject that is a document IRI (`{doc}` without `#this`) carrying only document-node triples (`foaf:primaryTopic`, `or:` terms) is folded into its thing: metadata is never ingested, and the report notes `document metadata ignored`. For each thing subject:

1. Collect its `rdf:type` objects. Match them against the schemas of the target register through `JsonLdContextService::getImplementedTypes()` plus the zero-config class IRI and `x-rdf-class`. Exactly one schema: dispatch there. Several: `rdf_ambiguous_type` for the subject (row in the report; the request fails only when `strict`). None: on a bulk route the subject is `skipped: no schema declares this type`; on a single-object route the route's schema is used and the row says `typed by route`.
2. The right is asked of the engine per subject (the same authorization call `ObjectsController::create()` or `update()` makes for that register and schema), before any mapping. On a bulk route a refusal fails the whole request with the JSON route's `403` so that no partial write happens for a caller the engine refused anywhere; a dry run reports it per subject instead.
3. A subject whose IRI matches the instance's own document pattern (with or without `#this`) and names an existing UUID is an **update**; a blank node, a foreign IRI, or an own-pattern IRI with an unknown UUID is a **create**. On create the UUID is minted; a foreign IRI is kept in `or:sameAs` (a new `or:` term on the document node, an `owl:sameAs` the instance asserts) so a re-import of the same document updates rather than duplicates: the second pass matches `or:sameAs` before minting.

### 8.3 From quads to a JSON object

`ObjectFromQuads::map(array $quads, Schema $schema): MappedSubject`: `JsonLD::fromRdf()` on the subject's quads, then `JsonLD::compact()` against `buildSchemaContext()` with `@base` the instance base, then:

- `@id` is removed (it became the UUID or `or:sameAs` in 8.2); `@type` is removed; `@context` is removed.
- Relation terms (`"@type": "@id"` in the context) are reduced to UUIDs when they match the own pattern (with or without `#this`), else kept as URL strings.
- A term the context does not know (a predicate IRI that compacted to a full IRI or a foreign prefix) is a **dropped** row: `{subject, predicate, value, reason: "no property maps to this predicate"}`. This is the trap in the brief: OpenRegister drops undeclared properties on save without a word, so the mapper must say it first.
- A literal whose datatype the property's type cannot hold (`xsd:dateTime` into an `integer`) is passed through to the engine's validation, which answers with the JSON validation error, so the mapper does not duplicate the validator. A literal with a datatype the context does not coerce is passed as its lexical string.
- Nested `type: object` properties absorb a blank node, or a skolem node `{doc}#this/{property}` (section 4.3), whose predicates compact to the nested properties; an array property with `@set` or several values collects every value in order of appearance (RDF has no order; a `rdf:List` is unrolled in list order, and the report says `list order used`).

### 8.4 Language tags

For a property that is a language map (section 3.5) every tagged literal is collected. For a plain `string` property with several tagged literals the one tagged `language` (request parameter, default register language, then `nl`, then `en`) wins and the others are `dropped: language not stored` rows. One untagged literal always wins over tagged ones. A single tagged literal is stored as its string and the tag is a `note` row, not a drop.

### 8.5 Blank nodes and related subjects

- A blank node that is the object of a nested-object property: inlined (8.3).
- A blank node or a foreign subject typed with a class, as the object of a relation property: with `createRelated=true` (Ruben, 25 Dec 2026: opt-in, **any** register) the dispatcher matches the class against the schemas of every register; exactly one match names the target; the engine is asked whether the caller may create there; on yes it is created first (same rules) and the relation holds its new UUID (cross-register relations are stored as the related document URL, which the JSON API accepts); on no the row is `dropped: engine refused create in <register>/<schema>`; several registers declaring the class is `dropped: ambiguous target`. Without `createRelated` the relation is `dropped: related subject not created (createRelated is false)`.
- A blank node with no type and no nested property to land in: `dropped: untyped blank node`.

### 8.6 The report

Returned by every dry run and every import, and shown by the UI:

```json
{
  "format": "text/turtle",
  "subjects": 12, "triples": 341,
  "created": [{"subject": "...", "register": "personen", "schema": "persoon", "uuid": "...", "uri": "..."}],
  "updated": [{"subject": "...", "register": "personen", "schema": "persoon", "uuid": "..."}],
  "skipped": [{"subject": "...", "reason": "no schema declares this type", "types": ["..."]}],
  "failed":  [{"subject": "...", "register": "...", "schema": "...", "status": 422, "error": "validation_failed", "message": "...", "details": {}}],
  "dropped": [{"subject": "...", "predicate": "...", "value": "...", "reason": "no property maps to this predicate"}],
  "notes":   [{"subject": "...", "predicate": "...", "note": "list order used"}],
  "dryRun": true
}
```

Counts in equal counts out: `subjects` = `created` + `updated` + `skipped` + `failed`. An import is not transactional across subjects (each save is its own engine write, as the record import behaves); `failed` rows name what did not land and the HTTP status is `200` with the report, or `207` when any row failed, so a client sees partial success in the status line.

### 8.7 Bulk size and the background job

Up to 8 MiB is parsed in the request. A larger upload (to 64 MiB) is stored in the user's app data folder and `RdfIngestJob` (a `QueuedJob`) runs it with the same code path, writing the report to the progress token store that `recordImport#progress` uses; `GET /api/ld/ingest/progress/{token}` returns `{state, processed, total, report?}`. The job runs as the user who uploaded (ADR-099: it acts on behalf of a user and carries that user id, not a system identity), so the engine applies that user's rights. Beyond 64 MiB the answer is `413` with the advice to split by schema.

## 9. Security

- **No new data path on reads.** The serialisers consume the rendered array after RBAC, multitenancy, the published predicate and `PropertyRbacHandler`. A property hidden from the caller is absent from every syntax. Tested per format against the fixture the JSON-LD tests already use.
- **No own RBAC.** Every right is the engine's answer; every count is the engine's filtered count. A test asserts that no class under `lib/Service/Rdf/` references a group, a user id or an authorization rule.
- **Posture per route** in section 6.1. New public routes (`/api/ld/{register}`, `/dump`) take `AnonRateLimit(120/60)` like the contexts routes. The description answers 404 to anonymous callers for registers with no published schema. The dump is closed to anonymous callers unless the register's `linkedData.anonymousDump` is on (default off), and then serves published objects only, through the same filter as `objects#index`.
- **Writes check rights first.** Dispatch (8.2 step 2) asks the engine before the first subject is mapped. Parsing a hostile body cannot write.
- **LDP verbs add no rights.** `POST`, `PUT`, `DELETE` with RDF bodies call the same engine methods as the JSON routes and inherit their checks. `OPTIONS` returns headers only.
- **SSRF.** Ingest by `url` goes through `SchemaDocumentFetcher` (`SafeFetchUrl::assert` on the URL and each redirect hop, max 3, private ranges refused, 8 MiB cap). JSON-LD remote contexts are refused outright (4.3, 8.1). No RDF library in this design is allowed to open a socket: hardf has no HTTP code; easyrdf's `Graph::load()` is never called; the JSON-LD document loader is replaced.
- **XXE.** RDF/XML parsing with no external entity loader and `LIBXML_NONET`; a document with a DTD is refused with `rdf_parse_failed`.
- **Size and time.** 8 MiB synchronous, 64 MiB background, parser streaming so a 64 MiB file never sits in memory at once; hardf's parser is linear; the JSON-LD processor is bounded by the 8 MiB body on the synchronous path.
- **Blank node and IRI injection.** Subject IRIs never become UUIDs unless they match the instance's own pattern and the UUID exists; a foreign IRI is a string in `or:sameAs`. Predicate IRIs never become property names unless the context maps them.
- **Audit.** Every saved object gets the audit row the engine writes, with `source: rdf-ingest` and the document's sha256 in the audit metadata so a bulk import is traceable to its file.

## 10. GGM profile

A schema imported from a GGM release has `importSource.provider = "ggm"`, `configuration['x-rdf-class']` = the GGM class IRI from the release Turtle, and `configuration.jsonld.properties` filled with the GGM property IRIs by the importer. The importer today writes `@vocab` and the term map "as today"; lane L3 asserts that the GGM importer writes **every** mapped property IRI, and adds the ones it does not, so this profile has no table of its own.

GGM-conformant output means: `@type` is the GGM class (section 3.4 fallback), every mapped property uses the GGM IRI, `dcterms:conformsTo <release IRI>` is added once per thing from `importSource.upstream.iri` (or `url`), and `rdfs:subClassOf` from `allOf` parents appears in the vocabulary, not on the objects. The `or:` metadata is on the document node, not on the thing, so a GGM validator that reads the thing sees GGM terms only; a user who wants no `or:` triples at all passes `_meta=false` (Ruben, 25 Dec 2026: one default for every schema, GGM gets no special default). An unmapped property (added locally after import) is emitted under the schema's own hash IRI and the vocabulary marks it `rdfs:isDefinedBy <schema vocabulary>` so a validator can tell local extensions from GGM terms. Which GGM IRIs are the "class and property IRIs of the GGM release" is whatever the release's Turtle declares; this design does not hard-code a GGM namespace.

The profile is selected by `importSource.provider`, and the same mechanism gives a schema.org import (`provider: schemaorg`) its `@type` and property IRIs.

## 11. Performance and caching

- Read side only. `create()` and `update()` with a JSON body do not touch RDF code; the write budget (p95 under 500 ms) is unaffected by construction. An RDF body adds parsing and mapping before the same engine write; lane L6 measures a 50-triple Turtle create against the JSON create and reports the delta.
- `ETag` on object RDF responses: `W/"{uuid}-{version}-{format}-{context ETag}"`, where the context ETag is the one `ContextsController` already derives from the schema's `updated`. `If-None-Match` answers `304`; `If-Match` on PUT and DELETE compares against the same value. Collection pages: weak ETag over the page's `(uuid, version)` pairs and the format.
- The context is cached per schema in `JsonLdContextService` already. The vocabulary document is cached under the same key plus format; it changes when the schema changes.
- Dump: streaming, page of 200, one writer; L4 measures a 10,000-object register dump for peak memory (budget 128 MiB over the baseline) and throughput.
- Bulk ingest: per subject the cost of the engine's JSON save; a file of 5,000 subjects at 8 MiB runs synchronously only when under the PHP time limit, else the lane lowers the synchronous cap to what finishes in 25 s on the reference instance and documents it.

## 12. Migration: the thing and document split

The only breaking change in this design. It is its own lane (L0) so it lands first, alone, and is reviewed as what it is.

### 12.1 What changes for a consumer

| Before | After |
|---|---|
| `@id` = `{doc}` (the `objects#show` URL) | `@id` = `{doc}#this`; the document node `{doc}` carries `foaf:primaryTopic <{doc}#this>` and the `or:` metadata |
| `@self` metadata lifted onto the same node as the data | metadata on the document node, data on the thing node |
| relation values rendered as `{related doc}` | rendered as `{related doc}#this` |
| `@type` on the one node | `@type` on the thing; the document is `foaf:Document, or:ObjectDocument` |

A consumer that dereferences `@id` is unaffected: the fragment is stripped, the same URL is fetched, the same document comes back. A consumer that stored `@id` strings and compares them to new output sees `#this` appended. That is the break Ruben accepted.

### 12.2 Stored data

Nothing stored changes. Relation properties hold UUIDs, URLs or URNs; `ObjectEntity.uri` holds the document URL; `importSource` holds class IRIs on context URLs (already hash IRIs). No repair step, no migration.

### 12.3 Compatibility window

- **Redirects:** none needed. The old `@id` is the document URL and keeps answering `200`. No URL disappears.
- **Both forms accepted on input.** The reverse mapper and the relation reducer treat `{doc}` and `{doc}#this` as the same object (section 3.4), so a document written against the old output imports unchanged, and a stored URL relation to `{doc}` still renders as a relation.
- **No legacy switch.** Ruben (25 Dec 2026): the split ships at once, with no configuration that restores the old shape. The release notes of the release that ships L0 open with a "Breaking" entry that says, in one paragraph: `@id` now ends in `#this`; a consumer that compares stored `@id` values to new output must strip or add the fragment; the URL itself still answers; a document node appears beside each object. `docs/Features/json-ld.md` carries the same paragraph under "Identity" with a before and after example.
- **Re-emitting references.** Nothing to re-emit: references are stored as UUIDs and rendered at read time, so the day L0 ships every relation renders as a thing IRI.

### 12.4 Contexts and provenance

The context documents gain `foaf` and the terms `or:ObjectDocument`, `or:sameAs`; their ETag changes once. Class and property IRIs are unchanged. `schema-import` provenance (`importSource.upstream.iri`, `x-rdf-class`) names vocabulary IRIs, not object IRIs, and is untouched. The round trip of `rdf-vocabulary` is unaffected.

### 12.5 Fleet

No fleet app parses OpenRegister's JSON-LD today (grep over apps-extra, 25 Dec 2026); `opencatalogi` renders its own DCAT from JSON. L0's PR body names the two Newman collections and the `JsonLdSerializerTest` cases it rewrites.

Other migration notes: `jsonld.properties` accepts an object form in addition to the string form; existing strings stay valid. New `or:` terms: `or:ObjectDocument`, `or:sameAs`. The `json-ld-output` spec's "read-side only" requirement is replaced and its `@id` requirement rewritten.

## 13. UI

Small, inside existing screens; see `screens.md`. Export dialog: the RDF formats appear in the format picker with one line of help per format. Import wizard (record import): `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` are accepted, the mapping step is skipped (the context is the mapping) and the dry-run report of 8.6 is shown as a table with the counts on top and the dropped rows expandable; the `createRelated` switch names the registers it would write to. Schema page: a "Linked data" panel listing the class IRI, the vocabulary link, the shapes link and a copy button for a `curl` line. Register settings: the switch "Allow anonymous linked-data dump", off by default, with one line that says what it opens.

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
| A JSON-LD consumer breaks on `#this` | Called out as breaking in the release notes and the docs (section 12.3); both IRI forms accepted on input for good; no fleet consumer found on 25 Dec 2026. |
| An LDP client expects complete containment | The docs sentence of 7.1 and the `hydra:` paging links; a client that follows `hydra:next` sees everything. |
| `createRelated` across registers writes where the caller did not expect | Opt-in, the dry run names every target register and schema, and the engine decides each create. |

## 15. Decisions taken (Ruben, 25 Dec 2026, on PR #17092)

1. **Object IRIs:** follow the standard even if it breaks today's output. Thing and document split; hash IRIs (`{doc}#this`), section 3; migration is lane L0, section 12.
2. **LDP:** partial LDP in v1: Basic Containers per register and schema collection, `ldp:contains`, type `Link` headers, create, replace and delete through `ObjectService`. Exact claims in section 7.1.
3. **DCAT:** `dcat:Dataset` per register only; OpenCatalogi stays the catalogue.
4. `_format` on object routes; `format` kept on the export.
5. Unknown predicates: lenient default, `strict=true` refuses.
6. `createRelated`: opt-in, **any** register where the engine grants the caller the right, checked per subject.
7. Language maps: yes.
8. Anonymous register dump: a per-register switch, **off** by default.
9. 8 MiB synchronous, 64 MiB background.
10. RDFS plus OWL typing on each vocabulary term.
11. `_meta`: the same default (on) for every schema; GGM gets no special default.
12. `/api/ld/{register}` is the graph name.
13. `207` on partial bulk success.
14. `or:sameAs` for foreign subject IRIs.

15. The fragment is `#this`.
16. `If-Match` on PUT is honoured, not required.
17. No legacy switch: the thing and document split ships at once; both IRI forms stay accepted on input; the release notes and the docs call the `@id` change out as breaking for consumers that compare `@id` values (section 12.3).

Overriding rule: RDF output and ingest are adapters on the magic engine, no own store, no own RBAC (section 2, invariant 3).

Nothing is open.
