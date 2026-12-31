---
status: done
retrofit: true
---

# Search Index

## Purpose

@e2e exclude no runtime surface — the guard is covered by PHPUnit (DI container and route tables)

OpenRegister runs without an external search index. This capability no longer describes a search backend: it guards that none exists. No Solr or Elasticsearch client, no `SearchBackendInterface` or `IndexService`, no index warmup job and no `/api/solr/*` or search-backend settings route ships or is registered. Search, faceting and aggregation run on the database (`zoeken-filteren`, `faceting-configuration`, `aggregations-backend-native`); vectors live in the PostgreSQL vector store (`vector-embeddings`); file text extraction is described in `text-extraction`.

The Solr-era requirements of this spec (the `retrofit-2026-05-24-search-index` reverse-spec of `lib/Service/Index/**`) were removed with that code by the `remove-solr-and-publishing` change; its archive holds them.

## Requirements

### Requirement: OpenRegister MUST run without an external search index
OpenRegister MUST NOT ship, register or route to an external search index. No `SearchBackendInterface`, `IndexService`, Solr or Elasticsearch class MUST be registered in the DI container, no Solr warmup job MUST be scheduled, and every route of the former search index surface (`/api/solr/*`, `/api/settings/solr*`, `/api/search/semantic`, `/api/search/hybrid`) MUST be absent from `appinfo/routes.php`, so a call to one returns HTTP 404. Object search, faceting and aggregation run on the database path (see `zoeken-filteren`, `faceting-configuration`, `aggregations-backend-native`); vectors live in the PostgreSQL vector store (see `vector-embeddings`).

#### Scenario: Former search index routes are gone
- **GIVEN** an admin client
- **WHEN** it calls `GET /api/solr/collections`, `GET /api/settings/solr` or `GET /api/search/semantic`
- **THEN** each response MUST be HTTP 404
- **AND** no controller method for those paths MUST exist (ADR-029)
- @e2e exclude no runtime surface; asserted by phpunit:Architecture\NoSearchIndexSurfaceTest::testNoDeclaredRouteAnswersAFormerSearchIndexPath (no declared route, attribute or routes.php, matches a former path, so the router answers 404)

#### Scenario: No search index services are registered
- **GIVEN** the app has booted
- **WHEN** the DI container is asked for `SearchBackendInterface` or `IndexService`
- **THEN** neither MUST resolve
- **AND** no `SolrWarmupJob` or `SolrNightlyWarmupJob` MUST be registered in `appinfo/info.xml`
- @e2e exclude no runtime surface; asserted by phpunit:Architecture\NoSearchIndexSurfaceTest::testNoSearchIndexServiceOrWarmupJobIsRegistered (no SearchBackendInterface, IndexService, Solr or Elastic class under lib/, no warmup job in info.xml or Application)
