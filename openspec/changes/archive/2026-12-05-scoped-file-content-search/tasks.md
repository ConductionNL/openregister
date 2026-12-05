# Tasks: scoped-file-content-search

## 1. Build

- [x] 1.1 `FileChunkSearch::searchFileChunks()` and `::fileIdsWithChunks()`, limited to the given file ids (REQ-SFCS-001).
- [x] 1.2 `ScopedContentSearchService::searchFiles()`: readable files only, one hit per file with a marked snippet, `unextracted` (REQ-SFCS-001).
- [x] 1.3 PHPUnit `ScopedContentSearchServiceTest` with doubled `FileChunkSearch` and `IRootFolder`.

## 2. Verify

- [x] 2.1 Live: on the dev instance with extracted files, filinq's My documents in content mode finds a document by a word that is not in its name (filinq `work-content-search` 2.1).
  > 5 Dec 2026 (or-08 overflow), live on Nextcloud 34.0.6 + PostgreSQL 16.14, OpenRegister main b9f04ed7 (2.2.0-dev.71), filinq development d062c52: filinq `tests/e2e/document-content-search.spec.ts` 6/6 green. My documents in Name and content mode finds `<prefix>-brief-aan-bewoners.txt` by "Lindenlaan", a word only in its text, with the word marked in the snippet; a record's documents are searched by content; never-read documents are counted; a colleague's private document never shows. filinq's `content-search` route answers `available: true` (it resolved `ScopedContentSearchService`).
