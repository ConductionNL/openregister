---
status: in-progress
---

# vector-embeddings Specification

## Purpose

Embeddings for objects and file chunks, and the queries over them: semantic search by vector similarity and hybrid search that fuses it with keyword results.

**OpenSpec changes**
- `hybrid-document-search` (archived 2026-10-05) — pgvector/HNSW KNN path replacing the PHP-cosine-only 500-row recency-biased fallback; real `tsvector`/`ts_rank` keyword arm wired into hybrid-search RRF fusion (was hard-coded empty); `solr`/`solrResults` naming retired (Solr backend already removed from this code; the spec text hadn't caught up).

## Requirements

### Requirement: The system MUST execute vector queries via semantic KNN/cosine similarity and hybrid Reciprocal-Rank-Fusion search

`VectorEmbeddings::semanticSearch(string $query, int $limit = 10, array $filters = [], ?string $provider = null)` MUST first generate a query embedding for `$query` via `generateEmbedding()` (vector-embeddings REQ-001) and delegate to `VectorSearchHandler::semanticSearch(array $queryEmbedding, int $limit, array $filters)`. PostgreSQL is the sole vector storage/search backend (Solr was removed — `SearchBackendHandler` is database-only); there is no `$backend` parameter or Solr routing.

`VectorSearchHandler::semanticSearch` MUST prefer a SQL K-nearest-neighbour path on PostgreSQL: when the pgvector ANN fast path is populated for the filtered candidate set — implemented as the unprefixed sidecar table `openregister_vec_ann` (`vector_id -> embedding vector(N)`, cascade-deleted with the main row) rather than an in-table `embedding_vector` column, because a `vector`-typed column on a prefix-matched table breaks Doctrine's schema introspection for every subsequent Nextcloud migration (implementation amendment 2026-07-06, see design.md) — the call MUST execute `ORDER BY embedding <=> :queryVector LIMIT :limit` (cosine-distance operator, ascending = most similar first) against the HNSW index on the sidecar, joined to `openregister_vectors` for entity data, honouring `$filters['entity_type']` / `$filters['entity_id']` as WHERE predicates. When the fast path is unavailable (non-Postgres platform, extension not installed, sidecar absent, or the row's stored dimension doesn't match the currently-configured embedding dimension), the call MUST fall back to fetching candidate vectors from `openregister_vectors` (honouring the `$filters` predicate, ordered by `id ASC` — not `created_at DESC` — with a bounded `max_vectors` safety cap), decode each stored embedding BLOB (`EmbeddingCodec::decode`: a JSON array, or a legacy PHP-serialized array read without classes), compute `cosineSimilarity()` against the query embedding, sort by similarity descending, and return the top `$limit`. A vector row whose decoded embedding is not an array MUST be skipped (not fatal) on the fallback path. When neither path finds any candidates the call MUST return `[]`. Any thrown error MUST be re-wrapped as `Semantic search failed: {message}`.

Each result entry MUST carry `vector_id`, `entity_type`, `entity_id`, `similarity`, `chunk_index`, `total_chunks`, `chunk_text`, `metadata` (JSON-decoded from the row, `[]` when absent), `model`, and `dimensions`, regardless of which path (KNN or PHP-fallback) produced it.

`VectorEmbeddings::hybridSearch(string $query, array $keywordFilters = [], int $limit = 20, array $weights = ['keyword' => 0.5, 'vector' => 0.5], ?string $provider = null)` MUST generate the query embedding and delegate to `VectorSearchHandler::hybridSearch(array $queryEmbedding, array $keywordResults, int $limit, array $weights)`, where `$keywordResults` MUST be the caller-supplied, already-executed keyword search results (e.g. `ChunkMapper::searchByKeyword()` output) — the handler itself does not execute keyword search; it only fuses results.

`VectorSearchHandler::hybridSearch` MUST normalise the supplied `keyword` / `vector` weights to sum to 1 (when their sum is `> 0`), run the vector leg via `semanticSearch` with `limit * 2` candidates ONLY when `vectorWeight > 0`, fuse the vector and keyword result sets via Reciprocal Rank Fusion (`reciprocalRankFusion()`), and return the top `$limit` fused results. A failure in the vector leg MUST be logged and tolerated (the keyword leg still contributes) — it MUST NOT abort hybrid search. The response MUST include `results`, `total` (the count of the fused result list, not of the response object's own keys), `search_time_ms`, a `source_breakdown` of `vector_only` / `keyword_only` / `both` counts, and the normalised `weights`.

#### Scenario: PostgreSQL KNN search ranks by pgvector cosine distance and is index-backed
@e2e exclude a PHP service call (VectorEmbeddings::semanticSearch() takes the pgvector HNSW KNN path on PostgreSQL) with no screen of its own; asserted by PHPUnit
- **GIVEN** the platform is PostgreSQL, the `pgvector` extension is installed, and `openregister_vectors` holds 5,000 rows with `openregister_vec_ann` sidecar rows populated at the currently-configured dimension
- **WHEN** `VectorEmbeddings::semanticSearch('find me', 10)` runs
- **THEN** the query MUST first be embedded via `generateEmbedding('find me')`
- **AND** the search MUST execute `ORDER BY embedding <=> :queryVector LIMIT 10` against the sidecar's HNSW index, not a PHP loop over all 5,000 rows
- **AND** the result MUST be the 10 nearest entries, each carrying `vector_id`, `entity_type`, `entity_id`, `similarity`, `chunk_text`, `model`, and `dimensions`

#### Scenario: Fallback PHP-cosine search ranks by similarity, not recency, and caps at limit
@e2e exclude a PHP service call (VectorEmbeddings::semanticSearch() PHP-cosine fallback ranks by similarity on MariaDB) with no screen of its own; asserted by PHPUnit
- **GIVEN** the platform is MariaDB (no pgvector fast path exists) and `openregister_vectors` holds 50 candidate rows for the filter
- **WHEN** `VectorEmbeddings::semanticSearch('find me', 10)` runs
- **THEN** candidate rows MUST be fetched ordered by `id ASC` (not `created_at DESC`)
- **AND** cosine similarity MUST be computed against each deserialised stored embedding
- **AND** the result MUST be the 10 highest-similarity entries sorted descending, each carrying `vector_id`, `entity_type`, `entity_id`, `similarity`, `chunk_text`, `model`, and `dimensions`

#### Scenario: Unparseable stored embedding is skipped, not fatal
@e2e exclude a server-side rule (the PHP-fallback search loop skips a non-array stored embedding with a warning log) with no screen of its own; asserted by PHPUnit
- **GIVEN** one of the fetched vector rows on the PHP-fallback path deserialises to a non-array value
- **WHEN** the fallback semantic-search loop processes it
- **THEN** that row MUST be skipped with a warning log
- **AND** the remaining rows MUST still be scored and returned

#### Scenario: No candidates returns empty result on either path
@e2e exclude a PHP service call (VectorSearchHandler::semanticSearch() returns [] when no vector rows match the filters) with no screen of its own; asserted by PHPUnit
- **GIVEN** `openregister_vectors` has no rows matching `$filters` (neither `embedding_vector`-populated nor BLOB-only)
- **WHEN** `VectorSearchHandler::semanticSearch(...)` runs
- **THEN** the call MUST return `[]`
- **AND** no cosine-similarity computation or KNN query MUST be attempted

#### Scenario: Hybrid search fuses real keyword results, not a hard-coded empty array
@e2e exclude a PHP service call (VectorSearchHandler::hybridSearch() fuses keyword and vector results via RRF) with no screen of its own; asserted by PHPUnit
- **GIVEN** `$keywordResults` is a non-empty, already-ranked array (e.g. from `ChunkMapper::searchByKeyword()`) and `weights = ['keyword' => 0.5, 'vector' => 0.5]`
- **WHEN** `VectorSearchHandler::hybridSearch(queryEmbedding, $keywordResults, ...)` runs
- **THEN** both the vector and keyword result sets MUST be fused via Reciprocal Rank Fusion
- **AND** the response's `source_breakdown` MUST report non-zero `keyword_only` and/or `both` counts when keyword-matched entities exist
- **AND** `total` MUST equal `count($finalResults)` — the fused result list length, not the response object's own key count

#### Scenario: Hybrid search tolerates a failing vector leg
@e2e exclude a PHP service call (VectorSearchHandler::hybridSearch() logs and tolerates a throwing vector leg) with no screen of its own; asserted by PHPUnit
- **GIVEN** `weights = ['keyword' => 0.5, 'vector' => 0.5]` and the vector `semanticSearch` call throws
- **WHEN** `VectorSearchHandler::hybridSearch(...)` runs
- **THEN** the failure MUST be logged and swallowed (no exception propagates)
- **AND** the keyword results MUST still be fused and returned via Reciprocal Rank Fusion
- **AND** the response MUST include `results`, `total`, `search_time_ms`, `source_breakdown`, and the normalised `weights`

#### Scenario: Hybrid weights are normalised to sum to one
@e2e exclude a PHP service call (hybridSearch() normalises keyword/vector weights to sum to one) with no screen of its own; asserted by PHPUnit
- **GIVEN** `weights = ['keyword' => 3, 'vector' => 1]`
- **WHEN** `hybridSearch(...)` normalises them
- **THEN** the effective weights MUST be `['keyword' => 0.75, 'vector' => 0.25]`
- **AND** the returned `weights` field MUST reflect the normalised values

### Requirement: The system MUST generate text embeddings through a pluggable multi-provider backend (OpenAI / Fireworks AI / Ollama)

The `VectorizationService::generateEmbedding(string $text, ?string $provider = null)` entrypoint MUST resolve the active embedding configuration from `SettingsService::getLLMSettingsOnly()` when `$provider` is `null`, otherwise honour the explicit override. The configured provider MUST be one of `openai`, `fireworks`, or `ollama`; any other provider name MUST throw `Unsupported embedding provider: {provider}` from `EmbeddingGeneratorHandler::getGenerator()`. The handler MUST cache generator instances keyed by `"{provider}_{model}"` and reuse them across calls.

Each provider has a distinct construction path: OpenAI MUST route through one of `OpenAIADA002EmbeddingGenerator`, `OpenAI3SmallEmbeddingGenerator`, or `OpenAI3LargeEmbeddingGenerator` based on the model name; unknown OpenAI models MUST throw `Unsupported OpenAI model: {model}`. Fireworks MUST be wrapped in an anonymous LLPhant-compatible adapter that posts directly to `{base_url}/embeddings` with `Authorization: Bearer {api_key}` and returns `data[0].embedding`. Ollama MUST instantiate `OllamaEmbeddingGenerator` with `url = rtrim(base_url, '/') + '/api/'`.

`generateEmbedding()` MUST return `['embedding' => array<float>, 'model' => string, 'dimensions' => int]`. The dimensions value MUST come from `EmbeddingGeneratorHandler::getDefaultDimensions()` which maps `text-embedding-ada-002` and `text-embedding-3-small` to 1536, `text-embedding-3-large` to 3072, `ollama-default` to 384, and any unknown model to a fallback of 1536.

Batch generation (`generateBatchEmbeddings(array $texts)`) MUST iterate texts serially (no provider-side batching is attempted) and MUST tolerate per-text failures: a failed call MUST yield `['embedding' => null, 'dimensions' => 0, 'error' => string]` for that index without aborting the batch. The aggregate result MUST be returned in input order.

The admin-facing test affordance (`testEmbedding(string $provider, array $config, string $testText = 'Test.')`) MUST validate the supplied config (`provider` and `model` required; `api_key` required for `openai` and `fireworks`), generate one embedding, and return `['success' => bool, 'message' => string, 'data' => ['provider', 'model', 'vectorLength', 'sampleValues' => first 5 floats, 'testText']]`. On failure the response MUST be `['success' => false, 'error' => string, 'message' => "Failed to generate embedding: ..."]` — the call MUST NOT throw.

#### Scenario: Default provider resolved from settings on simple generate call
@e2e exclude a PHP service call (VectorizationService::generateEmbedding() resolves and caches the default provider from settings) with no screen of its own; asserted by PHPUnit
- **GIVEN** `SettingsService::getLLMSettingsOnly()` returns `embeddingProvider: "openai"` and `openaiConfig: {model: "text-embedding-3-small", apiKey: "sk-..."}`
- **WHEN** `VectorizationService::generateEmbedding('hello')` is invoked with no provider override
- **THEN** `EmbeddingGeneratorHandler::createOpenAIGenerator('text-embedding-3-small', ...)` MUST be invoked
- **AND** the cached generator MUST be reused on the next call with the same provider/model pair
- **AND** the response MUST be `['embedding' => array<float>, 'model' => 'text-embedding-3-small', 'dimensions' => 1536]`

#### Scenario: Unsupported provider throws on getGenerator
@e2e exclude a PHP service call (EmbeddingGeneratorHandler::getGenerator() throws on an unsupported provider) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller invokes `generateEmbedding('hello', 'cohere')`
- **WHEN** `EmbeddingGeneratorHandler::getGenerator(['provider' => 'cohere', ...])` runs
- **THEN** an `Exception` with message `Unsupported embedding provider: cohere` MUST be thrown
- **AND** no entry MUST be written to `$generatorCache`

#### Scenario: Custom-config test rejects missing API key for OpenAI / Fireworks
- **GIVEN** the admin LLM settings page POSTs `{provider: "openai", model: "text-embedding-3-large", apiKey: ""}` to the test endpoint
- **WHEN** `VectorEmbeddings::generateEmbeddingWithCustomConfig(...)` validates the payload
- **THEN** an `Exception` with message `API key is required for openai` MUST be thrown
- **AND** the wrapping `testEmbedding()` MUST catch it and return `['success' => false, 'error' => 'API key is required for openai', 'message' => 'Failed to generate embedding: ...']`
- @e2e exclude {a settings-test refusal with no screen of its own; asserted by phpunit:Search\Service\Vectorization\VectorEmbeddingsCustomConfigTest::testRefusal (data sets 'openai without key' and 'fireworks blank key': the exception names 'API key is required for <provider>', wrapped as 'Embedding generation failed: ...', and the generator is never reached) and phpunit:Search\Service\Vectorization\VectorEmbeddingsProbeAndBatchTest::testAFailedProbeReportsTheErrorInsteadOfThrowing (testEmbedding answers success false with that error and a 'Failed to generate embedding: ' message)}

#### Scenario: Batch generation tolerates per-text failure
@e2e exclude a server-side rule (generateBatchEmbeddings() records a per-text failure without aborting the batch) with no screen of its own; asserted by PHPUnit
- **GIVEN** three texts `['ok-1', 'ok-2', 'ok-3']` are passed to `generateBatchEmbeddings`
- **AND** the second call to `EmbeddingGeneratorInterface::embedText` throws an HTTP-500 error
- **WHEN** the batch loop completes
- **THEN** the result MUST be an array of length 3 in input order
- **AND** index 1 MUST be `['embedding' => null, 'model' => string, 'dimensions' => 0, 'error' => string]`
- **AND** indices 0 and 2 MUST be successful `['embedding' => array<float>, 'model' => string, 'dimensions' => int]` entries

#### Scenario: Fireworks adapter posts directly without LLPhant client wrapping
@e2e exclude a PHP service call (EmbeddingGeneratorHandler::createFireworksGenerator() posts directly to the Fireworks embeddings endpoint) with no screen of its own; asserted by PHPUnit
- **GIVEN** the configured provider is `fireworks` with `model: "thenlper/gte-base"` and `base_url: "https://api.fireworks.ai/inference/v1"`
- **WHEN** `EmbeddingGeneratorHandler::createFireworksGenerator(...)` is invoked
- **THEN** an anonymous class implementing `EmbeddingGeneratorInterface` MUST be returned
- **AND** calling `embedText('hello')` on that instance MUST issue a `POST https://api.fireworks.ai/inference/v1/embeddings` with `Authorization: Bearer {api_key}` and body `{model: "thenlper/gte-base", input: "hello"}`
- **AND** the embedding length for `thenlper/gte-base` MUST be reported as 768 by `getEmbeddingLength()`

### Requirement: The system MUST orchestrate batch vectorisation through a pluggable strategy interface with per-entity error capture

`VectorizationService` MUST expose `registerStrategy(string $entityType, VectorizationStrategyInterface $strategy)` to bind a strategy to an entity-type identifier (e.g. `'object'`, `'file'`). `vectorizeBatch(string $entityType, array $options = [])` MUST resolve the strategy via `getStrategy()`, MUST throw `No vectorization strategy registered for entity type: {entityType}` when none is registered, and MUST invoke `strategy->fetchEntities($options)` to obtain the work list.

When `fetchEntities` returns `[]`, the call MUST short-circuit with `['success' => true, 'message' => 'No entities found to vectorize', 'entity_type', 'total_entities' => 0, 'total_items' => 0, 'vectorized' => 0, 'failed' => 0]`. Otherwise the orchestrator MUST iterate entities, calling `vectorizeEntity()` for each, and MUST accumulate per-entity errors into a top-level `errors` array without aborting the batch on a single failure.

`vectorizeEntity()` MUST first call `strategy->extractVectorizationItems($entity)`. When items is `[]`, the entity MUST be skipped (returning zero counts). For non-empty items, the orchestrator MUST select serial vs parallel mode based on `options.mode` (default `'serial'`) and `options.batch_size` (default 50): parallel MUST batch into chunks of `batch_size` and call `VectorEmbeddings::generateBatchEmbeddings()`, while serial MUST call `generateEmbedding()` per item.

After embedding generation, successful vectors MUST be passed to `storeVector()` which MUST delegate to `strategy->prepareVectorMetadata($entity, $item)` to assemble the storage payload (`entity_type`, `entity_id`, `chunk_index`, `total_chunks`, `chunk_text`, `additional_metadata`) before calling `VectorEmbeddings::storeVector(...)`. Per-item failures (null embedding or thrown exception) MUST be recorded in the `errors` array as `['entity_id' => ..., 'item_index' => ..., 'error' => ...]` and incremented in the `failed` counter.

The aggregate response MUST be `['success' => true, 'message' => "Batch vectorization completed: {V} vectorized, {F} failed", 'entity_type', 'total_entities' => count(entities), 'total_items', 'vectorized', 'failed', 'errors']`. Top-level orchestration failures (e.g. strategy fetch throws) MUST be re-thrown after error logging — they MUST NOT be swallowed.

`VectorizationStrategyInterface` MUST define the four-method contract: `fetchEntities(array $options): array`, `extractVectorizationItems(mixed $entity): array`, `prepareVectorMetadata(mixed $entity, array $item): array`, `getEntityIdentifier(mixed $entity): string|int`. The metadata return MUST carry `entity_type`, `entity_id`, optional `chunk_index` (default 0), optional `total_chunks` (default 1), optional `chunk_text`, optional `additional_metadata`.

#### Scenario: Unregistered entity type throws on vectorizeBatch
@e2e exclude a PHP service call (VectorizationService::vectorizeBatch() throws for an unregistered entity type) with no screen of its own; asserted by PHPUnit
- **GIVEN** no strategy has been registered for `'image'`
- **WHEN** `VectorizationService::vectorizeBatch('image', [])` is invoked
- **THEN** an `Exception` with message `No vectorization strategy registered for entity type: image` MUST be thrown
- **AND** the exception MUST be re-thrown after error logging — the orchestrator MUST NOT return a normal result

#### Scenario: Empty fetch returns success with zero counts
@e2e exclude a PHP service call (vectorizeBatch() short-circuits with zero counts on an empty fetch) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registered strategy whose `fetchEntities([])` returns `[]`
- **WHEN** `vectorizeBatch('object', [])` is invoked
- **THEN** the response MUST be `['success' => true, 'message' => 'No entities found to vectorize', 'entity_type' => 'object', 'total_entities' => 0, 'total_items' => 0, 'vectorized' => 0, 'failed' => 0]`
- **AND** no calls to `strategy->extractVectorizationItems` MUST be made

#### Scenario: Per-entity failure does not abort the batch
@e2e exclude a server-side rule (the vectorizeBatch() loop records a per-entity failure and continues) with no screen of its own; asserted by PHPUnit
- **GIVEN** three entities are returned by `fetchEntities`
- **AND** `vectorizeEntity` for the second entity throws (strategy `extractVectorizationItems` raises)
- **WHEN** the orchestrator loop completes
- **THEN** the result MUST report `total_entities: 3`
- **AND** the `errors` array MUST contain exactly one entry for the failing entity: `['entity_id' => <id>, 'error' => <message>]`
- **AND** entities 1 and 3 MUST have contributed normally to `vectorized` / `failed` / `total_items`

#### Scenario: Parallel mode batches via generateBatchEmbeddings; serial mode loops generateEmbedding
@e2e exclude a PHP service call (vectorizeEntity() picks generateBatchEmbeddings() in parallel mode, generateEmbedding() in serial mode) with no screen of its own; asserted by PHPUnit
- **GIVEN** an entity that yields 10 items, with `options = ['mode' => 'parallel', 'batch_size' => 4]`
- **WHEN** `vectorizeEntity()` processes the items
- **THEN** `VectorEmbeddings::generateBatchEmbeddings()` MUST be invoked exactly three times (chunks of 4, 4, 2)
- **AND** `VectorEmbeddings::generateEmbedding()` MUST NOT be called on this path
- **AND** with `options = ['mode' => 'serial']` the inverse MUST hold (10 calls to `generateEmbedding`, 0 to `generateBatchEmbeddings`)

#### Scenario: Per-item null embedding records error and increments failed
@e2e exclude a server-side rule (vectorizeEntity() counts a null embedding as failed and skips storeVector()) with no screen of its own; asserted by PHPUnit
- **GIVEN** parallel mode returns an embedding result where index 2 has `embedding => null`
- **WHEN** the orchestrator inspects the result
- **THEN** `failed` MUST be incremented for that item
- **AND** an entry `['entity_id', 'item_index' => 2, 'error' => <err msg or 'Embedding generation failed'>]` MUST be appended to `errors`
- **AND** `storeVector` MUST NOT be called for that item

### Requirement: The system MUST vectorise OpenRegister objects via a strategy that JSON-serialises content and folds register/schema/uuid metadata

`ObjectVectorizationStrategy` MUST implement `VectorizationStrategyInterface`. `fetchEntities($options)` MUST call `ObjectService::searchObjects(query: ['_limit' => $options['batch_size'] ?? 25, '_source' => 'database'], _rbac: false, _multitenancy: false, ids: null, uses: null, views: $options['views'] ?? null)` and MUST return the resulting list as an array (or `[]` when the return is not an array).

`extractVectorizationItems($entity)` MUST always produce exactly one item per object: `[['text' => json_encode($objectData, JSON_PRETTY_PRINT), 'index' => 0]]`. `$objectData` MUST come from `$entity->jsonSerialize()` (or `$entity` itself when already an array). `SettingsService::getObjectSettingsOnly()` MUST be consulted for serialisation config (`includeMetadata`, `includeRelations`, `maxNestingDepth`), but the current implementation MUST emit those values in debug logs and then ignore them (the actual encoding is unconditional `json_encode(..., JSON_PRETTY_PRINT)`).

`prepareVectorMetadata($entity, $item)` MUST extract a title using the fallback chain: (1) `objectData['title']`, (2) `['name']`, (3) `['_name']`, (4) `['summary']`, (5) `extractFirstStringField()` — the first non-`_`/non-`@`-prefixed key whose value is a string of length 1–99 and whose key is not in the skip set `[id, uuid, description, Beschrijving, beschrijving, content, text]`, (6) terminal fallback `"Object #{$objectId}"`. Description MUST be extracted via the chain: `description`, `_description`, `Beschrijving`, `beschrijving`, `summary`, `_summary`, default `""`.

Register / schema / UUID / URI MUST be folded from multiple possible locations into the metadata: `register` from `_register` → `register` → `@self.register`; `schema` from `_schema` → `schema` → `@self.schema`; `uuid` from `uuid` → `_uuid` → `@self.id`; `uri` from `uri` → `_uri` → `@self.uri`. The returned metadata MUST be:

```
['entity_type' => 'object',
 'entity_id' => (string) $objectId,           // 'unknown' when id is missing
 'chunk_index' => 0,
 'total_chunks' => 1,
 'chunk_text' => substr($item['text'], 0, 500),
 'additional_metadata' => [
   'object_id', 'object_title', 'title', 'name', 'description',
   'register', 'register_id', 'schema', 'schema_id', 'uuid', 'uri'
 ]]
```

`title` and `object_title` and `name` MUST all carry the same resolved title value. `register` and `register_id` MUST carry the same value (likewise `schema` / `schema_id`). The `chunk_text` field MUST be truncated to 500 chars of the serialised JSON.

`getEntityIdentifier($entity)` MUST return `objectData['id']` when set, else the string `'unknown'`.

#### Scenario: Single item produced per object regardless of size
@e2e exclude a PHP service call (ObjectVectorizationStrategy::extractVectorizationItems() yields one item per object) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `ObjectEntity` whose `jsonSerialize()` returns a 50 KB object
- **WHEN** `extractVectorizationItems($entity)` is invoked
- **THEN** the result MUST be an array of length exactly 1
- **AND** that item MUST be `['text' => <JSON-encoded object, pretty-printed>, 'index' => 0]`
- **AND** the JSON MUST include all top-level keys present in the source object

#### Scenario: Title fallback chain reaches `extractFirstStringField` when standard keys missing
@e2e exclude a server-side rule (ObjectVectorizationStrategy::prepareVectorMetadata() title fallback chain) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object `{label: "Resident #42", description: "Some long text", other: 12345}`
- **WHEN** `prepareVectorMetadata` extracts the title
- **THEN** the title MUST be `"Resident #42"` (matched via `extractFirstStringField` because `title`, `name`, `_name`, and `summary` are all missing, and `label` is the first eligible non-skip key)
- **AND** the title MUST NOT be `12345` (integer is rejected) and MUST NOT be `"Some long text"` (description is in the skip set)

#### Scenario: Register/schema folded from multiple legacy locations
@e2e exclude a server-side rule (prepareVectorMetadata() folds register/schema/uuid from legacy locations) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose top-level lacks `register`/`schema` but has `@self: {register: "9", schema: "12", id: "abc-uuid"}`
- **WHEN** `prepareVectorMetadata` runs
- **THEN** the returned `additional_metadata` MUST have `register: "9"`, `register_id: "9"`, `schema: "12"`, `schema_id: "12"`, `uuid: "abc-uuid"`
- **AND** the same values MUST be present even if the object instead used `_register: "9"`, `_schema: "12"`, `_uuid: "abc-uuid"`

#### Scenario: Missing id falls back to entity_id 'unknown'
@e2e exclude a PHP service call (ObjectVectorizationStrategy::getEntityIdentifier() falls back to unknown) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose `jsonSerialize()` returns no `id` key
- **WHEN** `getEntityIdentifier($entity)` is invoked
- **THEN** the result MUST be the string `'unknown'`
- **AND** the metadata `entity_id` MUST also be `'unknown'`
- **AND** the metadata `object_title` MUST be `"Object #unknown"`

#### Scenario: chunk_text is truncated to 500 chars
@e2e exclude a server-side rule (prepareVectorMetadata() truncates chunk_text to 500 chars) with no screen of its own; asserted by PHPUnit
- **GIVEN** a serialised object JSON of length 12 000 chars
- **WHEN** `prepareVectorMetadata` populates `chunk_text`
- **THEN** the resulting `chunk_text` MUST be exactly the first 500 chars of `$item['text']`

### Requirement: Embedding requests are time-bounded

Every outbound embedding HTTP request SHALL set a connect timeout and a read
timeout. A slow or hung provider SHALL fail the affected chunk within the timeout
and SHALL NOT block the rest of the batch or the cron run indefinitely.

#### Scenario: Hung provider does not stall the batch
@e2e exclude a timing property (connect/read timeout on an outbound embedding request to a hung provider) with no screen of its own; asserted by PHPUnit

- **WHEN** the embedding provider does not respond
- **THEN** the request fails within the configured timeout
- **AND** the chunk is marked failed and the batch continues

### Requirement: Batch embedding uses one request per batch

When embedding multiple texts, OpenRegister SHALL send them as a single provider
request where the provider supports array input, rather than one HTTP request per
text.

#### Scenario: N texts embed in one request
@e2e exclude an outbound-delivery rule (one provider embeddings request per batch of N texts) with no screen of its own; asserted by PHPUnit

- **WHEN** a batch of N texts is embedded and the provider supports array input
- **THEN** a single embeddings request is issued for the batch

### Requirement: Unchanged content is not re-embedded

Vectorization SHALL skip chunks whose content hash is unchanged and already
embedded. A batch parameter of `0` SHALL mean a sane default page size, not an
uncapped full-table load.

#### Scenario: Re-running on unchanged corpus does no work
@e2e exclude a background job rule (re-vectorising an unchanged corpus by content hash makes no embedding requests) with no screen of its own; asserted by PHPUnit

- **WHEN** vectorization runs again over an unchanged corpus
- **THEN** no embedding requests are made
- **AND** changing one chunk re-embeds only that chunk

### Requirement: Batch vectorization runs asynchronously

Batch vectorization SHALL run in a background job. The triggering endpoint SHALL
enqueue the work and return promptly with a status handle, not process the batch
synchronously in the request.

#### Scenario: Batch endpoint returns promptly
@e2e exclude an HTTP contract (batch vectorisation endpoint enqueues a background job and returns promptly) with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** a client triggers batch vectorization
- **THEN** the endpoint enqueues a job and returns without waiting for all
  embeddings to complete

### Requirement: The system MUST store vectors in the PostgreSQL vector store with UTF-8 sanitisation

`VectorEmbeddings::storeVector(...)` MUST persist to the vector store via `VectorStorageHandler::storeVector(...)`, which MUST call `storeVectorInDatabase(...)`. There is no backend resolution, no `$backend` parameter and no Solr storage branch: the database is the sole vector store.

**Database path** (`storeVectorInDatabase`) MUST insert a row into `openregister_vectors` with: `entity_type`, `entity_id`, `chunk_index`, `total_chunks`, `chunk_text` (after sanitisation), `embedding` (a JSON array of numbers, `EmbeddingCodec::encode`, e.g. `[0.12,-0.5,1.0]`, bound via `PDO::PARAM_LOB`; this is the documented storage contract that pgvector loaders, external indexers and non-PHP workers read. Rows written before #14265 hold a PHP-serialized array: reads MUST keep accepting it, never write it, and the `RewriteLegacyEmbeddings` post-migration repair step MUST rewrite such rows as JSON in id order for at most two minutes per run, resuming from the app-config cursor `embedding_json_cursor` and marking it `done` when the table is finished), `embedding_model`, `embedding_dimensions`, `metadata` (JSON-encoded when non-empty), and `created_at` / `updated_at` set to `date('Y-m-d H:i:s')`. The autoincrement `id` MUST be returned. When the pgvector fast path is available and the embedding's dimension matches the sidecar column dimension, the same call MUST also write the embedding to the `openregister_vec_ann` sidecar row for that `vector_id`; a dimension mismatch or a missing sidecar MUST skip that write without failing the insert. Sanitisation (`sanitizeText`) MUST: (1) `mb_convert_encoding($text, 'UTF-8', 'UTF-8')`, (2) strip `\x00-\x08\x0B\x0C\x0E-\x1F\x7F` control characters, (3) `iconv('UTF-8', 'UTF-8//IGNORE', $text)`, (4) collapse whitespace via `preg_replace('/\s+/u', ' ', $text)`, (5) `trim()`.

Any failure MUST be re-wrapped as `Vector storage failed: {message}` before being thrown.

#### Scenario: Storage takes the database path without backend resolution
@e2e exclude a PHP service call (VectorEmbeddings::storeVector() always takes the database path, ignoring a legacy solr backend) with no screen of its own; asserted by PHPUnit
- **GIVEN** any LLM settings, including a legacy `llmSettings.vectorConfig.backend` value of `'solr'`
- **WHEN** `VectorEmbeddings::storeVector(...)` runs
- **THEN** `VectorStorageHandler::storeVectorInDatabase(...)` MUST be the path taken
- **AND** no external search backend MUST be contacted

#### Scenario: Database insert serialises embedding as a PHP BLOB
@e2e exclude a PHP service call (VectorStorageHandler::storeVectorInDatabase() binds the embedding as a LOB and returns the id) with no screen of its own; asserted by PHPUnit
- **GIVEN** an embedding `[0.1, 0.2, 0.3]` for object `'abc-uuid'` with model `text-embedding-3-small`
- **WHEN** `storeVectorInDatabase(...)` runs
- **THEN** the inserted row's `embedding` column MUST contain `serialize([0.1, 0.2, 0.3])` bound as `PDO::PARAM_LOB`
- **AND** the inserted row's `embedding_dimensions` MUST equal 3
- **AND** the function MUST return the autoincrement `id` of the new row

#### Scenario: Database failure is re-wrapped
@e2e exclude a PHP service call (storeVectorInDatabase() re-wraps an insert failure as Vector storage failed) with no screen of its own; asserted by PHPUnit
- **GIVEN** the insert into `openregister_vectors` throws `connection lost`
- **WHEN** `storeVectorInDatabase(...)` runs
- **THEN** an `Exception` with message `Vector storage failed: connection lost` MUST be thrown

#### Scenario: sanitizeText strips control chars and normalises whitespace
- **GIVEN** input `"hello\x00world\t\t\nfoo"`
- **WHEN** `VectorStorageHandler::sanitizeText(...)` is invoked
- **THEN** the output MUST equal `"helloworld foo"` (NUL byte removed, tab+newline collapsed to single space, trimmed)
- @e2e exclude covered by tests/Unit/Search/Service/Vectorization/Handlers/VectorStorageHandlerStoreBehaviourTest.php::testSanitizeTextOnTheSpecInput (phpunit)

### Requirement: The system MUST expose database vector statistics and surface embedding-model rotation needs over the LLM settings routes

`VectorizationService::getVectorStats()` MUST delegate to `VectorStatsHandler::getStats()`, which reads the database vector store only (there is no backend resolution) and MUST run three queryBuilder calls on `openregister_vectors` (total via `COUNT(*)`, breakdown via `GROUP BY entity_type`, breakdown via `GROUP BY embedding_model`). The returned shape MUST be `['total_vectors', 'by_type' => array<string,int>, 'by_model' => array<string,int>, 'object_vectors' => int, 'file_vectors' => int]`. On any exception the handler MUST return `['total_vectors' => 0, 'by_type' => [], 'by_model' => [], 'object_vectors' => 0, 'file_vectors' => 0]` rather than throw.

`VectorEmbeddings::checkEmbeddingModelMismatch()` MUST compare the currently-configured embedding model (from `SettingsService::getLLMSettingsOnly()`, mapped by provider: `openaiConfig.model`, `ollamaConfig.model`, `fireworksConfig.embeddingModel`) against the distinct `embedding_model` values found in `openregister_vectors`. The response MUST be one of:

- `['has_vectors' => false, 'mismatch' => false, 'message' => 'No embedding model configured']` — when no current model is configured.
- `['has_vectors' => false, 'mismatch' => false, 'current_model' => string, 'message' => 'No vectors exist yet']` — when the table is empty.
- `['has_vectors' => true, 'mismatch' => bool, 'current_model', 'existing_models' => array<string>, 'total_vectors' => int, 'null_model_count' => int, 'mismatched_models' => array<string>, 'message' => string]` — when vectors exist. `mismatch` MUST be `true` if any stored model differs from current OR if `null_model_count > 0`.

The user-facing `message` MUST be one of three strings depending on state: `Multiple embedding models detected. Consider re-embedding all vectors with a single model.` (any drift), `{N} vectors have no model information.` (only NULL models), `All vectors use the same embedding model.` (no drift). On exception the response MUST be `['has_vectors' => false, 'mismatch' => false, 'error' => string]`.

`VectorEmbeddings::clearAllEmbeddings()` MUST count the rows in `openregister_vectors`, return `['success' => true, 'deleted' => 0, 'message' => 'No vectors to delete']` when empty, otherwise `DELETE FROM openregister_vectors` and return `['success' => true, 'deleted' => int, 'message' => "Deleted {N} vectors successfully"]`. On exception the response MUST be `['success' => false, 'error' => string, 'message' => 'Failed to clear embeddings: ...']` — the call MUST NOT throw.

The LLM settings page MUST reach these operations over admin-only HTTP routes on `Settings\LlmSettingsController`: `GET /api/vectors/stats` (vector statistics), `GET /api/vectors/check-model-mismatch` (model rotation check) and `DELETE /api/vectors/clear-all` (clear all embeddings), next to `POST /api/vectors/test-embedding` (provider test). These are the only `/api/vectors/*` routes; they are kept when the Solr search surface is removed.

#### Scenario: Database stats return total + by-type + by-model breakdown
@e2e exclude a PHP service call (VectorizationService::getVectorStats() returns total, by_type and by_model counts) with no screen of its own; asserted by PHPUnit
- **GIVEN** `openregister_vectors` contains 100 rows: 70 with `entity_type='object'`, 30 with `entity_type='file'`, split across models `text-embedding-3-small` (60) and `nomic-embed-text` (40)
- **WHEN** `VectorizationService::getVectorStats()` is invoked
- **THEN** the response MUST be `['total_vectors' => 100, 'by_type' => ['object' => 70, 'file' => 30], 'by_model' => ['text-embedding-3-small' => 60, 'nomic-embed-text' => 40], 'object_vectors' => 70, 'file_vectors' => 30]`
- **AND** no `'source'` key MUST be present

#### Scenario: Model mismatch flagged when stored vectors use a different model than current settings
@e2e exclude a PHP service call (VectorEmbeddings::checkEmbeddingModelMismatch() flags stored vectors of a different model) with no screen of its own; asserted by PHPUnit
- **GIVEN** current `openaiConfig.model` is `text-embedding-3-large` and the vectors table holds 50 rows with `embedding_model = text-embedding-ada-002`
- **WHEN** `checkEmbeddingModelMismatch()` is invoked
- **THEN** the response MUST be `['has_vectors' => true, 'mismatch' => true, 'current_model' => 'text-embedding-3-large', 'existing_models' => ['text-embedding-ada-002'], 'total_vectors' => 50, 'null_model_count' => 0, 'mismatched_models' => ['text-embedding-ada-002'], 'message' => 'Multiple embedding models detected. Consider re-embedding all vectors with a single model.']`

#### Scenario: NULL embedding_model counted separately and surfaces re-embed need
@e2e exclude a PHP service call (checkEmbeddingModelMismatch() counts NULL embedding_model rows separately) with no screen of its own; asserted by PHPUnit
- **GIVEN** the vectors table holds 30 rows with `embedding_model = text-embedding-3-large` (matching current settings) and 5 rows with `embedding_model IS NULL`
- **WHEN** `checkEmbeddingModelMismatch()` is invoked
- **THEN** the response MUST include `mismatch: true` and `null_model_count: 5` and `mismatched_models: []`
- **AND** the message MUST be `5 vectors have no model information.`

#### Scenario: clearAllEmbeddings on empty table is a no-op
@e2e exclude a PHP service call (VectorEmbeddings::clearAllEmbeddings() on an empty table issues no DELETE) with no screen of its own; asserted by PHPUnit
- **GIVEN** `openregister_vectors` is empty
- **WHEN** `clearAllEmbeddings()` is invoked
- **THEN** the response MUST be `['success' => true, 'deleted' => 0, 'message' => 'No vectors to delete']`
- **AND** no `DELETE` statement MUST be issued

#### Scenario: clearAllEmbeddings deletes all rows and returns count
@e2e exclude a PHP service call (clearAllEmbeddings() deletes all rows and returns the count) with no screen of its own; asserted by PHPUnit
- **GIVEN** the table holds 123 rows
- **WHEN** `clearAllEmbeddings()` is invoked
- **THEN** the table MUST be emptied via `DELETE FROM openregister_vectors`
- **AND** the response MUST be `['success' => true, 'deleted' => 123, 'message' => 'Deleted 123 vectors successfully']`

#### Scenario: LLM settings page loads vector statistics over HTTP
@e2e exclude an HTTP contract (200 shape of GET /api/vectors/stats and refusal of a non-admin caller) with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an admin opens the LLM settings page
- **WHEN** the page requests `GET /api/vectors/stats`
- **THEN** the response MUST be HTTP 200 with the `getVectorStats()` shape (`total_vectors`, `by_type`, `by_model`, `object_vectors`, `file_vectors`)
- **AND** a non-admin caller MUST be refused

### Requirement: Other apps search vectors through a published facade, as the caller

OpenRegister SHALL publish `VectorSearchFacade` with `isAvailable()`,
`searchSemantic(query, limit, views)`, `searchHybrid(query, limit, views)` and
`embedTexts(texts)`, returning rows with `entity_id`, `entity_type`,
`chunk_text`, `similarity` and `metadata`. Every result the facade or the file
search routes return SHALL be one the caller can open: a file through the
caller's own folder, an object through the object read check.

The class is `OCA\OpenRegister\Service\Search\VectorSearchFacade` and its
four signatures are a published contract (they change only by adding an
optional parameter at the end):

- `isAvailable(): bool`
- `searchSemantic(string $query, int $limit = 10, array $views = [], array $fileIds = []): array`
- `searchHybrid(string $query, int $limit = 10, array $views = [], array $fileIds = []): array`
- `embedTexts(array $texts): array`

#### Scenario: hermiq retrieves passages for an agent
@e2e exclude a PHP service call (VectorSearchFacade::searchSemantic() returns only rows the calling user can read) with no screen of its own; asserted by PHPUnit

- **GIVEN** an agent user who can read the register `beleid` and two of three files in a knowledge folder
- **WHEN** hermiq calls `searchSemantic("parkeervergunning", 10, [<beleid view>])` as that user
- **THEN** the rows come from `beleid` objects and the two readable files only, ranked by similarity

#### Scenario: the file search route no longer leaks other users' files
@e2e exclude an HTTP contract (POST /api/search/files/semantic omits another user's files) with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a file of another user that was vectorised
- **WHEN** a user calls `POST /api/search/files/semantic` with a query that matches it
- **THEN** that file is not in the results

#### Scenario: no embedding provider
@e2e exclude a PHP service call (VectorSearchFacade::isAvailable() is false without an embedding provider) with no screen of its own; asserted by PHPUnit

- **GIVEN** an instance without an embedding provider
- **WHEN** hermiq calls `isAvailable()`
- **THEN** it is false, and hermiq keeps its keyword search

### Requirement: A caller can narrow a vector search to files

`searchSemantic()` and `searchHybrid()` SHALL take an optional `fileIds` list. With a non-empty list the facade SHALL return only file passages of those files, narrowed in the vector store's own query and again on the rows it returns, and in hybrid search on the keyword arm before fusion. An empty list SHALL mean no file scope. The read filter SHALL still apply to every row.

#### Scenario: hermiq searches an agent's knowledge base
@e2e exclude a PHP service call (VectorSearchFacade::searchHybrid() narrowed by fileIds returns only those files' passages) with no screen of its own; asserted by PHPUnit

- **GIVEN** files 10 and 30 are vectorised and the caller can read both
- **WHEN** hermiq calls `searchHybrid("plan", 10, [], [10])`
- **THEN** only passages of file 10 come back, and no object row
