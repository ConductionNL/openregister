# Tasks: my-notes-virtual-schema

- [x] 1.1 `NotesObjectSourceProvider` (`notes-source`): the acting user's comments with objectType `openregister`, newest first, each object read under RBAC, deep link else OpenRegister's object page, `_search`, `limit`/`offset`; read-only.
- [x] 1.2 Wired in `ObjectSourceWiring`; row `note` in `NcEntitySemanticMap` (register `notes`, schema `nc-note`, app `comments`); properties and register description in `SeedAppVirtualSchemas`.
- [x] 2.1 PHPUnit: `tests/Unit/Service/ObjectSource/NotesObjectSourceProviderTest.php`; the seed tests and golden follow the new row.
- [ ] 2.2 Live: a note written on an object appears in `GET /api/objects/notes/nc-note` for its writer only.
