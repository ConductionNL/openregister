# vector-embeddings

## ADDED Requirements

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

- **GIVEN** an agent user who can read the register `beleid` and two of three files in a knowledge folder
- **WHEN** hermiq calls `searchSemantic("parkeervergunning", 10, [<beleid view>])` as that user
- **THEN** the rows come from `beleid` objects and the two readable files only, ranked by similarity
- @e2e exclude {specified only; covered by VectorSearchFacadeTest in task 3.1}

#### Scenario: the file search route no longer leaks other users' files

- **GIVEN** a file of another user that was vectorised
- **WHEN** a user calls `POST /api/search/files/semantic` with a query that matches it
- **THEN** that file is not in the results
- @e2e exclude {API contract; covered by FileSearchControllerTest in task 2.2}

#### Scenario: no embedding provider

- **GIVEN** an instance without an embedding provider
- **WHEN** hermiq calls `isAvailable()`
- **THEN** it is false, and hermiq keeps its keyword search
- @e2e exclude {specified only; covered by VectorSearchFacadeTest in task 3.1}

### Requirement: A caller can narrow a vector search to files

`searchSemantic()` and `searchHybrid()` SHALL take an optional `fileIds` list. With a non-empty list the facade SHALL return only file passages of those files, narrowed in the vector store's own query and again on the rows it returns, and in hybrid search on the keyword arm before fusion. An empty list SHALL mean no file scope. The read filter SHALL still apply to every row.

#### Scenario: hermiq searches an agent's knowledge base

- **GIVEN** files 10 and 30 are vectorised and the caller can read both
- **WHEN** hermiq calls `searchHybrid("plan", 10, [], [10])`
- **THEN** only passages of file 10 come back, and no object row
- @e2e exclude {specified only; covered by VectorSearchFacadeTest in task 3.3}
