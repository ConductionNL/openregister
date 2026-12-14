# Search, Filtering & Faceting

## Overview

OpenRegister provides a comprehensive, backend-agnostic search and filtering system for register objects. The system supports full-text search with relevance ranking, field-level filtering with comparison operators, faceted drill-down navigation, multi-field sorting, and cursor/offset pagination. A single unified API surface (`ObjectService.searchObjectsPaginated()`) operates transparently against PostgreSQL, Apache Solr, or Elasticsearch.

**Tender demand**: 78% of analyzed government tenders require advanced search and filtering capabilities.

## Full-Text Search

Triggered via the `_search` query parameter:

- Searches across all `type: string` properties in the schema's dynamic table
- Always includes metadata fields: `_name`, `_description`, `_summary`
- Case-insensitive matching via `ILIKE` in the database backend, and accent-insensitive where the database can fold accents (see [Accents](#accents-_accents))
- String properties with `format: date`, `format: date-time`, or `format: time` are excluded from text search
- PostgreSQL `pg_trgm` extension enables fuzzy matching when installed
- Solr and Elasticsearch backends use their native query parsers

```
GET /api/objects/meldingen-register/meldingen?_search=geluidsoverlast
```

### Accents (`_accents`)

A search ignores accents as well as case: `cafe` finds "Café de Flore" and `reunie` finds "Reünie oud-raadsleden". This applies to the plain search, to every term of a boolean search, to fuzzy matching and to the search behind facet counts, so a facet count still equals the number of results behind it.

How the database does it:

- **PostgreSQL** compares through `openregister_fold()`, a wrapper over the `unaccent` extension that a migration creates. Where the extension cannot be created (it needs the right to create a trusted extension, the default for a database owner from PostgreSQL 13), accent-insensitive search is unavailable and searches compare as before.
- **MariaDB and MySQL** compare through the accent-insensitive `utf8mb4_unicode_ci` collation; nothing needs installing, so it is always available.
- Other databases cannot fold accents.

An administrator sees and switches it in the **Search Configuration** section of the Open Register admin settings, or through the API:

```
GET   /api/settings/search-backend        → "accentInsensitive": {"enabled": true, "available": true, "reason": ""}
PATCH /api/settings/search-backend        {"accentInsensitive": false}
```

It is on by default wherever it is available. Switching it on where it is unavailable answers 400 with the reason, for example "the unaccent extension could not be created". Switching it off makes every search compare accents exactly again.

One search can ask for the exact comparison with `_accents=exact`, whatever the setting:

```
GET /api/objects/{register}/{schema}?_search=cafe&_accents=exact
```

Any other `_accents` value is ignored.

### Widening to attached-file body text (`_content_search`)

`_search` alone only matches object metadata and string schema-properties. Adding the opt-in `_content_search=true` flag additionally matches on the extracted body text of an object's attached files (and object-level text chunks), via the chunk store already populated by the text-extraction pipeline:

```
GET /api/objects/meldingen-register/meldingen?_search=geluidsoverlast&_content_search=true
```

- Default `false` (or omitted) — byte-identical to plain `_search` behaviour; no extra query is issued.
- An object matching on both metadata and attached-file text appears exactly once in the response.
- The response envelope never leaks chunk-shaped fields (`chunk_id`, `text_content`, `score`, etc.) — every row is a normal object row.
- On PostgreSQL, chunk matches are `ts_rank`-scored. On backends without a `tsvector` index (e.g. MariaDB), chunk matches are found via an unranked substring scan — the match set is the same, but ordering may differ.

#### Search inside files on the Tables page

On the Tables page, switch on **Also search inside files** next to the search box. The
search then also finds records whose attached files contain your words, and a record
found that way shows **Found in** with the file's name under its title. Only the name is
shown: no text from the file appears in the list, and you only see records you may
read. Switch it off to search the records' own fields again. The switch is remembered in
the page address (`contentSearch=1`), so a shared link opens with it on.

A search inside files looks at the best 50 matching passages, so on a very large set a
record whose file matches weakly may be missing; narrow the search to find it.

#### Change many records at once

On the Tables page, pick a register and a schema, then tick the records you want to change.
The selection bar offers two actions:

- **Change a field** sets one value on every selected record. You choose the field and the
  value, or clear the field. Only plain values are offered (text, numbers, yes/no and choice
  lists); identifiers, files, lists and links to other records are left out, because one value
  would overwrite what each record holds.
- **Run a step** runs one lifecycle step on every selected record that allows it. Each step
  shows how many of the selected records allow it.

Both first show a preview: how many records will change and which are skipped, with the reason.
Nothing is written until you apply it. The change then runs as one job in the background, with
its progress and a per-record outcome; closing the dialog does not stop it. When every record on
the page is ticked and more match your search, the bar offers **Select all matching**: the job
then changes every record your search finds, not only the page. An action the instance does not
offer is not shown.

## Field-Level Filtering

Any schema property can be used as a filter parameter with comparison operators:

| Operator suffix | Description | Example |
|----------------|-------------|---------|
| (none) | Exact match | `?status=actief` |
| `[like]` | Pattern match (SQL LIKE) | `?title[like]=overlast%` |
| `[>=]` | Greater than or equal | `?prioriteit[>=]=3` |
| `[<=]` | Less than or equal | `?aanmaakdatum[<=]=2026-01-01` |
| `[>]` | Greater than | `?score[>]=7.5` |
| `[<]` | Less than | `?score[<]=3.0` |
| `[!=]` | Not equal | `?status[!=]=gesloten` |
| `[in]` | In list (comma-separated) | `?status[in]=nieuw,in_behandeling` |
| `[nin]` | Not in list | `?status[nin]=gesloten,afgehandeld` |
| `[exists]` | Field exists/has value | `?locatie[exists]=true` |

System metadata fields (`_name`, `_uuid`, `_owner`, `_created`, `_updated`, `_deleted`, `_schema`, `_register`) are always available as filter targets regardless of schema.

### Filtering through a reference (`_ref`)

A filter can reach one step through a reference property of the queried schema
and test a field of the object it points to:

```
GET /api/objects/{register}/aanvragen?_ref[aanvrager][woonplaats]=Zuiddrecht
GET /api/objects/{register}/inschrijvingen?_ref[cursus][startdatum][gte]=2026-09-01
GET /api/objects/{register}/aanvragen?_ref[aanvrager][woonplaats][in][]=Zuiddrecht&_ref[aanvrager][woonplaats][in][]=Oosterhout
```

- `<property>` is one of the queried schema's own reference properties; the
  referenced schema is the one that property declares (`$ref` or
  `objectConfiguration.schema`), so the caller never names it.
- The operators are `eq` (the default), `ne`, `gt`, `gte`, `lt`, `lte` and `in`.
- Several fields in one block must hold on the same referenced object. A second
  block with a suffix, `_ref[aanvrager:2][...]`, asks for an independent one.
- A property holding a list of references (`betrokkenen`) is filtered through
  the list: the object matches when at least one referenced object in its list
  satisfies the whole block.
- Only referenced objects the caller may read count: the referenced schema's
  own access rules and organisation boundary apply inside the filter, so a
  hidden object never makes a row match.
- The filter runs inside the query, so totals and paging count only matching
  objects.
- A reference property that names a `register` (on the property, or on its
  `items` for a list) reads the referenced schema in that register; without one
  the queried register is used. A register that cannot be found is refused
  rather than replaced by the queried one.
- Refused with HTTP 400, naming the part: an unknown property, a property that
  is not a reference, a field the referenced schema lacks, an unknown operator,
  a chain through a second reference, and `_ref` on a search across several
  schemas.

**Direction.** `_ref` follows a reference *out* of the queried object (where
this object points). `_related[<schema>][<property>]` runs the other way: it
keeps objects that rows of another schema point *to*. `_referenced[<schema>][<property>]`
is the same direction as `_ref` but names the referenced schema itself; `_ref`
reads it from the property.

**Facets through a reference.** The same names count the queried objects per
value of a field on the referenced object, so an index page can offer the
applicant's place as chips:

```
GET /api/objects/{register}/aanvragen?_facets[_ref][aanvrager][woonplaats][type]=terms
GET /api/objects/{register}/aanvragen?_facets[_ref][aanvrager][]=woonplaats
```

The result sits under `facets._ref.aanvrager.woonplaats`, a terms facet with
buckets and a missing count. It honours the request's filters, counts each
object once per value (also through a list of references), and counts only
referenced objects the caller may read. A field the caller may not read is left
out. Only `terms` is supported; another type, a malformed block, the refusals
above, and `_facets[_ref]` on a facet request across several schemas give HTTP 400.

**Search backend.** Every `_ref` filter and facet runs on the database; there
is no separate search index to translate it for.

## Faceting

Facets provide aggregated counts per distinct value — enabling "drill-down" navigation in UIs.

### Enabling Facets

Facets are configured per schema property:

```json
{
  "properties": {
    "status": {
      "type": "string",
      "facetable": true
    },
    "publicatiedatum": {
      "type": "string",
      "format": "date",
      "facetable": {
        "aggregated": false,
        "title": "Publication Date",
        "type": "date_histogram",
        "options": { "interval": "year" }
      }
    }
  }
}
```

### Facet Types

| Type | Description |
|------|-------------|
| `terms` | Distinct value counts (default for string/enum properties) |
| `date_histogram` | Bucketed counts by interval (day, month, quarter, year) |
| `date_range` | Pre-defined date range buckets |
| `range` | Numeric range buckets |

### Facet Computation

- Facets are computed on the **full filtered dataset**, independent of pagination — so facet counts always reflect the entire result set, not just the current page
- `aggregated: true` merges counts across schemas in a cross-schema query
- `aggregated: false` keeps facets per-schema (default for date histogram)
- Boolean `facetable: true` is backward-compatible shorthand for `{ "aggregated": true }`
- Facet results are cached at multiple layers: in-memory, APCu/distributed, and database-persistent for sub-200ms response times on large datasets

### Requesting Facets

```
GET /api/objects/meldingen-register/meldingen?_facets=status,publicatiedatum
```

Response includes both the paginated object list and a `facets` key with aggregation results.

## Sorting

```
GET /api/objects/meldingen-register/meldingen?_order[aanmaakdatum]=desc&_order[titel]=asc
```

Multiple sort fields are supported. Metadata fields (`_created`, `_updated`, `_name`) are always sortable.

### Indexing a field for filtering and sorting

A record type with many rows stays fast to filter and sort on a field when that field has a database index. Set `indexed: true` on the property:

```json
"registratiedatum": { "type": "string", "format": "date", "indexed": true }
```

The magic table gets a btree index on the field's column (`{table}_{column}_sort_idx`) when the table is created, and on the next table sync for an existing table. The field does not become a facet: it is not added to facet responses. A property that is both `indexed` and `facetable` gets one index, the facet's. On PostgreSQL an indexed text field also gets a `lower()` index, because text sorts without regard to letter case.

Switching the index off removes it on the next table sync. A sync drops only indexes that follow the naming convention and that no `indexed`, `facetable` or relation setting asks for any more; an index made by hand stays.

**When to index**: a field people sort or filter on in long lists (a date, a status, a number), on a record type with thousands of rows or more.

**What it costs**: every index makes each write a little slower and takes disk space, and building one on a large table can hold up writes on MariaDB and MySQL while it runs. Run the table sync at a quiet moment, and index only the fields lists actually use. Full-text search inside a value is a different index: `searchable` (PostgreSQL with `pg_trgm`).

## Pagination

Two pagination modes:

| Mode | Parameter | Description |
|------|-----------|-------------|
| Offset | `?_start=0&_limit=25` | Classic page-based; efficient for small result sets |
| Cursor | `?_after=<cursor>` | Stable cursor for large result sets or infinite scroll |

Default page size is 25. Maximum page size is configurable per register.

## Search Backends

| Backend | Full-Text | Fuzzy | Facets | Notes |
|---------|-----------|-------|--------|-------|
| PostgreSQL | ILIKE | pg_trgm (optional) | SQL GROUP BY | Default; no additional setup |
| Apache Solr | Native query parser | Trigram/phonetic | Native faceting | Higher performance for large datasets |
| Elasticsearch | Native query parser | Fuzzy queries | Aggregations | Best for complex faceting |

The backend is selected per register via the `Source` configuration. The `SearchBackendInterface` ensures all backends expose the same query API.

## Cross-Schema Search

Objects across all schemas in a register (or across all registers) can be searched in a single query:

```
GET /api/objects?_search=vergunning&_register=omgevingsdienst-register
```

Cross-schema facets with `aggregated: true` merge value counts across schemas.

## Saved Views

Named saved searches can be stored as View objects, allowing frequently-used filter combinations to be bookmarked and shared:

```
POST /api/views
{
  "name": "Openstaande meldingen",
  "register": "meldingen-register",
  "schema": "meldingen",
  "filters": { "status": "nieuw", "_order[aanmaakdatum]": "desc" }
}
```

## API

```
GET /api/objects/{register}/{schema}    Search objects with any combination of parameters
GET /api/objects/{register}             Cross-schema search within a register
GET /api/objects                        Cross-register search (global)
GET /api/views                          List saved views
POST /api/views                         Create a saved view
GET /api/views/{id}                     Execute a saved view
```

## Nextcloud Unified Search

OpenRegister exposes a single, fleet-wide Nextcloud **unified search** provider
(the top-bar magnifier) over register objects, implemented by
`OCA\OpenRegister\Search\ObjectsProvider` (id `openregister_objects`). This is
the one place register objects surface in unified search for the entire fleet —
consuming apps (Pipelinq, Procest, …) do **not** register their own search
provider. They participate by claiming `(register, schema)` pairs through the
deep-link registry, which supplies each result's URL, icon, and display label.

Key behaviours:

- **Central access control** — the provider delegates to
  `ObjectService::searchObjectsPaginated(query, _rbac: true, _multitenancy: true)`
  and applies no second access filter of its own. Results contain only objects
  the searching user may read: RBAC-granted objects plus objects readable
  through the published predicate. Soft-deleted objects never appear, and tenant
  isolation is enforced. The provider can only narrow this set further (it never
  widens it).
- **`searchable` flag governs unified-search exposure** — the schema-level
  `searchable` boolean (default `true`, editable via the schemas API and schema
  edit modal) now controls whether a schema's objects appear in Nextcloud
  unified search. Setting `searchable = false` removes a schema from the
  magnifier; the exclusion is applied inside the search query (not by
  post-filtering a page). An explicit `schema` filter that targets a
  non-searchable schema returns an empty result set (opt-out wins).
- **Per-app labeling** — each result entry is labeled
  `{App} · {Register} · {Schema}` and carries the owning app's rounded icon for
  claimed pairs; unclaimed pairs keep the `Open Register · …` label and the
  OpenRegister icon.
- **Excerpts** — the result subline ends with an excerpt around the first match
  of the search term, falling back to the object's `summary`/`description`.
  Excerpts come from the rendered object the user may read, so field-level
  security applies to excerpt content.
- **Pagination** — results paginate with a cursor (integer offset), 25 per page,
  so "load more" works for registers with thousands of objects.
- **The magic tables are the index** — unified search reads the per
  register-schema magic tables directly. It never consults Solr or
  Elasticsearch: those backends are deprecated for unified search, and a
  configured `search-index` backend changes nothing about what the magnifier
  answers. The external `search-index` capability itself is untouched and still
  serves the object search API.
- **The fan-out is bounded** — a cross-schema search is not one statement over
  every searchable schema. Schemas are searched in batches of at most
  `MagicMapper::UNION_ARM_BATCH_SIZE` UNION arms, and the batches are merged,
  ordered and paginated together, so the page is the search's page rather than
  the first batch's. On an instance with 1,272 searchable schemas the single
  statement was the failure: it exceeded the database's statement bounds and
  the magnifier answered nothing.
- **The search index (PostgreSQL, off by default)** keeps one row per object
  with all of its searchable text. With it on, one query over that index tells
  unified search which searchable schemas can hold a hit, and only those tables
  are searched; how a hit is matched, who may see it, and how the page is
  ordered stay exactly as above. Measured on 300 searchable schemas with 60,000
  objects: a term found in one schema went from about 3.1 s to about 30 ms above
  the Nextcloud floor, and a term found nowhere to about 20 ms. A term found in
  every schema costs what it did. Switch it on with
  `occ config:app:set openregister search_index_enabled --value=true`; the
  background job `SearchIndexSyncJob` fills the index in chunks every 15
  minutes, and a schema is narrowed only once every table of it is filled.
  Saves through OpenRegister update the index at once; a write that skips
  OpenRegister's events (a direct database edit) is picked up by the next run
  of the job. Terms with operators (`AND`, `OR`, `NOT`, quotes, brackets, `*`),
  terms the administered dictionary widens with synonyms, and schemas holding
  an object whose text was cut at 64 KB are not narrowed. The index needs the
  `pg_trgm` extension; without it the index query reads the whole table.

Apps declare their result URLs, icons, and display names via the boot-time
deep-link registry (`DeepLinkRegistrationEvent`); the registry's optional
`displayName` is what labels an app's unified-search results.

### Tasks in the search bar

A second provider, **Tasks** (`openregister_flow_tasks`), lists the flow tasks
the searcher would see in their own task inbox: assigned to them, offered to one
of their groups, or watched by them. It runs the inbox query itself, so it never
shows a task the inbox would not; an administrator is searched like anyone
else, not over the whole instance's work. Every word of the term must occur in
the task's title or description, case insensitively; open tasks come before
finished ones, ten per page.

Each result shows the task title and a subline with the state (or "Overdue"),
the due date and the subject's title when the searcher may read the subject. It
opens OpenRegister's task page, or the subject app's own task view when that
app registered a task route in the [deep link registry](deep-link-registry.md#task-routes).

## The administered dictionary

A search can be taught what a citizen's word means here. Two things are
administered, both as SKOS concepts in the **vocabulary** register, so they are
exportable, auditable and translatable like any other configuration, and a
change takes effect on the next search with no index to rebuild:

- **Synonym groups** — concepts in the scheme
  `https://openregister.app/vocabularies/search-synonyms`. A concept's
  `prefLabel` and its `altLabel` entries are one group, so
  `omgevingsvergunning` with `bouwvergunning` beside it makes either word find
  both. `altLabel` has always meant this; no second register was added for it.
- **Stopwords** — concepts in the scheme
  `https://openregister.app/vocabularies/search-stopwords`. Their `prefLabel`
  is the word to drop.

Both are keyed by BCP-47 language tag, so "per language" needs no second
mechanism, and a concept with no label in the searching language contributes
nothing rather than falling back to another one.

What a search does with them:

- A plain term is rewritten as `(word OR synonym)` in the search grammar the
  term parser already reads. A term that already carries operators, brackets,
  quotes or wildcards is left exactly as typed: the person has said precisely
  what they want.
- Expansion is bounded twice, by `searchDictionaryPerGroup` (default 5) and
  `searchDictionaryPerQuery` (default 20). The bound is on the query's cost,
  not on the vocabulary, so a group may be as large as it likes.
- **A term made only of stopwords keeps the term as typed.** Removing every
  word leaves an empty term, and an empty term answers with the whole register.
- The response says what happened, under `@self.dictionary`: what was typed,
  what was searched, what the dictionary added and which stopwords it dropped.
  Expansion is the one search feature that returns rows the searcher did not
  ask for, and unreported that reads as a broken search.

With no dictionary administered, every search behaves exactly as it did before
one existed.

## Search Trail Recording

OpenRegister records a **search trail** for paginated searches so the dashboard's
"Popular Search Terms" widget and "Searches" KPI have data to display. Each trail
entry captures the search term, the result count on the returned page, the total
matching results, the response time, and the execution backend (database vs.
SOLR/index). Recording happens in `ObjectService::searchObjectsPaginated()`, so it
covers both backends transparently.

What gets recorded is governed by two retention settings, combined into an
**effective mode**:

- **`searchTrailsEnabled`** (boolean master switch) — when `false`, nothing is
  recorded regardless of the mode below. When the setting cannot be read,
  recording fails safe to enabled.
- **`searchTrailRecordingMode`** (`all` | `_search` | `none`, default `_search`) —
  configurable from the **Retention** admin page without a code deploy:
  - `_search` (default) — record only free-text searches (non-empty `_search`);
    plain list and pagination calls record nothing.
  - `all` — record every paginated search call.
  - `none` — record nothing.

Recording is best-effort: a write failure logs a warning and the search returns
normally, so analytics recording never degrades search availability. The settings
round-trip through `GET`/`PATCH /api/settings/retention`.

**Retention.** A third setting on the same page, `searchTrailRetention`
(milliseconds, default `2592000000`, 30 days), says how long a trail entry is
kept. The hourly `LogCleanUpTask` background job enforces it: entries are
recorded without an expiry, so the job first stamps `expires` = `created` plus
the retention on entries that have none, then deletes every entry whose expiry
has passed. The same job tombstones expired audit trail rows; the two sweeps are
independent, so a failure in one never skips the other. A value of `0` or lower
keeps entries indefinitely. `POST /api/search-trails/cleanup` runs the same
deletion on demand.

**Standards**: BIO (audit logging), AVG/GDPR Article 30 (processing register context).

## Related Features

- [Registers & Schemas](registers-and-schemas.md) — facet configuration lives on schema properties
- [Object Storage & Lifecycle](object-storage.md) — objects being searched
- [Access Control (RBAC)](../Features/access-control.md) — RBAC filters are applied transparently to all searches
- [OpenAPI & GraphQL APIs](api-generation.md) — GraphQL queries support equivalent filtering
