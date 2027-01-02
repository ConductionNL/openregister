# Tasks

- [x] Land rn-8's `ObjectAccess` enum and its test (branch feature/16985/contract-flag-args-object-access-rn8)
- [x] Add `ObjectAccess $access = null` to renderEntity of `ObjectRenderingInterface` and its implementation
- [x] Move openregister's own callers
- [ ] Find the fleet callers (`tools/sig/fleet-surface-baseline.json`, `gh api search/code`) and open one PR per app
- [x] Unit tests for the implementation both ways
- [x] OpenSpec change `openspec/changes/contract-object-access/` (or extend it) with this scenario

## Object writer (ConductionNL/openregister#23808)

- [x] Add `ObjectAccess $access = null` to saveObject, createObject, updateObject of `ObjectWriterInterface` and `ObjectService`
- [x] Unit tests for the implementation both ways
- [ ] Move openregister's own callers (about 35 call sites that pass `_rbac` and `_multitenancy`; each caller's test stub asserts the flags and moves with it)
- [ ] Find the fleet callers and open one PR per app
