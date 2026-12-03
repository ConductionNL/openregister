# Tasks: my-notes-virtual-schema

- [x] 1.1 `NotesObjectSourceProvider` (`notes-source`): the acting user's comments with objectType `openregister`, newest first, each object read under RBAC, deep link else OpenRegister's object page, `_search`, `limit`/`offset`; read-only.
- [x] 1.2 Wired in `ObjectSourceWiring`; row `note` in `NcEntitySemanticMap` (register `notes`, schema `nc-note`, app `comments`); properties and register description in `SeedAppVirtualSchemas`.
- [x] 2.1 PHPUnit: `tests/Unit/Service/ObjectSource/NotesObjectSourceProviderTest.php`; the seed tests and golden follow the new row.
- [x] 2.2 Live (NC 34.0.6, PostgreSQL 16): wouter lists his two notes with object title, register, schema and link, newest first; eva's note on the same object is absent for him and hers alone for her; after the second object's schema is restricted to admin, wouter's note on it is gone from the list and `GET nc-note/2` answers 404 like a missing note; anonymous gets an empty list.
