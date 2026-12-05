# Tasks: platform-reference-provider

- [x] 1.1 One `IReferenceProvider` resolving any object URL the deep link registry parses (D-2).
- [x] 1.2 Resolution applies the reading user's access; no access means the bare link (D-1).
- [x] 1.3 A declared card per schema: title, up to three summary properties, icon, optional image (D-3).
- [x] 1.4 An undeclared schema renders title and schema name.
- [x] 1.5 The smart picker offers objects over the same declaration.
- [x] 2.1 `tests/e2e/ci/platform-reference-provider.spec.ts`: an object URL in a conversation renders a card for a reader and a bare link for a non-reader.
  - Written and green (5 Dec, or-11; sandbox Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main, 2 runs of 2 passed): the URL is resolved through Nextcloud's reference API (`/ocs/v2.php/references/resolve`), the call Talk makes for a pasted link. The admin gets the `openregister-object` card with the object's title; `e2e-other`, who may not read the schema, gets no openregister card and nothing of the object.
- [x] 2.2 Unit tests: URL parsing, the access branch, the declared and undeclared card shapes.
- [x] 2.3 `openspec validate platform-reference-provider --strict`.
- [x] 3.1 Hand over to the dossiq lane: declare the card per schema, register no provider.
  - Handed over (5 Dec, or-11): HANDOFF dossiq line in COORDINATOR-QUEUE.md on sig-pipeline/state: declare `x-openregister-card` on the case schemas, register no provider.

## Build notes

- 1.1, 1.2, 1.4 and 1.5 were already met on main: `ObjectReferenceProvider` is the one
  provider, registered in `Application.php`, resolving any URL `DeepLinkRegistryService`
  parses through `ObjectPreviewFormatter`; the read runs as the caller and every failure,
  RBAC included, answers no reference, so a reader without access gets the bare link; an
  undeclared schema renders the object's title with its schema name in the rich object; and
  the provider is `ISearchableReferenceProvider` with `getSupportedSearchProviderIds()`, so
  the smart picker offers objects.
- 1.3 is this build: `x-openregister-card` (title property, up to three summary
  properties, an icon and an image property), read by `ReferenceCardDeclaration`, refused at
  schema save when it names a property the schema does not have, and used by
  `ObjectPreviewFormatter` for the card's title, description, rows and image. An undeclared
  schema keeps today's card exactly, including its rich-object shape: the `image_url` key
  appears only when a card declares an image.
- 1.5 is the second pass: the picker offers objects through the `openregister_objects` search
  provider, and each result now reads `x-openregister-card` when the schema declares no
  `x-openregister-search-result`: the card's title becomes the result title and its summary rows
  (`Label: value · …`) take the excerpt's place in the subline. A search-result declaration still
  wins, and an object leaving the card's properties empty gets exactly the entry it got before.
  `SearchResultDeclarations::cardFor()` shares one schema load with `forSchema()`.
  Tests: `SearchResultCardTest` (5).
- 2.2 is this build (16 cases). 2.1 (Playwright) needs a live instance, so it is left
  unchecked, and 3.1 is dossiq's lane (declaring cards on dossiq's schemas, in dossiq).
- 2.3 (third pass, 2026-11-14): `openspec validate platform-reference-provider --strict`
  with the openspec CLI 2.0.0 reports the change valid.
