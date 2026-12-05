# Tasks: platform-comments-entity

- [x] 1.1 One entity collection per claiming app, registered from the existing listener (D-1).
- [x] 1.2 A validation closure per collection accepting only that app's claimed pairs.
- [x] 1.3 The `openregister` collection stays registered; existing comments resolve unchanged (D-2).
- [x] 1.4 A display name and icon per collection.
- [x] 1.5 Readability stays the object's readability, whichever collection was used (D-3).
- [x] 2.1 `tests/e2e/ci/platform-comments-entity.spec.ts`: a comment through an app's collection, refused for a foreign object.
      > 5 Dec 2026: live on Nextcloud 34 + PostgreSQL 16 (OpenRegister main): 4 passed. The claiming app is the test-only `tests/e2e/ci/comments-claim-stand-in/` (`comments_claim_stand_in`), which claims one pair through its manifest's `deepLinks` and registers no comments listener: a comment on its own object 201 and listed back, an object outside its pairs 404, the `openregister` collection still 201 on both, an unknown object 404.
- [x] 2.2 Unit tests: the per-collection closure, the legacy collection, the visibility check.
- [x] 2.3 `openspec validate platform-comments-entity --strict`.
      > 2026-11-25: `Change 'platform-comments-entity' is valid` (strict), on main 50949d88a4b.
- [x] 3.1 Hand over to the dossiq lane: claim the pairs, register no listener. (Handed over 5 Dec 2026 through the coordinator queue: dossiq's existing deep-link claims already give it a `dossiq` collection through `CommentsCollectionCatalog`; nothing to build there.)
