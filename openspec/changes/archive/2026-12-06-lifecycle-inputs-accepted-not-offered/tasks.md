# Tasks: lifecycle-inputs-accepted-not-offered

## 1. Build

- [x] 1.1 `TransitionEngine::publishedInputs()` leaves out an input declared `offer: false`; the move's allowlist still accepts it.
- [x] 1.2 Unit test `TransitionEngineInputsTest::testAnUnofferedInputIsAcceptedButNotPublished`; Lifecycle unit suite 773 OK; phpcs, phpstan, phpmd clean.
- [x] 1.3 `docs/features/workflow-automation.md` names `offer`.

## 2. Verify

- [x] 2.1 Live on Nextcloud 34 + PostgreSQL 16 with dossiq's edges block declaring both default inputs `offer: false`.
  - Done 6 Dec 2026 (dossiq-1): a seeded case's edge lists `inputs: []` (before: `resultType` and `moveComment`); a move through dossiq with a comment answers 200 and records it.
